<?php

namespace App\Services;

use Config\Database;
use RuntimeException;
use ZipArchive;

class PsychologyResultService
{
    private const MAX_INDEX_ROWS = 10000;
    private const MAX_PENDING_SCORING_ROWS = 10000;
    private const MAX_EXPORT_ROWS = 50000;
    private const MAX_EXCEL_ROWS = 1048576;
    private const MAX_XLSX_DIMENSION_ROWS = 100000;
    private const MAX_EXPORT_DIMENSION_SCORE_ROWS_PER_PAGE = 10000;
    private const MAX_CSV_COLUMNS = 16384;

    public function index(int $jadwalId, array $actor): array
    {
        if ($jadwalId < 1) return $this->error(422, 'JADWAL_REQUIRED', 'Pilih Jadwal Psikologi.');
        $db = Database::connect();
        $schedule = $db->table('jadwal AS j')
            ->select('j.id, j.kegiatan_id, j.psych_instrument_id, j.psych_instrument_version_id, '
                . 'j.mulai_at, j.selesai_at, j.results_finalized_at, k.nama AS kegiatan_nama, '
                . 'pi.nama AS instrument_name, v.version_label')
            ->join('kegiatan AS k', 'k.id = j.kegiatan_id')
            ->join('psych_instrument AS pi', 'pi.id = j.psych_instrument_id')
            ->join('psych_instrument_version AS v', 'v.id = j.psych_instrument_version_id')
            ->where('j.id', $jadwalId)->where('k.jenis', 'PSIKOLOGIS')
            ->where('j.jenis_jadwal', 'MAIN')->where('j.parent_jadwal_id', null)->get()->getRowArray();
        if ($schedule === null) return $this->error(404, 'NOT_FOUND', 'Jadwal Psikologi tidak ditemukan.');

        $rows = $db->table('official_result_pointer AS op')
            ->select('op.result_snapshot_id, op.attempt_id, a.nomor_peserta_snapshot, a.nama_snapshot, '
                . 'a.rombel_snapshot, a.id AS matched_attempt_id, a.root_jadwal_id AS attempt_root_jadwal_id, '
                . 'a.peserta_id AS attempt_participant_id, a.peserta_kegiatan_id AS attempt_membership_id, '
                . 'op.peserta_kegiatan_id AS pointer_membership_id, pk.peserta_id AS membership_participant_id, '
                . 'pk.kegiatan_id AS membership_kegiatan_id, a.status AS attempt_status, '
                . 'attempt_j.id AS attempt_schedule_id, attempt_j.parent_jadwal_id AS attempt_parent_jadwal_id, '
                . 'attempt_j.psych_instrument_version_id AS attempt_version_id, '
                . 'rs.id AS matched_snapshot_id, rs.attempt_id AS snapshot_attempt_id, rs.result_type AS snapshot_result_type, '
                . 'rs.snapshot_version, (SELECT MAX(rs_latest.snapshot_version) FROM result_snapshot rs_latest '
                . 'WHERE rs_latest.attempt_id = op.attempt_id) AS latest_snapshot_version, '
                . '(SELECT MAX(a_latest.id) FROM attempt a_latest WHERE a_latest.root_jadwal_id = op.root_jadwal_id '
                . 'AND a_latest.peserta_kegiatan_id = op.peserta_kegiatan_id AND a_latest.status = \'FINISHED\') AS latest_finished_attempt_id, '
                . 'rs.final_score, rs.scoring_status, rs.is_final, rs.finalized_at, rs.created_at, rs.payload_json', false)
            ->join('attempt AS a', 'a.id = op.attempt_id', 'left')
            ->join('peserta_kegiatan AS pk', 'pk.id = op.peserta_kegiatan_id', 'left')
            ->join('jadwal AS attempt_j', 'attempt_j.id = a.jadwal_id', 'left')
            ->join('result_snapshot AS rs', 'rs.id = op.result_snapshot_id', 'left')
            ->where('op.root_jadwal_id', $jadwalId)
            ->orderBy('a.rombel_snapshot', 'ASC')->orderBy('a.nama_snapshot', 'ASC')
            ->limit(self::MAX_INDEX_ROWS + 1)->get()->getResultArray();

        if (count($rows) > self::MAX_INDEX_ROWS) {
            return $this->error(413, 'REPORT_TOO_LARGE',
                'Daftar hasil melebihi batas 10.000 peserta untuk satu tampilan. Persempit Jadwal atau gunakan export yang tersedia.');
        }

        $missingOfficialPointerCount = $this->countMissingLatestOfficialPointers($jadwalId);
        $expectedVersionId = (int) $schedule['psych_instrument_version_id'];
        $versionMismatchCount = 0;
        $scheduleLinkMismatchCount = 0;
        $attemptStatusMismatchCount = 0;
        $membershipMismatchCount = 0;
        $pointerRelationMismatchCount = 0;
        $finalizationMismatchCount = 0;
        $attemptReplacementMismatchCount = 0;
        $snapshotVersionMismatchCount = 0;
        foreach ($rows as &$row) {
            $row['attempt_id'] = (int) $row['attempt_id'];
            $row['result_snapshot_id'] = (int) $row['result_snapshot_id'];
            $row['is_final'] = (bool) $row['is_final'];
            $row['attempt_pointer_latest'] = $this->isPointerAttemptLatest($row);
            $row['snapshot_pointer_latest'] = $this->isPointerSnapshotLatest($row);
            if (!$row['attempt_pointer_latest']) $attemptReplacementMismatchCount++;
            if (!$row['snapshot_pointer_latest']) $snapshotVersionMismatchCount++;
            $row['finalization_consistent'] = $this->isFinalizationStateConsistent(
                $row, $schedule['results_finalized_at'] ?? null
            );
            if (!$row['finalization_consistent']) {
                $finalizationMismatchCount++;
                $row['final_score'] = null;
                $row['scoring_status'] = 'FINALIZATION_MISMATCH';
            }
            if (!$row['attempt_pointer_latest'] || !$row['snapshot_pointer_latest']) {
                $row['final_score'] = null;
                $row['scoring_status'] = !$row['attempt_pointer_latest']
                    ? 'STALE_ATTEMPT_POINTER' : 'STALE_SNAPSHOT_POINTER';
            }
            $row['pointer_relation_consistent'] = $this->isPointerRelationConsistent($row, $jadwalId);
            if (!$row['pointer_relation_consistent']) {
                $pointerRelationMismatchCount++;
                $row['final_score'] = null;
                $row['scoring_status'] = 'POINTER_RELATION_MISMATCH';
            }
            $row['membership_consistent'] = $this->isPointerMembershipConsistent($row, (int) $schedule['kegiatan_id']);
            if (!$row['membership_consistent']) {
                $membershipMismatchCount++;
                $row['final_score'] = null;
                $row['scoring_status'] = 'MEMBERSHIP_MISMATCH';
            }
            $row['version_consistent'] = (int) $row['attempt_version_id'] === $expectedVersionId;
            $row['attempt_status_consistent'] = (string) $row['attempt_status'] === 'FINISHED';
            if (!$row['attempt_status_consistent']) {
                $attemptStatusMismatchCount++;
                $row['final_score'] = null;
                $row['scoring_status'] = 'ATTEMPT_NOT_FINISHED';
            }
            $row['schedule_link_consistent'] = (int) $row['attempt_schedule_id'] === $jadwalId
                || (int) ($row['attempt_parent_jadwal_id'] ?? 0) === $jadwalId;
            if (!$row['schedule_link_consistent']) {
                $scheduleLinkMismatchCount++;
                $row['final_score'] = null;
                $row['scoring_status'] = 'SCHEDULE_LINK_MISMATCH';
            }
            if ($row['version_consistent']
                && (string) $row['scoring_status'] === 'COMPLETE'
                && $row['final_score'] === null) {
                // A COMPLETE marker without its official total score is an
                // inconsistent snapshot, not a reportable FINAL/PROVISIONAL result.
                $row['scoring_status'] = 'SCORE_MISSING';
            }
            if (!$row['version_consistent']) {
                $versionMismatchCount++;
                // Do not present a mismatched snapshot score as an official
                // result in the root schedule's result table.
                $row['final_score'] = null;
                $row['scoring_status'] = 'VERSION_MISMATCH';
            } elseif ((string) $row['scoring_status'] !== 'COMPLETE') {
                // Internal provisional zero is not a reportable participant score.
                $row['final_score'] = null;
            }
            // Preserve the most relevant integrity failure as the visible row status.
            if (!$row['pointer_relation_consistent']) {
                $row['scoring_status'] = 'POINTER_RELATION_MISMATCH';
            } elseif (!$row['membership_consistent']) {
                $row['scoring_status'] = 'MEMBERSHIP_MISMATCH';
            } elseif (!$row['attempt_status_consistent']) {
                $row['scoring_status'] = 'ATTEMPT_NOT_FINISHED';
            } elseif (!$row['schedule_link_consistent']) {
                $row['scoring_status'] = 'SCHEDULE_LINK_MISMATCH';
            } elseif (!$row['attempt_pointer_latest']) {
                $row['scoring_status'] = 'STALE_ATTEMPT_POINTER';
            } elseif (!$row['snapshot_pointer_latest']) {
                $row['scoring_status'] = 'STALE_SNAPSHOT_POINTER';
            } elseif (!$row['finalization_consistent']) {
                $row['scoring_status'] = 'FINALIZATION_MISMATCH';
            } elseif (!$row['version_consistent']) {
                $row['scoring_status'] = 'VERSION_MISMATCH';
            } elseif ((string) $row['scoring_status'] === 'COMPLETE' && $row['final_score'] === null) {
                $row['scoring_status'] = 'SCORE_MISSING';
            }
            unset($row['attempt_status'], $row['attempt_schedule_id'], $row['attempt_parent_jadwal_id'],
                $row['attempt_participant_id'], $row['attempt_membership_id'], $row['pointer_membership_id'],
                $row['membership_participant_id'], $row['membership_kegiatan_id'], $row['matched_attempt_id'],
                $row['attempt_root_jadwal_id'], $row['matched_snapshot_id'], $row['snapshot_attempt_id'], $row['snapshot_result_type']);
            $row['report_status'] = $this->resultStatusLabel(
                (string) $row['scoring_status'],
                (bool) $row['is_final']
            );
            unset($row['attempt_version_id']);
        }
        unset($row);

        // A root Psychology schedule and all of its Susulan schedules must use
        // the exact same immutable instrument version. Never mix scores when
        // stale or manually-corrupted schedule data violates that contract.
        $completeRows = array_values(array_filter($rows, static fn(array $row): bool =>
            $row['pointer_relation_consistent'] && $row['membership_consistent'] && $row['version_consistent'] && $row['schedule_link_consistent'] && $row['attempt_status_consistent'] && $row['finalization_consistent'] && $row['attempt_pointer_latest'] && $row['snapshot_pointer_latest']
            && (string) $row['scoring_status'] === 'COMPLETE' && $row['final_score'] !== null
        ));
        $rawScores = [];
        $normalizedScores = [];
        $normalizationStatuses = [];
        $summaryDimensions = [];
        $normalizationAppliedSnapshotIds = [];
        foreach ($completeRows as $completeRow) {
            $snapshotPayload = json_decode((string) ($completeRow['payload_json'] ?? ''), true);
            if (is_array($snapshotPayload) && $this->isNormalizationApplied($snapshotPayload)) {
                $normalizationAppliedSnapshotIds[(int) $completeRow['result_snapshot_id']] = true;
            }
        }
        $completeSnapshotIds = array_values(array_unique(array_map(
            static fn(array $row): int => (int) $row['result_snapshot_id'], $completeRows
        )));
        if ($completeSnapshotIds !== []) {
            // Keep the IN predicate bounded even when the report reaches its
            // 10,000-participant display limit. The unique index begins with
            // result_snapshot_id, so each chunk remains an indexed lookup.
            $byDimension = [];
            foreach (array_chunk($completeSnapshotIds, 500) as $snapshotIdChunk) {
                $dimensionRows = $db->table('psych_dimension_result AS dr')
                    ->select('dr.result_snapshot_id, dr.psych_dimension_id, dr.dimension_code_snapshot, '
                        . 'dr.dimension_name_snapshot, dr.sort_order, dr.raw_score, dr.normalized_score, dr.category, dr.interpretation')
                    ->whereIn('dr.result_snapshot_id', $snapshotIdChunk)
                    ->orderBy('dr.sort_order', 'ASC')->get()->getResultArray();
                $chunkSnapshots = [];
                foreach ($completeRows as $completeRow) {
                    if (!in_array((int) $completeRow['result_snapshot_id'], $snapshotIdChunk, true)) continue;
                    $payload = json_decode((string) ($completeRow['payload_json'] ?? ''), true);
                    $payload = is_array($payload) ? $payload : [];
                    $chunkSnapshots[] = [
                        'result_snapshot_id' => (int) $completeRow['result_snapshot_id'],
                        'scoring_status' => $completeRow['scoring_status'],
                        'final_score' => $completeRow['final_score'],
                        'total_raw_score' => $payload['total_raw_score'] ?? null,
                        'total_max_score' => $payload['total_max_score'] ?? null,
                        'total_normalized_score' => $payload['total_normalized_score'] ?? null,
                        'normalization_status' => $payload['normalization_status'] ?? null,
                        'normalization_formula' => $payload['normalization_formula'] ?? null,
                        'norm_status' => $payload['norm_status'] ?? null,
                        'population_key_snapshot' => $payload['population_key_snapshot'] ?? null,
                        'total_norm_category' => $payload['total_norm']['category'] ?? null,
                        'dimensions_json' => json_encode($payload['dimensions'] ?? null),
                    ];
                }
                $versionDimensions = $db->table('psych_version_dimension')
                    ->select('psych_dimension_id AS id')
                    ->where('psych_instrument_version_id', $expectedVersionId)->get()->getResultArray();
                $dimensionRowsBySnapshot = [];
                foreach ($dimensionRows as $dimensionRow) {
                    $dimensionRowsBySnapshot[(int) $dimensionRow['result_snapshot_id']][] = $dimensionRow;
                }
                $invalidSnapshotIds = [];
                foreach ($chunkSnapshots as $chunkSnapshot) {
                    $snapshotId = (int) $chunkSnapshot['result_snapshot_id'];
                    if (!$this->hasCompleteDimensionResultCoverage(
                        [$snapshotId], $versionDimensions,
                        $dimensionRowsBySnapshot[$snapshotId] ?? [], [$chunkSnapshot]
                    )) {
                        $invalidSnapshotIds[$snapshotId] = true;
                        unset($normalizationAppliedSnapshotIds[$snapshotId]);
                    }
                }
                if ($invalidSnapshotIds !== []) {
                    foreach ($rows as &$reportRow) {
                        if (isset($invalidSnapshotIds[(int) $reportRow['result_snapshot_id']])
                            && (string) $reportRow['scoring_status'] === 'COMPLETE') {
                            $reportRow['final_score'] = null;
                            $reportRow['scoring_status'] = 'SNAPSHOT_NORMALIZATION_MISMATCH';
                            $reportRow['report_status'] = 'SNAPSHOT_NORMALIZATION_MISMATCH';
                        }
                    }
                    unset($reportRow);
                }
                foreach ($dimensionRows as $dimensionRow) {
                    if (isset($invalidSnapshotIds[(int) $dimensionRow['result_snapshot_id']])) continue;
                    $dimensionId = (int) $dimensionRow['psych_dimension_id'];
                    $byDimension[$dimensionId]['code'] = (string) $dimensionRow['dimension_code_snapshot'];
                    $byDimension[$dimensionId]['name'] = (string) $dimensionRow['dimension_name_snapshot'];
                    $byDimension[$dimensionId]['scores'][] = $dimensionRow['raw_score'];
                    $normalizedDimension = isset($normalizationAppliedSnapshotIds[(int) $dimensionRow['result_snapshot_id']])
                        ? $this->normalizedScoreOrNull($dimensionRow['normalized_score']) : null;
                    if ($normalizedDimension !== null) {
                        $byDimension[$dimensionId]['normalized_scores'][] = $normalizedDimension;
                    }
                }
                unset($dimensionRows);
            }
            foreach ($byDimension as $dimension) {
                $summaryDimensions[] = [
                    'code' => $dimension['code'], 'name' => $dimension['name'],
                    'statistics' => $this->descriptiveStatistics($dimension['scores']),
                    'raw_score' => $this->descriptiveStatistics($dimension['scores']),
                    'normalized_score' => $this->descriptiveStatistics($dimension['normalized_scores'] ?? []),
                ];
            }
        }
        $completeRows = array_values(array_filter($rows, static fn(array $row): bool =>
            $row['pointer_relation_consistent'] && $row['membership_consistent'] && $row['version_consistent']
            && $row['schedule_link_consistent'] && $row['attempt_status_consistent'] && $row['finalization_consistent']
            && $row['attempt_pointer_latest'] && $row['snapshot_pointer_latest']
            && (string) $row['scoring_status'] === 'COMPLETE' && $row['final_score'] !== null
        ));
        $rawScores = array_map(static fn(array $row): float => (float) $row['final_score'], $completeRows);
        foreach ($completeRows as $completeRow) {
            $payload = json_decode((string) ($completeRow['payload_json'] ?? ''), true);
            $payload = is_array($payload) ? $payload : [];
            $normalizationStatuses[] = (string) ($payload['normalization_status'] ?? 'NOT_CONFIGURED');
            if ($this->isNormalizationApplied($payload)) {
                $value = $this->normalizedScoreOrNull($payload['total_normalized_score'] ?? null);
                if ($value !== null) $normalizedScores[] = $value;
            }
        }
        $summary = [
            'result_count' => count($rows),
            'missing_official_pointer_count' => $missingOfficialPointerCount,
            'complete_count' => count($completeRows),
            'pending_count' => count(array_filter($rows, static fn(array $row): bool =>
                !empty($row['pointer_relation_consistent']) && !empty($row['membership_consistent']) && !empty($row['version_consistent']) && !empty($row['schedule_link_consistent']) && !empty($row['attempt_status_consistent']) && !empty($row['finalization_consistent']) && !empty($row['attempt_pointer_latest']) && !empty($row['snapshot_pointer_latest'])
                && ((string) $row['scoring_status'] !== 'COMPLETE' || $row['final_score'] === null)
            )),
            'final_count' => count(array_filter($rows, static fn(array $row): bool =>
                !empty($row['pointer_relation_consistent']) && !empty($row['membership_consistent']) && !empty($row['version_consistent']) && !empty($row['schedule_link_consistent']) && !empty($row['attempt_status_consistent']) && !empty($row['finalization_consistent']) && !empty($row['attempt_pointer_latest']) && !empty($row['snapshot_pointer_latest'])
                && (string) $row['scoring_status'] === 'COMPLETE'
                && $row['final_score'] !== null && !empty($row['is_final'])
            )),
            'provisional_count' => count(array_filter($rows, static fn(array $row): bool =>
                !empty($row['pointer_relation_consistent']) && !empty($row['membership_consistent']) && !empty($row['version_consistent']) && !empty($row['schedule_link_consistent']) && !empty($row['attempt_status_consistent']) && !empty($row['finalization_consistent']) && !empty($row['attempt_pointer_latest']) && !empty($row['snapshot_pointer_latest'])
                && (string) $row['scoring_status'] === 'COMPLETE'
                && $row['final_score'] !== null && empty($row['is_final'])
            )),
            'version_mismatch_count' => $versionMismatchCount,
            'schedule_link_mismatch_count' => $scheduleLinkMismatchCount,
            'attempt_status_mismatch_count' => $attemptStatusMismatchCount,
            'membership_mismatch_count' => $membershipMismatchCount,
            'pointer_relation_mismatch_count' => $pointerRelationMismatchCount,
            'finalization_mismatch_count' => $finalizationMismatchCount,
            'attempt_replacement_mismatch_count' => $attemptReplacementMismatchCount,
            'snapshot_version_mismatch_count' => $snapshotVersionMismatchCount,
            'snapshot_normalization_mismatch_count' => count(array_filter($rows, static fn(array $row): bool =>
                (string) ($row['scoring_status'] ?? '') === 'SNAPSHOT_NORMALIZATION_MISMATCH'
            )),
            'raw_score' => $this->descriptiveStatistics($rawScores),
            'normalized_score' => $this->descriptiveStatistics($normalizedScores),
            'normalization_status' => array_count_values($normalizationStatuses),
            'dimensions' => $summaryDimensions,
            'note' => 'Statistik deskriptif dari skor mentah; bukan norma, diagnosis, atau interpretasi klinis.',
        ];

        (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            'VIEW_PSYCHOLOGY_RESULTS', 'PSYCHOLOGY_RESULT', 'Melihat daftar hasil psikologi Jadwal #' . $jadwalId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'jadwal', $jadwalId, null, ['result_count' => count($rows)]);

        foreach ($rows as &$row) unset($row['payload_json']);
        unset($row);

        // Summary permission must not disclose identifiable participant scores.
        // Keep aggregates calculated above, but only response-level permission
        // may receive the per-participant result rows and snapshot identifiers.
        $canViewIndividual = (new PermissionService())->hasPermission(
            (string) ($actor['role'] ?? ''), PermissionService::PSYCHOLOGY_RESPONSES_VIEW
        );
        return ['ok' => true, 'status' => 200, 'data' => [
            'schedule' => $schedule,
            'items' => $canViewIndividual ? $rows : [],
            'items_restricted' => !$canViewIndividual,
            'summary' => $summary,
        ]];
    }

    public function exportCsv(int $jadwalId, array $actor): array
    {
        $db = Database::connect();
        // Keep every page and dimension lookup on one consistent InnoDB read view.
        $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->transBegin();
        $committed = false;
        $handle = null;
        $path = null;
        try {
            $schedule = $db->table('jadwal AS j')
                ->select('j.id, j.kegiatan_id, j.psych_instrument_version_id, j.results_finalized_at, pi.nama AS instrument_name, v.version_label')
                ->join('kegiatan AS k', 'k.id = j.kegiatan_id')
                ->join('psych_instrument AS pi', 'pi.id = j.psych_instrument_id')
                ->join('psych_instrument_version AS v', 'v.id = j.psych_instrument_version_id')
                ->where('j.id', $jadwalId)->where('k.jenis', 'PSIKOLOGIS')
                ->where('j.jenis_jadwal', 'MAIN')->where('j.parent_jadwal_id', null)->get()->getRowArray();
            if ($schedule === null) return $this->error(404, 'NOT_FOUND', 'Jadwal Psikologi tidak ditemukan.');

            if ($this->countMissingLatestOfficialPointers($jadwalId) > 0) {
                return $this->error(409, 'PSYCHOLOGY_MISSING_OFFICIAL_POINTER',
                    'Export dibatalkan: ada Attempt FINISHED terbaru yang belum memiliki official result pointer.');
            }

            $participantCount = (int) $db->table('official_result_pointer')
                ->where('root_jadwal_id', $jadwalId)->countAllResults();
            if ($participantCount > self::MAX_EXPORT_ROWS) {
                return $this->error(413, 'EXPORT_TOO_LARGE',
                    'Export melebihi batas 50.000 peserta. Gunakan filter Jadwal atau hubungi administrator.');
            }

            $dimensions = $db->table('psych_version_dimension AS vd')
                ->select('vd.psych_dimension_id AS id, vd.dimension_code_snapshot AS code, vd.dimension_name_snapshot AS name')
                ->where('vd.psych_instrument_version_id', (int) $schedule['psych_instrument_version_id'])
                ->orderBy('vd.sort_order', 'ASC')->get()->getResultArray();
            if (!$this->csvColumnCountFits(count($dimensions))) {
                return $this->error(413, 'EXPORT_TOO_WIDE',
                    'Jumlah dimensi menghasilkan lebih dari 16.384 kolom CSV yang didukung Excel. Kurangi jumlah dimensi atau gunakan laporan terpisah.');
            }

            $tmp = tempnam(sys_get_temp_dir(), 'cbt_psych_csv_');
            if ($tmp === false) throw new RuntimeException('File sementara CSV tidak dapat dibuat.');
            $path = $tmp;
            $handle = fopen($path, 'wb');
            if ($handle === false) throw new RuntimeException('File sementara CSV tidak dapat dibuka.');
            if (fwrite($handle, "\xEF\xBB\xBF") === false) throw new RuntimeException('BOM CSV gagal ditulis.');

            $header = ['Nomor Peserta', 'Nama', 'Rombel', 'Instrumen', 'Versi', 'Skor Mentah', 'Skor Normalisasi Total', 'Status Normalisasi', 'Status Scoring', 'Final',
                'Kunci Populasi', 'Kategori Norma Total', 'Interpretasi Norma Total'];
            foreach ($dimensions as $dimension) $header[] = $this->csvSafe($dimension['code'] . ' — ' . $dimension['name'] . ' (Skor Mentah)');
            foreach ($dimensions as $dimension) $header[] = $this->csvSafe($dimension['code'] . ' — ' . $dimension['name'] . ' (Skor Normalisasi)');
            foreach ($dimensions as $dimension) $header[] = $this->csvSafe($dimension['code'] . ' — ' . $dimension['name'] . ' (Kategori)');
            foreach ($dimensions as $dimension) $header[] = $this->csvSafe($dimension['code'] . ' — ' . $dimension['name'] . ' (Interpretasi)');
            if (fputcsv($handle, $header) === false) throw new RuntimeException('Header CSV gagal ditulis.');

            $pageSize = $this->exportPageSize(count($dimensions));
            $cursor = null;
            while (true) {
                $query = $db->table('official_result_pointer AS op')
                    ->select('op.id AS pointer_id, op.result_snapshot_id, op.attempt_id, a.id AS matched_attempt_id, '
                        . 'a.root_jadwal_id AS attempt_root_jadwal_id, rs.id AS matched_snapshot_id, '
                        . 'rs.attempt_id AS snapshot_attempt_id, rs.result_type AS snapshot_result_type, '
                        . 'a.nomor_peserta_snapshot, a.nama_snapshot, a.rombel_snapshot, '
                        . 'a.peserta_id AS attempt_participant_id, a.peserta_kegiatan_id AS attempt_membership_id, '
                        . 'op.peserta_kegiatan_id AS pointer_membership_id, pk.peserta_id AS membership_participant_id, '
                        . 'pk.kegiatan_id AS membership_kegiatan_id, a.status AS attempt_status, '
                        . 'attempt_j.id AS attempt_schedule_id, attempt_j.parent_jadwal_id AS attempt_parent_jadwal_id, '
                        . 'attempt_j.psych_instrument_version_id AS attempt_version_id, '
                        . 'rs.snapshot_version, (SELECT MAX(rs_latest.snapshot_version) FROM result_snapshot rs_latest '
                        . 'WHERE rs_latest.attempt_id = op.attempt_id) AS latest_snapshot_version, '
                        . '(SELECT MAX(a_latest.id) FROM attempt a_latest WHERE a_latest.root_jadwal_id = op.root_jadwal_id '
                        . 'AND a_latest.peserta_kegiatan_id = op.peserta_kegiatan_id AND a_latest.status = \'FINISHED\') AS latest_finished_attempt_id, '
                        . 'rs.final_score, rs.scoring_status, rs.is_final, rs.finalized_at, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.normalization_status\')) ELSE NULL END AS normalization_status, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.normalization_formula\')) ELSE NULL END AS normalization_formula, '
                . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.norm_status\')) ELSE NULL END AS norm_status, '
                . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_EXTRACT(rs.payload_json, \'$.dimensions\') ELSE NULL END AS dimensions_json, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_raw_score\')) ELSE NULL END AS total_raw_score, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_max_score\')) ELSE NULL END AS total_max_score, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_normalized_score\')) ELSE NULL END AS total_normalized_score, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.population_key_snapshot\')) ELSE NULL END AS population_key_snapshot, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_norm.category\')) ELSE NULL END AS total_norm_category, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_norm.interpretation\')) ELSE NULL END AS total_norm_interpretation', false)
                    ->join('attempt AS a', 'a.id = op.attempt_id AND a.root_jadwal_id = op.root_jadwal_id', 'left')
                    ->join('peserta_kegiatan AS pk', 'pk.id = op.peserta_kegiatan_id', 'left')
                    ->join('jadwal AS attempt_j', 'attempt_j.id = a.jadwal_id', 'left')
                    ->join('result_snapshot AS rs', "rs.id = op.result_snapshot_id AND rs.attempt_id = op.attempt_id AND rs.result_type = 'PSYCHOLOGY'", 'left')
                    ->where('op.root_jadwal_id', $jadwalId);
                $this->applyPsychologyExportCursor($query, $cursor);
                $results = $query->orderBy('a.rombel_snapshot', 'ASC')->orderBy('a.nomor_peserta_snapshot', 'ASC')
                    ->orderBy('op.id', 'ASC')->limit($pageSize)->get()->getResultArray();
                if ($results === []) break;

                $snapshotIds = [];
                foreach ($results as $result) {
                    if (!$this->isPointerRelationConsistent($result, $jadwalId)) {
                        return $this->error(409, 'PSYCHOLOGY_POINTER_RELATION_MISMATCH',
                            'Export dibatalkan: pointer tidak cocok dengan Attempt dan snapshot Psikologi yang dirujuk.');
                    }
                    if (!$this->isPointerMembershipConsistent($result, (int) $schedule['kegiatan_id'])) {
                        return $this->error(409, 'PSYCHOLOGY_MEMBERSHIP_MISMATCH',
                            'Export dibatalkan: official result pointer tidak cocok dengan membership dan identitas peserta pada Jadwal ini.');
                    }
                    if ((string) $result['attempt_status'] !== 'FINISHED') {
                        return $this->error(409, 'PSYCHOLOGY_ATTEMPT_STATUS_MISMATCH',
                            'Export dibatalkan: official result pointer menunjuk Attempt yang bukan FINISHED (kemungkinan sudah digantikan).');
                    }
                    if ((int) $result['attempt_schedule_id'] !== $jadwalId
                        && (int) ($result['attempt_parent_jadwal_id'] ?? 0) !== $jadwalId) {
                        return $this->error(409, 'PSYCHOLOGY_SCHEDULE_LINK_MISMATCH',
                            'Export dibatalkan: ditemukan Attempt yang Jadwalnya bukan Jadwal utama atau Susulan resminya.');
                    }
                    if ((int) $result['attempt_version_id'] !== (int) $schedule['psych_instrument_version_id']) {
                        return $this->error(409, 'PSYCHOLOGY_VERSION_MISMATCH',
                            'Export dibatalkan: ditemukan Attempt Susulan dengan versi instrumen berbeda dari Jadwal utama.');
                    }
                    if (!$this->isPointerAttemptLatest($result)) {
                        return $this->error(409, 'PSYCHOLOGY_STALE_ATTEMPT_POINTER',
                            'Export dibatalkan: official pointer tidak menunjuk Attempt FINISHED terbaru peserta.');
                    }
                    if (!$this->isPointerSnapshotLatest($result)) {
                        return $this->error(409, 'PSYCHOLOGY_STALE_SNAPSHOT_POINTER',
                            'Export dibatalkan: official pointer tidak menunjuk snapshot versi terbaru Attempt.');
                    }
                    if (!$this->isFinalizationStateConsistent($result, $schedule['results_finalized_at'] ?? null)) {
                        return $this->error(409, 'PSYCHOLOGY_FINALIZATION_MISMATCH',
                            'Export dibatalkan: status FINAL/provisional snapshot tidak konsisten dengan waktu finalisasi Jadwal utama.');
                    }
                    $snapshotIds[] = (int) $result['result_snapshot_id'];
                }

                $dimensionScoreMap = [];
                foreach (array_chunk(array_values(array_unique($snapshotIds)), 500) as $snapshotIdChunk) {
                    $dimensionRows = $db->table('psych_dimension_result')
                        ->whereIn('result_snapshot_id', $snapshotIdChunk)
                        ->get()->getResultArray();
                    if (!$this->hasCompleteDimensionResultCoverage($snapshotIdChunk, $dimensions, $dimensionRows, $results)) {
                        return $this->error(409, 'PSYCHOLOGY_DIMENSION_RESULT_INCOMPLETE',
                            'Export dibatalkan: data skor dimensi snapshot tidak lengkap atau memuat dimensi di luar versi instrumen.');
                    }
                    foreach ($dimensionRows as $dimensionRow) {
                        $dimensionScoreMap[(int) $dimensionRow['result_snapshot_id']][(int) $dimensionRow['psych_dimension_id']] = [
                            'raw_score' => $dimensionRow['raw_score'],
                            'normalized_score' => $dimensionRow['normalized_score'],
                            'category' => $dimensionRow['category'],
                            'interpretation' => $dimensionRow['interpretation'],
                        ];
                    }
                    unset($dimensionRows);
                }

                foreach ($results as $result) {
                    $scores = $dimensionScoreMap[(int) $result['result_snapshot_id']] ?? [];
                    $payload = $this->snapshotExportPayload($result);
                    $totalNorm = $payload['total_norm'];
                    $normalizationApplied = $this->isNormalizationApplied($payload);
                    $isScoringComplete = (string) ($result['scoring_status'] ?? '') === 'COMPLETE'
                        && $result['final_score'] !== null;
                    $reportScoringStatus = (string) ($result['scoring_status'] ?? '');
                    if ($reportScoringStatus === 'COMPLETE' && !$isScoringComplete) $reportScoringStatus = 'SCORE_MISSING';
                    $row = [
                        $this->csvSafe($result['nomor_peserta_snapshot']), $this->csvSafe($result['nama_snapshot']),
                        $this->csvSafe($result['rombel_snapshot']), $this->csvSafe($schedule['instrument_name']),
                        $this->csvSafe($schedule['version_label']), $isScoringComplete ? $result['final_score'] : '',
                        $isScoringComplete && $normalizationApplied ? $this->normalizedScoreOrBlank($payload['total_normalized_score'] ?? null) : '',
                        $this->csvSafe($payload['normalization_status'] ?? 'NOT_CONFIGURED'),
                        $reportScoringStatus, $this->resultStatusLabel($reportScoringStatus, (bool) $result['is_final']),
                        $this->csvSafe($payload['population_key_snapshot'] ?? ''),
                        $isScoringComplete ? $this->csvSafe($totalNorm['category'] ?? '') : '',
                        $isScoringComplete ? $this->csvSafe($totalNorm['interpretation'] ?? '') : '',
                    ];
                    foreach ($dimensions as $dimension) $row[] = $isScoringComplete ? ($scores[(int) $dimension['id']]['raw_score'] ?? '') : '';
                    foreach ($dimensions as $dimension) $row[] = $isScoringComplete && $normalizationApplied
                        ? $this->normalizedScoreOrBlank($scores[(int) $dimension['id']]['normalized_score'] ?? null) : '';
                    foreach ($dimensions as $dimension) $row[] = $isScoringComplete ? $this->csvSafe($scores[(int) $dimension['id']]['category'] ?? '') : '';
                    foreach ($dimensions as $dimension) $row[] = $isScoringComplete ? $this->csvSafe($scores[(int) $dimension['id']]['interpretation'] ?? '') : '';
                    if (fputcsv($handle, $row) === false) throw new RuntimeException('Baris CSV gagal ditulis.');
                }
                $lastResult = $results[count($results) - 1];
                $cursor = ['rombel' => $lastResult['rombel_snapshot'], 'nomor_peserta' => $lastResult['nomor_peserta_snapshot'], 'pointer_id' => (int) $lastResult['pointer_id']];
                unset($results, $snapshotIds, $dimensionScoreMap, $lastResult);
            }

            if (!fflush($handle)) throw new RuntimeException('File CSV gagal diselesaikan.');
            fclose($handle);
            $handle = null;

            if (empty($actor['_suppress_export_audit'])) {
                (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                    'EXPORT_PSYCHOLOGY_RESULTS', 'PSYCHOLOGY_RESULT', 'Export CSV hasil psikologi Jadwal #' . $jadwalId,
                    (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                    'jadwal', $jadwalId, null, ['result_count' => $participantCount]);
            }
            if (!$db->transCommit()) throw new RuntimeException('Transaksi snapshot export CSV gagal di-commit.');
            $committed = true;
            return ['ok' => true, 'status' => 200, 'data' => [
                'csv_path' => $path, 'result_count' => $participantCount,
                'filename' => 'hasil-psikologi-jadwal-' . $jadwalId . '.csv',
            ]];
        } catch (\Throwable $e) {
            log_message('error', 'Export CSV Psikologi gagal: {message}', ['message' => $e->getMessage()]);
            return $this->error(500, 'EXPORT_FAILED', 'File CSV Psikologi belum dapat dibuat.');
        } finally {
            if (is_resource($handle)) fclose($handle);
            if (!$committed) $db->transRollback();
            if (!$committed && $path !== null && is_file($path)) @unlink($path);
        }
    }

    public function exportXlsx(int $jadwalId, array $actor): array
    {
        if (!extension_loaded('zip')) {
            return $this->error(500, 'SERVER_MISCONFIGURED', 'Ekstensi PHP zip diperlukan untuk export Excel.');
        }

        $db = Database::connect();
        // Both worksheets must observe one immutable database view. REPEATABLE READ
        // keeps pointer, snapshot, and dimension rows aligned during the two lazy passes.
        $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->transBegin();
        try {
        $schedule = $db->table('jadwal AS j')
            ->select('j.id, j.kegiatan_id, j.psych_instrument_version_id, j.results_finalized_at, pi.nama AS instrument_name, v.version_label')
            ->join('kegiatan AS k', 'k.id = j.kegiatan_id')
            ->join('psych_instrument AS pi', 'pi.id = j.psych_instrument_id')
            ->join('psych_instrument_version AS v', 'v.id = j.psych_instrument_version_id')
            ->where('j.id', $jadwalId)->where('k.jenis', 'PSIKOLOGIS')
            ->where('j.jenis_jadwal', 'MAIN')->where('j.parent_jadwal_id', null)->get()->getRowArray();
        if ($schedule === null) {
            $db->transRollback();
            return $this->error(404, 'NOT_FOUND', 'Jadwal Psikologi tidak ditemukan.');
        }

        if ($this->countMissingLatestOfficialPointers($jadwalId) > 0) {
            $db->transRollback();
            return $this->error(409, 'PSYCHOLOGY_MISSING_OFFICIAL_POINTER',
                'Export dibatalkan: ada Attempt FINISHED terbaru yang belum memiliki official result pointer.');
        }

        $dimensions = $db->table('psych_version_dimension AS vd')
            ->select('vd.psych_dimension_id AS id, vd.dimension_code_snapshot AS code, vd.dimension_name_snapshot AS name')
            ->where('vd.psych_instrument_version_id', (int) $schedule['psych_instrument_version_id'])
            ->orderBy('vd.sort_order', 'ASC')->get()->getResultArray();
        $participantCount = (int) $db->table('official_result_pointer')
            ->where('root_jadwal_id', $jadwalId)->countAllResults();
        $dimensionCount = count($dimensions);
        if ($participantCount > self::MAX_EXPORT_ROWS) {
            $db->transRollback();
            return $this->error(413, 'EXPORT_TOO_LARGE',
                'Export melebihi batas 50.000 peserta. Gunakan filter Jadwal atau hubungi administrator.');
        }
        if (!$this->excelDimensionRowCountFits($participantCount, $dimensionCount)) {
            $db->transRollback();
            return $this->error(413, 'EXPORT_TOO_LARGE',
                'Jumlah baris dimensi melampaui batas operasional 100.000 baris per workbook. Kurangi jumlah peserta atau dimensi pada Jadwal ini.');
        }

        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Persiapan snapshot export XLSX gagal: {message}', ['message' => $e->getMessage()]);
            return $this->error(500, 'EXPORT_FAILED', 'Persiapan file Excel Psikologi belum dapat dilakukan.');
        }

        $summaryHeaders = ['Nomor Peserta', 'Nama', 'Rombel', 'Instrumen', 'Versi', 'Skor Mentah',
            'Skor Normalisasi Total', 'Status Normalisasi', 'Status Scoring', 'Final',
            'Kunci Populasi', 'Kategori Norma Total', 'Interpretasi Norma Total'];
        $dimensionHeaders = ['Nomor Peserta', 'Nama', 'Rombel', 'Kode Dimensi', 'Nama Dimensi',
            'Skor Mentah', 'Skor Normalisasi', 'Kategori', 'Interpretasi'];
        $buildRows = function (bool $dimensionSheet) use (
            $db, $jadwalId, $schedule, $dimensions, $summaryHeaders, $dimensionHeaders
        ): \Generator {
            yield $dimensionSheet ? $dimensionHeaders : $summaryHeaders;
            $pageSize = $this->exportPageSize(count($dimensions));
            $cursor = null;
            while (true) {
                $query = $db->table('official_result_pointer AS op')
                    ->select('op.id AS pointer_id, op.result_snapshot_id, op.attempt_id, a.id AS matched_attempt_id, '
                        . 'a.root_jadwal_id AS attempt_root_jadwal_id, rs.id AS matched_snapshot_id, '
                        . 'rs.attempt_id AS snapshot_attempt_id, rs.result_type AS snapshot_result_type, '
                        . 'a.nomor_peserta_snapshot, a.nama_snapshot, a.rombel_snapshot, '
                        . 'a.peserta_id AS attempt_participant_id, a.peserta_kegiatan_id AS attempt_membership_id, '
                        . 'op.peserta_kegiatan_id AS pointer_membership_id, pk.peserta_id AS membership_participant_id, '
                        . 'pk.kegiatan_id AS membership_kegiatan_id, a.status AS attempt_status, '
                        . 'attempt_j.id AS attempt_schedule_id, attempt_j.parent_jadwal_id AS attempt_parent_jadwal_id, '
                        . 'attempt_j.psych_instrument_version_id AS attempt_version_id, '
                        . 'rs.snapshot_version, (SELECT MAX(rs_latest.snapshot_version) FROM result_snapshot rs_latest '
                        . 'WHERE rs_latest.attempt_id = op.attempt_id) AS latest_snapshot_version, '
                        . '(SELECT MAX(a_latest.id) FROM attempt a_latest WHERE a_latest.root_jadwal_id = op.root_jadwal_id '
                        . 'AND a_latest.peserta_kegiatan_id = op.peserta_kegiatan_id AND a_latest.status = \'FINISHED\') AS latest_finished_attempt_id, '
                        . 'rs.final_score, rs.scoring_status, rs.is_final, rs.finalized_at, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.normalization_status\')) ELSE NULL END AS normalization_status, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.normalization_formula\')) ELSE NULL END AS normalization_formula, '
                . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.norm_status\')) ELSE NULL END AS norm_status, '
                . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_EXTRACT(rs.payload_json, \'$.dimensions\') ELSE NULL END AS dimensions_json, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_raw_score\')) ELSE NULL END AS total_raw_score, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_max_score\')) ELSE NULL END AS total_max_score, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_normalized_score\')) ELSE NULL END AS total_normalized_score, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.population_key_snapshot\')) ELSE NULL END AS population_key_snapshot, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_norm.category\')) ELSE NULL END AS total_norm_category, '
                        . 'CASE WHEN JSON_VALID(rs.payload_json) THEN JSON_UNQUOTE(JSON_EXTRACT(rs.payload_json, \'$.total_norm.interpretation\')) ELSE NULL END AS total_norm_interpretation', false)
                    ->join('attempt AS a', 'a.id = op.attempt_id AND a.root_jadwal_id = op.root_jadwal_id', 'left')
                    ->join('peserta_kegiatan AS pk', 'pk.id = op.peserta_kegiatan_id', 'left')
                    ->join('jadwal AS attempt_j', 'attempt_j.id = a.jadwal_id', 'left')
                    ->join('result_snapshot AS rs', "rs.id = op.result_snapshot_id AND rs.attempt_id = op.attempt_id AND rs.result_type = 'PSYCHOLOGY'", 'left')
                    ->where('op.root_jadwal_id', $jadwalId);
                $this->applyPsychologyExportCursor($query, $cursor);
                $results = $query->orderBy('a.rombel_snapshot', 'ASC')->orderBy('a.nomor_peserta_snapshot', 'ASC')
                    ->orderBy('op.id', 'ASC')->limit($pageSize)->get()->getResultArray();
                if ($results === []) break;

                $snapshotIds = [];
                foreach ($results as $result) {
                    if (!$this->isPointerRelationConsistent($result, $jadwalId)) {
                        throw new RuntimeException('Export dibatalkan: pointer tidak cocok dengan Attempt dan snapshot Psikologi yang dirujuk.');
                    }
                    if (!$this->isPointerMembershipConsistent($result, (int) $schedule['kegiatan_id'])) {
                        throw new RuntimeException('Export dibatalkan: official result pointer tidak cocok dengan membership dan identitas peserta pada Jadwal ini.');
                    }
                    if ((string) $result['attempt_status'] !== 'FINISHED') {
                        throw new RuntimeException('Export dibatalkan: official result pointer menunjuk Attempt yang bukan FINISHED.');
                    }
                    if ((int) $result['attempt_schedule_id'] !== $jadwalId
                        && (int) ($result['attempt_parent_jadwal_id'] ?? 0) !== $jadwalId) {
                        throw new RuntimeException('Export dibatalkan: ditemukan Attempt yang Jadwalnya bukan Jadwal utama atau Susulan resminya.');
                    }
                    if ((int) $result['attempt_version_id'] !== (int) $schedule['psych_instrument_version_id']) {
                        throw new RuntimeException('Export dibatalkan: ditemukan Attempt Susulan dengan versi instrumen berbeda.');
                    }
                    if (!$this->isPointerAttemptLatest($result)) {
                        throw new RuntimeException('Export dibatalkan: official pointer tidak menunjuk Attempt FINISHED terbaru peserta.');
                    }
                    if (!$this->isPointerSnapshotLatest($result)) {
                        throw new RuntimeException('Export dibatalkan: official pointer tidak menunjuk snapshot versi terbaru Attempt.');
                    }
                    if (!$this->isFinalizationStateConsistent($result, $schedule['results_finalized_at'] ?? null)) {
                        throw new RuntimeException('Export dibatalkan: status FINAL/provisional snapshot tidak konsisten dengan waktu finalisasi Jadwal utama.');
                    }
                    $snapshotIds[] = (int) $result['result_snapshot_id'];
                }

                $scoreMap = [];
                foreach (array_chunk(array_values(array_unique($snapshotIds)), 500) as $snapshotChunk) {
                    $dimensionRows = $db->table('psych_dimension_result')
                        ->whereIn('result_snapshot_id', $snapshotChunk)
                        ->get()->getResultArray();
                    if (!$this->hasCompleteDimensionResultCoverage($snapshotChunk, $dimensions, $dimensionRows, $results)) {
                        throw new RuntimeException('Export dibatalkan: data skor dimensi snapshot tidak lengkap atau memuat dimensi di luar versi instrumen.');
                    }
                    foreach ($dimensionRows as $dimensionRow) {
                        $scoreMap[(int) $dimensionRow['result_snapshot_id']][(int) $dimensionRow['psych_dimension_id']] = $dimensionRow;
                    }
                    unset($dimensionRows);
                }

                foreach ($results as $result) {
                    $payload = $this->snapshotExportPayload($result);
                    $totalNorm = $payload['total_norm'];
                    $normalizationApplied = $this->isNormalizationApplied($payload);
                    $complete = (string) ($result['scoring_status'] ?? '') === 'COMPLETE' && $result['final_score'] !== null;
                    $status = (string) ($result['scoring_status'] ?? '');
                    if ($status === 'COMPLETE' && !$complete) $status = 'SCORE_MISSING';
                    $scores = $scoreMap[(int) $result['result_snapshot_id']] ?? [];
                    if (!$dimensionSheet) {
                        $row = [
                            $this->csvSafe($result['nomor_peserta_snapshot']), $this->csvSafe($result['nama_snapshot']),
                            $this->csvSafe($result['rombel_snapshot']), $this->csvSafe($schedule['instrument_name']),
                            $this->csvSafe($schedule['version_label']), $complete ? $this->numericOrBlank($result['final_score']) : '',
                            $complete && $normalizationApplied ? $this->normalizedScoreOrBlank($payload['total_normalized_score'] ?? null) : '',
                            $this->csvSafe($payload['normalization_status'] ?? 'NOT_CONFIGURED'), $status,
                            $this->resultStatusLabel($status, (bool) $result['is_final']),
                            $this->csvSafe($payload['population_key_snapshot'] ?? ''),
                            $complete ? $this->csvSafe($totalNorm['category'] ?? '') : '',
                            $complete ? $this->csvSafe($totalNorm['interpretation'] ?? '') : '',
                        ];
                        yield $row;
                    } else {
                        foreach ($dimensions as $dimension) {
                            $score = $scores[(int) $dimension['id']] ?? [];
                            yield [
                                $result['nomor_peserta_snapshot'], $result['nama_snapshot'], $result['rombel_snapshot'],
                                $dimension['code'], $dimension['name'],
                                $complete ? $this->numericOrBlank($score['raw_score'] ?? null) : '',
                                $complete && $normalizationApplied ? $this->normalizedScoreOrBlank($score['normalized_score'] ?? null) : '',
                                $complete ? $this->csvSafe($score['category'] ?? '') : '',
                                $complete ? $this->csvSafe($score['interpretation'] ?? '') : '',
                            ];
                        }
                    }
                }
                $lastResult = $results[count($results) - 1];
                $cursor = ['rombel' => $lastResult['rombel_snapshot'], 'nomor_peserta' => $lastResult['nomor_peserta_snapshot'], 'pointer_id' => (int) $lastResult['pointer_id']];
                unset($scoreMap, $results, $lastResult);
            }
        };

        $path = null;
        try {
            $path = $this->buildPsychologyWorkbookFile([
                ['name' => 'Ringkasan', 'rows' => $buildRows(false)],
                ['name' => 'Dimensi', 'rows' => $buildRows(true)],
            ]);
            if (!$db->transCommit()) {
                throw new RuntimeException('Transaksi snapshot export XLSX gagal di-commit.');
            }
        } catch (\Throwable $e) {
            $db->transRollback();
            if (is_string($path)) @unlink($path);
            log_message('error', 'Export XLSX Psikologi gagal: {message}', ['message' => $e->getMessage()]);
            $integrityFailure = str_starts_with($e->getMessage(), 'Export dibatalkan:');
            $message = $integrityFailure ? $e->getMessage() : 'File Excel Psikologi belum dapat dibuat.';
            return $this->error($integrityFailure ? 409 : 500,
                $integrityFailure ? 'PSYCHOLOGY_EXPORT_INTEGRITY_FAILED' : 'EXPORT_FAILED', $message);
        }

        (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            'EXPORT_PSYCHOLOGY_RESULTS_XLSX', 'PSYCHOLOGY_RESULT', 'Export XLSX hasil psikologi Jadwal #' . $jadwalId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'jadwal', $jadwalId, null, ['participant_count' => $participantCount,
                'dimension_row_count' => $participantCount * $dimensionCount]);
        return ['ok' => true, 'status' => 200, 'data' => [
            'xlsx_path' => $path, 'filename' => 'hasil-psikologi-jadwal-' . $jadwalId . '.xlsx',
        ]];
    }

    private function countMissingLatestOfficialPointers(int $jadwalId): int
    {
        if ($jadwalId < 1) return 0;
        $sql = "SELECT COUNT(*) AS missing_count
            FROM attempt a
            WHERE a.root_jadwal_id = ?
              AND a.status = 'FINISHED'
              AND a.id = (
                  SELECT MAX(a_latest.id)
                  FROM attempt a_latest
                  WHERE a_latest.root_jadwal_id = a.root_jadwal_id
                    AND a_latest.peserta_kegiatan_id = a.peserta_kegiatan_id
                    AND a_latest.status = 'FINISHED'
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM official_result_pointer op
                  WHERE op.root_jadwal_id = a.root_jadwal_id
                    AND op.peserta_kegiatan_id = a.peserta_kegiatan_id
                    AND op.attempt_id = a.id
              )";
        $row = Database::connect()->query($sql, [$jadwalId])->getRowArray();
        return (int) ($row['missing_count'] ?? 0);
    }

    private function hasCompleteDimensionResultCoverage(array $snapshotIds, array $dimensions, array $rows, array $snapshots = []): bool
    {
        $expected = array_fill_keys(array_map(static fn ($dimension): int => (int) $dimension['id'], $dimensions), true);
        $seen = [];
        $allowedSnapshots = array_fill_keys(array_map('intval', $snapshotIds), true);

        foreach ($rows as $row) {
            $snapshotId = (int) ($row['result_snapshot_id'] ?? 0);
            $dimensionId = (int) ($row['psych_dimension_id'] ?? 0);
            if (!isset($allowedSnapshots[$snapshotId]) || !isset($expected[$dimensionId])
                || isset($seen[$snapshotId][$dimensionId])) {
                return false;
            }
            $seen[$snapshotId][$dimensionId] = true;
        }

        foreach (array_keys($allowedSnapshots) as $snapshotId) {
            if (count($seen[$snapshotId] ?? []) !== count($expected)) return false;
        }

        $rowsBySnapshot = [];
        foreach ($rows as $row) {
            $rowsBySnapshot[(int) $row['result_snapshot_id']][] = $row;
        }
        foreach ($snapshots as $snapshot) {
            if ((string) ($snapshot['scoring_status'] ?? '') !== 'COMPLETE'
                || ($snapshot['final_score'] ?? null) === null) continue;
            $snapshotId = (int) ($snapshot['result_snapshot_id'] ?? 0);
            $payloadDimensions = json_decode((string) ($snapshot['dimensions_json'] ?? ''), true);
            if (!is_array($payloadDimensions) || count($payloadDimensions) !== count($expected)) return false;
            $payloadByDimension = [];
            foreach ($payloadDimensions as $payloadDimension) {
                $dimensionId = (int) ($payloadDimension['psych_dimension_id'] ?? 0);
                if (!isset($expected[$dimensionId]) || isset($payloadByDimension[$dimensionId])) return false;
                $payloadByDimension[$dimensionId] = $payloadDimension;
            }
            if (count($payloadByDimension) !== count($expected)) return false;
            foreach ($rowsBySnapshot[$snapshotId] ?? [] as $dimensionRow) {
                $dimensionId = (int) ($dimensionRow['psych_dimension_id'] ?? 0);
                $payloadDimension = $payloadByDimension[$dimensionId] ?? null;
                if (!is_array($payloadDimension)
                    || (string) ($payloadDimension['code'] ?? '') !== (string) ($dimensionRow['dimension_code_snapshot'] ?? '')
                    || (string) ($payloadDimension['name'] ?? '') !== (string) ($dimensionRow['dimension_name_snapshot'] ?? '')
                    || (int) ($payloadDimension['sort_order'] ?? -1) !== (int) ($dimensionRow['sort_order'] ?? -2)
                    || !$this->sameNullableNumericValue($payloadDimension['raw_score'] ?? null, $dimensionRow['raw_score'] ?? null)
                    || !$this->sameNullableNumericValue($payloadDimension['normalized_score'] ?? null, $dimensionRow['normalized_score'] ?? null)
                    || !$this->sameNullableStringValue($payloadDimension['category'] ?? null, $dimensionRow['category'] ?? null)
                    || !$this->sameNullableStringValue($payloadDimension['interpretation'] ?? null, $dimensionRow['interpretation'] ?? null)) {
                    return false;
                }
            }
            $finalScore = $this->finiteNumericValue($snapshot['final_score']);
            $payloadTotal = $this->finiteNumericValue($snapshot['total_raw_score'] ?? null);
            $maximum = $this->finiteNumericValue($snapshot['total_max_score'] ?? null);
            if ($finalScore === null || $payloadTotal === null || $maximum === null
                || $maximum < 0 || $finalScore < -0.0001 || $finalScore > $maximum + 0.0001
                || abs($finalScore - $payloadTotal) > 0.0001) return false;
            $dimensionTotal = 0.0;
            foreach ($rowsBySnapshot[(int) ($snapshot['result_snapshot_id'] ?? 0)] ?? [] as $row) {
                $raw = $this->finiteNumericValue($row['raw_score'] ?? null);
                if ($raw === null || $raw < -0.0001) return false;
                $dimensionTotal += $raw;
            }
            if (abs($dimensionTotal - $finalScore) > 0.0001) return false;

            // Normalization metadata is an independent contract from norm-table
            // matching. APPLIED must reconcile to the immutable total/max values.
            $normalizationStatus = strtoupper(trim((string) ($snapshot['normalization_status'] ?? '')));
            $normalizationFormula = strtoupper(trim((string) ($snapshot['normalization_formula'] ?? '')));
            $totalNormalized = $this->finiteNumericValue($snapshot['total_normalized_score'] ?? null);
            $dimensionRows = $rowsBySnapshot[(int) ($snapshot['result_snapshot_id'] ?? 0)] ?? [];
            $hasDimensionNorm = false;
            foreach ($dimensionRows as $dimensionRow) {
                $dimensionNormalized = $dimensionRow['normalized_score'] ?? null;
                if ($dimensionNormalized === null || $dimensionNormalized === '') continue;
                $normalized = $this->finiteNumericValue($dimensionNormalized);
                if ($normalized === null || $normalized < 0 || $normalized > 100) return false;
                $hasDimensionNorm = true;
            }

            if ($normalizationStatus === 'APPLIED' && $normalizationFormula === 'PERCENT_OF_MAX') {
                if ($maximum <= 0 || $totalNormalized === null || $totalNormalized < 0 || $totalNormalized > 100
                    || abs($totalNormalized - round(($finalScore / $maximum) * 100, 4)) > 0.0001) return false;
            } else {
                if ($totalNormalized !== null || $hasDimensionNorm) return false;
                if ($normalizationStatus === 'NOT_CONFIGURED' && $normalizationFormula !== '') return false;
                if ($normalizationStatus === 'UNSUPPORTED_FORMULA'
                    && ($normalizationFormula === '' || $normalizationFormula === 'PERCENT_OF_MAX')) return false;
                if ($normalizationStatus === 'INVALID_MAXIMUM'
                    && ($normalizationFormula !== 'PERCENT_OF_MAX' || $maximum > 0)) return false;
                if ($normalizationStatus === 'PENDING_SCORING') return false;
                if (!in_array($normalizationStatus, ['NOT_CONFIGURED', 'UNSUPPORTED_FORMULA', 'INVALID_MAXIMUM'], true)) return false;
            }

            $normStatus = strtoupper(trim((string) ($snapshot['norm_status'] ?? '')));
            $hasNormCategory = trim((string) ($snapshot['total_norm_category'] ?? '')) !== '';
            foreach ($dimensionRows as $dimensionRow) {
                if (trim((string) ($dimensionRow['category'] ?? '')) !== '') {
                    $hasNormCategory = true;
                    break;
                }
            }
            if (in_array($normStatus, ['NO_MATCH', 'POPULATION_KEY_MISSING'], true) && $hasNormCategory) return false;
            if (in_array($normStatus, ['APPLIED', 'PARTIAL'], true) && !$hasNormCategory) return false;
            if (!in_array($normStatus, ['APPLIED', 'PARTIAL', 'NO_MATCH', 'POPULATION_KEY_MISSING'], true)) return false;
            if ($normStatus === 'POPULATION_KEY_MISSING'
                && trim((string) ($snapshot['population_key_snapshot'] ?? '')) !== '') return false;
            if (in_array($normStatus, ['APPLIED', 'PARTIAL', 'NO_MATCH'], true)
                && trim((string) ($snapshot['population_key_snapshot'] ?? '')) === '') return false;
        }
        return true;
    }

    private function finiteNumericValue($value): ?float
    {
        if (!is_numeric($value)) return null;
        $number = (float) $value;
        return is_finite($number) ? $number : null;
    }

    private function sameNullableNumericValue(mixed $left, mixed $right): bool
    {
        $leftMissing = $left === null || $left === '';
        $rightMissing = $right === null || $right === '';
        if ($leftMissing || $rightMissing) return $leftMissing && $rightMissing;
        $leftNumber = $this->finiteNumericValue($left);
        $rightNumber = $this->finiteNumericValue($right);
        return $leftNumber !== null && $rightNumber !== null && abs($leftNumber - $rightNumber) <= 0.0001;
    }

    private function sameNullableStringValue(mixed $left, mixed $right): bool
    {
        if ($left === null || $right === null) return $left === null && $right === null;
        return (string) $left === (string) $right;
    }

    private function applyPsychologyExportCursor($query, ?array $cursor): void
    {
        if ($cursor === null) return;
        $query->groupStart()
            ->where('a.rombel_snapshot >', $cursor['rombel'])
            ->orGroupStart()->where('a.rombel_snapshot', $cursor['rombel'])->groupStart();
        if ($cursor['nomor_peserta'] === null) {
            $query->where('a.nomor_peserta_snapshot IS NOT NULL', null, false)
                ->orGroupStart()->where('a.nomor_peserta_snapshot IS NULL', null, false)
                    ->where('op.id >', $cursor['pointer_id'])->groupEnd();
        } else {
            $query->where('a.nomor_peserta_snapshot IS NOT NULL', null, false)
                ->groupStart()->where('a.nomor_peserta_snapshot >', $cursor['nomor_peserta'])
                    ->orGroupStart()->where('a.nomor_peserta_snapshot', $cursor['nomor_peserta'])
                        ->where('op.id >', $cursor['pointer_id'])->groupEnd()->groupEnd();
        }
        $query->groupEnd()->groupEnd()->groupEnd();
    }

    private function csvColumnCountFits(int $dimensionCount): bool
    {
        if ($dimensionCount < 0) return false;
        return 13 + (4 * $dimensionCount) <= self::MAX_CSV_COLUMNS;
    }

    private function exportPageSize(int $dimensionCount): int
    {
        if ($dimensionCount < 1) return 200;
        return max(1, min(200, intdiv(self::MAX_EXPORT_DIMENSION_SCORE_ROWS_PER_PAGE, $dimensionCount)));
    }

    private function excelDimensionRowCountFits(int $participantCount, int $dimensionCount): bool
    {
        if ($participantCount < 0 || $dimensionCount < 0) return false;
        return ($participantCount * $dimensionCount) + 1 <= self::MAX_XLSX_DIMENSION_ROWS
            && ($participantCount * $dimensionCount) + 1 <= self::MAX_EXCEL_ROWS;
    }

    private function numericOrBlank(mixed $value): int|float|string
    {
        if ($value === null || $value === '' || !is_numeric($value)) return '';
        $number = (float) $value;
        if (!is_finite($number)) return '';
        return floor($number) === $number ? (int) $number : $number;
    }

    private function buildPsychologyWorkbook(array $sheets): string
    {
        $path = $this->buildPsychologyWorkbookFile($sheets);
        try {
            $bytes = file_get_contents($path);
            if ($bytes === false) throw new RuntimeException('File Excel tidak dapat dibaca.');
            return $bytes;
        } finally {
            @unlink($path);
        }
    }

    private function buildPsychologyWorkbookFile(array $sheets): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'cbt_psych_');
        if ($tmp === false) throw new RuntimeException('File sementara tidak dapat dibuat.');
        @unlink($tmp);
        $path = $tmp . '.xlsx';
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($path);
            throw new RuntimeException('Paket Excel tidak dapat dibuat.');
        }

        $sheetOverrides = '';
        $sheetRelations = '';
        $workbookSheets = '';
        $sheetPaths = [];
        try {
            foreach ($sheets as $index => $sheet) {
                $sheetNo = $index + 1;
                $sheetName = htmlspecialchars((string) $sheet['name'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $workbookSheets .= '<sheet name="' . $sheetName . '" sheetId="' . $sheetNo . '" r:id="rId' . $sheetNo . '"/>';
                $sheetRelations .= '<Relationship Id="rId' . $sheetNo . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sheetNo . '.xml"/>';
                $sheetOverrides .= '<Override PartName="/xl/worksheets/sheet' . $sheetNo . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $sheetPath = tempnam(sys_get_temp_dir(), 'cbt_psych_sheet_');
                if ($sheetPath === false) throw new RuntimeException('File sementara worksheet tidak dapat dibuat.');
                $sheetPaths[] = $sheetPath;
                $handle = fopen($sheetPath, 'wb');
                if ($handle === false) throw new RuntimeException('Worksheet tidak dapat ditulis.');
                try {
                    $this->writePsychologyWorksheet($handle, $sheet['rows']);
                } finally {
                    fclose($handle);
                }
                if (!$zip->addFile($sheetPath, 'xl/worksheets/sheet' . $sheetNo . '.xml')) {
                    throw new RuntimeException('Worksheet tidak dapat ditambahkan ke paket Excel.');
                }
            }
            $zip->addFromString('[Content_Types].xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . $sheetOverrides . '</Types>');
            $zip->addFromString('_rels/.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>');
            $zip->addFromString('xl/workbook.xml',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
                . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets>' . $workbookSheets . '</sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels',
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . $sheetRelations . '</Relationships>');
        } catch (\Throwable $e) {
            $zip->close();
            @unlink($path);
            foreach ($sheetPaths as $sheetPath) @unlink($sheetPath);
            throw $e;
        }

        $zip->close();
        foreach ($sheetPaths as $sheetPath) @unlink($sheetPath);
        if (!is_file($path) || filesize($path) < 500) { @unlink($path); throw new RuntimeException('File Excel kosong.'); }
        return $path;
    }

    /** @param resource $handle */
    private function writePsychologyWorksheet($handle, iterable $rows): void
    {
        $rowCount = 0;
        $columnCount = 1;
        $prefix = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetData>';
        if (fwrite($handle, $prefix) === false) throw new RuntimeException('Header worksheet gagal ditulis.');
        foreach ($rows as $row) {
            $rowCount++;
            if ($rowCount === 1) $columnCount = max(1, count($row));
            $cells = '';
            foreach (array_values($row) as $columnIndex => $value) {
                if ($value === null || $value === '') continue;
                $reference = $this->excelColumnName($columnIndex + 1) . $rowCount;
                if (is_int($value) || is_float($value)) {
                    $numeric = number_format((float) $value, 8, '.', '');
                    $numeric = rtrim(rtrim($numeric, '0'), '.');
                    if ($numeric === '' || $numeric === '-0') $numeric = '0';
                    $cells .= '<c r="' . $reference . '"><v>' . $numeric . '</v></c>';
                } else {
                    $text = $this->csvSafe($value);
                    $cells .= '<c r="' . $reference . '" t="inlineStr"><is><t xml:space="preserve">'
                        . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
                }
            }
            if (fwrite($handle, '<row r="' . $rowCount . '">' . $cells . '</row>') === false) {
                throw new RuntimeException('Baris worksheet gagal ditulis.');
            }
        }
        $suffix = '</sheetData><autoFilter ref="A1:' . $this->excelColumnName($columnCount)
            . max(1, $rowCount) . '"/></worksheet>';
        if (fwrite($handle, $suffix) === false) throw new RuntimeException('Footer worksheet gagal ditulis.');
    }

    private function psychologyWorksheetXml(array $rows): string
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) throw new RuntimeException('Worksheet stream tidak dapat dibuat.');
        try {
            $this->writePsychologyWorksheet($stream, $rows);
            rewind($stream);
            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    private function excelColumnName(int $index): string
    {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)) . $name;
            $index = intdiv($index, 26);
        }
        return $name;
    }

    public function pendingScoring(int $jadwalId, array $actor): array
    {
        $db = Database::connect();
        $schedule = $db->table('jadwal AS j')
            ->select('j.id, j.results_finalized_at, j.psych_instrument_version_id, pi.nama AS instrument_name')
            ->join('kegiatan AS k', 'k.id = j.kegiatan_id')
            ->join('psych_instrument AS pi', 'pi.id = j.psych_instrument_id')
            ->where('j.id', $jadwalId)->where('k.jenis', 'PSIKOLOGIS')
            ->where('j.jenis_jadwal', 'MAIN')->where('j.parent_jadwal_id', null)->get()->getRowArray();
        if ($schedule === null) return $this->error(404, 'NOT_FOUND', 'Jadwal Psikologi tidak ditemukan.');
        if ($schedule['results_finalized_at'] !== null) {
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                'VIEW_PSYCHOLOGY_PENDING_SCORING', 'PSYCHOLOGY_RESULT',
                'Membuka antrean koreksi Jadwal Psikologi yang sudah FINAL #' . $jadwalId,
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'jadwal', $jadwalId, null, ['pending_count' => 0, 'finalized' => true]);
            return ['ok' => true, 'status' => 200, 'data' => [
                'schedule' => $schedule, 'pending_count' => 0, 'items' => [], 'finalized' => true,
            ]];
        }

        $rows = $db->table('attempt_response AS ar')
            ->select('ar.id AS response_id, ar.answer_payload, ar.auto_score, ar.manual_score, ar.effective_score, '
                . 'ar.scoring_state, a.id AS attempt_id, a.nomor_peserta_snapshot, a.nama_snapshot, a.rombel_snapshot, '
                . 'pai.sequence_no, pai.metadata_json, pai.psych_item_revision_id, pir.item_type, pir.content_html')
            ->join('attempt AS a', 'a.id = ar.attempt_id')
            ->join('jadwal AS attempt_j', 'attempt_j.id = a.jadwal_id')
            ->join('prepared_assignment_item AS pai', 'pai.id = ar.prepared_assignment_item_id')
            ->join('psych_item_revision AS pir', 'pir.id = pai.psych_item_revision_id')
            ->where('a.root_jadwal_id', $jadwalId)->where('a.status', 'FINISHED')
            ->where('attempt_j.psych_instrument_version_id', (int) $schedule['psych_instrument_version_id'])
            ->whereIn('ar.scoring_state', ['PENDING_MANUAL', 'NEEDS_REVIEW'])
            ->orderBy('a.rombel_snapshot', 'ASC')->orderBy('a.nama_snapshot', 'ASC')
            ->orderBy('pai.sequence_no', 'ASC')->limit(self::MAX_PENDING_SCORING_ROWS + 1)->get()->getResultArray();

        if (count($rows) > self::MAX_PENDING_SCORING_ROWS) {
            return $this->error(413, 'PENDING_SCORING_TOO_LARGE',
                'Antrean koreksi melebihi batas 10.000 respons untuk satu tampilan. Proses koreksi secara bertahap sebelum membuka antrean kembali.');
        }

        // Older Answer Sync rows may still mark an unanswered TEXT item as
        // PENDING_MANUAL. Blank written responses are AUTO_ZERO by policy and
        // must not appear in the manual-scoring queue.
        $rows = array_values(array_filter($rows, static function (array $row): bool {
            if ((string) ($row['scoring_state'] ?? '') !== 'PENDING_MANUAL') return true;
            $meta = json_decode((string) ($row['metadata_json'] ?? ''), true);
            if (!is_array($meta) || (string) ($meta['response_mode'] ?? '') !== 'TEXT') return true;
            $answer = json_decode((string) ($row['answer_payload'] ?? ''), true);
            return is_array($answer) && trim((string) ($answer['text'] ?? '')) !== '';
        }));

        foreach ($rows as &$row) {
            $row['answer'] = $row['answer_payload'] ? json_decode((string) $row['answer_payload'], true) : null;
            $meta = json_decode((string) $row['metadata_json'], true);
            $row['max_point'] = is_array($meta) ? (float) ($meta['max_point'] ?? 0) : 0;
            unset($row['answer_payload'], $row['metadata_json']);
        }
        unset($row);

        (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            'VIEW_PSYCHOLOGY_PENDING_SCORING', 'PSYCHOLOGY_RESULT',
            'Melihat koreksi tertunda Jadwal Psikologi #' . $jadwalId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'jadwal', $jadwalId, null, ['pending_count' => count($rows)]);
        return ['ok' => true, 'status' => 200, 'data' => [
            'schedule' => $schedule, 'pending_count' => count($rows), 'items' => $rows,
        ]];
    }

    public function detail(int $snapshotId, array $actor): array
    {
        $db = Database::connect();
        $header = $db->table('result_snapshot AS rs')
            ->select('rs.*, a.nomor_peserta_snapshot, a.nama_snapshot, a.rombel_snapshot, '
                . 'a.jadwal_id, a.root_jadwal_id, a.peserta_id AS attempt_participant_id, '
                . 'a.peserta_kegiatan_id AS attempt_membership_id, op.peserta_kegiatan_id AS pointer_membership_id, '
                . 'pk.peserta_id AS membership_participant_id, pk.kegiatan_id AS membership_kegiatan_id, '
                . 'pi.nama AS instrument_name, v.version_label, '
                . 'j.id AS attempt_schedule_id, j.parent_jadwal_id AS attempt_parent_jadwal_id, '
                . 'root_j.id AS root_schedule_id, root_j.kegiatan_id AS root_kegiatan_id, '
                . 'j.psych_instrument_version_id AS attempt_version_id, '
                . 'root_j.psych_instrument_version_id AS root_version_id, '
                . 'root_j.results_finalized_at AS root_results_finalized_at, '
                . '(SELECT MAX(rs_latest.snapshot_version) FROM result_snapshot rs_latest WHERE rs_latest.attempt_id = rs.attempt_id) AS latest_snapshot_version, '
                . '(SELECT MAX(a_latest.id) FROM attempt a_latest WHERE a_latest.root_jadwal_id = a.root_jadwal_id '
                . 'AND a_latest.peserta_kegiatan_id = a.peserta_kegiatan_id AND a_latest.status = \'FINISHED\') AS latest_finished_attempt_id', false)
            ->join('attempt AS a', 'a.id = rs.attempt_id')
            ->join('jadwal AS j', 'j.id = a.jadwal_id')
            ->join('jadwal AS root_j', 'root_j.id = a.root_jadwal_id')
            ->join('official_result_pointer AS op', 'op.root_jadwal_id = a.root_jadwal_id AND op.attempt_id = a.id AND op.result_snapshot_id = rs.id')
            ->join('peserta_kegiatan AS pk', 'pk.id = op.peserta_kegiatan_id', 'left')
            ->join('kegiatan AS k', 'k.id = j.kegiatan_id')
            ->join('psych_instrument AS pi', 'pi.id = j.psych_instrument_id')
            ->join('psych_instrument_version AS v', 'v.id = j.psych_instrument_version_id')
            ->where('rs.id', $snapshotId)->where('a.status', 'FINISHED')->where('rs.result_type', 'PSYCHOLOGY')->where('k.jenis', 'PSIKOLOGIS')
            ->where('root_j.jenis_jadwal', 'MAIN')->where('root_j.parent_jadwal_id', null)
            ->where('a.root_jadwal_id', 'root_j.id', false)
            ->get()->getRowArray();
        if ($header === null) return $this->error(404, 'NOT_FOUND', 'Hasil Psikologi tidak ditemukan.');
        $membershipConsistent = $this->isPointerMembershipConsistent($header, (int) $header['root_kegiatan_id']);
        if (!$membershipConsistent) {
            return $this->error(409, 'PSYCHOLOGY_MEMBERSHIP_MISMATCH',
                'Detail hasil tidak dapat ditampilkan karena pointer tidak cocok dengan membership peserta pada Jadwal utama.');
        }
        if ((int) $header['attempt_schedule_id'] !== (int) $header['root_schedule_id']
            && (int) ($header['attempt_parent_jadwal_id'] ?? 0) !== (int) $header['root_schedule_id']) {
            return $this->error(409, 'PSYCHOLOGY_SCHEDULE_LINK_MISMATCH',
                'Detail hasil tidak dapat ditampilkan karena Jadwal Attempt bukan Jadwal utama atau Susulan resminya.');
        }
        if ((int) $header['attempt_version_id'] !== (int) $header['root_version_id']) {
            return $this->error(409, 'PSYCHOLOGY_VERSION_MISMATCH',
                'Detail hasil tidak dapat ditampilkan karena versi instrumen Attempt berbeda dari Jadwal utama.');
        }
        if (!$this->isPointerAttemptLatest($header)) {
            return $this->error(409, 'PSYCHOLOGY_STALE_ATTEMPT_POINTER',
                'Detail hasil tidak dapat ditampilkan karena pointer tidak menunjuk Attempt FINISHED terbaru peserta.');
        }
        if (!$this->isPointerSnapshotLatest($header)) {
            return $this->error(409, 'PSYCHOLOGY_STALE_SNAPSHOT_POINTER',
                'Detail hasil tidak dapat ditampilkan karena pointer tidak menunjuk snapshot terbaru Attempt.');
        }
        if (!$this->isFinalizationStateConsistent($header, $header['root_results_finalized_at'] ?? null)) {
            return $this->error(409, 'PSYCHOLOGY_FINALIZATION_MISMATCH',
                'Detail hasil tidak dapat ditampilkan karena status FINAL/provisional snapshot tidak cocok dengan finalisasi Jadwal utama.');
        }
        $instrumentVersionId = (int) $header['root_version_id'];
        unset($header['attempt_schedule_id'], $header['attempt_parent_jadwal_id'],
            $header['root_schedule_id'], $header['root_kegiatan_id'], $header['attempt_version_id'], $header['root_version_id'],
            $header['attempt_participant_id'], $header['attempt_membership_id'], $header['pointer_membership_id'],
            $header['membership_participant_id'], $header['membership_kegiatan_id'], $header['root_results_finalized_at'],
            $header['latest_snapshot_version'], $header['latest_finished_attempt_id']);
        if ((string) ($header['scoring_status'] ?? '') === 'COMPLETE'
            && $header['final_score'] === null) {
            $header['scoring_status'] = 'SCORE_MISSING';
        }

        $items = $db->table('result_item_snapshot AS ris')
            ->select('ris.*, pai.sequence_no, pai.psych_item_id, pai.psych_item_revision_id, '
                . 'pir.item_type, pir.content_html, pir.reverse_scoring, pai.metadata_json')
            ->join('prepared_assignment_item AS pai', 'pai.id = ris.prepared_assignment_item_id')
            ->join('psych_item_revision AS pir', 'pir.id = pai.psych_item_revision_id')
            ->where('ris.result_snapshot_id', $snapshotId)
            ->orderBy('pai.sequence_no', 'ASC')->get()->getResultArray();
        foreach ($items as &$item) {
            $item['payload'] = $item['payload_json'] ? json_decode((string) $item['payload_json'], true) : null;
            unset($item['payload_json']);
        }
        unset($item);

        $dimensions = $db->table('psych_dimension_result AS dr')
            ->select('dr.*, dr.dimension_code_snapshot AS code, dr.dimension_name_snapshot AS name')
            ->where('dr.result_snapshot_id', $snapshotId)->orderBy('dr.sort_order', 'ASC')
            ->get()->getResultArray();
        $payload = $header['payload_json'] ? json_decode((string) $header['payload_json'], true) : null;
        if (!is_array($payload)) $payload = [];
        $versionDimensions = $db->table('psych_version_dimension')
            ->select('psych_dimension_id AS id')
            ->where('psych_instrument_version_id', $instrumentVersionId)->get()->getResultArray();
        $detailSnapshot = [
            'result_snapshot_id' => $snapshotId, 'scoring_status' => $header['scoring_status'],
            'final_score' => $header['final_score'],
            'total_raw_score' => $payload['total_raw_score'] ?? null,
            'total_max_score' => $payload['total_max_score'] ?? null,
            'total_normalized_score' => $payload['total_normalized_score'] ?? null,
            'normalization_status' => $payload['normalization_status'] ?? null,
            'normalization_formula' => $payload['normalization_formula'] ?? null,
            'norm_status' => $payload['norm_status'] ?? null,
            'population_key_snapshot' => $payload['population_key_snapshot'] ?? null,
            'total_norm_category' => $payload['total_norm']['category'] ?? null,
            'dimensions_json' => json_encode($payload['dimensions'] ?? null),
        ];
        if (!$this->hasCompleteDimensionResultCoverage([$snapshotId], $versionDimensions, $dimensions, [$detailSnapshot])) {
            return $this->error(409, 'PSYCHOLOGY_SNAPSHOT_NORMALIZATION_MISMATCH',
                'Detail hasil tidak dapat ditampilkan karena skor, normalisasi, atau norma tidak konsisten dengan snapshot FINAL.');
        }
        $normalizationApplied = $this->isNormalizationApplied($payload);
        $payload['total_normalized_score'] = $normalizationApplied
            ? $this->normalizedScoreOrNull($payload['total_normalized_score'] ?? null) : null;
        foreach ($dimensions as &$dimension) {
            $dimension['normalized_score'] = $normalizationApplied
                ? $this->normalizedScoreOrNull($dimension['normalized_score'] ?? null) : null;
        }
        unset($dimension);
        unset($header['payload_json']);

        (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            'VIEW_PSYCHOLOGY_RESULT_DETAIL', 'PSYCHOLOGY_RESULT',
            'Melihat hasil psikologi snapshot #' . $snapshotId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'result_snapshot', $snapshotId, null, [
                'attempt_id' => (int) $header['attempt_id'],
                'jadwal_id' => (int) $header['jadwal_id'],
            ]);
        return ['ok' => true, 'status' => 200, 'data' => [
            'result' => $header, 'payload' => $payload, 'items' => $items, 'dimensions' => $dimensions,
        ]];
    }


    public function printableSchedule(int $jadwalId, array $actor): array
    {
        $result = $this->index($jadwalId, $actor);
        if (!($result['ok'] ?? false)) return $result;
        $data = $result['data'];
        if ((int) ($data['summary']['missing_official_pointer_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_MISSING_OFFICIAL_POINTER',
                'PDF dibatalkan karena ada Attempt FINISHED terbaru yang belum memiliki official result pointer.');
        }
        if ((int) ($data['summary']['pointer_relation_mismatch_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_POINTER_RELATION_MISMATCH',
                'PDF dibatalkan karena pointer tidak cocok dengan Attempt dan snapshot Psikologi yang dirujuk.');
        }
        if ((int) ($data['summary']['membership_mismatch_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_MEMBERSHIP_MISMATCH',
                'PDF dibatalkan karena official result pointer tidak cocok dengan membership peserta pada Jadwal utama.');
        }
        if ((int) ($data['summary']['attempt_status_mismatch_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_ATTEMPT_STATUS_MISMATCH',
                'PDF dibatalkan karena official result pointer menunjuk Attempt yang bukan FINISHED atau sudah digantikan.');
        }
        if ((int) ($data['summary']['schedule_link_mismatch_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_SCHEDULE_LINK_MISMATCH',
                'PDF dibatalkan karena ditemukan Attempt yang tidak terhubung ke Jadwal utama atau Susulan resminya.');
        }
        if ((int) ($data['summary']['version_mismatch_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_VERSION_MISMATCH',
                'PDF dibatalkan karena ditemukan Attempt dengan versi instrumen berbeda dari Jadwal utama.');
        }
        if ((int) ($data['summary']['attempt_replacement_mismatch_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_STALE_ATTEMPT_POINTER',
                'PDF dibatalkan karena pointer tidak menunjuk Attempt FINISHED terbaru peserta.');
        }
        if ((int) ($data['summary']['snapshot_version_mismatch_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_STALE_SNAPSHOT_POINTER',
                'PDF dibatalkan karena pointer tidak menunjuk snapshot terbaru Attempt.');
        }
        if ((int) ($data['summary']['finalization_mismatch_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_FINALIZATION_MISMATCH',
                'PDF dibatalkan karena status FINAL/provisional snapshot tidak konsisten dengan finalisasi Jadwal utama.');
        }
        if ((int) ($data['summary']['snapshot_normalization_mismatch_count'] ?? 0) > 0) {
            return $this->error(409, 'PSYCHOLOGY_SNAPSHOT_NORMALIZATION_MISMATCH',
                'PDF dibatalkan karena skor, normalisasi, atau norma snapshot tidak konsisten dengan data hasil dimensi.');
        }

        $rows = [];
        foreach ($data['items'] ?? [] as $item) {
            $rows[] = [
                $item['nomor_peserta_snapshot'] ?? '',
                $item['nama_snapshot'] ?? '',
                $item['rombel_snapshot'] ?? '',
                $item['final_score'] ?? '',
                $item['scoring_status'] ?? '',
                $item['report_status'] ?? 'UNKNOWN',
            ];
        }
        (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            'EXPORT_PSYCHOLOGY_RESULTS_PDF', 'PSYCHOLOGY_RESULT', 'Cetak laporan hasil psikologi Jadwal #' . $jadwalId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'jadwal', $jadwalId, null, ['result_count' => count($rows)]);

        return ['ok' => true, 'status' => 200, 'data' => [
            'type' => 'schedule',
            'title' => 'Laporan Hasil Psikologis',
            'subtitle' => 'Jadwal #' . $jadwalId . ' · '
                . ($data['schedule']['kegiatan_nama'] ?? '') . ' · '
                . ($data['schedule']['instrument_name'] ?? '') . ' · '
                . ($data['schedule']['version_label'] ?? '') . ' · '
                . ($data['schedule']['mulai_at'] ?? 'waktu belum diatur')
                . (($data['schedule']['selesai_at'] ?? null) ? ' s.d. ' . $data['schedule']['selesai_at'] : ''),
            'schedule' => $data['schedule'],
            'summary' => $data['summary'],
            'items_restricted' => !empty($data['items_restricted']),
            'headers' => ['Nomor Peserta', 'Nama', 'Rombel', 'Skor Mentah', 'Status Scoring', 'Status Hasil'],
            'rows' => $rows,
        ]];
    }

    public function printableIndividual(int $snapshotId, array $actor): array
    {
        $result = $this->detail($snapshotId, $actor);
        if (!($result['ok'] ?? false)) return $result;
        $data = $result['data'];
        (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            'EXPORT_PSYCHOLOGY_INDIVIDUAL_PDF', 'PSYCHOLOGY_RESULT',
            'Cetak laporan individual hasil psikologi snapshot #' . $snapshotId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'result_snapshot', $snapshotId, null, [
                'attempt_id' => (int) ($data['result']['attempt_id'] ?? 0),
                'jadwal_id' => (int) ($data['result']['root_jadwal_id'] ?? 0),
            ]);
        return ['ok' => true, 'status' => 200, 'data' => [
            'type' => 'individual',
            'title' => 'Laporan Individual Psikologis',
            'result' => $data['result'],
            'payload' => $data['payload'],
            'dimensions' => $data['dimensions'],
            'items' => $data['items'],
        ]];
    }

    public function auditHistory(int $jadwalId, array $actor): array
    {
        if ($jadwalId < 1) return $this->error(422, 'JADWAL_REQUIRED', 'Pilih Jadwal Psikologi.');
        $db = Database::connect();
        $schedule = $db->table('jadwal AS j')
            ->select('j.id')
            ->join('kegiatan AS k', 'k.id = j.kegiatan_id')
            ->where('j.id', $jadwalId)->where('k.jenis', 'PSIKOLOGIS')
            ->where('j.jenis_jadwal', 'MAIN')->where('j.parent_jadwal_id', null)
            ->get()->getRowArray();
        if ($schedule === null) return $this->error(404, 'NOT_FOUND', 'Jadwal Psikologi tidak ditemukan.');

        $rows = $db->query(
            "SELECT al.id, al.actor_realm, al.actor_id, al.action, al.description, "
            . "al.entity_type, al.entity_id, al.before_json, al.after_json, al.created_at "
            . "FROM audit_logs al WHERE "
            . "(al.module = 'PSYCHOLOGY_RESULT' AND ("
            . "(al.entity_type = 'jadwal' AND al.entity_id = ?) OR "
            . "(al.entity_type = 'result_snapshot' AND al.entity_id IN ("
            . "SELECT rs.id FROM result_snapshot rs JOIN attempt a ON a.id = rs.attempt_id "
            . "WHERE a.root_jadwal_id = ? AND rs.result_type = 'PSYCHOLOGY')))) "
            . "OR (al.module = 'SCORING' AND ("
            . "(al.action = 'FINALIZE_RESULTS' AND al.entity_type = 'jadwal' AND al.entity_id = ?) OR "
            . "(al.action = 'MANUAL_SCORE' AND al.entity_type = 'attempt_response' AND al.entity_id IN ("
            . "SELECT ar.id FROM attempt_response ar JOIN attempt a ON a.id = ar.attempt_id "
            . "WHERE a.root_jadwal_id = ?)))) "
            . "ORDER BY al.id DESC LIMIT 200",
            [$jadwalId, $jadwalId, $jadwalId, $jadwalId]
        )->getResultArray();

        (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
            'VIEW_PSYCHOLOGY_AUDIT_HISTORY', 'PSYCHOLOGY_RESULT',
            'Melihat riwayat audit Psikologi Jadwal #' . $jadwalId,
            (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
            'jadwal', $jadwalId, null, ['record_count' => count($rows)]);

        return ['ok' => true, 'status' => 200, 'data' => [
            'schedule_id' => $jadwalId,
            'limit' => 200,
            'items' => $rows,
        ]];
    }

    private function snapshotExportPayload(array $row): array
    {
        return [
            'normalization_status' => $row['normalization_status'] ?? null,
            'normalization_formula' => $row['normalization_formula'] ?? null,
            'total_normalized_score' => $row['total_normalized_score'] ?? null,
            'population_key_snapshot' => $row['population_key_snapshot'] ?? null,
            'total_norm' => [
                'category' => $row['total_norm_category'] ?? null,
                'interpretation' => $row['total_norm_interpretation'] ?? null,
            ],
        ];
    }

    private function isNormalizationApplied(array $payload): bool
    {
        return strtoupper(trim((string) ($payload['normalization_status'] ?? ''))) === 'APPLIED'
            && strtoupper(trim((string) ($payload['normalization_formula'] ?? ''))) === 'PERCENT_OF_MAX';
    }

    private function normalizedScoreOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '' || !is_numeric($value)) return null;
        $score = (float) $value;
        return is_finite($score) && $score >= 0 && $score <= 100 ? $score : null;
    }

    private function normalizedScoreOrBlank(mixed $value): int|float|string
    {
        $score = $this->normalizedScoreOrNull($value);
        if ($score === null) return '';
        return floor($score) === $score ? (int) $score : $score;
    }

    private function isPointerAttemptLatest(array $row): bool
    {
        return (int) ($row['latest_finished_attempt_id'] ?? 0) > 0
            && (int) ($row['latest_finished_attempt_id'] ?? 0) === (int) ($row['attempt_id'] ?? 0);
    }

    private function isPointerSnapshotLatest(array $row): bool
    {
        return (int) ($row['latest_snapshot_version'] ?? 0) > 0
            && (int) ($row['latest_snapshot_version'] ?? 0) === (int) ($row['snapshot_version'] ?? 0);
    }

    private function isFinalizationStateConsistent(array $row, mixed $rootFinalizedAt): bool
    {
        $rootTimestamp = $rootFinalizedAt === null ? '' : trim((string) $rootFinalizedAt);
        $snapshotTimestamp = ($row['finalized_at'] ?? null) === null
            ? '' : trim((string) $row['finalized_at']);
        $isFinal = (bool) ($row['is_final'] ?? false);
        $isComplete = (string) ($row['scoring_status'] ?? '') === 'COMPLETE'
            && ($row['final_score'] ?? null) !== null;

        if ($isFinal) {
            return $isComplete && $rootTimestamp !== ''
                && $snapshotTimestamp !== '' && $snapshotTimestamp === $rootTimestamp;
        }

        return $rootTimestamp === '' && $snapshotTimestamp === '';
    }

    private function isPointerRelationConsistent(array $row, int $expectedRootJadwalId): bool
    {
        return (int) ($row['matched_attempt_id'] ?? 0) === (int) ($row['attempt_id'] ?? 0)
            && (int) ($row['attempt_root_jadwal_id'] ?? 0) === $expectedRootJadwalId
            && (int) ($row['matched_snapshot_id'] ?? 0) === (int) ($row['result_snapshot_id'] ?? 0)
            && (int) ($row['snapshot_attempt_id'] ?? 0) === (int) ($row['attempt_id'] ?? 0)
            && (string) ($row['snapshot_result_type'] ?? '') === 'PSYCHOLOGY';
    }

    private function isPointerMembershipConsistent(array $row, int $expectedKegiatanId): bool
    {
        return (int) ($row['pointer_membership_id'] ?? 0) === (int) ($row['attempt_membership_id'] ?? 0)
            && ($row['membership_participant_id'] ?? null) !== null
            && (int) $row['membership_participant_id'] === (int) ($row['attempt_participant_id'] ?? 0)
            && (int) ($row['membership_kegiatan_id'] ?? 0) === $expectedKegiatanId;
    }

    private function resultStatusLabel(string $scoringStatus, bool $isFinal): string
    {
        if ($scoringStatus !== 'COMPLETE') {
            return $scoringStatus !== '' ? $scoringStatus : 'PENDING';
        }

        return $isFinal ? 'FINAL' : 'PROVISIONAL';
    }

    private function descriptiveStatistics(array $values): array
    {
        // Missing/non-numeric values are not zero scores. Keep them out of
        // descriptive statistics rather than coercing NULL to 0.0.
        $values = array_values(array_map(
            'floatval',
            array_filter($values, static fn(mixed $value): bool =>
                $value !== null && is_numeric($value) && is_finite((float) $value)
            )
        ));
        $count = count($values);
        if ($count === 0) return ['count' => 0, 'mean' => null, 'median' => null, 'min' => null, 'max' => null, 'standard_deviation' => null];
        sort($values, SORT_NUMERIC);
        $mean = array_sum($values) / $count;
        $middle = intdiv($count, 2);
        $median = $count % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
        $variance = array_sum(array_map(static fn(float $value): float => ($value - $mean) ** 2, $values)) / $count;
        return [
            'count' => $count, 'mean' => round($mean, 2), 'median' => round($median, 2),
            'min' => round($values[0], 2), 'max' => round($values[$count - 1], 2),
            'standard_deviation' => round(sqrt($variance), 2),
        ];
    }

    private function csvSafe(mixed $value): string
    {
        $text = (string) $value;
        return preg_match('/^[=+@-]/', ltrim($text)) ? "'" . $text : $text;
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}

<?php

namespace App\Services;

use Config\Database;
use RuntimeException;
use Throwable;

class PsychologyPreparationService
{
    private const CHUNK_SIZE = 100;
    public function status(int $jadwalId): array
    {
        $db = Database::connect();
        $context = $this->context($db, $jadwalId);
        if ($context === null) return $this->error(404, 'NOT_FOUND', 'Jadwal Psikologi tidak ditemukan.');
        $root = $db->table('jadwal')->select('results_finalized_at')
            ->where('id', $this->rootId($context))->get()->getRowArray();
        $resultsFinalized = $root === null || $root['results_finalized_at'] !== null
            || ($context['results_finalized_at'] ?? null) !== null;
        $targets = $this->targets($db, $context);
        $fingerprint = $this->scheduleFingerprint($context);
        $ready = 0; $stale = 0; $failed = 0; $missing = 0;
        foreach ($targets as $pkId => $target) {
            $assignment = $db->table('prepared_assignment')
                ->where('generated_for_jadwal_id', $jadwalId)->where('peserta_kegiatan_id', $pkId)
                ->orderBy('assignment_seq', 'DESC')->get()->getRowArray();
            if ($assignment === null) { $missing++; continue; }
            if ($assignment['status'] === 'FAILED') { $failed++; continue; }
            if ($assignment['status'] !== 'READY'
                || (int) ($assignment['psych_instrument_version_id'] ?? 0) !== (int) $context['psych_instrument_version_id']
                || ($assignment['used_at'] === null
                    && !hash_equals((string) ($assignment['fingerprint'] ?? ''), $this->participantFingerprint($fingerprint, $target)))) {
                $stale++; continue;
            }
            $ready++;
        }
        $preflight = $this->participantPreflight($db, array_keys($targets));
        $versionReady = in_array($context['version_status'], ['READY', 'LOCKED'], true)
            && trim((string) $context['version_fingerprint']) !== '';
        $total = count($targets);
        $allReady = $total > 0 && $ready === $total && $stale === 0 && $failed === 0 && $missing === 0;
        return ['ok' => true, 'status' => 200, 'data' => [
            'jadwal' => $context, 'total_target' => $total, 'ready' => $ready,
            'stale' => $stale, 'failed' => $failed, 'missing' => $missing,
            'progress' => $total > 0 ? (int) floor($ready / $total * 100) : 0,
            'assignments_ready' => $allReady, 'preflight' => $preflight,
            'results_finalized' => $resultsFinalized,
            'can_start' => !$resultsFinalized && $versionReady && $allReady && $preflight['pass']
                && (int) $context['durasi_seconds'] > 0
                && strtotime((string) $context['batas_mulai_at']) > strtotime((string) $context['mulai_at']),
            'source_fingerprint' => $fingerprint,
        ]];
    }

    public function prepare(int $jadwalId, array $payload, string $idempotencyKey, array $actor, bool $rebuildOnly = false): array
    {
        if (!preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $idempotencyKey))
            return $this->error(422, 'IDEMPOTENCY_REQUIRED', 'Idempotency-Key wajib dan formatnya tidak valid.');
        $scope = strtoupper($this->scalar($payload['scope'] ?? 'ALL'));
        $selected = $payload['peserta_kegiatan_ids'] ?? [];
        $force = $payload['force_rebuild'] ?? false;
        if (!in_array($scope, ['ALL', 'SELECTED'], true) || !is_bool($force))
            return $this->error(422, 'VALIDATION_FAILED', 'Scope atau force rebuild tidak valid.');
        if ($scope === 'SELECTED' && (!is_array($selected) || !$selected))
            return $this->error(422, 'VALIDATION_FAILED', 'Pilih peserta untuk Preparation terpilih.');
        $selected = $scope === 'SELECTED' ? array_values(array_unique(array_filter(array_map('intval', $selected), static fn($v) => $v > 0))) : [];
        if ($scope === 'SELECTED' && !$selected)
            return $this->error(422, 'VALIDATION_FAILED', 'Daftar peserta terpilih tidak valid.');

        $db = Database::connect(); $db->transBegin();
        try {
            // Lock root before child to serialize Preparation with START/finalization.
            // Finalization uses the same root -> child order.
            $preContext = $this->context($db, $jadwalId);
            if ($preContext === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Jadwal Psikologi tidak ditemukan.'); }
            $rootId = $this->rootId($preContext);
            $root = $db->query('SELECT id, results_finalized_at FROM jadwal WHERE id = ? FOR UPDATE', [$rootId])->getRowArray();
            if ($root === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Jadwal utama tidak ditemukan.');
            }
            $context = $this->context($db, $jadwalId, true);
            if ($context === null) { $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Jadwal Psikologi tidak ditemukan.'); }
            $hash = hash('sha256', json_encode([
                'jadwal_id' => $jadwalId, 'scope' => $scope, 'selected' => $selected,
                'force' => $force, 'rebuild_only' => $rebuildOnly,
            ], JSON_UNESCAPED_SLASHES));
            $db->query(
                'INSERT IGNORE INTO jadwal_operations '
                . '(idempotency_key, action, root_jadwal_id, result_jadwal_id, payload_hash, status, created_by) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$idempotencyKey, $rebuildOnly ? 'REBUILD_PREPARATION' : 'PREPARE_JADWAL',
                    $this->rootId($context), $jadwalId, $hash, 'IN_PROGRESS',
                    (int) ($actor['user_id'] ?? 0) ?: null]
            );
            $operation = $db->query('SELECT * FROM jadwal_operations WHERE idempotency_key = ? FOR UPDATE', [$idempotencyKey])->getRowArray();
            if ($operation === null
                || $operation['action'] !== ($rebuildOnly ? 'REBUILD_PREPARATION' : 'PREPARE_JADWAL')
                || (int) $operation['root_jadwal_id'] !== $this->rootId($context)
                || !hash_equals((string) $operation['payload_hash'], $hash)) {
                $db->transRollback(); return $this->error(409, 'IDEMPOTENCY_CONFLICT', 'Idempotency-Key digunakan untuk payload berbeda.');
            }
            if ($operation['status'] === 'COMPLETED') {
                $db->transCommit(); $status = $this->status($jadwalId);
                if ($status['ok'] ?? false) $status['data']['replayed'] = true;
                return $status;
            }

            // Preserve completed idempotent acknowledgements even if the
            // schedule was finalized after the original Preparation request.
            // New operations still fail closed before any assignment is built.
            if ($root['results_finalized_at'] !== null) {
                $db->transRollback();
                return $this->error(423, 'RESULT_ALREADY_FINAL', 'Hasil Jadwal utama sudah FINAL. Preparation tidak dapat dijalankan.');
            }
            if (($context['results_finalized_at'] ?? null) !== null) {
                $db->transRollback();
                return $this->error(423, 'RESULT_ALREADY_FINAL', 'Jadwal sudah FINAL. Preparation tidak dapat dijalankan.');
            }
            if (!in_array($context['version_status'], ['READY', 'LOCKED'], true)
                || trim((string) $context['version_fingerprint']) === '') {
                $db->transRollback();
                return $this->error(409, 'INSTRUMENT_NOT_READY', 'Versi instrumen harus READY sebelum Preparation.');
            }

            $targets = $this->targets($db, $context);
            $invalidTargets = $this->invalidSusulanTargets($db, $context);
            $invalidTargetIds = array_column($invalidTargets, 'peserta_kegiatan_id');
            if ($scope === 'SELECTED' && array_intersect($selected, $invalidTargetIds)) {
                $db->transRollback();
                return $this->error(409, 'INVALID_SUSULAN_TARGET', 'Sebagian target Susulan sudah tidak memenuhi syarat. Batalkan atau perbaiki target pada halaman Susulan.');
            }
            $targets = array_diff_key($targets, array_flip($invalidTargetIds));
            if ($scope === 'SELECTED') {
                $unknown = array_diff($selected, array_keys($targets));
                if ($unknown) { $db->transRollback(); return $this->error(422, 'INVALID_TARGET', 'Sebagian peserta bukan target Jadwal ini.'); }
                $targets = array_intersect_key($targets, array_flip($selected));
            }
            if (!$targets) {
                $db->transRollback();
                return $this->error(409, $invalidTargetIds ? 'INVALID_SUSULAN_TARGET' : 'NO_TARGET',
                    $invalidTargetIds ? 'Semua target Susulan sudah tidak memenuhi syarat. Batalkan atau perbaiki target pada halaman Susulan.'
                        : 'Belum ada peserta target untuk Preparation.');
            }

            $version = (new PsychologyInstrumentService())->lockForPreparation($db, (int) $context['psych_instrument_version_id']);
            $context['version_status'] = 'LOCKED';
            $fingerprint = $this->scheduleFingerprint($context);
            $queue = [];
            foreach ($targets as $pkId => $target) {
                $existing = $db->table('prepared_assignment')
                    ->where('generated_for_jadwal_id', $jadwalId)->where('peserta_kegiatan_id', $pkId)
                    ->orderBy('assignment_seq', 'DESC')->get()->getRowArray();
                $expected = $this->participantFingerprint($fingerprint, $target);
                if ($existing !== null && $existing['used_at'] !== null) continue;
                if ($existing !== null && $existing['status'] === 'READY'
                    && hash_equals((string) ($existing['fingerprint'] ?? ''), $expected) && !$force) continue;
                if ($rebuildOnly && ($existing === null || !in_array($existing['status'], ['STALE', 'FAILED'], true))) continue;
                $queue[] = [$pkId, $target, $expected, $existing];
            }
            $batch = array_slice($queue, 0, self::CHUNK_SIZE);
            foreach ($batch as [$pkId, $target, $expected, $existing]) {
                if ($existing !== null && $existing['used_at'] === null && $existing['status'] === 'READY')
                    $db->table('prepared_assignment')->where('id', (int) $existing['id'])->update(['status' => 'STALE']);
                $this->buildAssignment($db, $context, $target, $expected, $version, $actor, $existing);
            }
            $processed = count($batch);
            $hasMore = count($queue) > $processed;
            $db->table('jadwal_operations')->where('idempotency_key', $idempotencyKey)->update([
                'status' => 'COMPLETED', 'finished_at' => date('Y-m-d H:i:s'),
            ]);
            (new AuditService())->log('MANAGER', (int) ($actor['user_id'] ?? 0),
                $rebuildOnly ? 'REBUILD_PSYCHOLOGY_PREPARATION' : 'PREPARE_PSYCHOLOGY',
                'MASTER_UJIAN', 'Preparation Psikologi Jadwal #' . $jadwalId . ': ' . $processed . ' assignment',
                (string) ($actor['ip'] ?? ''), (string) ($actor['agent'] ?? ''),
                'jadwal', $jadwalId, null, ['processed_count' => $processed, 'has_more' => $hasMore, 'version_id' => (int) $version['id']]);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new RuntimeException('Commit Psychology Preparation failed.');
            $status = $this->status($jadwalId);
            if ($status['ok'] ?? false) {
                $status['data']['processed_count'] = $processed;
                $status['data']['has_more'] = $hasMore;
                $status['data']['replayed'] = false;
            }
            return $status;
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Psychology Preparation failed: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'PREPARATION_FAILED', 'Preparation Psikologi tidak dapat diselesaikan.');
        }
    }

    public function readyAssignmentForStart(int $jadwalId, int $pesertaKegiatanId): ?array
    {
        $db = Database::connect();
        $context = $this->context($db, $jadwalId);
        if ($context === null || !in_array($context['version_status'], ['READY', 'LOCKED'], true)) return null;
        $participant = $db->table('peserta_kegiatan')->select('rombel_snapshot')
            ->where('id', $pesertaKegiatanId)->where('kegiatan_id', (int) $context['kegiatan_id'])
            ->get()->getRowArray();
        if ($participant === null) return null;
        $target = ['peserta_kegiatan_id' => $pesertaKegiatanId, 'target_mode' => 'MAIN',
            'supersede_attempt_id' => null, 'rombel_snapshot' => $participant['rombel_snapshot'] ?? null];
        if ($context['jenis_jadwal'] === 'SUSULAN') {
            $targetRow = $db->table('jadwal_peserta_target AS t')
                ->select('t.peserta_kegiatan_id, t.target_mode, t.supersede_attempt_id, pk.rombel_snapshot')
                ->join('peserta_kegiatan AS pk', 'pk.id = t.peserta_kegiatan_id')
                ->where('t.jadwal_id', $jadwalId)->where('t.peserta_kegiatan_id', $pesertaKegiatanId)
                ->where('t.status', 'TARGETED')->get()->getRowArray();
            if ($targetRow === null) return null;
            $target = $targetRow;
        }
        $fingerprint = $this->participantFingerprint($this->scheduleFingerprint($context), $target);
        $assignment = $db->table('prepared_assignment')
            ->where('generated_for_jadwal_id', $jadwalId)->where('peserta_kegiatan_id', $pesertaKegiatanId)
            ->where('psych_instrument_version_id', (int) $context['psych_instrument_version_id'])
            ->where('fingerprint', $fingerprint)->where('status', 'READY')
            ->orderBy('assignment_seq', 'DESC')->get()->getRowArray();
        if ($assignment !== null) {
            $assignment['target_mode'] = (string) ($target['target_mode'] ?? 'MAIN');
            $assignment['supersede_attempt_id'] = $target['supersede_attempt_id'] ?? null;
        }
        return $assignment;
    }

    public function assignments(int $jadwalId): array
    {
        $db = Database::connect();
        if ($this->context($db, $jadwalId) === null) return $this->error(404, 'NOT_FOUND', 'Jadwal Psikologi tidak ditemukan.');
        $rows = $db->table('prepared_assignment AS pa')
            ->select('pa.id, pa.peserta_kegiatan_id, pa.assignment_seq, pa.status, pa.fingerprint, pa.generated_at, pa.used_at, '
                . 'pk.nomor_peserta, pk.nama_snapshot, pk.rombel_snapshot')
            ->join('peserta_kegiatan AS pk', 'pk.id = pa.peserta_kegiatan_id')
            ->where('pa.generated_for_jadwal_id', $jadwalId)
            ->orderBy('pk.rombel_snapshot', 'ASC')->orderBy('pk.nomor_peserta', 'ASC')
            ->get()->getResultArray();
        return ['ok' => true, 'status' => 200, 'data' => ['items' => $rows]];
    }

    public function detail(int $assignmentId): array
    {
        $db = Database::connect();
        $assignment = $db->table('prepared_assignment AS pa')
            ->select('pa.*, j.psych_instrument_version_id, pi.nama AS instrument_name, v.version_label')
            ->join('jadwal AS j', 'j.id = pa.generated_for_jadwal_id')
            ->join('psych_instrument AS pi', 'pi.id = j.psych_instrument_id')
            ->join('psych_instrument_version AS v', 'v.id = pa.psych_instrument_version_id')
            ->where('pa.id', $assignmentId)->get()->getRowArray();
        if ($assignment === null) return $this->error(404, 'NOT_FOUND', 'Prepared Assignment Psikologi tidak ditemukan.');
        $items = $db->table('prepared_assignment_item AS pai')
            ->select('pai.id, pai.sequence_no, pai.psych_item_id, pai.psych_item_revision_id, pai.metadata_json, '
                . 'pir.item_type, pir.content_html, pir.reverse_scoring')
            ->join('psych_item_revision AS pir', 'pir.id = pai.psych_item_revision_id')
            ->where('pai.prepared_assignment_id', $assignmentId)->orderBy('pai.sequence_no', 'ASC')
            ->get()->getResultArray();
        return ['ok' => true, 'status' => 200, 'data' => ['assignment' => $assignment, 'items' => $items]];
    }

    private function buildAssignment($db, array $context, array $target, string $fingerprint, array $version, array $actor, ?array $existing): void
    {
        $pkId = (int) $target['peserta_kegiatan_id'];
        $seq = $existing === null ? 1 : (int) $existing['assignment_seq'] + 1;
        $db->table('prepared_assignment')->insert([
            'generated_for_jadwal_id' => (int) $context['id'],
            'psych_instrument_version_id' => (int) $version['id'],
            'psych_population_key_snapshot' => $this->populationKey($target['rombel_snapshot'] ?? null),
            'peserta_kegiatan_id' => $pkId, 'assignment_seq' => $seq,
            'source_version' => 'psych:' . (int) $version['version_no'] . ':' . substr((string) $version['fingerprint'], 0, 48),
            'fingerprint' => $fingerprint, 'status' => 'READY',
            'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
        ]);
        $assignmentId = (int) $db->insertID();
        $rows = $db->table('psych_version_item AS vi')
            ->select('vi.*, s.section_type, s.name AS section_name, s.section_key, s.response_mode, s.instructions_html, pir.item_type, pir.reverse_scoring')
            ->join('psych_section AS s', 's.id = vi.psych_section_id')
            ->join('psych_item_revision AS pir', 'pir.id = vi.psych_item_revision_id')
            ->where('vi.psych_instrument_version_id', (int) $version['id'])
            ->orderBy("CASE WHEN s.section_type = 'OBJECTIVE' THEN 0 WHEN s.section_type = 'WRITTEN' THEN 1 ELSE 2 END", '', false)
            ->orderBy('s.sort_order', 'ASC')->orderBy('vi.sequence_no', 'ASC')->get()->getResultArray();
        $sequence = 0; $revisionIds = [];
        foreach ($rows as $row) {
            $sequence++;
            $dimensionMap = $db->table('psych_version_item_dimension AS im')
                ->select('im.psych_dimension_id, im.weight_percent')
                ->where('im.psych_version_item_id', (int) $row['id'])
                ->orderBy('im.psych_dimension_id', 'ASC')->get()->getResultArray();
            $metadata = [
                'domain' => 'PSYCHOLOGY', 'section_id' => (int) $row['psych_section_id'],
                'dimension_map' => array_map(static fn(array $mapping): array => [
                    'psych_dimension_id' => (int) $mapping['psych_dimension_id'],
                    'weight_percent' => (float) $mapping['weight_percent'],
                ], $dimensionMap),
                'section_type' => (string) $row['section_type'], 'section_name' => (string) $row['section_name'],
                'section_key' => (string) $row['section_key'], 'response_mode' => (string) $row['response_mode'],
                'section_instructions' => (string) ($row['instructions_html'] ?? ''),
                'runtime_question_type' => $row['response_mode'] === 'MOST_LEAST' ? 'MOST_LEAST'
                    : (in_array($row['response_mode'], ['SINGLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE'], true) ? 'PG'
                        : ($row['response_mode'] === 'MULTIPLE_CHOICE' ? 'PG_KOMPLEKS' : 'URAIAN')),
                'item_type' => (string) $row['item_type'],
                'scoring_model' => (string) ($version['scoring_model'] ?? 'MATRIX'),
                'max_point' => (float) $row['max_point'], 'reverse_scoring' => (bool) $row['reverse_scoring'],
            ];
            $db->table('prepared_assignment_item')->insert([
                'prepared_assignment_id' => $assignmentId, 'sequence_no' => $sequence,
                'soal_id' => null, 'soal_revision_id' => null,
                'psych_item_id' => (int) $row['psych_item_id'],
                'psych_item_revision_id' => (int) $row['psych_item_revision_id'],
                'option_order_json' => null, 'mapping_json' => null,
                'metadata_json' => json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $revisionIds[(int) $row['psych_item_revision_id']] = $sequence;
        }
        if (!$sequence) throw new RuntimeException('Psychology assignment has no items.');
        if ($revisionIds) {
            $mediaRows = $db->table('psych_item_revision_media AS pm')
                ->select('pm.psych_item_revision_id, pm.media_asset_id, ma.media_kind, ma.status')
                ->join('media_assets AS ma', 'ma.id = pm.media_asset_id')
                ->whereIn('pm.psych_item_revision_id', array_keys($revisionIds))
                ->orderBy('pm.sort_order', 'ASC')->get()->getResultArray();
            $manifest = [];
            foreach ($mediaRows as $media) {
                if ($media['status'] !== 'ACTIVE') throw new RuntimeException('Psychology media is not active.');
                $id = (int) $media['media_asset_id'];
                $order = (int) $revisionIds[(int) $media['psych_item_revision_id']];
                if (!isset($manifest[$id])) $manifest[$id] = [
                    'media_asset_id' => $id, 'is_critical' => $media['media_kind'] === 'IMAGE' ? 1 : 0,
                    'prefetch_order' => $order,
                ];
                else {
                    $manifest[$id]['prefetch_order'] = min($manifest[$id]['prefetch_order'], $order);
                    if ($media['media_kind'] === 'IMAGE') $manifest[$id]['is_critical'] = 1;
                }
            }
            foreach ($manifest as $media) $db->table('prepared_assignment_media')->insert([
                'prepared_assignment_id' => $assignmentId, 'media_asset_id' => $media['media_asset_id'],
                'is_critical' => $media['is_critical'], 'prefetch_order' => $media['prefetch_order'],
            ]);
        }
    }

    private function context($db, int $jadwalId, bool $lock = false): ?array
    {
        $sql = "SELECT j.*, k.nama AS kegiatan_nama, k.jenis AS kegiatan_jenis,
                       pi.nama AS instrument_name, v.version_no, v.version_label,
                       v.status AS version_status, v.fingerprint AS version_fingerprint, v.locked_at
                FROM jadwal j
                JOIN kegiatan k ON k.id = j.kegiatan_id
                JOIN psych_instrument pi ON pi.id = j.psych_instrument_id
                JOIN psych_instrument_version v ON v.id = j.psych_instrument_version_id
                WHERE j.id = ? AND k.jenis = 'PSIKOLOGIS' AND j.psych_instrument_id IS NOT NULL
                  AND j.psych_instrument_version_id IS NOT NULL";
        if ($lock) $sql .= ' FOR UPDATE';
        return $db->query($sql, [$jadwalId])->getRowArray() ?: null;
    }

    private function invalidSusulanTargets($db, array $context): array
    {
        if (($context['jenis_jadwal'] ?? '') !== 'SUSULAN') return [];

        $rootId = (int) ($context['parent_jadwal_id'] ?? 0);
        $rows = $db->query(
            "SELECT t.peserta_kegiatan_id, t.target_mode, t.supersede_attempt_id,
                    pk.kegiatan_id, pk.status AS membership_status,
                    p.id AS participant_id, p.status AS participant_status,
                    EXISTS (
                        SELECT 1 FROM attempt active_attempt
                        WHERE active_attempt.peserta_id = pk.peserta_id
                          AND active_attempt.status = 'ACTIVE'
                          AND active_attempt.jadwal_id <> t.jadwal_id
                    ) AS has_active_elsewhere,
                    EXISTS (
                        SELECT 1 FROM attempt history_attempt
                        WHERE history_attempt.root_jadwal_id = ?
                          AND history_attempt.peserta_kegiatan_id = t.peserta_kegiatan_id
                    ) AS has_root_history,
                    EXISTS (
                        SELECT 1 FROM attempt replacement_attempt
                        WHERE replacement_attempt.id = t.supersede_attempt_id
                          AND replacement_attempt.root_jadwal_id = ?
                          AND replacement_attempt.peserta_kegiatan_id = t.peserta_kegiatan_id
                          AND replacement_attempt.status = 'FINISHED'
                          AND NOT EXISTS (
                              SELECT 1 FROM attempt newer_attempt
                              WHERE newer_attempt.root_jadwal_id = replacement_attempt.root_jadwal_id
                                AND newer_attempt.peserta_kegiatan_id = replacement_attempt.peserta_kegiatan_id
                                AND newer_attempt.id > replacement_attempt.id
                          )
                    ) AS replacement_is_latest_finished
             FROM jadwal_peserta_target t
             JOIN peserta_kegiatan pk ON pk.id = t.peserta_kegiatan_id
             LEFT JOIN peserta p ON p.id = pk.peserta_id
             WHERE t.jadwal_id = ? AND t.status = 'TARGETED'
               AND NOT EXISTS (
                    SELECT 1 FROM attempt own_attempt
                    WHERE own_attempt.jadwal_id = t.jadwal_id
                      AND own_attempt.peserta_kegiatan_id = t.peserta_kegiatan_id
               )
             ORDER BY t.peserta_kegiatan_id ASC",
            [$rootId, $rootId, (int) $context['id']]
        )->getResultArray();

        $invalid = [];
        foreach ($rows as $row) {
            $reason = null;
            if ((int) $row['kegiatan_id'] !== (int) $context['kegiatan_id']) {
                $reason = 'Membership peserta tidak lagi berada pada Kegiatan sumber.';
            } elseif ($row['membership_status'] !== 'ACTIVE'
                || $row['participant_id'] === null
                || $row['participant_status'] !== 'ACTIVE') {
                $reason = 'Peserta atau membership Kegiatan tidak aktif.';
            } elseif ((int) $row['has_active_elsewhere'] === 1) {
                $reason = 'Peserta sedang mempunyai Attempt ACTIVE pada Jadwal lain.';
            } elseif ($row['target_mode'] === 'FIRST_ATTEMPT'
                && (int) $row['has_root_history'] === 1) {
                $reason = 'FIRST_ATTEMPT sudah mempunyai histori Attempt pada Jadwal utama.';
            } elseif ($row['target_mode'] === 'REPLACEMENT'
                && (int) $row['replacement_is_latest_finished'] !== 1) {
                $reason = 'Attempt replacement bukan lagi Attempt FINISHED terbaru.';
            } elseif (!in_array($row['target_mode'], ['FIRST_ATTEMPT', 'REPLACEMENT'], true)) {
                $reason = 'Mode target Susulan tidak valid.';
            }

            if ($reason !== null) {
                $invalid[] = [
                    'peserta_kegiatan_id' => (int) $row['peserta_kegiatan_id'],
                    'target_mode' => (string) $row['target_mode'],
                    'reason' => $reason,
                ];
            }
        }
        return $invalid;
    }

    private function targets($db, array $context): array
    {
        if ($context['jenis_jadwal'] === 'SUSULAN') {
            $rows = $db->table('jadwal_peserta_target AS t')
                ->select('t.peserta_kegiatan_id, t.target_mode, t.supersede_attempt_id, pk.peserta_id, pk.rombel_snapshot')
                ->join('peserta_kegiatan AS pk', 'pk.id = t.peserta_kegiatan_id')
                ->join('peserta AS p', 'p.id = pk.peserta_id')
                ->where('t.jadwal_id', (int) $context['id'])->where('pk.kegiatan_id', (int) $context['kegiatan_id'])
                ->where('t.status', 'TARGETED')->where('pk.status', 'ACTIVE')->where('p.status', 'ACTIVE')
                ->get()->getResultArray();
        } else {
            $rows = $db->table('peserta_kegiatan AS pk')
                ->select('pk.id AS peserta_kegiatan_id, pk.peserta_id, pk.rombel_snapshot')
                ->join('peserta AS p', 'p.id = pk.peserta_id')
                ->where('pk.kegiatan_id', (int) $context['kegiatan_id'])
                ->where('pk.status', 'ACTIVE')->where('p.status', 'ACTIVE')
                ->get()->getResultArray();
            foreach ($rows as &$row) { $row['target_mode'] = 'MAIN'; $row['supersede_attempt_id'] = null; }
            unset($row);
        }
        $result = [];
        foreach ($rows as $row) $result[(int) $row['peserta_kegiatan_id']] = $row;
        ksort($result);
        return $result;
    }

    private function participantPreflight($db, array $ids): array
    {
        if (!$ids) return ['pass' => false, 'missing_number' => 0, 'credential_not_ready' => 0];
        $rows = $db->table('peserta_kegiatan AS pk')
            ->select('pk.id, pk.nomor_peserta, p.username, p.password_hash, p.credential_status')
            ->join('peserta AS p', 'p.id = pk.peserta_id')->whereIn('pk.id', $ids)->get()->getResultArray();
        $missing = 0; $credentials = 0;
        foreach ($rows as $row) {
            if (trim((string) $row['nomor_peserta']) === '') $missing++;
            if (trim((string) $row['username']) === '' || trim((string) $row['password_hash']) === '' || $row['credential_status'] !== 'READY') $credentials++;
        }
        return ['pass' => $missing === 0 && $credentials === 0, 'missing_number' => $missing, 'credential_not_ready' => $credentials];
    }

    private function scheduleFingerprint(array $context): string
    {
        return hash('sha256', json_encode([
            'jadwal_id' => (int) $context['id'], 'kegiatan_id' => (int) $context['kegiatan_id'],
            'version_id' => (int) $context['psych_instrument_version_id'],
            'version_fingerprint' => (string) $context['version_fingerprint'],
            'start' => (string) $context['mulai_at'], 'latest' => (string) $context['batas_mulai_at'],
            'duration' => (int) $context['durasi_seconds'], 'order' => (int) $context['urutan_ujian'],
        ], JSON_UNESCAPED_SLASHES));
    }

    private function participantFingerprint(string $fingerprint, array $target): string
    {
        return hash('sha256', implode('|', [$fingerprint, (int) $target['peserta_kegiatan_id'],
            (string) ($target['target_mode'] ?? 'MAIN'), (string) ($target['supersede_attempt_id'] ?? ''),
            $this->populationKey($target['rombel_snapshot'] ?? null) ?? '']));
    }

    private function rootId(array $context): int
    {
        return $context['parent_jadwal_id'] === null ? (int) $context['id'] : (int) $context['parent_jadwal_id'];
    }

    private function populationKey(mixed $rombel): ?string
    {
        $value = strtoupper(trim(is_scalar($rombel) ? (string) $rombel : ''));
        if ($value === '') return null;
        $value = preg_replace('/[^A-Z0-9._-]+/', '_', $value) ?? '';
        $value = trim($value, '._-');
        return $value !== '' && strlen($value) <= 64 ? $value : null;
    }

    private function scalar(mixed $value): string { return is_scalar($value) ? (string) $value : ''; }

    private function error(int $status, string $code, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'code' => $code, 'message' => $message];
    }
}

<?php

namespace App\Services;

use Config\Database;

class ScoringQueryService
{
    public function attemptDetail(int $attemptId, array $actor = []): array
    {
        $db = Database::connect();
        $attempt = $db->table('attempt AS a')
            ->select('a.*, j.results_finalized_at, j.results_finalized_by, j.psych_instrument_id')
            ->join('jadwal AS j', 'j.id = a.jadwal_id')
            ->where('a.id', $attemptId)->get()->getRowArray();

        if ($attempt === null) {
            return $this->error(404, 'NOT_FOUND', 'Attempt tidak ditemukan.');
        }

        if ($attempt['psych_instrument_id'] !== null
            && !(new PermissionService())->hasPermission(
                (string) ($actor['role'] ?? ''),
                PermissionService::PSYCHOLOGY_RESPONSES_VIEW
            )) {
            return $this->error(403, 'FORBIDDEN', 'Anda tidak memiliki izin melihat respons Psikologi.');
        }

        $snapshot = (new ResultSnapshotService())->latest($db, $attemptId);
        $items = [];
        if ($snapshot !== null) {
            $items = $db->table('result_item_snapshot AS ris')
                ->select('ris.*, pai.sequence_no, pai.soal_id, pai.soal_revision_id AS baseline_revision_id, '
                    . 's.stable_key, ar.id AS response_id, ar.answer_payload, ar.auto_score, '
                    . 'ar.manual_score, ar.effective_score, ar.scoring_state')
                ->join('prepared_assignment_item AS pai', 'pai.id = ris.prepared_assignment_item_id')
                ->join('soal AS s', 's.id = pai.soal_id', 'left')
                ->join('attempt_response AS ar',
                    'ar.attempt_id = ' . $attemptId . ' AND ar.prepared_assignment_item_id = pai.id',
                    'left', false)
                ->where('ris.result_snapshot_id', (int) $snapshot['id'])
                ->orderBy('pai.sequence_no', 'ASC')->get()->getResultArray();

            $revisionIds = [];
            foreach ($items as $item) {
                $payload = json_decode((string) ($item['payload_json'] ?? ''), true);
                $revisionId = is_array($payload) ? (int) ($payload['scoring_revision_id'] ?? 0) : 0;
                if ($revisionId < 1) {
                    $revisionId = (int) ($item['baseline_revision_id'] ?? 0);
                }
                if ($revisionId > 0) {
                    $revisionIds[$revisionId] = true;
                }
            }

            $revisions = [];
            if ($revisionIds) {
                foreach ($db->table('soal_revision')
                    ->select('id, question_html, rubric_html')
                    ->whereIn('id', array_keys($revisionIds))
                    ->get()->getResultArray() as $revision) {
                    $revisions[(int) $revision['id']] = $revision;
                }
            }

            foreach ($items as &$item) {
                $payload = json_decode((string) ($item['payload_json'] ?? ''), true);
                $revisionId = is_array($payload) ? (int) ($payload['scoring_revision_id'] ?? 0) : 0;
                if ($revisionId < 1) {
                    $revisionId = (int) ($item['baseline_revision_id'] ?? 0);
                }
                $revision = $revisionId > 0 ? ($revisions[$revisionId] ?? null) : null;
                $item['scoring_revision_id'] = $revisionId > 0 ? $revisionId : null;
                $item['question_html'] = is_array($revision) ? (string) ($revision['question_html'] ?? '') : '';
                $item['rubric_html'] = is_array($revision) ? (string) ($revision['rubric_html'] ?? '') : '';
                unset($item['baseline_revision_id']);
            }
            unset($item);
        }

        return ['ok' => true, 'status' => 200, 'data' => [
            'attempt' => $attempt,
            'snapshot' => $snapshot,
            'items' => $items,
        ]];
    }

    public function questions(array $query): array
    {
        $db = Database::connect();
        $jadwalId = $this->positive($query['jadwal_id'] ?? null);
        $bankId = $this->positive($query['bank_id'] ?? null);
        $type = strtoupper(trim(is_scalar($query['question_type'] ?? null) ? (string) $query['question_type'] : ''));

        if ($jadwalId < 1 && $bankId < 1) {
            return $this->error(422, 'VALIDATION_FAILED', 'Pilih Jadwal atau Bank Soal untuk membuka daftar koreksi.');
        }

        $builder = $db->table('prepared_assignment_item AS pai')
            ->select('s.id AS question_id, s.stable_key, s.status AS question_status, pai.soal_revision_id AS scoring_revision_id, sr.question_type, sr.question_html, sr.change_kind')
            ->join('prepared_assignment AS pa', 'pa.id = pai.prepared_assignment_id')
            ->join('soal AS s', 's.id = pai.soal_id')
            ->join('soal_revision AS sr', 'sr.id = pai.soal_revision_id', 'left', false);

        if ($jadwalId > 0) $builder->where('pa.generated_for_jadwal_id', $jadwalId);
        if ($bankId > 0) $builder->where('s.bank_soal_id', $bankId);
        if ($type !== '') $builder->where('sr.question_type', $type);

        $items = $builder->groupBy('s.id, s.stable_key, s.status, pai.soal_revision_id, sr.question_type, sr.question_html, sr.change_kind')
            ->orderBy('s.id', 'ASC')->get()->getResultArray();

        foreach ($items as &$item) {
            $counts = $db->table('attempt_response AS ar')
                ->select("COUNT(ar.id) AS response_count, SUM(CASE WHEN ar.scoring_state IN ('PENDING_MANUAL','NEEDS_REVIEW') THEN 1 ELSE 0 END) AS pending_count", false)
                ->join('attempt AS a', 'a.id = ar.attempt_id')
                ->join('prepared_assignment_item AS pai2', 'pai2.id = ar.prepared_assignment_item_id')
                ->where('pai2.soal_revision_id', (int) $item['scoring_revision_id']);
            if ($jadwalId > 0) $counts->where('a.jadwal_id', $jadwalId);
            $countRow = $counts->get()->getRowArray() ?? [];
            $item['response_count'] = (int) ($countRow['response_count'] ?? 0);
            $item['pending_count'] = (int) ($countRow['pending_count'] ?? 0);
        }
        unset($item);

        return ['ok' => true, 'status' => 200, 'data' => $items];
    }

    public function responses(int $questionId, array $query): array
    {
        $db = Database::connect();
        $jadwalId = $this->positive($query['jadwal_id'] ?? null);
        $state = strtoupper(trim(is_scalar($query['scoring_state'] ?? null) ? (string) $query['scoring_state'] : ''));

        $builder = $db->table('attempt_response AS ar')
            ->select('ar.id AS response_id, ar.answer_payload, ar.auto_score, ar.manual_score, ar.effective_score, '
                . 'ar.scoring_state, ar.updated_at, a.id AS attempt_id, a.jadwal_id, a.status AS attempt_status, '
                . 'a.nomor_peserta_snapshot, a.nama_snapshot, a.rombel_snapshot, j.results_finalized_at, '
                . 's.status AS question_status, pai.soal_revision_id AS scoring_revision_id, sr.question_type, sr.max_point, sr.rubric_html, sr.change_kind')
            ->join('attempt AS a', 'a.id = ar.attempt_id')
            ->join('jadwal AS j', 'j.id = a.jadwal_id')
            ->join('prepared_assignment_item AS pai', 'pai.id = ar.prepared_assignment_item_id')
            ->join('soal AS s', 's.id = pai.soal_id')
            ->join('soal_revision AS sr', 'sr.id = pai.soal_revision_id', 'left', false)
            ->where('pai.soal_id', $questionId);

        if ($jadwalId > 0) $builder->where('a.jadwal_id', $jadwalId);
        $revisionId = $this->positive($query['revision_id'] ?? null);
        if ($revisionId > 0) $builder->where('pai.soal_revision_id', $revisionId);
        if ($state !== '') $builder->where('ar.scoring_state', $state);

        return ['ok' => true, 'status' => 200, 'data' =>
            $builder->orderBy('a.nama_snapshot', 'ASC')->orderBy('a.id', 'ASC')->get()->getResultArray()
        ];
    }

    public function adjustmentHistory(int $responseId, array $actor = []): array
    {
        if ($responseId < 1) {
            return $this->error(422, 'VALIDATION_FAILED', 'Response tidak valid.');
        }
        $db = Database::connect();
        $exists = $db->table('attempt_response AS ar')
            ->select('ar.id, j.psych_instrument_id')
            ->join('attempt AS a', 'a.id = ar.attempt_id')
            ->join('jadwal AS j', 'j.id = a.jadwal_id')
            ->where('ar.id', $responseId)->get()->getRowArray();
        if ($exists === null) {
            return $this->error(404, 'NOT_FOUND', 'Jawaban peserta tidak ditemukan.');
        }
        if ($exists['psych_instrument_id'] !== null
            && !(new PermissionService())->hasPermission(
                (string) ($actor['role'] ?? ''),
                PermissionService::PSYCHOLOGY_RESPONSES_VIEW
            )) {
            return $this->error(403, 'FORBIDDEN', 'Anda tidak memiliki izin melihat riwayat respons Psikologi.');
        }
        $rows = $db->table('score_adjustment_log')
            ->select('id, old_manual_score, new_manual_score, old_effective_score, new_effective_score, reason, created_by, created_at')
            ->where('attempt_response_id', $responseId)
            ->orderBy('id', 'DESC')
            ->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['created_by'] = $row['created_by'] === null ? null : (int) $row['created_by'];
            foreach (['old_manual_score', 'new_manual_score', 'old_effective_score', 'new_effective_score'] as $field) {
                $row[$field] = $row[$field] === null ? null : (float) $row[$field];
            }
        }
        unset($row);
        return ['ok' => true, 'status' => 200, 'data' => [
            'response_id' => $responseId,
            'items' => $rows,
            'history_count' => count($rows),
        ]];
    }

    private function positive(mixed $value): int
    {
        $parsed = is_scalar($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        return is_int($parsed) ? $parsed : 0;
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}

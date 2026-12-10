<?php

namespace App\Services;

use Config\Database;
use RuntimeException;
use Throwable;

class ManualOverrideService
{
    public function apply(int $responseId, mixed $scoreValue, mixed $reasonValue, string $idempotencyKey, array $actor): array
    {
        if (!is_scalar($scoreValue)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Nilai manual harus berupa angka.');
        }
        $scoreText = trim((string) $scoreValue);
        if (str_contains($scoreText, ',') && str_contains($scoreText, '.')) {
            return $this->error(422, 'VALIDATION_FAILED', 'Gunakan satu separator desimal: koma atau titik.');
        }
        $scoreText = str_replace(',', '.', $scoreText);
        if (!is_numeric($scoreText)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Nilai manual harus berupa angka.');
        }
        $score = (float) $scoreText;
        $reason = trim(is_scalar($reasonValue) ? (string) $reasonValue : '');
        if ($reason === '' || mb_strlen($reason) > 500) {
            return $this->error(422, 'VALIDATION_FAILED', 'Alasan koreksi wajib diisi, maksimal 500 karakter.');
        }

        if (!preg_match('/^[A-Za-z0-9._:-]{8,128}$/', $idempotencyKey)) {
            return $this->error(422, 'INVALID_IDEMPOTENCY_KEY', 'Idempotency-Key wajib valid (8–128 karakter).');
        }
        $payloadHash = $this->payloadHash($responseId, $score, $reason);

        $db = Database::connect();
        $db->transBegin();

        try {
            // Serialize manual scoring against root finalization. Lock root first,
            // then the child schedule, before locking the response/Attempt rows.
            $link = $db->query(
                'SELECT a.root_jadwal_id, a.jadwal_id FROM attempt_response ar '
                . 'JOIN attempt a ON a.id = ar.attempt_id WHERE ar.id = ?',
                [$responseId]
            )->getRowArray();
            if ($link === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Jawaban peserta tidak ditemukan.');
            }
            $rootSchedule = $db->query(
                'SELECT id, results_finalized_at, psych_instrument_id, psych_instrument_version_id FROM jadwal WHERE id = ? FOR UPDATE',
                [(int) $link['root_jadwal_id']]
            )->getRowArray();
            if ($rootSchedule === null) {
                $db->transRollback();
                return $this->error(409, 'STATE_CONFLICT', 'Jadwal utama Attempt tidak tersedia.');
            }
            if ($rootSchedule['psych_instrument_id'] !== null
                && !(new PermissionService())->hasPermission(
                    (string) ($actor['role'] ?? ''),
                    PermissionService::PSYCHOLOGY_SCORING
                )) {
                $db->transRollback();
                return $this->error(403, 'FORBIDDEN', 'Anda tidak memiliki izin koreksi hasil Psikologi.');
            }
            $existing = $db->query(
                'SELECT id, payload_hash, new_manual_score, result_snapshot_id FROM score_adjustment_log WHERE idempotency_key = ? LIMIT 1',
                [$idempotencyKey]
            )->getRowArray();
            if ($existing !== null) {
                $db->transRollback();
                if (!hash_equals((string) $existing['payload_hash'], $payloadHash)) {
                    return $this->error(409, 'IDEMPOTENCY_KEY_REUSED', 'Idempotency-Key sudah digunakan untuk payload koreksi yang berbeda.');
                }
                return ['ok' => true, 'status' => 200, 'data' => [
                    'response_id' => $responseId,
                    'result_snapshot_id' => $existing['result_snapshot_id'] === null ? null : (int) $existing['result_snapshot_id'],
                    'manual_score' => (float) $existing['new_manual_score'],
                    'replayed' => true,
                ]];
            }
            if ($rootSchedule['results_finalized_at'] !== null) {
                $db->transRollback();
                return $this->error(423, 'RESULT_ALREADY_FINAL', 'Hasil Jadwal sudah FINAL dan tidak dapat dikoreksi.');
            }
            if ((int) $link['jadwal_id'] !== (int) $link['root_jadwal_id']) {
                $childSchedule = $db->query(
                    'SELECT id, results_finalized_at, psych_instrument_id, psych_instrument_version_id FROM jadwal WHERE id = ? FOR UPDATE',
                    [(int) $link['jadwal_id']]
                )->getRowArray();
                if ($childSchedule === null || $childSchedule['results_finalized_at'] !== null) {
                    $db->transRollback();
                    return $this->error(423, 'RESULT_ALREADY_FINAL', 'Jadwal Susulan sudah FINAL dan tidak dapat dikoreksi.');
                }
                $sameDomain = ($rootSchedule['psych_instrument_id'] === null)
                    === ($childSchedule['psych_instrument_id'] === null);
                $sameInstrument = (int) ($rootSchedule['psych_instrument_id'] ?? 0)
                    === (int) ($childSchedule['psych_instrument_id'] ?? 0);
                $sameVersion = (int) ($rootSchedule['psych_instrument_version_id'] ?? 0)
                    === (int) ($childSchedule['psych_instrument_version_id'] ?? 0);
                if (!$sameDomain || !$sameInstrument || !$sameVersion) {
                    $db->transRollback();
                    return $this->error(409, 'PSYCHOLOGY_VERSION_MISMATCH',
                        'Koreksi ditolak: domain atau versi instrumen Susulan berbeda dari Jadwal utama.');
                }
            }

            $row = $db->query(
                "SELECT ar.*, a.jadwal_id, a.root_jadwal_id, a.peserta_kegiatan_id, a.prepared_assignment_id, "
                . "a.status AS attempt_status, COALESCE(root_j.results_finalized_at, j.results_finalized_at) AS results_finalized_at, j.psych_instrument_id, "
                . "pai.metadata_json AS prepared_item_metadata, piv.scoring_model AS psych_scoring_model, "
                . "s.status AS question_status, COALESCE(sr.max_point, JSON_UNQUOTE(JSON_EXTRACT(pai.metadata_json, '$.max_point'))) AS max_point, "
                . "sr.change_kind "
                . "FROM attempt_response ar "
                . "JOIN attempt a ON a.id = ar.attempt_id "
                . "JOIN jadwal j ON j.id = a.jadwal_id "
                . "JOIN jadwal root_j ON root_j.id = a.root_jadwal_id "
                . "JOIN prepared_assignment_item pai ON pai.id = ar.prepared_assignment_item_id "
                . "LEFT JOIN prepared_assignment pa ON pa.id = pai.prepared_assignment_id "
                . "LEFT JOIN psych_instrument_version piv ON piv.id = pa.psych_instrument_version_id "
                . "LEFT JOIN soal s ON s.id = pai.soal_id "
                . "LEFT JOIN soal_revision sr ON sr.id = pai.soal_revision_id "
                . "WHERE ar.id = ? FOR UPDATE",
                [$responseId]
            )->getRowArray();

            if ($row === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Jawaban peserta tidak ditemukan.');
            }
            if ($row['results_finalized_at'] !== null) {
                $db->transRollback();
                return $this->error(423, 'RESULT_ALREADY_FINAL', 'Hasil Jadwal sudah FINAL dan tidak dapat dikoreksi.');
            }
            if ((string) $row['attempt_status'] !== 'FINISHED') {
                $db->transRollback();
                return $this->error(409, 'STATE_CONFLICT', 'Nilai manual hanya dapat diberikan pada Attempt yang sudah selesai.');
            }
            if ((string) ($row['question_status'] ?? '') === 'VOID'
                || (string) ($row['change_kind'] ?? '') === 'VOID') {
                $db->transRollback();
                return $this->error(423, 'QUESTION_VOID', 'Soal VOID dikeluarkan dari scoring dan tidak dapat diberi nilai manual.');
            }

            // Psychology manual scoring is valid only for written responses or
            // instruments explicitly configured with the MANUAL scoring model.
            // MATRIX items are authoritative from their option/dimension matrix;
            // accepting an override there would log success while snapshot scoring
            // silently recomputes and ignores effective_score.
            if ($row['psych_instrument_id'] !== null) {
                $meta = json_decode((string) ($row['prepared_item_metadata'] ?? ''), true);
                $meta = is_array($meta) ? $meta : [];
                $mode = (string) ($meta['response_mode'] ?? '');
                $model = (string) ($row['psych_scoring_model'] ?? '');
                $answer = json_decode((string) ($row['answer_payload'] ?? ''), true);
                $hasResponse = $mode === 'TEXT'
                    ? (is_array($answer) && trim((string) ($answer['text'] ?? '')) !== '')
                    : (is_array($answer) && !empty($answer['selected']));
                $manualAllowed = $mode === 'TEXT' || $model === 'MANUAL';
                if (!$manualAllowed || !$hasResponse) {
                    $db->transRollback();
                    return $this->error(422, 'MANUAL_SCORING_NOT_APPLICABLE',
                        'Koreksi manual hanya berlaku untuk respons tertulis yang terisi atau instrumen dengan model scoring MANUAL.');
                }
            }

            $max = max(0.0, (float) $row['max_point']);
            if ($score < 0 || $score > $max) {
                $db->transRollback();
                return $this->error(422, 'VALIDATION_FAILED', 'Nilai manual harus berada pada rentang 0 sampai ' . $this->format($max) . '.');
            }

            $oldManual = $row['manual_score'] === null ? null : (float) $row['manual_score'];
            $oldEffective = $row['effective_score'] === null ? null : (float) $row['effective_score'];

            $db->table('attempt_response')->where('id', $responseId)->update([
                'manual_score' => $score,
                'effective_score' => $score,
                'scoring_state' => 'MANUAL',
            ]);
            $db->table('score_adjustment_log')->insert([
                'attempt_response_id' => $responseId,
                'old_manual_score' => $oldManual,
                'new_manual_score' => $score,
                'old_effective_score' => $oldEffective,
                'new_effective_score' => $score,
                'reason' => $reason,
                'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
            ]);

            $attempt = $db->query('SELECT * FROM attempt WHERE id = ? FOR UPDATE', [(int) $row['attempt_id']])->getRowArray();
            if ($attempt === null) {
                throw new RuntimeException('Attempt tidak ditemukan saat membuat snapshot koreksi.');
            }
            $attempt['psych_instrument_id'] = $row['psych_instrument_id'];

            $snapshot = $row['psych_instrument_id'] !== null
                ? (new PsychologyScoringService())->snapshot($db, $attempt, true)
                : (new AcademicScoringService())->snapshot($db, $attempt, true);
            $resultId = (new ResultSnapshotService())->create($db, $attempt, $snapshot, false);
            $db->table('score_adjustment_log')
                ->where('idempotency_key', $idempotencyKey)
                ->update(['result_snapshot_id' => $resultId]);

            (new AuditService())->log(
                'MANAGER',
                (int) ($actor['user_id'] ?? 0),
                'MANUAL_SCORE',
                'SCORING',
                'Koreksi nilai response #' . $responseId . ' menjadi ' . $this->format($score),
                (string) ($actor['ip'] ?? ''),
                (string) ($actor['agent'] ?? ''),
                'attempt_response',
                $responseId,
                ['manual_score' => $oldManual, 'effective_score' => $oldEffective],
                ['manual_score' => $score, 'effective_score' => $score, 'reason' => $reason]
            );

            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Commit koreksi nilai gagal.');
            }

            return ['ok' => true, 'status' => 200, 'data' => [
                'response_id' => $responseId,
                'attempt_id' => (int) $attempt['id'],
                'result_snapshot_id' => $resultId,
                'manual_score' => $score,
                'scoring_status' => $snapshot['scoring_status'],
                'click_score' => $snapshot['click_score'],
                'typed_score' => $snapshot['typed_score'],
                'final_score' => $snapshot['final_score'],
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            // A concurrent request may win the unique idempotency-key insert.
            // Reload only after rollback so the winner's committed record is visible.
            $existing = $db->query(
                'SELECT payload_hash, new_manual_score, result_snapshot_id FROM score_adjustment_log WHERE idempotency_key = ? LIMIT 1',
                [$idempotencyKey]
            )->getRowArray();
            if ($existing !== null) {
                if (!hash_equals((string) $existing['payload_hash'], $payloadHash)) {
                    return $this->error(409, 'IDEMPOTENCY_KEY_REUSED', 'Idempotency-Key sudah digunakan untuk payload koreksi yang berbeda.');
                }
                return ['ok' => true, 'status' => 200, 'data' => [
                    'response_id' => $responseId,
                    'result_snapshot_id' => $existing['result_snapshot_id'] === null ? null : (int) $existing['result_snapshot_id'],
                    'manual_score' => (float) $existing['new_manual_score'],
                    'replayed' => true,
                ]];
            }
            log_message('error', 'Manual score gagal: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Nilai manual belum dapat disimpan.');
        }
    }

    private function payloadHash(int $responseId, float $score, string $reason): string
    {
        return hash('sha256', json_encode([
            'response_id' => $responseId,
            'score' => number_format($score, 4, '.', ''),
            'reason' => $reason,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function format(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}

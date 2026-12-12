<?php

namespace App\Services;

use Config\Database;
use RuntimeException;
use Throwable;

class RescoreService
{
    public function execute(int $jadwalId, string $idempotencyKey, array $actor): array
    {
        $ops = new ResultOperationService();
        if (!$ops->validKey($idempotencyKey)) {
            return $this->error(422, 'IDEMPOTENCY_REQUIRED', 'Idempotency-Key wajib dan formatnya tidak valid.');
        }

        $hash = hash('sha256', json_encode(['jadwal_id' => $jadwalId], JSON_UNESCAPED_SLASHES));
        $db = Database::connect();
        $db->transBegin();

        try {
            $jadwal = $db->query('SELECT * FROM jadwal WHERE id = ? FOR UPDATE', [$jadwalId])->getRowArray();
            if ($jadwal === null) {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Jadwal tidak ditemukan.');
            }
            if ($jadwal['psych_instrument_id'] !== null
                && !(new PermissionService())->hasPermission(
                    (string) ($actor['role'] ?? ''),
                    PermissionService::PSYCHOLOGY_SCORING
                )) {
                $db->transRollback();
                return $this->error(403, 'FORBIDDEN', 'Anda tidak memiliki izin rescore hasil Psikologi.');
            }
            if ($jadwal['jenis_jadwal'] !== 'MAIN' || $jadwal['parent_jadwal_id'] !== null) {
                $db->transRollback();
                return $this->error(422, 'ROOT_SCHEDULE_REQUIRED', 'Rescore dilakukan dari Jadwal utama, bukan Jadwal Susulan.');
            }
            $db->query(
                'SELECT id FROM jadwal WHERE parent_jadwal_id = ? ORDER BY id ASC FOR UPDATE',
                [$jadwalId]
            )->getResultArray();

            // Resolve the idempotency ledger before checking current final state.
            // A retry of an already-completed rescore must replay its ACK even if
            // the root Jadwal was finalized after the original request.
            $operation = $ops->begin(
                $db,
                $idempotencyKey,
                $jadwalId,
                'RESCORE_RESULTS',
                $hash,
                (int) ($actor['user_id'] ?? 0)
            );
            if (!($operation['ok'] ?? false)) {
                $db->transRollback();
                return $this->error(409, 'IDEMPOTENCY_CONFLICT', 'Idempotency-Key sudah dipakai untuk request berbeda.');
            }
            if (($operation['existing']['status'] ?? null) === 'COMPLETED') {
                $db->transCommit();
                return ['ok' => true, 'status' => 200, 'data' => [
                    'jadwal_id' => $jadwalId,
                    'rescored_count' => 0,
                    'repeated' => true,
                ]];
            }
            if ($jadwal['results_finalized_at'] !== null) {
                $db->transRollback();
                return $this->error(423, 'RESULT_ALREADY_FINAL', 'Hasil Jadwal sudah FINAL dan tidak dapat di-rescore.');
            }

            $attempts = $db->table('attempt AS a')
                ->select('a.*, j.psych_instrument_id AS attempt_psych_instrument_id, j.psych_instrument_version_id AS attempt_psych_instrument_version_id')
                ->join('jadwal AS j', 'j.id = a.jadwal_id')
                ->where('a.root_jadwal_id', $jadwalId)
                ->where('a.status', 'FINISHED')
                ->orderBy('a.id', 'ASC')
                ->get()
                ->getResultArray();

            $rootIsPsychology = $jadwal['psych_instrument_id'] !== null;
            foreach ($attempts as $attempt) {
                $attemptIsPsychology = $attempt['attempt_psych_instrument_id'] !== null;
                $samePsychologyVersion = !$rootIsPsychology
                    || (int) ($attempt['attempt_psych_instrument_version_id'] ?? 0)
                        === (int) ($jadwal['psych_instrument_version_id'] ?? 0);
                if ($rootIsPsychology !== $attemptIsPsychology || !$samePsychologyVersion) {
                    $db->transRollback();
                    return $this->error(409, 'PSYCHOLOGY_VERSION_MISMATCH',
                        'Operasi dibatalkan: Attempt dalam grup Jadwal tidak menggunakan domain dan versi instrumen yang sama dengan Jadwal utama.');
                }
            }

            $academicScoring = new AcademicScoringService();
            $psychologyScoring = new PsychologyScoringService();
            $snapshots = new ResultSnapshotService();
            $count = 0;
            foreach ($attempts as $attempt) {
                $attempt['psych_instrument_id'] = $attempt['attempt_psych_instrument_id'] ?? $jadwal['psych_instrument_id'];
                unset($attempt['attempt_psych_instrument_id']);
                $snapshot = $attempt['psych_instrument_id'] !== null
                    ? $psychologyScoring->snapshot($db, $attempt, true)
                    : $academicScoring->snapshot($db, $attempt, true);
                $snapshots->create($db, $attempt, $snapshot, false);
                $count++;
            }

            $ops->complete($db, $idempotencyKey, $jadwalId);
            (new AuditService())->log(
                'MANAGER',
                (int) ($actor['user_id'] ?? 0),
                'RESCORE_JADWAL',
                'SCORING',
                'Rescore ' . $count . ' Attempt selesai pada Jadwal #' . $jadwalId,
                (string) ($actor['ip'] ?? ''),
                (string) ($actor['agent'] ?? ''),
                'jadwal',
                $jadwalId,
                null,
                ['rescored_count' => $count]
            );

            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Commit rescore gagal.');
            }

            return ['ok' => true, 'status' => 200, 'data' => [
                'jadwal_id' => $jadwalId,
                'rescored_count' => $count,
                'repeated' => false,
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Rescore Jadwal gagal: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Rescore belum dapat diselesaikan.');
        }
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}

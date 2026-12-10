<?php

namespace App\Services;

use Config\Database;
use RuntimeException;
use Throwable;

class ResultFinalizationService
{
    public function finalize(int $jadwalId, string $idempotencyKey, array $actor): array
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
                    PermissionService::PSYCHOLOGY_FINALIZE
                )) {
                $db->transRollback();
                return $this->error(403, 'FORBIDDEN', 'Anda tidak memiliki izin finalisasi hasil Psikologi.');
            }
            if ($jadwal['jenis_jadwal'] !== 'MAIN' || $jadwal['parent_jadwal_id'] !== null) {
                $db->transRollback();
                return $this->error(422, 'ROOT_SCHEDULE_REQUIRED', 'Finalisasi dilakukan dari Jadwal utama, bukan Jadwal Susulan.');
            }
            // Lock all current susulan schedules so no new Attempt can start while root results are finalized.
            $childSchedules = $db->query(
                'SELECT id FROM jadwal WHERE parent_jadwal_id = ? ORDER BY id ASC FOR UPDATE',
                [$jadwalId]
            )->getResultArray();
            // Validate the operation key before the already-final short circuit.
            // This preserves key/action conflict detection on retries after FINAL.
            $operation = $ops->begin(
                $db,
                $idempotencyKey,
                $jadwalId,
                'FINALIZE_RESULTS',
                $hash,
                (int) ($actor['user_id'] ?? 0)
            );
            if (!($operation['ok'] ?? false)) {
                $db->transRollback();
                return $this->error(409, 'IDEMPOTENCY_CONFLICT', 'Idempotency-Key sudah dipakai untuk request berbeda.');
            }

            if ($jadwal['results_finalized_at'] !== null) {
                if ($childSchedules) {
                    $childIds = array_map(static fn(array $row): int => (int) $row['id'], $childSchedules);
                    $db->table('jadwal')->whereIn('id', $childIds)->where('results_finalized_at', null)->update([
                        'results_finalized_at' => $jadwal['results_finalized_at'],
                        'results_finalized_by' => $jadwal['results_finalized_by'],
                    ]);
                }
                if (($operation['existing']['status'] ?? null) !== 'COMPLETED') {
                    $ops->complete($db, $idempotencyKey, $jadwalId);
                }
                if ($db->transCommit() === false) {
                    throw new RuntimeException('Commit replay finalisasi gagal.');
                }
                return ['ok' => true, 'status' => 200, 'data' => $this->state($jadwal, true)];
            }

            $active = (int) $db->table('attempt')
                ->where('root_jadwal_id', $jadwalId)
                ->where('status', 'ACTIVE')
                ->countAllResults();
            if ($active > 0) {
                $db->transRollback();
                return $this->error(409, 'STATE_CONFLICT', 'Masih ada Attempt aktif. Selesaikan pelaksanaan sebelum finalisasi hasil.');
            }

            $attempts = $db->table('attempt AS a')
                ->select('a.*, j.psych_instrument_id AS attempt_psych_instrument_id, j.psych_instrument_version_id AS attempt_psych_instrument_version_id')
                ->join('jadwal AS j', 'j.id = a.jadwal_id')
                ->where('a.root_jadwal_id', $jadwalId)
                ->where('a.status', 'FINISHED')
                ->orderBy('a.id', 'ASC')
                ->get()
                ->getResultArray();
            if (!$attempts) {
                $db->transRollback();
                return $this->error(409, 'STATE_CONFLICT', 'Belum ada hasil Attempt yang dapat difinalkan.');
            }

            $rootIsPsychology = $jadwal['psych_instrument_id'] !== null;
            if ($rootIsPsychology && $this->hasInvalidPsychologyOfficialPointers($db, $jadwalId, (int) $jadwal['kegiatan_id'])) {
                $db->transRollback();
                return $this->error(409, 'PSYCHOLOGY_POINTER_INTEGRITY',
                    'Finalisasi dibatalkan: terdapat official result pointer yang tidak konsisten dengan Attempt, snapshot, atau membership peserta. Periksa data hasil terlebih dahulu.');
            }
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
            $prepared = [];
            foreach ($attempts as $attempt) {
                $attempt['psych_instrument_id'] = $attempt['attempt_psych_instrument_id'] ?? $jadwal['psych_instrument_id'];
                unset($attempt['attempt_psych_instrument_id']);
                $snapshot = $attempt['psych_instrument_id'] !== null
                    ? $psychologyScoring->snapshot($db, $attempt, true)
                    : $academicScoring->snapshot($db, $attempt, true);
                if ((string) $snapshot['scoring_status'] !== 'COMPLETE') {
                    $db->transRollback();
                    return $this->error(
                        409,
                        'SCORING_INCOMPLETE',
                        'Masih ada jawaban yang memerlukan penilaian atau pemeriksaan manual.'
                    );
                }
                $prepared[] = [$attempt, $snapshot];
            }

            $now = date('Y-m-d H:i:s');
            $snapshots = new ResultSnapshotService();
            foreach ($prepared as [$attempt, $snapshot]) {
                $snapshots->create($db, $attempt, $snapshot, true, $now);
            }

            $actorId = (int) ($actor['user_id'] ?? 0);
            $finalizedBy = $actorId > 0 ? $actorId : null;
            $db->table('jadwal')->where('id', $jadwalId)->update([
                'results_finalized_at' => $now,
                'results_finalized_by' => $finalizedBy,
            ]);
            if ($childSchedules) {
                $childIds = array_map(static fn(array $row): int => (int) $row['id'], $childSchedules);
                $db->table('jadwal')->whereIn('id', $childIds)->where('results_finalized_at', null)->update([
                    'results_finalized_at' => $now,
                    'results_finalized_by' => $finalizedBy,
                ]);
            }

            // Reconcile the complete root + Susulan group before committing FINAL.
            // Every FINISHED Attempt must have its latest snapshot FINAL/COMPLETE,
            // and each participant pointer must target their newest Attempt.
            if ($this->hasInvalidOfficialResultIntegrity($db, $jadwalId)) {
                throw new RuntimeException(
                    'Official result pointer or FINAL snapshot integrity failed for the root/Susulan group.'
                );
            }

            $ops->complete($db, $idempotencyKey, $jadwalId);

            (new AuditService())->log(
                'MANAGER',
                $actorId,
                'FINALIZE_RESULTS',
                'SCORING',
                'Finalisasi hasil Jadwal #' . $jadwalId . ' untuk ' . count($prepared) . ' Attempt',
                (string) ($actor['ip'] ?? ''),
                (string) ($actor['agent'] ?? ''),
                'jadwal',
                $jadwalId,
                null,
                ['results_finalized_at' => $now, 'attempt_count' => count($prepared)]
            );

            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Commit finalisasi hasil gagal.');
            }

            $jadwal['results_finalized_at'] = $now;
            $jadwal['results_finalized_by'] = $actorId > 0 ? $actorId : null;
            return ['ok' => true, 'status' => 200, 'data' => $this->state($jadwal, false) + [
                'attempt_count' => count($prepared),
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Finalisasi hasil gagal: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Finalisasi hasil belum dapat diselesaikan.');
        }
    }

    private function hasInvalidOfficialResultIntegrity($db, int $rootJadwalId): bool
    {
        $invalidPointers = $db->query(
            "SELECT COUNT(*) AS invalid_count
             FROM official_result_pointer op
             LEFT JOIN attempt a ON a.id = op.attempt_id
             LEFT JOIN peserta_kegiatan pk ON pk.id = op.peserta_kegiatan_id
             LEFT JOIN jadwal root_j ON root_j.id = op.root_jadwal_id
             LEFT JOIN jadwal attempt_j ON attempt_j.id = a.jadwal_id
             LEFT JOIN result_snapshot rs ON rs.id = op.result_snapshot_id
             WHERE op.root_jadwal_id = ? AND (
                a.id IS NULL OR a.status <> 'FINISHED'
                OR a.root_jadwal_id <> op.root_jadwal_id
                OR a.peserta_kegiatan_id <> op.peserta_kegiatan_id
                OR pk.id IS NULL OR pk.peserta_id <> a.peserta_id
                OR pk.kegiatan_id <> root_j.kegiatan_id
                OR attempt_j.id IS NULL OR attempt_j.kegiatan_id <> root_j.kegiatan_id
                OR (attempt_j.id <> root_j.id AND COALESCE(attempt_j.parent_jadwal_id, 0) <> root_j.id)
                OR rs.id IS NULL OR rs.attempt_id <> a.id OR rs.jadwal_id <> a.jadwal_id
                OR rs.is_final <> 1 OR rs.scoring_status <> 'COMPLETE' OR rs.final_score IS NULL
                OR rs.finalized_at IS NULL OR rs.finalized_at <> root_j.results_finalized_at
                OR rs.result_type <> CASE WHEN root_j.psych_instrument_id IS NULL THEN 'ACADEMIC' ELSE 'PSYCHOLOGY' END
                OR EXISTS (
                    SELECT 1 FROM attempt newer
                    WHERE newer.root_jadwal_id = a.root_jadwal_id
                      AND newer.peserta_kegiatan_id = a.peserta_kegiatan_id
                      AND newer.status = 'FINISHED' AND newer.id > a.id
                )
                OR EXISTS (
                    SELECT 1 FROM result_snapshot newer_rs
                    WHERE newer_rs.attempt_id = rs.attempt_id
                      AND newer_rs.snapshot_version > rs.snapshot_version
                )
             )",
            [$rootJadwalId]
        )->getRowArray();

        $missingLatestPointers = $db->query(
            "SELECT COUNT(*) AS invalid_count
             FROM attempt a
             LEFT JOIN official_result_pointer op
               ON op.root_jadwal_id = a.root_jadwal_id
              AND op.peserta_kegiatan_id = a.peserta_kegiatan_id
             WHERE a.root_jadwal_id = ? AND a.status = 'FINISHED'
               AND NOT EXISTS (
                    SELECT 1 FROM attempt newer
                    WHERE newer.root_jadwal_id = a.root_jadwal_id
                      AND newer.peserta_kegiatan_id = a.peserta_kegiatan_id
                      AND newer.status = 'FINISHED' AND newer.id > a.id
               )
               AND (op.id IS NULL OR op.attempt_id <> a.id)",
            [$rootJadwalId]
        )->getRowArray();

        $invalidLatestSnapshots = $db->query(
            "SELECT COUNT(*) AS invalid_count
             FROM attempt a
             JOIN jadwal root_j ON root_j.id = a.root_jadwal_id
             LEFT JOIN result_snapshot rs
               ON rs.attempt_id = a.id
              AND rs.snapshot_version = (
                    SELECT MAX(latest_rs.snapshot_version)
                    FROM result_snapshot latest_rs
                    WHERE latest_rs.attempt_id = a.id
              )
             WHERE a.root_jadwal_id = ? AND a.status = 'FINISHED'
               AND (
                    rs.id IS NULL OR rs.jadwal_id <> a.jadwal_id
                    OR rs.is_final <> 1 OR rs.scoring_status <> 'COMPLETE' OR rs.final_score IS NULL
                    OR rs.finalized_at IS NULL OR rs.finalized_at <> root_j.results_finalized_at
                    OR rs.result_type <> CASE WHEN root_j.psych_instrument_id IS NULL THEN 'ACADEMIC' ELSE 'PSYCHOLOGY' END
               )",
            [$rootJadwalId]
        )->getRowArray();

        return (int) ($invalidPointers['invalid_count'] ?? 0) > 0
            || (int) ($missingLatestPointers['invalid_count'] ?? 0) > 0
            || (int) ($invalidLatestSnapshots['invalid_count'] ?? 0) > 0;
    }

    private function hasInvalidPsychologyOfficialPointers($db, int $rootJadwalId, int $kegiatanId): bool
    {
        $row = $db->query(
            "SELECT COUNT(*) AS invalid_count
             FROM official_result_pointer op
             LEFT JOIN attempt a ON a.id = op.attempt_id
             LEFT JOIN peserta_kegiatan pk ON pk.id = op.peserta_kegiatan_id
             LEFT JOIN result_snapshot rs ON rs.id = op.result_snapshot_id
             LEFT JOIN jadwal attempt_j ON attempt_j.id = a.jadwal_id
             WHERE op.root_jadwal_id = ? AND (
                a.id IS NULL OR a.status <> 'FINISHED' OR a.root_jadwal_id <> op.root_jadwal_id
                OR a.peserta_kegiatan_id <> op.peserta_kegiatan_id
                OR pk.id IS NULL OR pk.peserta_id <> a.peserta_id OR pk.kegiatan_id <> ?
                OR attempt_j.id IS NULL OR attempt_j.kegiatan_id <> ?
                OR (attempt_j.id <> op.root_jadwal_id AND COALESCE(attempt_j.parent_jadwal_id, 0) <> op.root_jadwal_id)
                OR rs.id IS NULL OR rs.attempt_id <> op.attempt_id OR rs.result_type <> 'PSYCHOLOGY'
             )",
            [$rootJadwalId, $kegiatanId, $kegiatanId]
        )->getRowArray();
        return (int) ($row['invalid_count'] ?? 0) > 0;
    }

    private function state(array $jadwal, bool $repeated): array
    {
        return [
            'jadwal_id' => (int) $jadwal['id'],
            'final' => $jadwal['results_finalized_at'] !== null,
            'results_finalized_at' => $jadwal['results_finalized_at'],
            'results_finalized_by' => $jadwal['results_finalized_by'] === null
                ? null : (int) $jadwal['results_finalized_by'],
            'repeated' => $repeated,
        ];
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}

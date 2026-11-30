<?php

namespace App\Services;

class AttemptControlOperationService
{
    public function validKey(string $key): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $key);
    }

    public function begin($db, string $key, string $action, string $payloadHash, int $actorId): array
    {
        // INSERT IGNORE serializes concurrent first-use of the same unique key.
        // A competing transaction waits for the first insert to commit/rollback,
        // then reads the single authoritative operation row under FOR UPDATE.
        $db->query(
            'INSERT IGNORE INTO attempt_control_operations '
            . '(idempotency_key, action, payload_hash, status, affected_count, created_by) '
            . 'VALUES (?, ?, ?, ?, ?, ?)',
            [$key, $action, $payloadHash, 'IN_PROGRESS', 0, $actorId > 0 ? $actorId : null]
        );

        $row = $db->query(
            'SELECT * FROM attempt_control_operations WHERE idempotency_key = ? FOR UPDATE',
            [$key]
        )->getRowArray();

        if ($row === null) return ['ok' => false, 'existing' => null];
        if ((string) $row['action'] !== $action || (string) $row['payload_hash'] !== $payloadHash)
            return ['ok' => false, 'existing' => $row];

        return ['ok' => true, 'existing' => $row];
    }

    public function complete($db, string $key, int $affected): void
    {
        $db->table('attempt_control_operations')->where('idempotency_key', $key)->update([
            'status' => 'COMPLETED',
            'affected_count' => max(0, $affected),
            'finished_at' => date('Y-m-d H:i:s'),
        ]);
    }
}

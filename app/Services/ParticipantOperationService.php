<?php

namespace App\Services;

class ParticipantOperationService
{
    public function validKey(string $key): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $key);
    }

    public function begin($db, string $key, int $pesertaId, string $action, ?int $jadwalId, string $payloadHash): array
    {
        // Arbitrate concurrent first-use of the unique idempotency key before
        // reading it. A competing transaction waits for the first transaction.
        $db->query(
            'INSERT IGNORE INTO participant_operations '
            . '(idempotency_key, peserta_id, action, jadwal_id, payload_hash, status) '
            . 'VALUES (?, ?, ?, ?, ?, ?)',
            [$key, $pesertaId, $action, $jadwalId, $payloadHash, 'IN_PROGRESS']
        );

        $row = $db->query(
            'SELECT * FROM participant_operations WHERE idempotency_key = ? FOR UPDATE',
            [$key]
        )->getRowArray();

        if ($row === null) return ['ok' => false, 'code' => 'IDEMPOTENCY_UNAVAILABLE'];
        $matches = (int) $row['peserta_id'] === $pesertaId
            && $row['action'] === $action
            && ($jadwalId === null || (int) ($row['jadwal_id'] ?? 0) === $jadwalId)
            && hash_equals((string) $row['payload_hash'], $payloadHash);

        return $matches
            ? ['ok' => true, 'existing' => $row]
            : ['ok' => false, 'code' => 'IDEMPOTENCY_CONFLICT'];
    }

    public function complete($db, string $key, int $attemptId): void
    {
        $db->table('participant_operations')->where('idempotency_key', $key)->update([
            'attempt_id' => $attemptId,
            'status' => 'COMPLETED',
            'finished_at' => date('Y-m-d H:i:s'),
        ]);
    }
}

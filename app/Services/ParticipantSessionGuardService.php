<?php

namespace App\Services;

/**
 * Revalidates participant session authority after acquiring the participant
 * row lock, closing the filter-to-service revocation race for mutations.
 */
class ParticipantSessionGuardService
{
    public function lockActive($db, int $participantId, ?int $expectedCredentialRevision = null): ?array
    {
        if ($participantId < 1) {
            return ['status' => 401, 'code' => 'AUTH_REQUIRED', 'message' => 'Session Peserta tidak valid.'];
        }

        $participant = $db->query(
            'SELECT id, status, credential_revision FROM peserta WHERE id = ? FOR UPDATE',
            [$participantId]
        )->getRowArray();

        if ($participant === null || ($participant['status'] ?? '') !== 'ACTIVE') {
            return ['status' => 401, 'code' => 'AUTH_REQUIRED', 'message' => 'Akun Peserta tidak aktif atau tidak tersedia.'];
        }

        if ($expectedCredentialRevision !== null
            && (int) $participant['credential_revision'] !== $expectedCredentialRevision) {
            return ['status' => 401, 'code' => 'SESSION_REVOKED', 'message' => 'Sesi Peserta sudah tidak berlaku. Silakan login kembali.'];
        }

        return null;
    }
}

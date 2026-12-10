<?php

namespace App\Services;

class ResultSnapshotService
{
    public function create($db, array $attempt, array $snapshot, bool $final = false, ?string $finalizedAt = null): int
    {
        if ($final && (
            (string) ($snapshot['scoring_status'] ?? '') !== 'COMPLETE'
            || !array_key_exists('final_score', $snapshot)
            || $snapshot['final_score'] === null
        )) {
            throw new \RuntimeException('Snapshot FINAL hanya dapat dibuat dari scoring COMPLETE.');
        }

        $attemptId = (int) $attempt['id'];
        $context = $db->query(
            'SELECT a.id AS attempt_id, a.status AS attempt_status, a.peserta_id AS attempt_participant_id, '
            . 'a.peserta_kegiatan_id AS attempt_membership_id, a.root_jadwal_id, a.jadwal_id, '
            . 'root_j.results_finalized_at AS root_results_finalized_at, '
            . 'root_j.jenis_jadwal AS root_schedule_type, root_j.parent_jadwal_id AS root_parent_id, '
            . 'root_j.kegiatan_id AS root_kegiatan_id, root_j.psych_instrument_id AS root_psych_instrument_id, '
            . 'root_j.psych_instrument_version_id AS root_psych_version_id, '
            . 'attempt_j.kegiatan_id AS attempt_kegiatan_id, attempt_j.psych_instrument_id AS attempt_psych_instrument_id, '
            . 'attempt_j.psych_instrument_version_id AS attempt_psych_version_id, '
            . 'attempt_j.parent_jadwal_id AS attempt_parent_id, pk.peserta_id AS membership_participant_id, '
            . 'pk.kegiatan_id AS membership_kegiatan_id '
            . 'FROM attempt a '
            . 'JOIN jadwal root_j ON root_j.id = a.root_jadwal_id '
            . 'LEFT JOIN jadwal attempt_j ON attempt_j.id = a.jadwal_id '
            . 'LEFT JOIN peserta_kegiatan pk ON pk.id = a.peserta_kegiatan_id '
            . 'WHERE a.id = ? FOR UPDATE',
            [$attemptId]
        )->getRowArray();
        if ($context === null || (string) ($context['attempt_status'] ?? '') !== 'FINISHED') {
            throw new \RuntimeException('Result snapshot requires an existing FINISHED Attempt.');
        }
        if (!$final && ($context['root_results_finalized_at'] ?? null) !== null) {
            throw new \RuntimeException('A provisional snapshot cannot replace results after root Jadwal FINAL.');
        }
        if (!$this->isAttemptContextConsistent($context, $attempt)) {
            throw new \RuntimeException('Attempt membership, domain, instrument version, or root/susulan schedule relation is inconsistent.');
        }
        $versionRow = $db->table('result_snapshot')
            ->selectMax('snapshot_version', 'max_version')
            ->where('attempt_id', $attemptId)
            ->get()
            ->getRowArray();
        $version = ((int) ($versionRow['max_version'] ?? 0)) + 1;
        $finalizedAt = $final ? ($finalizedAt ?? date('Y-m-d H:i:s')) : null;

        $db->table('result_snapshot')->insert([
            'attempt_id' => $attemptId,
            'jadwal_id' => (int) $attempt['jadwal_id'],
            'snapshot_version' => $version,
            'result_type' => ($attempt['psych_instrument_id'] ?? null) !== null ? 'PSYCHOLOGY' : 'ACADEMIC',
            'click_score' => $snapshot['click_score'],
            'typed_score' => $snapshot['typed_score'],
            'final_score' => $snapshot['final_score'],
            'scoring_status' => (string) $snapshot['scoring_status'],
            'payload_json' => json_encode($snapshot['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'is_final' => $final ? 1 : 0,
            'finalized_at' => $finalizedAt,
        ]);
        $resultId = (int) $db->insertID();

        foreach ($snapshot['items'] as $item) {
            $db->table('result_item_snapshot')->insert([
                'result_snapshot_id' => $resultId,
                'prepared_assignment_item_id' => (int) $item['item_id'],
                'question_type' => (string) $item['question_type'],
                'raw_score' => $item['raw_score'],
                'max_point' => $item['max_point'],
                'type_weight_percent' => $item['weight_percent'],
                'weighted_score' => $item['weighted_score'],
                'voided' => (int) ($item['voided'] ?? 0),
                'payload_json' => json_encode([
                    'scoring_state' => (string) ($item['scoring_state'] ?? ''),
                    'scoring_revision_id' => (int) ($item['scoring_revision_id'] ?? 0),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }

        if (($attempt['psych_instrument_id'] ?? null) !== null) {
            foreach (($snapshot['dimensions'] ?? []) as $dimension) {
                $db->table('psych_dimension_result')->insert([
                    'result_snapshot_id' => $resultId,
                    'psych_dimension_id' => (int) $dimension['psych_dimension_id'],
                    'dimension_code_snapshot' => (string) ($dimension['code'] ?? ''),
                    'dimension_name_snapshot' => (string) ($dimension['name'] ?? ''),
                    'raw_score' => (float) $dimension['raw_score'],
                    'normalized_score' => $dimension['normalized_score'] ?? null,
                    'category' => $dimension['category'] ?? null,
                    'interpretation' => $dimension['interpretation'] ?? null,
                    'sort_order' => (int) ($dimension['sort_order'] ?? 0),
                ]);
            }
        }

        $db->table('attempt')->where('id', $attemptId)->update([
            'scoring_status' => (string) $snapshot['scoring_status'],
        ]);

        // The pointer represents the newest Attempt in this root schedule group.
        // A rescore/manual correction of an older Attempt must not roll it back.
        // For the same Attempt, its newest snapshot always replaces the prior pointer.
        $db->query(
            'INSERT INTO official_result_pointer
                (root_jadwal_id, peserta_kegiatan_id, attempt_id, result_snapshot_id)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                result_snapshot_id = IF(VALUES(attempt_id) >= attempt_id,
                    VALUES(result_snapshot_id), result_snapshot_id),
                attempt_id = GREATEST(attempt_id, VALUES(attempt_id)),
                updated_at = CURRENT_TIMESTAMP',
            [
                (int) $attempt['root_jadwal_id'],
                (int) $attempt['peserta_kegiatan_id'],
                $attemptId,
                $resultId,
            ]
        );

        return $resultId;
    }

    private function isAttemptContextConsistent(array $row, array $attempt): bool
    {
        $attemptScheduleId = (int) ($row['jadwal_id'] ?? 0);
        $rootScheduleId = (int) ($row['root_jadwal_id'] ?? 0);
        $isPsychology = ($row['root_psych_instrument_id'] ?? null) !== null;
        $attemptInstrumentId = $row['attempt_psych_instrument_id'] ?? null;
        $attemptVersionId = $row['attempt_psych_version_id'] ?? null;

        return (int) ($row['attempt_id'] ?? 0) > 0
            && (string) ($row['attempt_status'] ?? '') === 'FINISHED'
            && $rootScheduleId > 0
            && (string) ($row['root_schedule_type'] ?? '') === 'MAIN'
            && ($row['root_parent_id'] ?? null) === null
            && $attemptScheduleId > 0
            && (($attemptScheduleId === $rootScheduleId)
                || (int) ($row['attempt_parent_id'] ?? 0) === $rootScheduleId)
            && (int) ($row['attempt_kegiatan_id'] ?? 0) === (int) ($row['root_kegiatan_id'] ?? 0)
            && (int) ($row['attempt_membership_id'] ?? 0) > 0
            && (int) ($row['membership_participant_id'] ?? 0) === (int) ($row['attempt_participant_id'] ?? 0)
            && (int) ($row['membership_kegiatan_id'] ?? 0) === (int) ($row['root_kegiatan_id'] ?? 0)
            && $isPsychology === ($attemptInstrumentId !== null)
            && (!$isPsychology
                || ((int) $attemptInstrumentId === (int) $row['root_psych_instrument_id']
                    && (int) ($attemptVersionId ?? 0) === (int) ($row['root_psych_version_id'] ?? 0)))
            && (int) ($attempt['jadwal_id'] ?? 0) === $attemptScheduleId
            && (int) ($attempt['root_jadwal_id'] ?? 0) === $rootScheduleId
            && (int) ($attempt['peserta_kegiatan_id'] ?? 0) === (int) $row['attempt_membership_id']
            && (($attempt['psych_instrument_id'] ?? null) !== null) === $isPsychology;
    }

    public function latest($db, int $attemptId): ?array
    {
        return $db->table('result_snapshot')
            ->where('attempt_id', $attemptId)
            ->orderBy('snapshot_version', 'DESC')
            ->get()
            ->getRowArray();
    }
}

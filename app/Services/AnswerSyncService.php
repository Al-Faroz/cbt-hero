<?php

namespace App\Services;

us
        if (!$db->transStatus()) throw new \RuntimeException('SYNC_STAGE_EXISTING DB=' . json_encode($db->error()) . ' SQL=' . (string) $db->getLastQuery());e Config\Database;
use DateTimeImmutable;
use Throwable;

class AnswerSyncService
{
    private const MAX_BATCH = 50;

    public function sync(int $participantId, int $attemptId, array $payload, string $clientUuid, int $generation): array
    {
        $mutations = $payload['mutations'] ?? null;
        if (!is_array($mutations) || count($mutations) < 1 || count($mutations) > self::MAX_BATCH)
            return $this->error(422, 'SYNC_BATCH_INVALID', 'Sync harus berisi 1–' . self::MAX_BATCH . ' perubahan jawaban.');

        $db = Database::connect(); $db->transBegin();
        try {
            $ownership = new AttemptOwnershipService();
            $attempt = $ownership->owned($db, $participantId, $attemptId, true);
            if (!$db->transStatus()) throw new \RuntimeException('SYNC_STAGE_OWNED DB=' . json_encode($db->error()) . ' SQL=' . (string) $db->getLastQuery());
            if ($attempt === null) {
                $db->transRollback(); return $this->error(404, 'NOT_FOUND', 'Attempt tidak ditemukan.');
            }
            if ($attempt['status'] !== 'ACTIVE') {
                $db->transRollback(); return $this->error(409, 'ATTEMPT_NOT_ACTIVE', 'Attempt sudah tidak aktif.');
            }
            if ($attempt['pause_started_at'] !== null) {
                $db->transRollback(); return $this->error(423, 'ATTEMPT_PAUSED', 'Akses Attempt sedang di-reset.');
            }
            $clientError = $ownership->validateClient($attempt, $clientUuid, $generation);
            if ($clientError !== null) {
                $db->transRollback();
                return $this->error($clientError['status'], $clientError['code'], $clientError['message']);
            }

            $baseRevision = is_scalar($payload['base_server_revision'] ?? null)
                ? max(0, (int) $payload['base_server_revision']) : 0;
            if ($baseRevision > (int) $attempt['server_sync_revision']) {
                $db->transRollback();
                return $this->error(409, 'SYNC_REVISION_AHEAD', 'Revisi sync client lebih baru daripada server.');
            }

            $itemIds = [];
            foreach ($mutations as $mutation) {
                if (is_array($mutation) && is_scalar($mutation['item_id'] ?? null))
                    $itemIds[] = (int) $mutation['item_id'];
            }
            $itemIds = array_values(array_unique(array_filter($itemIds, static fn(int $id): bool => $id > 0)));
            if ($attempt['psych_instrument_id'] !== null) {
                $itemRows = $itemIds ? $db->table('prepared_assignment_item AS pai')
                    ->select('pai.id AS item_id, pai.psych_item_revision_id, pai.metadata_json, '
                        . 'pir.item_type, pir.reverse_scoring')
                    ->join('psych_item_revision AS pir', 'pir.id = pai.psych_item_revision_id')
                    ->where('pai.prepared_assignment_id', (int) $attempt['prepared_assignment_id'])
                    ->whereIn('pai.id', $itemIds)->get()->getResultArray() : [];
                if (!$db->transStatus()) throw new \RuntimeException('SYNC_STAGE_ITEMS DB=' . json_encode($db->error()) . ' SQL=' . (string) $db->getLastQuery());
                foreach ($itemRows as &$psychItem) {
                    $meta = json_decode((string) ($psychItem['metadata_json'] ?? ''), true);
                    $psychItem['question_type'] = is_array($meta) ? (string) ($meta['runtime_question_type'] ?? '') : '';
                }
                unset($psychItem);
                $answerService = new PsychologyAnswerService();
            } else {
                $itemRows = $itemIds ? $db->table('prepared_assignment_item AS pai')
                    ->select('pai.id AS item_id, pai.soal_revision_id, pai.mapping_json, sr.question_type, sr.max_point, '
                        . 'sr.scoring_mode, sr.short_answer_mode, sr.expected_numeric, sr.numeric_tolerance', false)
                    ->join('soal_revision AS sr', 'sr.id = pai.soal_revision_id')
                    ->where('pai.prepared_assignment_id', (int) $attempt['prepared_assignment_id'])
                    ->whereIn('pai.id', $itemIds)->get()->getResultArray() : [];
                $answerService = new AcademicAnswerService();
            }
            $items = array_column($itemRows, null, 'item_id');

            $serverRevision = (int) $attempt['server_sync_revision'];
            $acks = [];

            foreach ($mutations as $mutation) {
                $ack = $this->processMutation(
                    $db, $attempt, $items, $mutation, $answerService, $serverRevision, $baseRevision
                );
                $serverRevision = $ack['server_revision_after'];
                unset($ack['server_revision_after']);
                $acks[] = $ack;
            }

            $now = date('Y-m-d H:i:s');
            $db->table('attempt')->where('id', $attemptId)->update([
                'server_sync_revision' => $serverRevision,
                'last_sync_at' => $now,
                'last_activity_at' => $now,
            ]);
            if ($db->transStatus() === false || $db->transCommit() === false)
                throw new \RuntimeException('Commit sync gagal.');

            $fresh = $ownership->owned($db, $participantId, $attemptId);
            return ['ok' => true, 'status' => 200, 'data' => [
                'attempt_status' => 'ACTIVE',
                'deadline_at' => $ownership->iso((string) $fresh['deadline_at']),
                'remaining_seconds' => $ownership->remainingSeconds($fresh),
                'server_sync_revision' => $serverRevision,
                'acks' => $acks,
                'revision_changes' => (new QuestionRuntimeItemService())->revisionChanges(
                    $db,
                    $attemptId,
                    (int) $attempt['prepared_assignment_id']
                ),
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Answer Sync gagal: {message}', ['message' => $e->getMessage()]);
            $message = ENVIRONMENT === 'testing'
                ? $e->getMessage() . ' DB=' . json_encode($db->error()) . ' SQL=' . (string) $db->getLastQuery()
                : 'Jawaban belum dapat disinkronkan. Coba kembali.';
            return $this->error(409, 'SYNC_FAILED', $message);
        }
    }

    private function processMutation(
        $db,
        array $attempt,
        array $items,
        mixed $mutation,
        $answerService,
        int $serverRevision,
        int $baseRevision
    ): array
    {
        $baseAck = [
            'mutation_id' => is_array($mutation) ? (string) ($mutation['mutation_id'] ?? '') : '',
            'item_id' => is_array($mutation) ? (int) ($mutation['item_id'] ?? 0) : 0,
            'client_revision' => is_array($mutation) ? (int) ($mutation['client_revision'] ?? 0) : 0,
            'accepted' => false,
            'server_revision' => $serverRevision,
            'reason' => null,
        ];
        if (!is_array($mutation)) return $baseAck + ['reason' => 'INVALID_MUTATION', 'server_revision_after' => $serverRevision];

        $mutationId = trim((string) ($mutation['mutation_id'] ?? ''));
        $itemId = is_scalar($mutation['item_id'] ?? null) ? (int) $mutation['item_id'] : 0;
        $clientRevision = is_scalar($mutation['client_revision'] ?? null) ? (int) $mutation['client_revision'] : 0;
        $isFlagged = $mutation['is_flagged'] ?? false;
        if (!preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $mutationId) || $itemId < 1 || $clientRevision < 1 || !is_bool($isFlagged))
            return $baseAck + ['reason' => 'INVALID_MUTATION', 'server_revision_after' => $serverRevision];

        // Durable mutation ledger is checked before current assignment lookup:
        // an ACKed mutation remains replayable even if runtime item metadata changes.
        $priorMutation = $db->table('attempt_answer_mutations')
            ->where('attempt_id', (int) $attempt['id'])
            ->where('mutation_id', $mutationId)
            ->get()->getRowArray();
        if (!$db->transStatus()) throw new \RuntimeException('SYNC_STAGE_LEDGER DB=' . json_encode($db->error()) . ' SQL=' . (string) $db->getLastQuery());
        $payloadHash = $this->mutationPayloadHash(
            $itemId,
            $clientRevision,
            $mutation['answer_payload'] ?? null,
            $isFlagged
        );
        if ($priorMutation !== null) {
            // Rows created before the payload-hash upgrade have no trustworthy
            // fingerprint. Fail closed: do not ACK a replay whose original payload
            // cannot be verified. New ledger rows always carry a SHA-256 fingerprint.
            $storedPayloadHash = $priorMutation['payload_hash'] ?? null;
            if ((int) $priorMutation['prepared_assignment_item_id'] !== $itemId
                || (int) $priorMutation['client_revision'] !== $clientRevision
                || !is_string($storedPayloadHash)
                || !preg_match('/^[a-f0-9]{64}$/D', $storedPayloadHash)
                || !hash_equals($storedPayloadHash, $payloadHash)) {
                $baseAck['reason'] = 'IDEMPOTENCY_CONFLICT';
                return $baseAck + ['server_revision_after' => $serverRevision];
            }
            $baseAck['accepted'] = true;
            $baseAck['server_revision'] = (int) $priorMutation['server_revision'];
            $baseAck['reason'] = 'DUPLICATE_ACK';
            return $baseAck + ['server_revision_after' => $serverRevision];
        }

        $item = $items[$itemId] ?? null;
        if ($item === null)
            return $baseAck + ['reason' => 'ITEM_NOT_ASSIGNED', 'server_revision_after' => $serverRevision];

        $existing = $db->table('attempt_response')->where('attempt_id', (int) $attempt['id'])
            ->where('prepared_assignment_item_id', $itemId)->get()->getRowArray();
        if (!$db->transStatus()) throw new \RuntimeException('SYNC_STAGE_EXISTING DB=' . json_encode($db->error()) . ' SQL=' . (string) $db->getLastQuery());
        if ($existing !== null
            && (int) $existing['client_revision'] === 0
            && $existing['answer_payload'] === null
            && $existing['last_mutation_id'] === null
            && (int) $existing['server_revision'] > $baseRevision) {
            $baseAck['server_revision'] = (int) $existing['server_revision'];
            $baseAck['reason'] = 'REANSWER_REQUIRED';
            return $baseAck + ['server_revision_after' => $serverRevision];
        }
        if ($existing !== null && (string) ($existing['last_mutation_id'] ?? '') === $mutationId) {
            // Legacy fallback is accepted only when the persisted answer and flag
            // exactly match this replay; otherwise the reused ID is a conflict.
            $storedPayload = $existing['answer_payload'] === null
                ? null
                : json_decode((string) $existing['answer_payload'], true);
            $normalizedLegacy = $this->normalizeClientPayload($item, $mutation['answer_payload'] ?? null);
            $samePayload = ($normalizedLegacy['ok'] ?? false)
                && hash_equals(
                    $this->mutationPayloadHash($itemId, $clientRevision, $storedPayload, (bool) $existing['is_flagged']),
                    $this->mutationPayloadHash($itemId, $clientRevision, $normalizedLegacy['payload'], $isFlagged)
                );
            if (!$samePayload) {
                $baseAck['reason'] = 'IDEMPOTENCY_CONFLICT';
                return $baseAck + ['server_revision_after' => $serverRevision];
            }
            $baseAck['accepted'] = true;
            $baseAck['server_revision'] = (int) $existing['server_revision'];
            $baseAck['reason'] = 'DUPLICATE_ACK';
            return $baseAck + ['server_revision_after' => $serverRevision];
        }
        if ($existing !== null && $clientRevision <= (int) $existing['client_revision']) {
            $baseAck['server_revision'] = (int) $existing['server_revision'];
            $baseAck['reason'] = 'STALE_REVISION';
            return $baseAck + ['server_revision_after' => $serverRevision];
        }

        if (!$this->withinAuthority($attempt)) {
            $baseAck['reason'] = 'TIME_EXPIRED';
            return $baseAck + ['server_revision_after' => $serverRevision];
        }

        $normalizedPayload = $this->normalizeClientPayload($item, $mutation['answer_payload'] ?? null);
        if (!($normalizedPayload['ok'] ?? false)) {
            $baseAck['reason'] = 'ANSWER_INVALID';
            return $baseAck + ['server_revision_after' => $serverRevision];
        }

        $validated = $answerService->validate($db, $item, $normalizedPayload['payload']);
        if (!($validated['ok'] ?? false)) {
            $baseAck['reason'] = 'ANSWER_INVALID';
            return $baseAck + ['server_revision_after' => $serverRevision];
        }

        $serverRevision++;
        $answerJson = $validated['payload'] === null
            ? null
            : json_encode($validated['payload'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $answeredAt = $this->clientDate($mutation['answered_at_client'] ?? null);
        $elapsed = is_scalar($mutation['client_elapsed_ms'] ?? null)
            ? max(0, (int) $mutation['client_elapsed_ms']) : null;

        $values = [
            'answer_payload' => $answerJson,
            'client_revision' => $clientRevision,
            'server_revision' => $serverRevision,
            'client_elapsed_ms' => $elapsed,
            'answered_at_client' => $answeredAt,
            'received_at' => date('Y-m-d H:i:s'),
            'is_flagged' => $isFlagged ? 1 : 0,
            'auto_score' => $validated['auto_score'],
            'effective_score' => $validated['auto_score'],
            'scoring_state' => $validated['scoring_state'],
            'last_mutation_id' => $mutationId,
        ];
        if ($existing === null) {
            $db->table('attempt_response')->insert([
                'attempt_id' => (int) $attempt['id'],
                'prepared_assignment_item_id' => $itemId,
            ] + $values);
        } else {
            $db->table('attempt_response')->where('id', (int) $existing['id'])->update($values);
        }
        if (!$db->transStatus()) throw new \RuntimeException('SYNC_STAGE_RESPONSE_WRITE DB=' . json_encode($db->error()) . ' SQL=' . (string) $db->getLastQuery());

        $db->table('attempt_answer_mutations')->insert([
            'attempt_id' => (int) $attempt['id'],
            'mutation_id' => $mutationId,
            'prepared_assignment_item_id' => $itemId,
            'client_revision' => $clientRevision,
            'server_revision' => $serverRevision,
            'payload_hash' => $payloadHash,
        ]);
        if (!$db->transStatus()) throw new \RuntimeException('SYNC_STAGE_LEDGER_WRITE DB=' . json_encode($db->error()) . ' SQL=' . (string) $db->getLastQuery());

        $baseAck['accepted'] = true;
        $baseAck['server_revision'] = $serverRevision;
        return $baseAck + ['server_revision_after' => $serverRevision];
    }

    private function mutationPayloadHash(int $itemId, int $clientRevision, mixed $payload, bool $isFlagged): string
    {
        $canonical = $this->canonicalize($payload);
        return hash('sha256', json_encode([
            'item_id' => $itemId,
            'client_revision' => $clientRevision,
            'answer_payload' => $canonical,
            'is_flagged' => $isFlagged,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (array_is_list($value)) return array_map(fn(mixed $item): mixed => $this->canonicalize($item), $value);
        $keys = array_keys($value);
        sort($keys, SORT_STRING);
        $normalized = [];
        foreach ($keys as $key) $normalized[$key] = $this->canonicalize($value[$key]);
        return $normalized;
    }

    /**
     * A new mutation is accepted only while the server clock is at or before
     * the authoritative Attempt deadline. Client timestamps and elapsed time
     * are diagnostic metadata only; they can never extend the acceptance window.
     *
     * Idempotent replay is handled before this check in processMutation(), so a
     * mutation already ACKed by the server can still receive its original ACK
     * after the deadline without being applied as a new answer.
     */
    private function withinAuthority(array $attempt): bool
    {
        $ownership = new AttemptOwnershipService();
        $deadline = new DateTimeImmutable((string) $attempt['deadline_at'], $ownership->timezone());

        return $ownership->now() <= $deadline;
    }

    private function normalizeClientPayload(array $item, mixed $payload): array
    {
        if ((string) ($item['question_type'] ?? '') !== 'MATCHING')
            return ['ok' => true, 'payload' => $payload];
        if ($payload === null) return ['ok' => true, 'payload' => null];
        if (!is_array($payload) || !is_array($payload['pairs'] ?? null)
            || array_diff(array_keys($payload), ['pairs']) !== [])
            return ['ok' => false];

        $mapping = json_decode((string) ($item['mapping_json'] ?? ''), true);
        if (!is_array($mapping)) return ['ok' => false];
        $leftAlias = is_array($mapping['left_alias'] ?? null) ? $mapping['left_alias'] : [];
        $rightAlias = is_array($mapping['right_alias'] ?? null) ? $mapping['right_alias'] : [];
        if (!$leftAlias || !$rightAlias) return ['ok' => false];

        $leftRaw = array_flip(array_map('strval', $leftAlias));
        $rightRaw = array_flip(array_map('strval', $rightAlias));
        $pairs = [];
        foreach ($payload['pairs'] as $publicLeft => $publicRight) {
            if (!is_string($publicLeft) || !isset($leftRaw[$publicLeft])) return ['ok' => false];
            $rawLeft = (string) $leftRaw[$publicLeft];
            if ($publicRight === null || $publicRight === '') {
                $pairs[$rawLeft] = null;
                continue;
            }
            if (!is_string($publicRight) || !isset($rightRaw[$publicRight])) return ['ok' => false];
            $pairs[$rawLeft] = (string) $rightRaw[$publicRight];
        }
        return ['ok' => true, 'payload' => ['pairs' => $pairs]];
    }

    private function clientDate(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') return null;
        try {
            $date = new DateTimeImmutable($value);
            return $date->setTimezone((new AttemptOwnershipService())->timezone())->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}

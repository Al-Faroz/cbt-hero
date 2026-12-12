<?php

namespace App\Services;

use Config\Database;
use RuntimeException;
use Throwable;

class QuestionLiveEditService
{
    private const KINDS = ['CONTENT', 'KEY_WEIGHT', 'STRUCTURAL'];
    private const POLICIES = ['PRESERVE', 'REANSWER'];

    public function revisions(int $bankId, int $questionId): array
    {
        $db = Database::connect();
        $question = $db->table('soal')
            ->select('id, bank_soal_id, current_revision_no, status')
            ->where('id', $questionId)->where('bank_soal_id', $bankId)
            ->get()->getRowArray();
        if ($question === null) {
            return $this->error(404, 'NOT_FOUND', 'Soal tidak ditemukan pada Bank ini.');
        }

        $rows = $db->table('soal_revision')
            ->select('id, revision_no, question_type, max_point, scoring_mode, short_answer_mode, '
                . 'change_kind, change_note, metadata_json, created_by, created_at')
            ->where('soal_id', $questionId)
            ->orderBy('revision_no', 'DESC')
            ->get()->getResultArray();
        foreach ($rows as &$row) {
            $meta = json_decode((string) ($row['metadata_json'] ?? ''), true);
            $live = is_array($meta) && is_array($meta['live_edit'] ?? null) ? $meta['live_edit'] : [];
            $row['is_current'] = (int) $row['revision_no'] === (int) $question['current_revision_no'];
            $row['active_answer_policy'] = $live['active_answer_policy'] ?? null;
            unset($row['metadata_json']);
        }
        unset($row);

        return ['ok' => true, 'status' => 200, 'data' => [
            'question' => $question,
            'items' => $rows,
        ]];
    }

    public function revise(int $bankId, int $questionId, array $payload, array $actor): array
    {
        $kind = strtoupper(trim($this->scalar($payload['change_kind'] ?? '')));
        $note = trim($this->scalar($payload['change_note'] ?? ''));
        $policy = strtoupper(trim($this->scalar($payload['active_answer_policy'] ?? '')));
        $revisionPayload = $payload['revision'] ?? null;

        if (!in_array($kind, self::KINDS, true)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Jenis perubahan harus CONTENT, KEY_WEIGHT, atau STRUCTURAL.');
        }
        if ($note === '' || mb_strlen($note) > 500) {
            return $this->error(422, 'VALIDATION_FAILED', 'Catatan perubahan wajib diisi, maksimal 500 karakter.');
        }
        if (!is_array($revisionPayload)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Data revisi soal wajib dikirim.');
        }

        $validated = (new QuestionValidationService())->validate($revisionPayload);
        if (!($validated['ok'] ?? false)) {
            return $this->error(422, 'VALIDATION_FAILED', (string) ($validated['message'] ?? 'Data revisi tidak valid.'));
        }
        $data = $validated['data'];

        $expected = $payload['expected_revision'] ?? ($revisionPayload['expected_revision'] ?? null);
        $expected = is_scalar($expected)
            ? filter_var($expected, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if (!is_int($expected)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Nomor revisi saat ini wajib dikirim.');
        }

        $db = Database::connect();
        $db->transBegin();

        try {
            $bank = $db->query('SELECT * FROM bank_soal WHERE id = ? FOR UPDATE', [$bankId])->getRowArray();
            $question = $db->query(
                'SELECT * FROM soal WHERE id = ? AND bank_soal_id = ? FOR UPDATE',
                [$questionId, $bankId]
            )->getRowArray();
            if ($bank === null || $question === null || (string) $question['status'] !== 'ACTIVE') {
                $db->transRollback();
                return $this->error(404, 'NOT_FOUND', 'Bank atau Soal tidak ditemukan.');
            }
            if ((string) $bank['status'] !== 'READY') {
                $db->transRollback();
                return $this->error(409, 'USE_DRAFT_EDITOR', 'Live Edit hanya digunakan untuk Bank READY. Gunakan editor biasa saat Bank DRAFT.');
            }
            if ((int) $question['current_revision_no'] !== $expected) {
                $db->transRollback();
                return $this->error(409, 'STATE_CONFLICT', 'Soal sudah mempunyai revisi lebih baru. Muat ulang.');
            }

            // Result finalization locks root and susulan Jadwal rows. Live Edit
            // takes the same schedule locks first so a result snapshot cannot race
            // with assignment revision pinning.
            $this->lockRelatedResultSchedules($db, $questionId);

            // Serialize Live Edit with Answer Sync and Finalisasi Attempt. The same
            // ACTIVE Attempt row locks are acquired before changing revision state.
            $lockedActiveAttemptIds = $this->lockActiveAttempts($db, $questionId);

            $current = $db->table('soal_revision')
                ->where('soal_id', $questionId)
                ->where('revision_no', $expected)
                ->get()->getRowArray();
            if ($current === null) throw new RuntimeException('Revisi aktif tidak ditemukan.');
            if ((string) $current['question_type'] !== (string) $data['question_type']) {
                $db->transRollback();
                return $this->error(422, 'STRUCTURAL_TYPE_CHANGE_FORBIDDEN', 'Tipe soal tidak boleh diganti melalui Live Edit.');
            }

            $config = $db->table('bank_type_config')
                ->where('bank_soal_id', $bankId)
                ->where('question_type', (string) $data['question_type'])
                ->get()->getRowArray();
            if ($config === null) {
                $db->transRollback();
                return $this->error(409, 'STATE_CONFLICT', 'Komposisi tipe soal tidak tersedia.');
            }
            $configError = $this->configError($data, $config);
            if ($configError !== null) {
                $db->transRollback();
                return $this->error(422, 'VALIDATION_FAILED', $configError);
            }

            $old = $this->definition($db, $current);
            $oldShape = $this->shapeSignature($old);
            $newShape = $this->shapeSignature($data);
            $oldScoring = $this->scoringSignature($old);
            $newScoring = $this->scoringSignature($data);

            if ($kind === 'CONTENT' && ($oldShape !== $newShape || $oldScoring !== $newScoring)) {
                $db->transRollback();
                return $this->error(422, 'CHANGE_KIND_MISMATCH', 'CONTENT hanya boleh mengubah isi/tampilan tanpa mengubah struktur, kunci, atau bobot.');
            }
            if ($kind === 'KEY_WEIGHT' && $oldShape !== $newShape) {
                $db->transRollback();
                return $this->error(422, 'CHANGE_KIND_MISMATCH', 'KEY_WEIGHT tidak boleh mengubah struktur jawaban.');
            }

            $activeCount = count($lockedActiveAttemptIds);
            if ($kind === 'STRUCTURAL' && $activeCount > 0 && !in_array($policy, self::POLICIES, true)) {
                $db->transRollback();
                return $this->error(422, 'ACTIVE_ANSWER_POLICY_REQUIRED', 'Pilih PRESERVE atau REANSWER untuk perubahan struktur saat ada Attempt aktif.');
            }
            if ($policy === '') $policy = 'PRESERVE';
            if (!in_array($policy, self::POLICIES, true)) {
                $db->transRollback();
                return $this->error(422, 'VALIDATION_FAILED', 'Kebijakan jawaban aktif tidak valid.');
            }

            $next = $expected + 1;
            $previousMeta = json_decode((string) ($current['metadata_json'] ?? ''), true);
            $meta = is_array($previousMeta) ? $previousMeta : [];
            $meta['live_edit'] = [
                'previous_revision_id' => (int) $current['id'],
                'active_answer_policy' => $policy,
                'change_kind' => $kind,
            ];

            $revision = $data;
            unset($revision['options'], $revision['pairs'], $revision['accepted']);
            $revision += [
                'soal_id' => $questionId,
                'revision_no' => $next,
                'rubric_json' => $current['rubric_json'] ?? null,
                'metadata_json' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'change_kind' => $kind,
                'change_note' => $note,
                'created_by' => (int) ($actor['user_id'] ?? 0) ?: null,
            ];

            $db->table('soal_revision')->insert($revision);
            $revisionId = (int) $db->insertID();
            foreach ($data['options'] as $row) {
                $db->table('soal_opsi')->insert(['soal_revision_id' => $revisionId] + $row);
            }
            foreach ($data['pairs'] as $row) {
                $db->table('soal_matching_pair')->insert(['soal_revision_id' => $revisionId] + $row);
            }
            foreach ($data['accepted'] as $row) {
                $db->table('soal_short_answer_text')->insert(['soal_revision_id' => $revisionId] + $row);
            }
            (new QuestionMediaService())->attach($db, $revisionId, $revisionPayload, $actor);

            if ($kind === 'STRUCTURAL' && $policy === 'PRESERVE' && $activeCount > 0
                && !$this->activeAnswersCompatible($db, $questionId, $revisionId, $data)) {
                $db->transRollback();
                return $this->error(
                    422,
                    'REANSWER_REQUIRED',
                    'Sebagian jawaban aktif tidak kompatibel dengan struktur baru. Gunakan kebijakan REANSWER.'
                );
            }

            $db->table('soal')->where('id', $questionId)->update(['current_revision_no' => $next]);
            $this->refreshAssignments($db, $questionId, $revisionId, $data, $kind);
            $serverRevisions = $this->touchActiveAttempts($db, $questionId, $revisionId);
            if ($kind === 'STRUCTURAL' && $policy === 'REANSWER') {
                $this->resetActiveAnswers($db, $questionId, $actor, $serverRevisions);
            } elseif (in_array($kind, ['KEY_WEIGHT', 'STRUCTURAL'], true)) {
                $this->recomputeActiveResponses($db, $questionId, $revisionId, $data, $config);
            }

            (new BankReadinessService())->validateLiveEdit($db, $bankId);

            (new AuditService())->log(
                'MANAGER',
                (int) ($actor['user_id'] ?? 0),
                'LIVE_EDIT_' . $kind,
                'SCORING',
                'Live Edit Soal #' . $questionId . ' revisi ' . $expected . ' → ' . $next . ': ' . $note,
                (string) ($actor['ip'] ?? ''),
                (string) ($actor['agent'] ?? ''),
                'soal',
                $questionId,
                ['revision_no' => $expected],
                ['revision_no' => $next, 'change_kind' => $kind, 'active_answer_policy' => $policy]
            );

            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Commit Live Edit gagal.');
            }

            return ['ok' => true, 'status' => 201, 'data' => [
                'bank_id' => $bankId,
                'question_id' => $questionId,
                'revision_id' => $revisionId,
                'revision_no' => $next,
                'change_kind' => $kind,
                'active_answer_policy' => $policy,
                'active_attempt_count' => $activeCount,
            ]];
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Live Edit Soal gagal: {message}', ['message' => $e->getMessage()]);
            return $this->error(409, 'STATE_CONFLICT', 'Revisi Live Edit belum dapat disimpan.');
        }
    }

    private function definition($db, array $revision): array
    {
        $id = (int) $revision['id'];
        $data = [
            'question_type' => (string) $revision['question_type'],
            'max_point' => (string) $revision['max_point'],
            'scoring_mode' => $revision['scoring_mode'],
            'short_answer_mode' => $revision['short_answer_mode'],
            'expected_numeric' => $revision['expected_numeric'],
            'numeric_tolerance' => $revision['numeric_tolerance'],
            'rubric_html' => $revision['rubric_html'],
            'options' => [],
            'pairs' => [],
            'accepted' => [],
        ];
        $data['options'] = $db->table('soal_opsi')
            ->select('option_key, is_correct, point_value, sort_order')
            ->where('soal_revision_id', $id)->orderBy('sort_order')->get()->getResultArray();
        $data['pairs'] = $db->table('soal_matching_pair')
            ->select('left_key, right_key, sort_order')
            ->where('soal_revision_id', $id)->orderBy('sort_order')->get()->getResultArray();
        $data['accepted'] = $db->table('soal_short_answer_text')
            ->select('accepted_value, normalized_value, sort_order')
            ->where('soal_revision_id', $id)->orderBy('sort_order')->get()->getResultArray();
        return $data;
    }

    private function shapeSignature(array $data): string
    {
        $type = (string) $data['question_type'];
        $shape = ['type' => $type];

        if (in_array($type, ['PG', 'PG_KOMPLEKS', 'PG_BERTINGKAT'], true)) {
            $keys = array_map(
                static fn(array $row): string => (string) ($row['option_key'] ?? ''),
                $data['options'] ?? []
            );
            sort($keys, SORT_STRING);
            $shape['option_keys'] = $keys;
        } elseif ($type === 'MATCHING') {
            $left = array_map(
                static fn(array $row): string => (string) ($row['left_key'] ?? ''),
                $data['pairs'] ?? []
            );
            $right = array_map(
                static fn(array $row): string => (string) ($row['right_key'] ?? ''),
                $data['pairs'] ?? []
            );
            sort($left, SORT_STRING);
            sort($right, SORT_STRING);
            $shape['left_keys'] = $left;
            $shape['right_keys'] = $right;
        } elseif ($type === 'ISIAN_SINGKAT') {
            $shape['short_answer_mode'] = (string) ($data['short_answer_mode'] ?? '');
        }

        return hash('sha256', json_encode($shape, JSON_UNESCAPED_SLASHES));
    }

    private function scoringSignature(array $data): string
    {
        $type = (string) $data['question_type'];
        $score = ['type' => $type, 'max_point' => (string) $data['max_point']];

        if (in_array($type, ['PG', 'PG_KOMPLEKS'], true)) {
            $correct = [];
            foreach ($data['options'] ?? [] as $row) {
                $correct[(string) ($row['option_key'] ?? '')] = (int) ($row['is_correct'] ?? 0);
            }
            ksort($correct, SORT_STRING);
            $score['correct'] = $correct;
        } elseif ($type === 'PG_BERTINGKAT') {
            $points = [];
            foreach ($data['options'] ?? [] as $row) {
                $points[(string) ($row['option_key'] ?? '')] = (string) ($row['point_value'] ?? '0');
            }
            ksort($points, SORT_STRING);
            $score['points'] = $points;
        } elseif ($type === 'MATCHING') {
            $mapping = [];
            foreach ($data['pairs'] ?? [] as $row) {
                $mapping[(string) ($row['left_key'] ?? '')] = (string) ($row['right_key'] ?? '');
            }
            ksort($mapping, SORT_STRING);
            $score['mapping'] = $mapping;
            $score['scoring_mode'] = (string) ($data['scoring_mode'] ?? '');
        } elseif ($type === 'ISIAN_SINGKAT') {
            $score['mode'] = (string) ($data['short_answer_mode'] ?? '');
            $score['expected_numeric'] = (string) ($data['expected_numeric'] ?? '');
            $score['numeric_tolerance'] = (string) ($data['numeric_tolerance'] ?? '');
            $accepted = array_map(
                static fn(array $row): string => (string) ($row['normalized_value'] ?? $row['accepted_value'] ?? ''),
                $data['accepted'] ?? []
            );
            sort($accepted, SORT_STRING);
            $score['accepted'] = $accepted;
        } elseif ($type === 'URAIAN') {
            $score['rubric'] = (string) ($data['rubric_html'] ?? '');
        }

        return hash('sha256', json_encode($score, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function configError(array $data, array $config): ?string
    {
        $type = (string) $data['question_type'];
        if (in_array($type, ['PG', 'PG_KOMPLEKS', 'PG_BERTINGKAT'], true)
            && count($data['options']) !== (int) $config['option_count']) {
            return 'Jumlah pilihan harus tetap sesuai Komposisi Bank (' . $config['option_count'] . ').';
        }
        if ($type === 'MATCHING') {
            if (count($data['pairs']) !== (int) $config['option_count']) {
                return 'Jumlah pasangan harus tetap sesuai Komposisi Bank (' . $config['option_count'] . ').';
            }
            if ((string) $data['scoring_mode'] !== (string) $config['scoring_mode']) {
                return 'Mode Menjodohkan harus tetap sesuai Komposisi Bank.';
            }
        }
        return null;
    }

    private function activeAnswersCompatible(
        $db,
        int $questionId,
        int $revisionId,
        array $data
    ): bool {
        $responses = $db->table('attempt_response AS ar')
            ->select('ar.answer_payload')
            ->join('attempt AS a', 'a.id = ar.attempt_id')
            ->join('prepared_assignment_item AS pai', 'pai.id = ar.prepared_assignment_item_id')
            ->where('pai.soal_id', $questionId)
            ->where('a.status', 'ACTIVE')
            ->get()->getResultArray();

        if (!$responses) {
            return true;
        }

        $item = [
            'soal_revision_id' => $revisionId,
            'question_type' => (string) $data['question_type'],
            'max_point' => (float) $data['max_point'],
            'scoring_mode' => $data['scoring_mode'] ?? null,
            'short_answer_mode' => $data['short_answer_mode'] ?? null,
            'expected_numeric' => $data['expected_numeric'] ?? null,
            'numeric_tolerance' => $data['numeric_tolerance'] ?? null,
        ];
        $answerService = new AcademicAnswerService();

        foreach ($responses as $response) {
            $payload = null;
            if ($response['answer_payload'] !== null && (string) $response['answer_payload'] !== '') {
                $decoded = json_decode((string) $response['answer_payload'], true);
                if (!is_array($decoded)) {
                    return false;
                }
                $payload = $decoded;
            }

            $validated = $answerService->validate($db, $item, $payload);
            if (!($validated['ok'] ?? false)) {
                return false;
            }
        }

        return true;
    }

    private function refreshAssignments($db, int $questionId, int $revisionId, array $data, string $kind): void
    {
        $items = $db->table('prepared_assignment_item AS pai')
            ->select('pai.id, pai.prepared_assignment_id, pai.option_order_json, pai.mapping_json')
            ->join('prepared_assignment AS pa', 'pa.id = pai.prepared_assignment_id')
            ->join('jadwal AS j', 'j.id = pa.generated_for_jadwal_id')
            ->where('pai.soal_id', $questionId)
            ->where('j.results_finalized_at', null)
            // Preserve historical assignments after their Attempt has finished.
            // Live edit still refreshes unused assignments and assignments with
            // an ACTIVE Attempt, but must not mutate a FINISHED Attempt's manifest.
            ->groupStart()
                ->where(
                    "(pa.used_at IS NULL AND NOT EXISTS (SELECT 1 FROM attempt historical_attempt "
                    . "WHERE historical_attempt.prepared_assignment_id = pa.id))",
                    null,
                    false
                )
                ->orWhere(
                    "EXISTS (SELECT 1 FROM attempt active_attempt "
                    . "WHERE active_attempt.prepared_assignment_id = pa.id "
                    . "AND active_attempt.status = 'ACTIVE')",
                    null,
                    false
                )
            ->groupEnd()
            ->get()->getResultArray();

        if ($kind === 'STRUCTURAL') {
            foreach ($items as $item) {
                $update = [];
                if (in_array($data['question_type'], ['PG', 'PG_KOMPLEKS', 'PG_BERTINGKAT'], true)) {
                    $keys = array_column($data['options'], 'option_key');
                    $order = json_decode((string) ($item['option_order_json'] ?? ''), true);
                    $order = is_array($order) ? array_values(array_intersect($order, $keys)) : [];
                    foreach ($keys as $key) if (!in_array($key, $order, true)) $order[] = $key;
                    $update['option_order_json'] = json_encode($order, JSON_UNESCAPED_SLASHES);
                } elseif ($data['question_type'] === 'MATCHING') {
                    $left = array_column($data['pairs'], 'left_key');
                    $right = array_column($data['pairs'], 'right_key');
                    $map = json_decode((string) ($item['mapping_json'] ?? ''), true);
                    $map = is_array($map) ? $map : [];
                    $leftOrder = is_array($map['left_order'] ?? null)
                        ? array_values(array_intersect($map['left_order'], $left)) : [];
                    $rightOrder = is_array($map['right_order'] ?? null)
                        ? array_values(array_intersect($map['right_order'], $right)) : [];
                    $leftAlias = is_array($map['left_alias'] ?? null) ? array_intersect_key($map['left_alias'], array_flip($left)) : [];
                    $rightAlias = is_array($map['right_alias'] ?? null) ? array_intersect_key($map['right_alias'], array_flip($right)) : [];
                    foreach ($left as $key) {
                        if (!in_array($key, $leftOrder, true)) $leftOrder[] = $key;
                        if (!isset($leftAlias[$key])) $leftAlias[$key] = 'L_' . bin2hex(random_bytes(8));
                    }
                    foreach ($right as $key) {
                        if (!in_array($key, $rightOrder, true)) $rightOrder[] = $key;
                        if (!isset($rightAlias[$key])) $rightAlias[$key] = 'R_' . bin2hex(random_bytes(8));
                    }
                    $update['mapping_json'] = json_encode([
                        'left_order' => $leftOrder,
                        'right_order' => $rightOrder,
                        'left_alias' => $leftAlias,
                        'right_alias' => $rightAlias,
                    ], JSON_UNESCAPED_SLASHES);
                }
                if ($update) $db->table('prepared_assignment_item')->where('id', (int) $item['id'])->update($update);
            }
        }

        // Pin the revision used by each unused or ACTIVE assignment. FINISHED
        // assignments are excluded by the query above and retain their historical
        // revision for manager finalization and result snapshots.
        foreach ($items as $item) {
            $db->table('prepared_assignment_item')->where('id', (int) $item['id'])->update([
                'soal_revision_id' => $revisionId,
            ]);
        }

        $mediaRows = $db->table('soal_revision_media AS srm')
            ->select('srm.media_asset_id, ma.media_kind')
            ->join('media_assets AS ma', 'ma.id = srm.media_asset_id')
            ->where('srm.soal_revision_id', $revisionId)
            ->get()->getResultArray();
        foreach ($items as $item) {
            $assignmentId = (int) $item['prepared_assignment_id'];
            foreach ($mediaRows as $media) {
                $exists = $db->table('prepared_assignment_media')
                    ->where('prepared_assignment_id', $assignmentId)
                    ->where('media_asset_id', (int) $media['media_asset_id'])
                    ->countAllResults() > 0;
                if ($exists) continue;
                $max = $db->table('prepared_assignment_media')->selectMax('prefetch_order', 'max_order')
                    ->where('prepared_assignment_id', $assignmentId)->get()->getRowArray();
                $db->table('prepared_assignment_media')->insert([
                    'prepared_assignment_id' => $assignmentId,
                    'media_asset_id' => (int) $media['media_asset_id'],
                    'is_critical' => $media['media_kind'] === 'IMAGE' ? 1 : 0,
                    'prefetch_order' => ((int) ($max['max_order'] ?? 0)) + 1,
                ]);
            }
        }
    }

    private function recomputeActiveResponses(
        $db,
        int $questionId,
        int $revisionId,
        array $data,
        array $config
    ): void {
        $responses = $db->table('attempt_response AS ar')
            ->select('ar.id, ar.answer_payload, ar.manual_score')
            ->join('attempt AS a', 'a.id = ar.attempt_id')
            ->join('prepared_assignment_item AS pai', 'pai.id = ar.prepared_assignment_item_id')
            ->where('pai.soal_id', $questionId)
            ->where('a.status', 'ACTIVE')
            ->get()->getResultArray();

        if (!$responses) {
            return;
        }

        $item = [
            'soal_revision_id' => $revisionId,
            'question_type' => (string) $data['question_type'],
            'max_point' => (float) $data['max_point'],
            'scoring_mode' => $config['scoring_mode'] ?? ($data['scoring_mode'] ?? null),
            'short_answer_mode' => $data['short_answer_mode'] ?? null,
            'expected_numeric' => $data['expected_numeric'] ?? null,
            'numeric_tolerance' => $data['numeric_tolerance'] ?? null,
        ];

        $answerService = new AcademicAnswerService();

        foreach ($responses as $response) {
            $payload = null;
            if ($response['answer_payload'] !== null && (string) $response['answer_payload'] !== '') {
                $decoded = json_decode((string) $response['answer_payload'], true);
                $payload = is_array($decoded) ? $decoded : null;
            }

            $validated = $answerService->validate($db, $item, $payload);
            $manual = $response['manual_score'] === null ? null : (float) $response['manual_score'];

            if (!($validated['ok'] ?? false)) {
                $auto = null;
                $effective = $manual ?? 0.0;
                $state = $manual === null ? 'NEEDS_REVIEW' : 'MANUAL';
            } else {
                $auto = $validated['auto_score'] === null ? null : (float) $validated['auto_score'];
                $effective = $manual !== null ? $manual : (float) ($auto ?? 0.0);
                $state = $manual !== null ? 'MANUAL' : (string) $validated['scoring_state'];
            }

            $effective = max(0.0, min((float) $data['max_point'], $effective));

            $db->table('attempt_response')->where('id', (int) $response['id'])->update([
                'auto_score' => $auto,
                'effective_score' => $effective,
                'scoring_state' => $state,
            ]);
        }
    }

    /**
     * Serialize this Live Edit against manager result finalization.
     * Lock root schedules first, then their susulan schedules, matching
     * ResultFinalizationService's lock order.
     */
    private function lockRelatedResultSchedules($db, int $questionId): void
    {
        $roots = $db->query(
            'SELECT DISTINCT COALESCE(j.parent_jadwal_id, j.id) AS root_id
             FROM prepared_assignment_item AS pai
             INNER JOIN prepared_assignment AS pa ON pa.id = pai.prepared_assignment_id
             INNER JOIN jadwal AS j ON j.id = pa.generated_for_jadwal_id
             WHERE pai.soal_id = ?
             ORDER BY root_id ASC',
            [$questionId]
        )->getResultArray();

        $rootIds = array_values(array_unique(array_map(
            static fn(array $row): int => (int) $row['root_id'],
            $roots
        )));
        if (!$rootIds) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($rootIds), '?'));
        $db->query(
            'SELECT id FROM jadwal WHERE id IN (' . $placeholders . ') ORDER BY id ASC FOR UPDATE',
            $rootIds
        )->getResultArray();
        $db->query(
            'SELECT id FROM jadwal WHERE parent_jadwal_id IN (' . $placeholders . ') ORDER BY id ASC FOR UPDATE',
            $rootIds
        )->getResultArray();
    }

    /**
     * Lock every currently ACTIVE Attempt that contains this question.
     * The stable ascending order reduces deadlocks when multiple Live Edits
     * touch overlapping participant Attempts.
     */
    private function lockActiveAttempts($db, int $questionId): array
    {
        $rows = $db->query(
            'SELECT a.id
             FROM attempt AS a
             WHERE a.status = ?
               AND EXISTS (
                   SELECT 1 FROM prepared_assignment_item AS pai
                   WHERE pai.prepared_assignment_id = a.prepared_assignment_id
                     AND pai.soal_id = ?
               )
             ORDER BY a.id ASC
             FOR UPDATE',
            ['ACTIVE', $questionId]
        )->getResultArray();

        return array_values(array_map(
            static fn(array $row): int => (int) $row['id'],
            $rows
        ));
    }

    private function touchActiveAttempts($db, int $questionId, int $revisionId): array
    {
        $rows = $db->table('attempt AS a')
            ->select('a.id AS attempt_id, a.prepared_assignment_id, a.server_sync_revision, pai.id AS assignment_item_id', false)
            ->join('prepared_assignment_item AS pai', 'pai.prepared_assignment_id = a.prepared_assignment_id')
            ->where('pai.soal_id', $questionId)
            ->where('a.status', 'ACTIVE')
            ->orderBy('a.id', 'ASC')->orderBy('pai.id', 'ASC')
            ->get()->getResultArray();

        $byAttempt = [];
        foreach ($rows as $row) {
            $attemptId = (int) $row['attempt_id'];
            if (!isset($byAttempt[$attemptId])) {
                $byAttempt[$attemptId] = [
                    'server_sync_revision' => (int) $row['server_sync_revision'] + 1,
                    'items' => [],
                ];
            }
            $byAttempt[$attemptId]['items'][] = (int) $row['assignment_item_id'];
        }

        $result = [];
        foreach ($byAttempt as $attemptId => $entry) {
            $next = (int) $entry['server_sync_revision'];
            $db->table('attempt')->where('id', (int) $attemptId)->update([
                'server_sync_revision' => $next,
                'last_sync_at' => date('Y-m-d H:i:s'),
            ]);

            foreach ($entry['items'] as $assignmentItemId) {
                $db->table('attempt_live_edit_revision')->insert([
                    'attempt_id' => (int) $attemptId,
                    'prepared_assignment_item_id' => $assignmentItemId,
                    'soal_revision_id' => $revisionId,
                    'server_sync_revision' => $next,
                ]);
            }
            $result[(int) $attemptId] = $next;
        }
        return $result;
    }

    private function resetActiveAnswers($db, int $questionId, array $actor, array $serverRevisions): void
    {
        // Create a server-side reset marker even when the participant's latest
        // answer is still only in the browser queue. The marker prevents that
        // pre-REANSWER mutation from being accepted as a fresh answer afterward.
        $responses = $db->table('attempt AS a')
            ->select('a.id AS attempt_id, pai.id AS assignment_item_id, ar.id, ar.answer_payload, '
                . 'ar.auto_score, ar.manual_score, ar.effective_score, ar.scoring_state')
            ->join('prepared_assignment_item AS pai', 'pai.prepared_assignment_id = a.prepared_assignment_id')
            ->join(
                'attempt_response AS ar',
                'ar.attempt_id = a.id AND ar.prepared_assignment_item_id = pai.id',
                'left',
                false
            )
            ->where('pai.soal_id', $questionId)
            ->where('a.status', 'ACTIVE')
            ->orderBy('a.id', 'ASC')
            ->get()->getResultArray();

        foreach ($responses as $row) {
            $attemptId = (int) $row['attempt_id'];
            $nextServer = (int) ($serverRevisions[$attemptId] ?? 0);
            $resetValues = [
                'answer_payload' => null,
                'client_revision' => 0,
                'server_revision' => $nextServer,
                'client_elapsed_ms' => null,
                'answered_at_client' => null,
                'received_at' => date('Y-m-d H:i:s'),
                'is_flagged' => 0,
                'auto_score' => null,
                'manual_score' => null,
                'effective_score' => null,
                'scoring_state' => 'PENDING',
                'last_mutation_id' => null,
            ];

            if ($row['id'] === null) {
                $db->table('attempt_response')->insert([
                    'attempt_id' => $attemptId,
                    'prepared_assignment_item_id' => (int) $row['assignment_item_id'],
                ] + $resetValues);
                continue;
            }

            (new AuditService())->log(
                'MANAGER',
                (int) ($actor['user_id'] ?? 0),
                'LIVE_EDIT_REANSWER_RESET',
                'SCORING',
                'Jawaban lama disimpan di audit sebelum reanswer response #' . $row['id'],
                (string) ($actor['ip'] ?? ''),
                (string) ($actor['agent'] ?? ''),
                'attempt_response',
                (int) $row['id'],
                [
                    'answer_payload' => $row['answer_payload'],
                    'auto_score' => $row['auto_score'],
                    'manual_score' => $row['manual_score'],
                    'effective_score' => $row['effective_score'],
                    'scoring_state' => $row['scoring_state'],
                ],
                ['answer_payload' => null, 'scoring_state' => 'PENDING']
            );

            $db->table('attempt_response')->where('id', (int) $row['id'])->update($resetValues);
        }
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}

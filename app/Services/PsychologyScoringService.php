<?php

namespace App\Services;

class PsychologyScoringService
{
    public function snapshot($db, array $attempt, bool $lock = false): array
    {
        $assignmentId = (int) $attempt['prepared_assignment_id'];
        $assignment = $db->table('prepared_assignment')
            ->where('id', $assignmentId)->get()->getRowArray();
        $versionId = (int) ($assignment['psych_instrument_version_id'] ?? 0);
        if ($versionId < 1) throw new \RuntimeException('Psychology assignment has no immutable instrument version.');

        $version = $db->table('psych_instrument_version AS v')
            ->select('v.*, i.nama AS instrument_name')
            ->join('psych_instrument AS i', 'i.id = v.psych_instrument_id')
            ->where('v.id', $versionId)->get()->getRowArray();
        if ($version === null || trim((string) $version['fingerprint']) === '')
            throw new \RuntimeException('Psychology instrument version fingerprint is missing.');

        $rows = $db->table('prepared_assignment_item AS pai')
            ->select('pai.id AS item_id, pai.sequence_no, pai.psych_item_revision_id, pai.metadata_json, '
                . 'pir.item_type, pir.reverse_scoring, ar.answer_payload, ar.auto_score, ar.manual_score, '
                . 'ar.effective_score, ar.scoring_state')
            ->join('psych_item_revision AS pir', 'pir.id = pai.psych_item_revision_id')
            ->join('attempt_response AS ar', 'ar.prepared_assignment_item_id = pai.id AND ar.attempt_id = ' . (int) $attempt['id'], 'left', false)
            ->where('pai.prepared_assignment_id', $assignmentId)
            ->where('pai.psych_item_id IS NOT NULL', null, false)
            ->orderBy('pai.sequence_no', 'ASC')->get()->getResultArray();

        $dimensions = $db->table('psych_version_dimension AS vd')
            ->select('d.id, COALESCE(vd.dimension_code_snapshot, d.code) AS code, '
                . 'COALESCE(vd.dimension_name_snapshot, d.name) AS name, vd.sort_order', false)
            ->join('psych_dimension AS d', 'd.id = vd.psych_dimension_id')
            ->where('vd.psych_instrument_version_id', $versionId)
            ->orderBy('vd.sort_order', 'ASC')->get()->getResultArray();
        $dimensionScores = [];
        foreach ($dimensions as $dimension) {
            $dimensionScores[(int) $dimension['id']] = [
                'psych_dimension_id' => (int) $dimension['id'],
                'code' => (string) $dimension['code'],
                'name' => (string) $dimension['name'],
                'raw_score' => 0.0,
                'normalized_score' => null,
                'category' => null,
                'interpretation' => null,
                'sort_order' => (int) $dimension['sort_order'],
            ];
        }

        $items = []; $total = 0.0; $complete = true; $writtenCount = 0; $writtenPending = 0; $manualPending = 0;
        foreach ($rows as $row) {
            $meta = json_decode((string) ($row['metadata_json'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            $mode = (string) ($meta['response_mode'] ?? '');
            $answer = $row['answer_payload'] === null ? null : json_decode((string) $row['answer_payload'], true);
            $raw = 0.0; $state = 'AUTO';
            if ($mode === 'TEXT') {
                $writtenCount++;
                $textValue = is_array($answer) ? trim((string) ($answer['text'] ?? '')) : '';
                if ($textValue === '') {
                    $raw = 0.0;
                    $state = 'AUTO_ZERO';
                    $total += 0.0;
                } else {
                    $score = $row['effective_score'] !== null ? (float) $row['effective_score'] : null;
                    if ($score === null) {
                        $complete = false; $writtenPending++; $manualPending++;
                        $state = 'PENDING_MANUAL';
                    } else {
                        $raw = $score; $total += $score;
                        foreach (($meta['dimension_map'] ?? []) as $mapping) {
                            $dimensionId = (int) ($mapping['psych_dimension_id'] ?? 0);
                            $weight = (float) ($mapping['weight_percent'] ?? 0);
                            if (isset($dimensionScores[$dimensionId])) {
                                $dimensionScores[$dimensionId]['raw_score'] += $score * $weight / 100;
                            }
                        }
                        $state = 'MANUAL_COMPLETE';
                    }
                }
            } else {
                $selected = [];
                if (is_array($answer)) {
                    $value = $answer['selected'] ?? null;
                    $selected = is_array($value) ? array_map('strval', $value)
                        : (is_string($value) && $value !== '' ? [$value] : []);
                }
                $most = is_array($answer) ? (string) ($answer['most'] ?? '') : '';
                $least = is_array($answer) ? (string) ($answer['least'] ?? '') : '';
                $hasResponse = $mode === 'MOST_LEAST'
                    ? ($most !== '' && $least !== '' && $most !== $least)
                    : (bool) $selected;
                if (!$hasResponse) {
                    $raw = 0.0;
                    $state = 'AUTO_ZERO';
                } elseif ((string) $version['scoring_model'] === 'MANUAL') {
                    if ($row['effective_score'] === null) {
                        $complete = false; $manualPending++;
                        $state = 'PENDING_MANUAL';
                    } else {
                        $raw = (float) $row['effective_score'];
                        foreach (($meta['dimension_map'] ?? []) as $mapping) {
                            $dimensionId = (int) ($mapping['psych_dimension_id'] ?? 0);
                            $weight = (float) ($mapping['weight_percent'] ?? 0);
                            if (isset($dimensionScores[$dimensionId])) {
                                $dimensionScores[$dimensionId]['raw_score'] += $raw * $weight / 100;
                            }
                        }
                        $state = 'MANUAL_COMPLETE';
                    }
                } else {
                    $lookupKeys = $mode === 'MOST_LEAST' ? [$most, $least] : $selected;
                    $matrix = $db->table('psych_scoring_matrix AS sm')
                        ->select('sm.psych_dimension_id, sm.points, sm.response_role, o.option_key')
                        ->join('psych_option AS o', 'o.id = sm.psych_option_id')
                        ->where('sm.psych_item_revision_id', (int) $row['psych_item_revision_id'])
                        ->whereIn('o.option_key', $lookupKeys)->get()->getResultArray();
                    foreach ($matrix as $entry) {
                        $applies = $mode === 'MOST_LEAST'
                            ? (($entry['response_role'] === 'MOST' && $entry['option_key'] === $most)
                                || ($entry['response_role'] === 'LEAST' && $entry['option_key'] === $least))
                            : ($entry['response_role'] !== 'IGNORE');
                        if (!$applies) continue;
                        $dimensionId = (int) $entry['psych_dimension_id'];
                        if (isset($dimensionScores[$dimensionId]))
                            $dimensionScores[$dimensionId]['raw_score'] += (float) $entry['points'];
                        $raw += (float) $entry['points'];
                    }
                }
                $total += $raw;
            }
            $items[] = [
                'item_id' => (int) $row['item_id'],
                'question_type' => 'PSYCHOLOGY_' . (string) ($meta['section_type'] ?? 'ITEM'),
                'raw_score' => $state === 'PENDING_MANUAL' ? null : $raw,
                'max_point' => (float) ($meta['max_point'] ?? 1),
                'weight_percent' => null,
                'weighted_score' => $state === 'PENDING_MANUAL' ? null : $raw,
                'scoring_state' => $state,
                'scoring_revision_id' => (int) $row['psych_item_revision_id'],
                'voided' => 0,
            ];
        }

        $dimensionResults = array_values($dimensionScores);
        $payload = [
            'domain' => 'PSYCHOLOGY',
            'instrument_name' => (string) $version['instrument_name'],
            'instrument_version_id' => $versionId,
            'instrument_version' => (string) $version['version_label'],
            'instrument_fingerprint' => (string) $version['fingerprint'],
            'total_raw_score' => $complete ? $total : null,
            'written_item_count' => $writtenCount,
            'written_pending_count' => $writtenPending,
            'manual_pending_count' => $manualPending,
            'norm_status' => 'NOT_APPLIED',
            'dimensions' => $dimensionResults,
        ];

        return [
            'click_score' => null,
            'typed_score' => null,
            'final_score' => $complete ? $total : null,
            'scoring_status' => $complete ? 'COMPLETE' : 'IN_PROCESS',
            'payload' => $payload,
            'items' => $items,
            'dimensions' => $dimensionResults,
        ];
    }
}

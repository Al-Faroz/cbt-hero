<?php

namespace App\Services;

/**
 * Psychology scoring is calculated only from the immutable prepared assignment
 * and the exact item revisions captured by that assignment.
 */
class PsychologyScoringService
{
    public function snapshot($db, array $attempt, bool $lock = false): array
    {
        $assignmentId = (int) ($attempt['prepared_assignment_id'] ?? 0);
        $assignment = $db->table('prepared_assignment')->where('id', $assignmentId)->get()->getRowArray();
        $versionId = (int) ($assignment['psych_instrument_version_id'] ?? 0);
        if ($versionId < 1) throw new \RuntimeException('Psychology assignment has no immutable instrument version.');

        $version = $db->table('psych_instrument_version AS v')
            ->select('v.*, i.nama AS instrument_name')
            ->join('psych_instrument AS i', 'i.id = v.psych_instrument_id')
            ->where('v.id', $versionId)->get()->getRowArray();
        if ($version === null || trim((string) ($version['fingerprint'] ?? '')) === '') {
            throw new \RuntimeException('Psychology instrument version fingerprint is missing.');
        }
        $config = json_decode((string) ($version['config_json'] ?? ''), true);
        $config = is_array($config) ? $config : [];
        $normalization = is_array($config['scoring']['normalization'] ?? null)
            ? $config['scoring']['normalization'] : [];
        $normalizationFormula = strtoupper((string) ($normalization['formula'] ?? ''));

        $rows = $db->table('prepared_assignment_item AS pai')
            ->select('pai.id AS item_id, pai.sequence_no, pai.psych_item_revision_id, pai.metadata_json, '
                . 'pir.item_type, pir.reverse_scoring, ar.answer_payload, ar.effective_score, ar.scoring_state')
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
        $dimensionMaxima = [];
        foreach ($dimensions as $dimension) {
            $id = (int) $dimension['id'];
            $dimensionScores[$id] = [
                'psych_dimension_id' => $id, 'code' => (string) $dimension['code'],
                'name' => (string) $dimension['name'], 'raw_score' => 0.0,
                'normalized_score' => null, 'category' => null, 'interpretation' => null,
                'sort_order' => (int) $dimension['sort_order'],
            ];
            $dimensionMaxima[$id] = 0.0;
        }

        $items = [];
        $total = 0.0;
        $totalMaximum = 0.0;
        $complete = true;
        $writtenCount = 0;
        $writtenPending = 0;
        $manualPending = 0;
        $itemCount = 0;

        foreach ($rows as $row) {
            $itemCount++;
            $meta = json_decode((string) ($row['metadata_json'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            $mode = strtoupper((string) ($meta['response_mode'] ?? ''));
            $maxPoint = (float) ($meta['max_point'] ?? 1);
            if (!is_finite($maxPoint) || $maxPoint < 0) {
                throw new \RuntimeException('Invalid maximum point on Psychology item #' . (int) $row['item_id']);
            }
            $totalMaximum += $maxPoint;
            $answer = $row['answer_payload'] === null ? null : json_decode((string) $row['answer_payload'], true);
            if ($answer !== null && !is_array($answer)) {
                throw new \RuntimeException('Malformed answer payload on Psychology item #' . (int) $row['item_id']);
            }
            $raw = 0.0;
            $state = 'AUTO';
            if ($mode === 'TEXT' || (string) $version['scoring_model'] === 'MANUAL') {
                $this->allocateManualMaximum($dimensionMaxima, $meta, $maxPoint);
            }

            if ($mode === 'TEXT') {
                $writtenCount++;
                $text = is_array($answer) ? trim((string) ($answer['text'] ?? '')) : '';
                if ($text === '') {
                    $state = 'AUTO_ZERO';
                } else {
                    $score = $row['effective_score'] !== null ? (float) $row['effective_score'] : null;
                    if ($score === null) {
                        $complete = false; $writtenPending++; $manualPending++;
                        $state = 'PENDING_MANUAL';
                    } else {
                        if (!is_finite($score) || $score < 0 || $score > $maxPoint + 0.0001) {
                            throw new \RuntimeException('Manual score outside item maximum on Psychology item #' . (int) $row['item_id']);
                        }
                        $raw = $score;
                        $this->allocateManualScore($dimensionScores, $dimensionMaxima, $meta, $score, $maxPoint);
                        $state = 'MANUAL_COMPLETE';
                    }
                }
            } elseif ((string) $version['scoring_model'] === 'MANUAL') {
                $selected = $this->selectedKeys($answer);
                if (!$selected) {
                    $state = 'AUTO_ZERO';
                } elseif ($row['effective_score'] === null) {
                    $complete = false; $manualPending++;
                    $state = 'PENDING_MANUAL';
                } else {
                    $score = (float) $row['effective_score'];
                    if (!is_finite($score) || $score < 0 || $score > $maxPoint + 0.0001) {
                        throw new \RuntimeException('Manual score outside item maximum on Psychology item #' . (int) $row['item_id']);
                    }
                    $raw = $score;
                    $this->allocateManualScore($dimensionScores, $dimensionMaxima, $meta, $score, $maxPoint);
                    $state = 'MANUAL_COMPLETE';
                }
            } else {
                [$itemRaw, $itemDimensions, $itemDimensionMaxima] = $this->scoreMatrixItem(
                    $db, $row, $answer, $mode, $maxPoint, array_keys($dimensionScores)
                );
                $raw = $itemRaw;
                if (strtoupper((string) ($row['item_type'] ?? '')) === 'MOST_LEAST'
                    && is_array($answer)
                    && (($answer['most'] ?? null) === null || ($answer['least'] ?? null) === null)
                    && (($answer['most'] ?? null) !== null || ($answer['least'] ?? null) !== null)) {
                    // A one-sided Most/Least pair is a draft, not a completed zero-score response.
                    // Keep its current raw contribution at zero but block the official total.
                    $complete = false;
                }
                foreach ($itemDimensions as $dimensionId => $score) {
                    if (!isset($dimensionScores[$dimensionId])) {
                        throw new \RuntimeException('Scoring matrix references a dimension outside the immutable version.');
                    }
                    $dimensionScores[$dimensionId]['raw_score'] += $score;
                }
                foreach ($itemDimensionMaxima as $dimensionId => $maximum) {
                    if (isset($dimensionMaxima[$dimensionId])) $dimensionMaxima[$dimensionId] += $maximum;
                }
                if ($raw > $maxPoint + 0.0001) {
                    throw new \RuntimeException('Matrix score exceeds Max Point on Psychology item #' . (int) $row['item_id']);
                }
            }

            $total += $raw;
            $items[] = [
                'item_id' => (int) $row['item_id'],
                'question_type' => 'PSYCHOLOGY_' . (string) ($meta['section_type'] ?? 'ITEM'),
                'raw_score' => $state === 'PENDING_MANUAL' ? null : $raw,
                'max_point' => $maxPoint, 'weight_percent' => null,
                'weighted_score' => $state === 'PENDING_MANUAL' ? null : $raw,
                'scoring_state' => $state,
                'scoring_revision_id' => (int) $row['psych_item_revision_id'], 'voided' => 0,
            ];
        }

        if ($itemCount === 0) throw new \RuntimeException('Psychology assignment contains no instrument items.');

        $this->assertSnapshotScoreBounds($total, $totalMaximum, $dimensionScores, $dimensionMaxima);

        $populationKey = trim((string) ($assignment['psych_population_key_snapshot'] ?? ''));
        $totalNorm = null;
        $normMatches = 0;
        $normExpected = 0;
        if ($complete && $populationKey !== '') {
            if ($this->hasNormScope($db, $versionId, null, $populationKey)) {
                $normExpected++;
                $totalNorm = $this->findNorm($db, $versionId, null, $populationKey, $total);
                if ($totalNorm !== null) $normMatches++;
            }
            foreach ($dimensionScores as $dimensionId => &$dimension) {
                if (!$this->hasNormScope($db, $versionId, (int) $dimensionId, $populationKey)) continue;
                $normExpected++;
                $matched = $this->findNorm($db, $versionId, (int) $dimensionId, $populationKey, (float) $dimension['raw_score']);
                if ($matched !== null) {
                    $dimension['category'] = (string) $matched['category'];
                    $dimension['interpretation'] = (string) ($matched['interpretation'] ?? '');
                    $dimension['norm_id'] = (int) $matched['id'];
                    $normMatches++;
                }
            }
            unset($dimension);
        }

        $normalizationStatus = 'NOT_CONFIGURED';
        $totalNormalized = null;
        if ($normalizationFormula !== '') {
            if ($normalizationFormula !== 'PERCENT_OF_MAX') {
                $normalizationStatus = 'UNSUPPORTED_FORMULA';
            } elseif (!$complete) {
                $normalizationStatus = 'PENDING_SCORING';
            } elseif ($totalMaximum <= 0) {
                $normalizationStatus = 'INVALID_MAXIMUM';
            } else {
                $totalNormalized = round(($total / $totalMaximum) * 100, 4);
                if (!is_finite($totalNormalized) || $totalNormalized < 0 || $totalNormalized > 100.0001) {
                    throw new \RuntimeException('Total normalization is outside 0–100.');
                }
                $normalizationStatus = 'APPLIED';
                foreach ($dimensionScores as $dimensionId => &$dimension) {
                    $maximum = (float) ($dimensionMaxima[$dimensionId] ?? 0);
                    if ($maximum > 0) {
                        $dimension['normalized_score'] = round(((float) $dimension['raw_score'] / $maximum) * 100, 4);
                        if (!is_finite($dimension['normalized_score']) || $dimension['normalized_score'] < 0
                            || $dimension['normalized_score'] > 100.0001) {
                            throw new \RuntimeException('Dimension normalization is outside 0–100.');
                        }
                    }
                }
                unset($dimension);
            }
        }

        if (!$complete) $normStatus = 'PENDING_SCORING';
        elseif ($populationKey === '') $normStatus = 'POPULATION_KEY_MISSING';
        elseif ($normExpected === 0 || $normMatches === 0) $normStatus = 'NO_MATCH';
        elseif ($normMatches < $normExpected) $normStatus = 'PARTIAL';
        else $normStatus = 'APPLIED';

        $dimensionResults = array_values($dimensionScores);
        $payload = [
            'domain' => 'PSYCHOLOGY', 'instrument_name' => (string) $version['instrument_name'],
            'instrument_version_id' => $versionId, 'instrument_version' => (string) $version['version_label'],
            'instrument_fingerprint' => (string) $version['fingerprint'],
            'scoring_config_snapshot' => $config,
            'population_key_snapshot' => $populationKey !== '' ? $populationKey : null,
            'total_raw_score' => $complete ? $total : null,
            'total_max_score' => $totalMaximum,
            'total_normalized_score' => $totalNormalized,
            'normalization_formula' => $normalizationFormula !== '' ? $normalizationFormula : null,
            'normalization_status' => $normalizationStatus,
            'total_norm' => $totalNorm === null ? null : [
                'norm_id' => (int) $totalNorm['id'], 'population_key' => $populationKey,
                'category' => (string) $totalNorm['category'],
                'interpretation' => (string) ($totalNorm['interpretation'] ?? ''),
                'score_scale' => 'RAW',
            ],
            'written_item_count' => $writtenCount, 'written_pending_count' => $writtenPending,
            'manual_pending_count' => $manualPending, 'norm_status' => $normStatus,
            'norm_policy' => 'EXACT_POPULATION_KEY_ONLY', 'dimensions' => $dimensionResults,
        ];

        return [
            'click_score' => null, 'typed_score' => null,
            'final_score' => $complete ? $total : null,
            'scoring_status' => $complete ? 'COMPLETE' : 'IN_PROCESS',
            'payload' => $payload, 'items' => $items, 'dimensions' => $dimensionResults,
        ];
    }

    /**
     * Enforce the same theoretical score bounds at snapshot level for every
     * scoring model, after all item contributions have been accumulated.
     */
    private function assertSnapshotScoreBounds(
        float $total,
        float $totalMaximum,
        array $dimensionScores,
        array $dimensionMaxima
    ): void {
        $tolerance = 0.0001;
        if (!is_finite($total) || !is_finite($totalMaximum)
            || $total < -$tolerance || $totalMaximum < 0
            || $total > $totalMaximum + $tolerance) {
            throw new \RuntimeException('Psychology total score is outside its theoretical maximum.');
        }

        $dimensionTotal = 0.0;
        foreach ($dimensionScores as $dimensionId => $dimension) {
            $raw = (float) ($dimension['raw_score'] ?? NAN);
            $maximum = (float) ($dimensionMaxima[$dimensionId] ?? NAN);
            if (!is_finite($raw) || !is_finite($maximum)
                || $raw < -$tolerance || $maximum < 0
                || $raw > $maximum + $tolerance) {
                throw new \RuntimeException(
                    'Psychology dimension #' . (int) $dimensionId . ' is outside its theoretical maximum.'
                );
            }
            $dimensionTotal += $raw;
        }

        if (!is_finite($dimensionTotal) || abs($dimensionTotal - $total) > $tolerance) {
            throw new \RuntimeException('Psychology dimension scores do not reconcile with the total score.');
        }
    }

    private function scoreMatrixItem(
        $db, array $row, ?array $answer, string $mode, float $maxPoint, array $expectedDimensionIds
    ): array
    {
        if (strtoupper((string) ($row['item_type'] ?? '')) === 'MOST_LEAST') {
            return $this->scoreMostLeastSnapshot($db, $row, $answer, $maxPoint, $expectedDimensionIds);
        }
        $revisionId = (int) $row['psych_item_revision_id'];
        $optionRows = $db->table('psych_option')->select('id, option_key')
            ->where('psych_item_revision_id', $revisionId)->get()->getResultArray();
        $optionByKey = [];
        foreach ($optionRows as $option) $optionByKey[(string) $option['option_key']] = (int) $option['id'];
        $selected = $this->selectedKeys($answer);
        if (count($selected) !== count(array_unique($selected))) {
            throw new \RuntimeException('Duplicate selected option on Psychology item #' . (int) $row['item_id']);
        }
        foreach ($selected as $key) {
            if (!isset($optionByKey[$key])) {
                throw new \RuntimeException('Unknown selected option on Psychology item #' . (int) $row['item_id']);
            }
        }
        if ($mode === 'SINGLE_CHOICE' && count($selected) > 1) {
            throw new \RuntimeException('SINGLE_CHOICE item has multiple selected options #' . (int) $row['item_id']);
        }
        if (!in_array($mode, ['SINGLE_CHOICE', 'MULTIPLE_CHOICE'], true)) {
            throw new \RuntimeException('Unsupported objective response mode on Psychology item #' . (int) $row['item_id']);
        }

        $matrix = $db->table('psych_scoring_matrix AS sm')
            ->select('sm.psych_option_id, sm.psych_dimension_id, sm.points, sm.response_role, o.option_key')
            ->join('psych_option AS o', 'o.id = sm.psych_option_id')
            ->where('sm.psych_item_revision_id', $revisionId)->get()->getResultArray();
        $matrixByOption = [];
        $seenTuples = [];
        $hasReverseRole = false;
        foreach ($matrix as $entry) {
            $key = (string) $entry['option_key'];
            $dimensionId = (int) $entry['psych_dimension_id'];
            $role = strtoupper((string) $entry['response_role']);
            $points = (float) $entry['points'];
            if (!isset($optionByKey[$key]) || !in_array($dimensionId, $expectedDimensionIds, true)
                || !in_array($role, ['SELECT', 'REVERSE', 'IGNORE'], true)
                || !is_finite($points) || $points < 0) {
                throw new \RuntimeException('Invalid scoring matrix row on Psychology item #' . (int) $row['item_id']);
            }
            $tuple = $key . ':' . $dimensionId;
            if (isset($seenTuples[$tuple])) throw new \RuntimeException('Duplicate scoring matrix tuple.');
            $seenTuples[$tuple] = true;
            if ($role === 'REVERSE') $hasReverseRole = true;
            $matrixByOption[$key][$dimensionId] = ['dimension_id' => $dimensionId, 'points' => $points, 'role' => $role];
        }
        if ($hasReverseRole && ($mode !== 'SINGLE_CHOICE' || (int) ($row['reverse_scoring'] ?? 0) === 1)) {
            throw new \RuntimeException('Invalid combined or unsupported reverse scoring.');
        }
        foreach ($optionByKey as $key => $_) {
            foreach ($expectedDimensionIds as $dimensionId) {
                if (!isset($matrixByOption[$key][$dimensionId])) {
                    throw new \RuntimeException('Scoring matrix option/dimension grid is incomplete.');
                }
            }
        }

        $dimensionMaxima = [];
        foreach ($matrixByOption as $byDimension) {
            foreach ($byDimension as $dimensionId => $entry) {
                if ($entry['role'] !== 'SELECT') continue;
                $points = (float) $entry['points'];
                if ($mode === 'SINGLE_CHOICE') {
                    $dimensionMaxima[$dimensionId] = max((float) ($dimensionMaxima[$dimensionId] ?? 0), $points);
                } else {
                    $dimensionMaxima[$dimensionId] = (float) ($dimensionMaxima[$dimensionId] ?? 0) + $points;
                }
            }
        }

        $optionTotals = [];
        foreach ($matrixByOption as $key => $byDimension) {
            $optionTotal = 0.0;
            foreach ($byDimension as $dimensionId => $entry) {
                if ($entry['role'] === 'IGNORE') continue;
                $points = (float) $entry['points'];
                if ($entry['role'] === 'REVERSE') {
                    $points = max(0.0, (float) ($dimensionMaxima[$dimensionId] ?? 0) - $points);
                }
                $optionTotal += $points;
            }
            $optionTotals[$key] = $optionTotal;
        }
        if ($mode === 'SINGLE_CHOICE') {
            $theoreticalMaximum = (int) ($row['reverse_scoring'] ?? 0) === 1
                ? max(0.0, array_sum($dimensionMaxima) - min($optionTotals))
                : max($optionTotals);
        } else {
            $theoreticalMaximum = array_sum(array_map(
                static fn(float $score): float => max(0.0, $score),
                array_values($optionTotals)
            ));
        }
        if (abs($theoreticalMaximum - $maxPoint) > 0.0001) {
            throw new \RuntimeException('Matrix Max Point does not match its theoretical maximum on Psychology item #' . (int) $row['item_id']);
        }

        $dimensionScores = [];
        foreach ($selected as $key) {
            foreach ($matrixByOption[$key] as $entry) {
                if ($entry['role'] === 'IGNORE') continue;
                $dimensionId = (int) $entry['dimension_id'];
                $points = (float) $entry['points'];
                if ($entry['role'] === 'REVERSE') {
                    if ($mode !== 'SINGLE_CHOICE') {
                        throw new \RuntimeException('REVERSE option role is supported only for SINGLE_CHOICE items.');
                    }
                    $points = max(0.0, (float) ($dimensionMaxima[$dimensionId] ?? 0) - $points);
                }
                $dimensionScores[$dimensionId] = (float) ($dimensionScores[$dimensionId] ?? 0) + $points;
            }
        }

        if ($selected && (int) ($row['reverse_scoring'] ?? 0) === 1) {
            if ($mode !== 'SINGLE_CHOICE') {
                throw new \RuntimeException('Item-level reverse scoring is supported only for SINGLE_CHOICE items.');
            }
            foreach ($dimensionMaxima as $dimensionId => $maximum) {
                $dimensionScores[$dimensionId] = max(0.0, $maximum - (float) ($dimensionScores[$dimensionId] ?? 0));
            }
        }
        $raw = array_sum($dimensionScores);
        if ($raw > $maxPoint + 0.0001) {
            throw new \RuntimeException('Matrix raw score exceeds item maximum on Psychology item #' . (int) $row['item_id']);
        }
        return [$raw, $dimensionScores, $dimensionMaxima];
    }

    private function scoreMostLeastSnapshot(
        $db, array $row, ?array $answer, float $maxPoint, array $expectedDimensionIds
    ): array
    {
        if ((int) ($row['reverse_scoring'] ?? 0) === 1) {
            throw new \RuntimeException('MOST_LEAST does not support item-level reverse scoring.');
        }
        if ($answer !== null && array_diff(array_keys($answer), ['most', 'least']) !== []) {
            throw new \RuntimeException('Malformed MOST_LEAST payload on Psychology item #' . (int) $row['item_id']);
        }
        $most = is_array($answer) ? ($answer['most'] ?? null) : null;
        $least = is_array($answer) ? ($answer['least'] ?? null) : null;
        foreach ([$most, $least] as $key) {
            if ($key !== null && (!is_string($key) || $key === '')) {
                throw new \RuntimeException('Invalid MOST_LEAST option key.');
            }
        }
        if ($most !== null && $least !== null && $most === $least) {
            throw new \RuntimeException('MOST_LEAST Most and Least options must differ.');
        }
        $revisionId = (int) $row['psych_item_revision_id'];
        $options = $db->table('psych_option')->select('id, option_key')
            ->where('psych_item_revision_id', $revisionId)->get()->getResultArray();
        if (count($options) < 2) {
            throw new \RuntimeException('MOST_LEAST requires at least two response options.');
        }
        $valid = array_column($options, 'id', 'option_key');
        foreach ([$most, $least] as $key) {
            if ($key !== null && !isset($valid[$key])) {
                throw new \RuntimeException('Unknown MOST_LEAST option on Psychology item #' . (int) $row['item_id']);
            }
        }
        $rows = $db->table('psych_scoring_matrix AS sm')
            ->select('o.option_key, sm.psych_dimension_id, sm.points, sm.response_role')
            ->join('psych_option AS o', 'o.id = sm.psych_option_id')
            ->where('sm.psych_item_revision_id', $revisionId)->get()->getResultArray();
        $matrix = []; $maxima = []; $seenTuples = [];
        foreach ($rows as $entry) {
            $key = (string) $entry['option_key'];
            $dimensionId = (int) $entry['psych_dimension_id'];
            $role = strtoupper((string) $entry['response_role']);
            $points = (float) $entry['points'];
            if (!isset($valid[$key]) || !in_array($dimensionId, $expectedDimensionIds, true)
                || !in_array($role, ['SELECT', 'IGNORE'], true) || !is_finite($points) || $points < 0) {
                throw new \RuntimeException('Invalid MOST_LEAST scoring matrix.');
            }
            $tuple = $key . ':' . $dimensionId;
            if (isset($seenTuples[$tuple])) throw new \RuntimeException('Duplicate MOST_LEAST matrix tuple.');
            $seenTuples[$tuple] = true;
            $matrix[$key][$dimensionId] = ['points' => $points, 'role' => $role];
            if ($role === 'SELECT') $maxima[$dimensionId] = max((float) ($maxima[$dimensionId] ?? 0), $points);
        }
        foreach ($options as $option) {
            $key = (string) $option['option_key'];
            foreach ($expectedDimensionIds as $dimensionId) {
                if (!isset($matrix[$key][$dimensionId])) throw new \RuntimeException('MOST_LEAST option/dimension grid is incomplete.');
            }
        }
        foreach ($expectedDimensionIds as $dimensionId) {
            if (!array_key_exists($dimensionId, $maxima)) $maxima[$dimensionId] = 0.0;
        }
        $theoreticalMaximum = 2 * array_sum($maxima);
        if (abs($theoreticalMaximum - $maxPoint) > 0.0001) {
            throw new \RuntimeException('MOST_LEAST Max Point does not match its theoretical maximum on Psychology item #' . (int) $row['item_id']);
        }
        $dimensionScores = [];
        if ($most !== null && $least !== null) foreach ($maxima as $dimensionId => $maximum) {
            $mostRule = $matrix[$most][$dimensionId] ?? null;
            $leastRule = $matrix[$least][$dimensionId] ?? null;
            if ($mostRule === null || $leastRule === null) {
                throw new \RuntimeException('MOST_LEAST matrix dimension coverage is incomplete.');
            }
            $score = ($mostRule['role'] === 'SELECT' ? (float) $mostRule['points'] : 0.0)
                + ($leastRule['role'] === 'SELECT' ? max(0.0, $maximum - (float) $leastRule['points']) : 0.0);
            $dimensionScores[$dimensionId] = $score;
        }
        $raw = array_sum($dimensionScores);
        if ($raw > $maxPoint + 0.0001) {
            throw new \RuntimeException('MOST_LEAST score exceeds Max Point on Psychology item #' . (int) $row['item_id']);
        }
        foreach ($maxima as $dimensionId => $maximum) $maxima[$dimensionId] = $maximum * 2;
        return [$raw, $dimensionScores, $maxima];
    }

    private function allocateManualScore(array &$dimensionScores, array &$dimensionMaxima, array $meta, float $score, float $maxPoint): void
    {
        $mapping = $this->validatedDimensionMap($meta, array_keys($dimensionScores));
        foreach ($mapping as $dimensionId => $weight) {
            $dimensionScores[$dimensionId]['raw_score'] += $score * $weight / 100;
        }
    }

    private function allocateManualMaximum(array &$dimensionMaxima, array $meta, float $maxPoint): void
    {
        $mapping = $this->validatedDimensionMap($meta, array_keys($dimensionMaxima));
        foreach ($mapping as $dimensionId => $weight) {
            $dimensionMaxima[$dimensionId] += $maxPoint * $weight / 100;
        }
    }

    /**
     * MANUAL scoring must distribute exactly 100% across unique dimensions
     * that belong to the immutable instrument version.
     *
     * @return array<int, float> dimension ID => weight percentage
     */
    private function validatedDimensionMap(array $meta, array $expectedDimensionIds): array
    {
        $rows = $meta['dimension_map'] ?? null;
        if (!is_array($rows) || $rows === []) {
            throw new \RuntimeException('MANUAL scoring requires a non-empty dimension allocation map.');
        }

        $expected = array_fill_keys(array_map('intval', $expectedDimensionIds), true);
        $result = [];
        $total = 0.0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \RuntimeException('Invalid item dimension allocation map.');
            }
            $id = (int) ($row['psych_dimension_id'] ?? 0);
            $weightValue = $row['weight_percent'] ?? null;
            if (!isset($expected[$id]) || array_key_exists($id, $result)
                || !is_numeric($weightValue) || !is_finite((float) $weightValue)) {
                throw new \RuntimeException('Invalid or duplicate item dimension allocation.');
            }
            $weight = (float) $weightValue;
            if ($weight < 0 || $weight > 100) {
                throw new \RuntimeException('Item dimension allocation weight is outside 0–100%.');
            }
            $result[$id] = $weight;
            $total += $weight;
        }

        if (abs($total - 100.0) > 0.0001) {
            throw new \RuntimeException('MANUAL dimension allocation weights must total exactly 100%.');
        }

        return $result;
    }

    private function selectedKeys(?array $answer): array
    {
        if (!is_array($answer)) return [];
        $value = $answer['selected'] ?? null;
        if (is_array($value)) return array_map('strval', $value);
        if (is_string($value) && $value !== '') return [$value];
        return [];
    }

    private function hasNormScope($db, int $versionId, ?int $dimensionId, string $populationKey): bool
    {
        $query = $db->table('psych_version_norm')
            ->where('psych_instrument_version_id', $versionId)->where('norm_group', $populationKey);
        if ($dimensionId === null) $query->where('psych_dimension_id', null);
        else $query->where('psych_dimension_id', $dimensionId);
        return $query->countAllResults() > 0;
    }

    private function findNorm($db, int $versionId, ?int $dimensionId, string $populationKey, float $rawScore): ?array
    {
        $query = $db->table('psych_version_norm')
            ->where('psych_instrument_version_id', $versionId)->where('norm_group', $populationKey);
        if ($dimensionId === null) $query->where('psych_dimension_id', null);
        else $query->where('psych_dimension_id', $dimensionId);
        $query->groupStart()->where('min_score', null)->orWhere('min_score <=', $rawScore)->groupEnd();
        $query->groupStart()->where('max_score', null)->orWhere('max_score >=', $rawScore)->groupEnd();
        $matches = $query->orderBy('sort_order', 'ASC')->get()->getResultArray();
        if (count($matches) > 1) {
            throw new \RuntimeException(
                'Overlapping Psychology norms detected for version #' . $versionId
                . ', dimension ' . ($dimensionId === null ? 'TOTAL' : $dimensionId)
                . ', population ' . $populationKey . '.'
            );
        }
        return $matches[0] ?? null;
    }
}

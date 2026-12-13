<?php

namespace App\Services;

class PsychologyAnswerService
{
    private array $optionCache = [];
    private array $matrixCache = [];

    public function validate($db, array $item, mixed $payload): array
    {
        $meta = json_decode((string) ($item['metadata_json'] ?? ''), true);
        $meta = is_array($meta) ? $meta : [];
        $mode = (string) ($meta['response_mode'] ?? '');
        $scoringModel = (string) ($meta['scoring_model'] ?? 'MATRIX');
        if ($scoringModel === 'MATRIX'
            && in_array($mode, ['SINGLE_CHOICE', 'MULTIPLE_CHOICE'], true)
            && !$this->matrixContractIsScorable($db, $item)) {
            return $this->error('Konfigurasi scoring matriks item belum valid atau menggunakan reverse scoring yang belum didukung.');
        }
        if ($payload === null) {
            // An unanswered written item is blank and follows the Psychology
            // AUTO_ZERO rule; it must not enter the manual-scoring queue.
            return ['ok' => true, 'payload' => null,
                'auto_score' => $mode === 'TEXT' ? 0.0 : null,
                'scoring_state' => $mode === 'TEXT' ? 'AUTO_ZERO' : 'AUTO'];
        }
        if (!is_array($payload)) return $this->error('Format respons Psikologi tidak valid.');

        if (in_array($mode, ['SINGLE_CHOICE', 'LIKERT', 'FORCED_CHOICE', 'SELECT_ONE'], true)) {
            if (array_diff(array_keys($payload), ['selected']) !== [])
                return $this->error('Format pilihan tunggal tidak valid.');
            $selected = $payload['selected'] ?? null;
            if ($selected === null || $selected === '')
                return ['ok' => true, 'payload' => ['selected' => null], 'auto_score' => 0.0, 'scoring_state' => 'AUTO'];
            if (!is_string($selected) || mb_strlen($selected) > 64 || !isset($this->options($db, (int) $item['psych_item_revision_id'])[$selected]))
                return $this->error('Opsi respons tidak tersedia pada versi instrumen.');
            return ['ok' => true, 'payload' => ['selected' => $selected],
                'auto_score' => $scoringModel === 'MANUAL' ? null : $this->score($db, (int) $item['psych_item_revision_id'], [$selected]),
                'scoring_state' => $scoringModel === 'MANUAL' ? 'PENDING_MANUAL' : 'AUTO'];
        }

        if ($mode === 'MOST_LEAST') {
            if (array_diff(array_keys($payload), ['most', 'least']) !== [])
                return $this->error('Format respons Sesuai/Tidak Sesuai tidak valid.');
            $most = $payload['most'] ?? null;
            $least = $payload['least'] ?? null;
            foreach (['most' => $most, 'least' => $least] as $role => $key) {
                if ($key !== null && $key !== '' && (!is_string($key)
                    || !isset($this->options($db, (int) $item['psych_item_revision_id'])[$key]))) {
                    return $this->error('Opsi respons ' . $role . ' tidak tersedia pada versi instrumen.');
                }
            }
            if ($most !== null && $most !== '' && $least !== null && $least !== '' && $most === $least)
                return $this->error('Pilihan Sesuai dan Tidak Sesuai harus berbeda.');
            $complete = is_string($most) && $most !== '' && is_string($least) && $least !== '';
            $manual = $scoringModel === 'MANUAL' && $complete;
            return ['ok' => true, 'payload' => ['most' => $most ?: null, 'least' => $least ?: null],
                'auto_score' => !$complete ? 0.0 : ($manual ? null
                    : $this->scoreMostLeast($db, (int) $item['psych_item_revision_id'], $most, $least)),
                'scoring_state' => !$complete ? 'AUTO_ZERO' : ($manual ? 'PENDING_MANUAL' : 'AUTO')];
        }

        if ($mode === 'MULTIPLE_CHOICE') {
            if (array_diff(array_keys($payload), ['selected']) !== [] || !is_array($payload['selected'] ?? null))
                return $this->error('Format pilihan jamak tidak valid.');
            $selected = [];
            foreach ($payload['selected'] as $key) {
                if (!is_string($key) || trim($key) !== $key || $key === '' || mb_strlen($key) > 64) {
                    return $this->error('Key opsi respons tidak valid.');
                }
                $selected[] = $key;
            }
            $selected = array_values(array_unique($selected));
            if (count($selected) > 100) {
                return $this->error('Jumlah opsi respons melebihi batas instrumen.');
            }
            if (!$selected) {
                return ['ok' => true, 'payload' => ['selected' => []],
                    'auto_score' => 0.0, 'scoring_state' => 'AUTO_ZERO'];
            }
            $options = $this->options($db, (int) $item['psych_item_revision_id']);
            foreach ($selected as $key) {
                if (!isset($options[$key])) return $this->error('Salah satu opsi respons tidak tersedia pada versi instrumen.');
            }
            return ['ok' => true, 'payload' => ['selected' => $selected],
                'auto_score' => $scoringModel === 'MANUAL' ? null : $this->score($db, (int) $item['psych_item_revision_id'], $selected),
                'scoring_state' => $scoringModel === 'MANUAL' ? 'PENDING_MANUAL' : 'AUTO'];
        }

        if ($mode === 'TEXT') {
            if (array_diff(array_keys($payload), ['text']) !== [])
                return $this->error('Format jawaban isian tidak valid.');
            $text = $payload['text'] ?? '';
            if (!is_string($text) || mb_strlen($text) > 20000)
                return $this->error('Jawaban isian maksimal 20.000 karakter.');
            if (trim($text) === '') {
                return ['ok' => true, 'payload' => ['text' => ''],
                    'auto_score' => 0.0, 'scoring_state' => 'AUTO_ZERO'];
            }
            return ['ok' => true, 'payload' => ['text' => $text],
                'auto_score' => null, 'scoring_state' => 'PENDING_MANUAL'];
        }

        return $this->error('Response mode instrumen belum didukung.');
    }

    private function options($db, int $revisionId): array
    {
        if (!isset($this->optionCache[$revisionId])) {
            $rows = $db->table('psych_option')->select('id, option_key')
                ->where('psych_item_revision_id', $revisionId)->get()->getResultArray();
            $this->optionCache[$revisionId] = array_column($rows, null, 'option_key');
        }
        return $this->optionCache[$revisionId];
    }

    private function score($db, int $revisionId, array $selected): float
    {
        if (!$selected) return 0.0;
        if (!isset($this->matrixCache[$revisionId])) {
            $rows = $db->table('psych_scoring_matrix AS sm')
                ->select('o.option_key, sm.points, sm.response_role')
                ->join('psych_option AS o', 'o.id = sm.psych_option_id')
                ->where('sm.psych_item_revision_id', $revisionId)->get()->getResultArray();
            $this->matrixCache[$revisionId] = $rows;
        }
        $score = 0.0;
        foreach ($this->matrixCache[$revisionId] as $row) {
            if (in_array((string) $row['option_key'], $selected, true)
                && $row['response_role'] !== 'IGNORE') {
                $score += (float) $row['points'];
            }
        }
        return $score;
    }

    private function scoreMostLeast($db, int $revisionId, string $most, string $least): float
    {
        $rows = $db->table('psych_scoring_matrix AS sm')
            ->select('o.option_key, sm.points, sm.response_role')
            ->join('psych_option AS o', 'o.id = sm.psych_option_id')
            ->where('sm.psych_item_revision_id', $revisionId)
            ->whereIn('o.option_key', [$most, $least])->get()->getResultArray();
        $score = 0.0;
        foreach ($rows as $row) {
            if (($row['response_role'] === 'MOST' && $row['option_key'] === $most)
                || ($row['response_role'] === 'LEAST' && $row['option_key'] === $least)) {
                $score += (float) $row['points'];
            }
        }
        return $score;
    }

    /**
     * Keep Answer Sync aligned with PsychologyScoringService: reverse scoring
     * and duplicate option/dimension rows are not valid scoring contracts yet.
     * Reject the response at ingestion instead of ACKing a score that cannot
     * later be reproduced safely in the result snapshot.
     */
    private function matrixContractIsScorable($db, array $item): bool
    {
        if ((int) ($item['reverse_scoring'] ?? 0) === 1) return false;

        $revisionId = (int) ($item['psych_item_revision_id'] ?? 0);
        if ($revisionId < 1) return false;

        $rows = $db->table('psych_scoring_matrix')
            ->select('psych_option_id, psych_dimension_id, response_role')
            ->where('psych_item_revision_id', $revisionId)
            ->get()->getResultArray();

        $seen = [];
        foreach ($rows as $row) {
            if ((string) $row['response_role'] === 'REVERSE') return false;
            if (!in_array((string) $row['response_role'], ['SELECT', 'IGNORE'], true)) return false;
            $key = (int) $row['psych_option_id'] . ':' . (int) $row['psych_dimension_id'];
            if (isset($seen[$key])) return false;
            $seen[$key] = true;
        }

        return $rows !== [];
    }

    private function error(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }
}

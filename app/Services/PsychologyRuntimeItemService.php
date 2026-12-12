<?php

namespace App\Services;

class PsychologyRuntimeItemService
{
    public function items($db, int $attemptId, int $assignmentId): array
    {
        $rows = $db->table('prepared_assignment_item AS pai')
            ->select('pai.id AS item_id, pai.sequence_no, pai.psych_item_revision_id, pai.metadata_json, '
                . 'pir.content_html, pir.item_type, pir.reverse_scoring')
            ->join('psych_item_revision AS pir', 'pir.id = pai.psych_item_revision_id')
            ->where('pai.prepared_assignment_id', $assignmentId)
            ->where('pai.psych_item_id IS NOT NULL', null, false)
            ->orderBy('pai.sequence_no', 'ASC')->get()->getResultArray();

        $result = [];
        foreach ($rows as $row) {
            $meta = json_decode((string) ($row['metadata_json'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            $type = (string) ($meta['runtime_question_type'] ?? '');
            if (!in_array($type, ['PG', 'PG_KOMPLEKS', 'MOST_LEAST', 'URAIAN'], true)) {
                $type = 'URAIAN';
            }
            $item = [
                'item_id' => (int) $row['item_id'],
                'sequence_no' => (int) $row['sequence_no'],
                'revision_id' => (int) $row['psych_item_revision_id'],
                'question_type' => $type,
                'stimulus_text' => (string) ($meta['section_instructions'] ?? ''),
                'question_text' => (string) $row['content_html'],
                'max_point' => (float) ($meta['max_point'] ?? 1),
                'voided' => false,
                'psychology' => [
                    'section_id' => (int) ($meta['section_id'] ?? 0),
                    'section_type' => (string) ($meta['section_type'] ?? ''),
                    'section_name' => (string) ($meta['section_name'] ?? ''),
                    'item_type' => (string) $row['item_type'],
                    'reverse_scoring' => (bool) $row['reverse_scoring'],
                ],
            ];
            if (in_array($type, ['PG', 'PG_KOMPLEKS', 'MOST_LEAST'], true)) {
                $options = $db->table('psych_option')
                    ->select('option_key, content_html')
                    ->where('psych_item_revision_id', (int) $row['psych_item_revision_id'])
                    ->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray();
                $item['options'] = array_map(static fn(array $option): array => [
                    'option_key' => (string) $option['option_key'],
                    'content_text' => (string) $option['content_html'],
                ], $options);
            }
            $result[] = $item;
        }
        return $result;
    }
}

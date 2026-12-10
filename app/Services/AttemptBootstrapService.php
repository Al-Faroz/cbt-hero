<?php

namespace App\Services;

use Config\Database;

class AttemptBootstrapService
{
    public function bootstrap(int $participantId, int $attemptId, string $clientUuid, int $generation): array
    {
        $db = Database::connect();
        $ownership = new AttemptOwnershipService();
        $attempt = $ownership->owned($db, $participantId, $attemptId);
        if ($attempt === null) return $this->error(404, 'NOT_FOUND', 'Attempt tidak ditemukan.');
        if ($attempt['status'] !== 'ACTIVE') return $this->error(409, 'ATTEMPT_NOT_ACTIVE', 'Attempt sudah tidak aktif.');
        if ($attempt['access_state'] !== 'BUKA')
            return $this->error(423, 'SCHEDULE_HELD', 'Akses ujian sedang ditahan. RESUME belum diizinkan.');

        $clientError = $ownership->validateClient($attempt, $clientUuid, $generation);
        if ($clientError !== null)
            return $this->error($clientError['status'], $clientError['code'], $clientError['message']);

        $pauseEvent = !empty($attempt['pause_started_at'])
            ? $db->table('attempt_pause_event')->where('attempt_id', $attemptId)
                ->where('ended_at', null)->orderBy('id', 'DESC')->get()->getRowArray()
            : null;

        $items = (new QuestionRuntimeItemService())->items($db, $attemptId, (int) $attempt['prepared_assignment_id']);
        $responses = $db->table('attempt_response AS ar')
            ->select('ar.prepared_assignment_item_id, ar.answer_payload, ar.client_revision, ar.server_revision, ar.is_flagged, '
                . 'pai.mapping_json, sr.question_type')
            ->join('prepared_assignment_item AS pai', 'pai.id = ar.prepared_assignment_item_id')
            ->join('soal AS s', 's.id = pai.soal_id', 'left')
            ->join('soal_revision AS sr', 'sr.soal_id = s.id AND sr.revision_no = s.current_revision_no', 'left', false)
            ->where('ar.attempt_id', $attemptId)->get()->getResultArray();
        $answers = [];
        foreach ($responses as $row) {
            $payload = $row['answer_payload'] === null
                ? null
                : json_decode((string) $row['answer_payload'], true);
            if ($row['question_type'] === 'MATCHING')
                $payload = $this->matchingPayloadForClient($payload, (string) ($row['mapping_json'] ?? ''));
            $answers[(int) $row['prepared_assignment_item_id']] = [
                'answer_payload' => $payload,
                'client_revision' => (int) $row['client_revision'],
                'server_revision' => (int) $row['server_revision'],
                'is_flagged' => (bool) $row['is_flagged'],
            ];
        }

        $assignmentId = (int) $attempt['prepared_assignment_id'];
        $referencedMediaIds = $this->referencedMediaIds($db, $assignmentId);
        $media = $db->table('prepared_assignment_media AS pam')
            ->select('pam.media_asset_id, pam.is_critical, pam.prefetch_order, '
                . 'ma.storage_type, ma.media_kind, ma.provider, ma.external_id, ma.status')
            ->join('media_assets AS ma', 'ma.id = pam.media_asset_id')
            ->where('pam.prepared_assignment_id', $assignmentId)
            ->orderBy('pam.is_critical', 'DESC')->orderBy('pam.prefetch_order', 'ASC')
            ->get()->getResultArray();

        $mappedMediaIds = [];
        foreach ($media as $row) $mappedMediaIds[(int) $row['media_asset_id']] = true;
        if (array_diff_key($referencedMediaIds, $mappedMediaIds)) {
            return $this->error(409, 'MEDIA_MANIFEST_INCOMPLETE', 'Manifest media assignment tidak lengkap.');
        }

        $mediaManifest = [];
        foreach ($media as $row) {
            $id = (int) $row['media_asset_id'];
            if (!isset($referencedMediaIds[$id])) continue;
            if ($row['status'] !== 'ACTIVE') {
                return $this->error(409, 'MEDIA_UNAVAILABLE', 'Media pada assignment tidak aktif.');
            }

            $url = null;
            if ($row['storage_type'] === 'LOCAL' && $row['media_kind'] === 'IMAGE') {
                $url = base_url('api/attempt/' . $attemptId . '/media/' . $id);
            } elseif ($row['storage_type'] === 'EXTERNAL'
                && in_array($row['media_kind'], ['AUDIO', 'VIDEO'], true)
                && $row['provider'] === 'GDRIVE'
                && preg_match('/^[A-Za-z0-9_-]{10,200}$/D', (string) ($row['external_id'] ?? ''))) {
                $url = 'https://drive.google.com/file/d/' . rawurlencode((string) $row['external_id']) . '/preview';
            }
            if ($url === null) {
                return $this->error(409, 'MEDIA_CONFIGURATION_INVALID', 'Konfigurasi media assignment tidak valid.');
            }

            $mediaManifest[] = [
                'id' => $id,
                'kind' => (string) $row['media_kind'],
                'provider' => $row['provider'],
                'url' => $url,
                'critical' => (bool) $row['is_critical'],
                'prefetch_order' => (int) $row['prefetch_order'],
            ];
        }

        $db->table('attempt')->where('id', $attemptId)->update(['last_activity_at' => date('Y-m-d H:i:s')]);

        return ['ok' => true, 'status' => 200, 'data' => [
            'attempt' => [
                'id' => $attemptId,
                'status' => $attempt['status'],
                'client_generation' => (int) $attempt['client_generation'],
                'start_at' => $ownership->iso((string) $attempt['start_at']),
                'deadline_at' => $ownership->iso((string) $attempt['deadline_at']),
                'remaining_seconds' => $ownership->remainingSeconds($attempt),
                'paused' => $attempt['pause_started_at'] !== null,
                'pause_reason' => $pauseEvent['reason'] ?? null,
                'duration_seconds' => (int) $attempt['duration_seconds_snapshot'],
                'added_seconds' => (int) $attempt['added_seconds'],
                'server_sync_revision' => (int) $attempt['server_sync_revision'],
                'last_sync_at' => $attempt['last_sync_at'] === null ? null : $ownership->iso((string) $attempt['last_sync_at']),
            ],
            'participant' => [
                'nomor_peserta' => $attempt['nomor_peserta_snapshot'],
                'username' => $attempt['username_snapshot'],
                'nama' => $attempt['nama_snapshot'],
                'rombel' => $attempt['rombel_snapshot'],
                'ruang' => $attempt['ruang_snapshot'],
            ],
            'exam' => [
                'jadwal_id' => (int) $attempt['jadwal_id'],
                'kegiatan_nama' => $attempt['kegiatan_nama'],
                'nama_ujian' => $attempt['psych_instrument_name'] ?: ($attempt['nama_mapel'] ?: $attempt['nama_bank']),
                'tingkat' => $attempt['tingkat'] === null ? null : (int) $attempt['tingkat'],
            ],
            'package' => [
                'mode' => 'FULL',
                'items' => $items,
                'item_count' => count($items),
            ],
            'answers' => $answers,
            'media_manifest' => $mediaManifest,
            'revision_map' => array_column($items, 'revision_id', 'item_id'),
        ]];
    }

    public function media(int $participantId, int $attemptId, int $mediaId): array
    {
        $db = Database::connect();
        $ownership = new AttemptOwnershipService();
        $attempt = $ownership->owned($db, $participantId, $attemptId);
        if ($attempt === null) return $this->error(404, 'NOT_FOUND', 'Attempt tidak ditemukan.');
        if ($attempt['status'] !== 'ACTIVE') {
            return $this->error(409, 'ATTEMPT_NOT_ACTIVE', 'Media hanya tersedia selama Attempt aktif.');
        }

        $assignmentId = (int) $attempt['prepared_assignment_id'];
        $referencedMediaIds = $this->referencedMediaIds($db, $assignmentId);
        if (!isset($referencedMediaIds[$mediaId])) {
            return $this->error(404, 'NOT_FOUND', 'Media tidak direferensikan oleh butir assignment.');
        }

        $row = $db->table('prepared_assignment_media AS pam')
            ->select('ma.*')->join('media_assets AS ma', 'ma.id = pam.media_asset_id')
            ->where('pam.prepared_assignment_id', $assignmentId)
            ->where('pam.media_asset_id', $mediaId)->where('ma.status', 'ACTIVE')
            ->get()->getRowArray();
        if ($row === null) return $this->error(404, 'NOT_FOUND', 'Media tidak termasuk assignment.');

        return ['ok' => true, 'status' => 200, 'data' => $row];
    }

    /**
     * Restrict exposed media to assets referenced by the immutable revisions
     * actually assigned to this Attempt (including option/pair media links).
     *
     * @return array<int, bool> Set of media asset IDs.
     */
    private function referencedMediaIds($db, int $assignmentId): array
    {
        $items = $db->table('prepared_assignment_item AS pai')
            ->select('pai.soal_revision_id, pai.psych_item_revision_id, sr.id AS current_soal_revision_id')
            ->join('soal AS s', 's.id = pai.soal_id', 'left')
            ->join('soal_revision AS sr', 'sr.soal_id = s.id AND sr.revision_no = s.current_revision_no', 'left', false)
            ->where('pai.prepared_assignment_id', $assignmentId)
            ->get()->getResultArray();

        $academicRevisionIds = [];
        $psychologyRevisionIds = [];
        foreach ($items as $item) {
            $academicId = (int) ($item['soal_revision_id'] ?? 0);
            $currentAcademicId = (int) ($item['current_soal_revision_id'] ?? 0);
            $psychologyId = (int) ($item['psych_item_revision_id'] ?? 0);
            if ($academicId > 0) $academicRevisionIds[$academicId] = $academicId;
            if ($currentAcademicId > 0) $academicRevisionIds[$currentAcademicId] = $currentAcademicId;
            if ($psychologyId > 0) $psychologyRevisionIds[$psychologyId] = $psychologyId;
        }

        $mediaIds = [];
        if ($academicRevisionIds) {
            $rows = $db->table('soal_revision_media')->select('media_asset_id')
                ->whereIn('soal_revision_id', array_values($academicRevisionIds))
                ->get()->getResultArray();
            foreach ($rows as $row) $mediaIds[(int) $row['media_asset_id']] = true;
        }
        if ($psychologyRevisionIds) {
            $rows = $db->table('psych_item_revision_media')->select('media_asset_id')
                ->whereIn('psych_item_revision_id', array_values($psychologyRevisionIds))
                ->get()->getResultArray();
            foreach ($rows as $row) $mediaIds[(int) $row['media_asset_id']] = true;
        }
        return $mediaIds;
    }

    private function matchingPayloadForClient(mixed $payload, string $mappingJson): mixed
    {
        if (!is_array($payload) || !is_array($payload['pairs'] ?? null)) return $payload;
        $mapping = json_decode($mappingJson, true);
        if (!is_array($mapping)) return ['pairs' => []];
        $leftAlias = is_array($mapping['left_alias'] ?? null) ? $mapping['left_alias'] : [];
        $rightAlias = is_array($mapping['right_alias'] ?? null) ? $mapping['right_alias'] : [];
        $pairs = [];
        foreach ($payload['pairs'] as $left => $right) {
            if (!is_string($left) && !is_int($left)) continue;
            $left = (string) $left;
            if (!isset($leftAlias[$left])) continue;
            $publicLeft = (string) $leftAlias[$left];
            $right = is_string($right) || is_int($right) ? (string) $right : null;
            $pairs[$publicLeft] = $right !== null && isset($rightAlias[$right])
                ? (string) $rightAlias[$right]
                : null;
        }
        return ['pairs' => $pairs];
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}

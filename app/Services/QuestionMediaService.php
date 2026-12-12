<?php

namespace App\Services;

use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Database;
use RuntimeException;
use Throwable;

class QuestionMediaService
{
    private const DRIVE_PROVIDER = 'GDRIVE';

    private const MAX_IMPORTED_IMAGE_BYTES = 5 * 1024 * 1024;
    private const MAX_IMPORTED_IMAGE_WIDTH = 10000;
    private const MAX_IMPORTED_IMAGE_HEIGHT = 10000;
    private const MAX_IMPORTED_IMAGE_PIXELS = 25000000;

    public function importImage(string $bytes, int $actor): int
    {
        if (strlen($bytes) > self::MAX_IMPORTED_IMAGE_BYTES || strlen($bytes) < 1) {
            throw new RuntimeException('Gambar dokumen tidak valid atau lebih dari 5 MB.');
        }
        $imageInfo = @getimagesizefromstring($bytes);
        if (!is_array($imageInfo) || !isset($imageInfo[0], $imageInfo[1], $imageInfo['mime'])) {
            throw new RuntimeException('Isi gambar dokumen tidak valid.');
        }
        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        if ($width < 1 || $height < 1
            || $width > self::MAX_IMPORTED_IMAGE_WIDTH
            || $height > self::MAX_IMPORTED_IMAGE_HEIGHT
            || $width > intdiv(self::MAX_IMPORTED_IMAGE_PIXELS, $height)) {
            throw new RuntimeException('Dimensi gambar dokumen melebihi batas aman (maksimal 25 megapiksel).');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        if ($extension === null || $mime !== strtolower((string) $imageInfo['mime'])) {
            throw new RuntimeException('Gambar harus JPG, PNG, atau WebP dengan MIME yang konsisten.');
        }
        $folder = WRITEPATH . 'uploads/question-media/';
        if (!is_dir($folder) && !mkdir($folder, 0750, true) && !is_dir($folder))
            throw new RuntimeException('Penyimpanan media tidak tersedia.');
        $name = bin2hex(random_bytes(20)) . '.' . $extension;
        $written = file_put_contents($folder . $name, $bytes, LOCK_EX);
        if ($written !== strlen($bytes)) {
            $this->removeStoredFile($folder . $name, 'penulisan gambar impor tidak lengkap');
            throw new RuntimeException('Gambar tidak dapat disimpan secara utuh.');
        }
        try {
            $db = Database::connect();
            $db->table('media_assets')->insert(['storage_type' => 'LOCAL', 'media_kind' => 'IMAGE',
                'file_path' => 'question-media/' . $name, 'mime_type' => $mime,
                'size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
                'status' => 'ACTIVE', 'created_by' => $actor]);
            return (int) $db->insertID();
        } catch (Throwable $e) {
            $this->removeStoredFile($folder . $name, 'pembuatan record gambar impor gagal');
            throw $e;
        }
    }

    public function discardImport(int $id): void
    {
        if ($id < 1) return;
        $db = Database::connect();
        $asset = $db->table('media_assets')->where('id', $id)->get()->getRowArray();
        if ($asset === null || $asset['storage_type'] !== 'LOCAL'
            || !is_string($asset['file_path'] ?? null)
            || !preg_match('~^question-media/[a-f0-9]{40}\\.(?:jpg|png|webp)$~D', $asset['file_path'])) return;

        // Imported assets may be shared by staging rows, committed revisions, or
        // historical prepared assignments/Attempts. Assignment mappings are kept
        // for result history, so they are a deletion guard even after source changes.
        $token = '[[media:' . $id . ']]';
        $revisionRefs = $db->table('soal_revision_media')->where('media_asset_id', $id)->countAllResults();
        $psychRevisionRefs = $db->table('psych_item_revision_media')->where('media_asset_id', $id)->countAllResults();
        $assignmentRefs = $db->table('prepared_assignment_media')->where('media_asset_id', $id)->countAllResults();
        $stagingRefs = $db->table('import_staging_items')->like('payload_json', $token, 'both')->countAllResults();
        $psychStagingRefs = $db->table('psych_import_staging_items')->like('payload_json', $token, 'both')->countAllResults();
        if ($revisionRefs > 0 || $psychRevisionRefs > 0 || $assignmentRefs > 0
            || $stagingRefs > 0 || $psychStagingRefs > 0) return;

        $db->transBegin();
        try {
            $locked = $db->query('SELECT id, storage_type, file_path FROM media_assets WHERE id = ? FOR UPDATE', [$id])->getRowArray();
            if ($locked === null || $locked['storage_type'] !== 'LOCAL' || $locked['file_path'] !== $asset['file_path']) {
                $db->transRollback();
                return;
            }
            $revisionRefs = $db->table('soal_revision_media')->where('media_asset_id', $id)->countAllResults();
            $psychRevisionRefs = $db->table('psych_item_revision_media')->where('media_asset_id', $id)->countAllResults();
            $assignmentRefs = $db->table('prepared_assignment_media')->where('media_asset_id', $id)->countAllResults();
            $stagingRefs = $db->table('import_staging_items')->like('payload_json', $token, 'both')->countAllResults();
            $psychStagingRefs = $db->table('psych_import_staging_items')->like('payload_json', $token, 'both')->countAllResults();
            if ($revisionRefs > 0 || $psychRevisionRefs > 0 || $assignmentRefs > 0
                || $stagingRefs > 0 || $psychStagingRefs > 0) {
                $db->transRollback();
                return;
            }
            $db->table('media_assets')->where('id', $id)->delete();
            if ($db->transStatus() === false || $db->transCommit() === false) {
                $db->transRollback();
                return;
            }
            $this->removeStoredFile(WRITEPATH . 'uploads/' . $asset['file_path'], 'record media impor telah dihapus');
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('warning', 'Pembersihan media impor dilewati: {message}', ['message' => $e->getMessage()]);
        }
    }

    public function upload(?UploadedFile $file, int $actor): array
    {
        if ($file === null || !$file->isValid() || $file->getSize() > 10 * 1024 * 1024
            || $file->getSize() < 1) return $this->error(422, 'VALIDATION_FAILED', 'Gambar maksimal 10 MB.');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getTempName());
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $imageInfo = @getimagesize($file->getTempName());
        if (!isset($allowed[$mime]) || !is_array($imageInfo)
            || strtolower((string) ($imageInfo['mime'] ?? '')) !== $mime) {
            return $this->error(422, 'VALIDATION_FAILED', 'Hanya gambar JPG, PNG, atau WebP valid yang dapat diunggah. Audio/video menggunakan link Google Drive.');
        }
        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);
        if ($width < 1 || $height < 1
            || $width > self::MAX_IMPORTED_IMAGE_WIDTH
            || $height > self::MAX_IMPORTED_IMAGE_HEIGHT
            || $width > intdiv(self::MAX_IMPORTED_IMAGE_PIXELS, $height)) {
            return $this->error(422, 'VALIDATION_FAILED', 'Dimensi gambar melebihi batas aman (maksimal 25 megapiksel).');
        }
        $folder = WRITEPATH . 'uploads/question-media/';
        if (!is_dir($folder) && !mkdir($folder, 0750, true) && !is_dir($folder))
            return $this->error(503, 'STORAGE_ERROR', 'Penyimpanan media tidak tersedia.');
        $name = bin2hex(random_bytes(20)) . '.' . $allowed[$mime];
        try {
            $sha = hash_file('sha256', $file->getTempName());
            $file->move($folder, $name);
            $db = Database::connect();
            $db->table('media_assets')->insert(['storage_type' => 'LOCAL', 'media_kind' => 'IMAGE',
                'file_path' => 'question-media/' . $name, 'mime_type' => $mime,
                'size_bytes' => filesize($folder . $name), 'sha256' => $sha,
                'status' => 'ACTIVE', 'created_by' => $actor]);
            return ['ok' => true, 'status' => 201, 'data' => ['id' => (int) $db->insertID(), 'kind' => 'IMAGE']];
        } catch (Throwable $e) {
            $this->removeStoredFile($folder . $name, 'upload gambar gagal');
            return $this->error(503, 'STORAGE_ERROR', 'Gambar gagal disimpan.');
        }
    }

    public function directiveError(array $data): ?string
    {
        foreach ($this->contentSources($data) as $source) {
            foreach ($this->directiveMatches($source['text']) as $directive) {
                if ($this->driveFileId($directive['url']) === null)
                    return 'Audio/Video hanya mendukung link file Google Drive HTTPS. Gunakan format "Audio: <link Google Drive>" atau "Video: <link Google Drive>".';
            }
        }
        return null;
    }

    public function references(array $data): array
    {
        $references = [];
        foreach ($this->contentSources($data) as $source) {
            if (preg_match_all('/\[\[media:([1-9][0-9]{0,18})\]\]/', $source['text'], $matches)) {
                foreach ($matches[1] as $id) $references[] = ['media_asset_id' => (int) $id,
                    'media_role' => $source['role'], 'option_key' => $source['option_key'],
                    'sort_order' => count($references) + 1];
            }
        }
        return $references;
    }

    public function attach($db, int $revisionId, array $payload, array $actor = []): void
    {
        $refs = $this->references($payload);
        foreach ($refs as $row) {
            $asset = $db->table('media_assets')->select('id, storage_type, media_kind, provider')
                ->where('id', $row['media_asset_id'])->where('status', 'ACTIVE')->get()->getRowArray();
            if ($asset === null) throw new RuntimeException('Referensi media #' . $row['media_asset_id'] . ' tidak tersedia.');
            if (in_array($asset['media_kind'], ['AUDIO', 'VIDEO'], true)
                && ($asset['storage_type'] !== 'EXTERNAL' || $asset['provider'] !== self::DRIVE_PROVIDER))
                throw new RuntimeException('Audio/video hanya boleh menggunakan Google Drive.');
        }

        foreach ($this->contentSources($payload) as $source) {
            foreach ($this->directiveMatches($source['text']) as $directive) {
                $fileId = $this->driveFileId($directive['url']);
                if ($fileId === null) throw new RuntimeException('Link Audio/Video Google Drive tidak valid.');
                $refs[] = [
                    'media_asset_id' => $this->ensureDriveAsset($db, $directive['kind'], $fileId, (int) ($actor['user_id'] ?? 0)),
                    'media_role' => $source['role'], 'option_key' => $source['option_key'],
                    'sort_order' => count($refs) + 1,
                ];
            }
        }

        $seen = [];
        $order = 0;
        foreach ($refs as $row) {
            $signature = $row['media_asset_id'] . '|' . $row['media_role'] . '|' . ($row['option_key'] ?? '');
            if (isset($seen[$signature])) continue;
            $seen[$signature] = true; $row['sort_order'] = ++$order;
            $db->table('soal_revision_media')->insert(['soal_revision_id' => $revisionId] + $row);
        }
    }

    public function attachPsychology($db, int $revisionId, array $payload, array $actor = []): void
    {
        $sources = [
            ['text' => is_string($payload['content_html'] ?? null) ? $payload['content_html'] : '', 'role' => 'QUESTION'],
        ];
        foreach (array_values(is_array($payload['options'] ?? null) ? $payload['options'] : []) as $index => $option) {
            if (!is_array($option)) continue;
            $key = strtoupper(trim((string) ($option['option_key'] ?? chr(65 + $index))));
            $sources[] = ['text' => is_string($option['content_html'] ?? null) ? $option['content_html'] : '',
                'role' => 'OPTION'];
        }

        $references = []; $driveDirectives = [];
        foreach ($sources as $source) {
            if (preg_match_all('/\[\[media:([1-9][0-9]{0,18})\]\]/', $source['text'], $matches)) {
                foreach ($matches[1] as $id) $references[] = [
                    'media_asset_id' => (int) $id, 'media_role' => $source['role'],
                ];
            }
            foreach ($this->directiveMatches($source['text']) as $directive) {
                $fileId = $this->driveFileId($directive['url']);
                if ($fileId === null) throw new RuntimeException('Link Audio/Video Google Drive tidak valid.');
                $driveDirectives[] = [
                    'media_asset_id' => $this->ensureDriveAsset($db, $directive['kind'], $fileId,
                        (int) ($actor['user_id'] ?? 0)),
                    'media_role' => $source['role'],
                ];
            }
        }
        $references = array_merge($references, $driveDirectives);
        $seen = []; $order = 0;
        foreach ($references as $reference) {
            $assetId = (int) $reference['media_asset_id'];
            $asset = $db->table('media_assets')->select('id, storage_type, media_kind, provider')
                ->where('id', $assetId)->where('status', 'ACTIVE')->get()->getRowArray();
            if ($asset === null) throw new RuntimeException('Referensi media #' . $assetId . ' tidak tersedia.');
            if (in_array($asset['media_kind'], ['AUDIO', 'VIDEO'], true)
                && ($asset['storage_type'] !== 'EXTERNAL' || $asset['provider'] !== self::DRIVE_PROVIDER)) {
                throw new RuntimeException('Audio/video hanya boleh menggunakan Google Drive.');
            }
            $signature = $assetId . '|' . $reference['media_role'];
            if (isset($seen[$signature])) continue;
            $seen[$signature] = true;
            $db->table('psych_item_revision_media')->insert([
                'psych_item_revision_id' => $revisionId,
                'media_asset_id' => $assetId,
                'media_role' => $reference['media_role'],
                'sort_order' => ++$order,
            ]);
        }
    }

    public function drivePreviewUrl(string $fileId): string
    {
        return 'https://drive.google.com/file/d/' . rawurlencode($fileId) . '/preview';
    }

    private function ensureDriveAsset($db, string $kind, string $fileId, int $actor): int
    {
        $existing = $db->table('media_assets')->select('id')
            ->where('storage_type', 'EXTERNAL')->where('media_kind', $kind)
            ->where('provider', self::DRIVE_PROVIDER)->where('external_id', $fileId)
            ->where('status', 'ACTIVE')->get()->getRowArray();
        if ($existing !== null) return (int) $existing['id'];

        $db->table('media_assets')->insert([
            'storage_type' => 'EXTERNAL', 'media_kind' => $kind, 'provider' => self::DRIVE_PROVIDER,
            'external_id' => $fileId, 'external_url' => $this->drivePreviewUrl($fileId),
            'status' => 'ACTIVE', 'created_by' => $actor > 0 ? $actor : null,
        ]);
        return (int) $db->insertID();
    }

    private function contentSources(array $data): array
    {
        $sources = [
            ['text' => is_string($data['question_text'] ?? null) ? $data['question_text'] : '', 'role' => 'QUESTION', 'option_key' => null],
            ['text' => is_string($data['stimulus_text'] ?? null) ? $data['stimulus_text'] : '', 'role' => 'STIMULUS', 'option_key' => null],
            ['text' => is_string($data['rubric_text'] ?? null) ? $data['rubric_text'] : '', 'role' => 'RUBRIC', 'option_key' => null],
        ];
        foreach (array_values(is_array($data['options'] ?? null) ? $data['options'] : []) as $i => $option)
            if (is_array($option)) $sources[] = ['text' => is_string($option['text'] ?? null) ? $option['text'] : '',
                'role' => 'OPTION', 'option_key' => chr(65 + $i)];
        foreach (array_values(is_array($data['pairs'] ?? null) ? $data['pairs'] : []) as $i => $pair) {
            if (!is_array($pair)) continue;
            $key = (string) ($i + 1);
            $sources[] = ['text' => is_string($pair['left'] ?? null) ? $pair['left'] : '',
                'role' => 'MATCHING_LEFT', 'option_key' => $key];
            $sources[] = ['text' => is_string($pair['right'] ?? null) ? $pair['right'] : '',
                'role' => 'MATCHING_RIGHT', 'option_key' => $key];
        }
        return $sources;
    }

    private function directiveMatches(string $text): array
    {
        $result = [];
        if (!preg_match_all('~(?:\*{1,2})?\b(Audio|Video)\s*:(?:\*{1,2})?\s*(https?://[^\s<>"\']+)~iu',
            $text, $matches, PREG_SET_ORDER)) return $result;
        foreach ($matches as $match) {
            $url = rtrim((string) $match[2], '.,;!?)]}*');
            $result[] = ['kind' => mb_strtoupper((string) $match[1], 'UTF-8'), 'url' => $url];
        }
        return $result;
    }

    private function driveFileId(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !in_array(strtolower((string) ($parts['host'] ?? '')), ['drive.google.com', 'www.drive.google.com'], true)
            || isset($parts['user']) || isset($parts['pass'])) return null;

        $path = (string) ($parts['path'] ?? '');
        $id = null;
        if (preg_match('~^/file/d/([A-Za-z0-9_-]{10,200})(?:/|$)~D', $path, $match)) $id = $match[1];
        elseif (in_array($path, ['/open', '/uc'], true)) {
            parse_str((string) ($parts['query'] ?? ''), $query);
            $candidate = $query['id'] ?? null;
            if (is_string($candidate) && preg_match('/^[A-Za-z0-9_-]{10,200}$/D', $candidate)) $id = $candidate;
        }
        return $id;
    }

    private function removeStoredFile(string $path, string $context): void
    {
        if (is_file($path) && !@unlink($path)) {
            log_message('warning', 'File media yatim tidak dapat dibersihkan ({context}): {path}', [
                'context' => $context,
                'path' => $path,
            ]);
        }
    }

    private function error(int $status, string $code, string $message): array
    {
        return compact('status', 'code', 'message') + ['ok' => false];
    }
}

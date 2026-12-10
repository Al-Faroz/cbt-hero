<?php

namespace App\Controllers\Api\Participant;

use App\Controllers\BaseController;
use App\Services\AttemptBootstrapService;
use App\Traits\ApiResponseTrait;

class BootstrapController extends BaseController
{
    use ApiResponseTrait;

    public function show(string $attemptId)
    {
        $auth = session()->get('participant_auth');
        return $this->respond((new AttemptBootstrapService())->bootstrap(
            (int) $auth['peserta_id'],
            (int) $attemptId,
            trim((string) $this->request->getHeaderLine('X-CBT-Client-Id')),
            (int) $this->request->getHeaderLine('X-CBT-Client-Generation')
        ));
    }

    public function media(string $attemptId, string $mediaId)
    {
        $auth = session()->get('participant_auth');
        $result = (new AttemptBootstrapService())->media(
            (int) $auth['peserta_id'],
            (int) $attemptId,
            (int) $mediaId
        );
        if (!($result['ok'] ?? false))
            return $this->apiError($result['code'], $result['message'], $result['status']);

        $row = $result['data'];
        if (($row['storage_type'] ?? '') !== 'LOCAL'
            || !preg_match('~^question-media/[a-f0-9]{40}\.(?:jpg|png|webp)$~D', (string) ($row['file_path'] ?? ''))) {
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        }
        $allowedMime = [
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];
        $extension = strtolower((string) pathinfo((string) $row['file_path'], PATHINFO_EXTENSION));
        $expectedMime = $allowedMime[$extension] ?? null;
        if ($expectedMime === null || ($row['mime_type'] ?? null) !== $expectedMime) {
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        }

        $storageRoot = realpath(WRITEPATH . 'uploads/question-media');
        $path = WRITEPATH . 'uploads/' . $row['file_path'];
        $realPath = realpath($path);
        if ($storageRoot === false || $realPath === false || dirname($realPath) !== $storageRoot
            || !is_file($realPath)) {
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        }

        $size = filesize($realPath);
        if ($size === false || $size < 1 || $size > 10 * 1024 * 1024) {
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        }
        $detectedMime = (new \\finfo(FILEINFO_MIME_TYPE))->file($realPath);
        if ($detectedMime !== $expectedMime) {
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        }
        $contents = file_get_contents($realPath);
        if ($contents === false || strlen($contents) !== $size) {
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        }

        return $this->response
            ->setHeader('Content-Type', $expectedMime)
            ->setHeader('Content-Length', (string) $size)
            ->setHeader('Content-Disposition', 'inline')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, max-age=300')
            ->setBody($contents);
    }

    private function respond(array $result)
    {
        return ($result['ok'] ?? false)
            ? $this->apiSuccess($result['data'], $result['status'])
            : $this->apiError($result['code'], $result['message'], $result['status'], $result['fields'] ?? []);
    }
}

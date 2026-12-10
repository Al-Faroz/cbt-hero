<?php

namespace App\Controllers\Api\Manager\Bank;

use App\Controllers\BaseController;
use App\Services\QuestionMediaService;
use App\Traits\ApiResponseTrait;
use Config\Database;

class MediaController extends BaseController
{
    use ApiResponseTrait;

    public function upload()
    {
        return $this->respond((new QuestionMediaService())->upload($this->request->getFile('file'), $this->actor()));
    }

    public function show(string $id)
    {
        $row = Database::connect()->table('media_assets')->where('id', (int) $id)->where('status', 'ACTIVE')->get()->getRowArray();
        if ($row === null) return $this->apiError('NOT_FOUND', 'Media tidak ditemukan.', 404);
        if ($row['storage_type'] === 'EXTERNAL') return $this->apiSuccess([
            'kind' => $row['media_kind'], 'provider' => $row['provider'], 'url' => $row['external_url'],
        ]);
        if (!preg_match('~^question-media/[a-f0-9]{40}\.(?:jpg|png|webp)$~D', (string) $row['file_path']))
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        $allowedMime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        $extension = strtolower((string) pathinfo((string) $row['file_path'], PATHINFO_EXTENSION));
        $expectedMime = $allowedMime[$extension] ?? null;
        if ($expectedMime === null || ($row['mime_type'] ?? null) !== $expectedMime)
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);

        $storageRoot = realpath(WRITEPATH . 'uploads/question-media');
        $realPath = realpath(WRITEPATH . 'uploads/' . $row['file_path']);
        if ($storageRoot === false || $realPath === false || dirname($realPath) !== $storageRoot || !is_file($realPath))
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        $size = filesize($realPath);
        if ($size === false || $size < 1 || $size > 10 * 1024 * 1024)
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        $detectedMime = (new \\finfo(FILEINFO_MIME_TYPE))->file($realPath);
        if ($detectedMime !== $expectedMime)
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        $contents = file_get_contents($realPath);
        if ($contents === false || strlen($contents) !== $size)
            return $this->apiError('NOT_FOUND', 'File media tidak tersedia.', 404);
        return $this->response->setHeader('Content-Type', $expectedMime)
            ->setHeader('Content-Length', (string) $size)
            ->setHeader('Content-Disposition', 'inline')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, max-age=300')
            ->setBody($contents);
    }

    private function actor(): int
    {
        return (int) (session()->get('manager_auth')['user_id'] ?? 0);
    }

    private function respond(array $result)
    {
        return ($result['ok'] ?? false) ? $this->apiSuccess($result['data'], $result['status'])
            : $this->apiError($result['code'], $result['message'], $result['status']);
    }
}

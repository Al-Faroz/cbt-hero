<?php

namespace App\Controllers\Api\Manager\Psychology;

use App\Controllers\BaseController;
use App\Services\PsychologyImportService;
use App\Traits\ApiResponseTrait;

class PsychologyImportController extends BaseController
{
    use ApiResponseTrait;

    public function index(string $versionId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyImportService())->jobs((int) $versionId));
    }

    public function template(string $format)
    {
        if ($format !== 'docx') return $this->apiError('NOT_FOUND', 'Template Psikologi V1 hanya tersedia dalam format Word DOCX.', 404);
        $result = (new PsychologyImportService())->template($format);
        if (!($result['ok'] ?? false))
            return $this->apiError($result['code'], $result['message'], $result['status']);
        $data = $result['data'];
        return $this->response->setHeader('Content-Type', $data['mime'])
            ->setHeader('Content-Disposition', 'attachment; filename="' . $data['filename'] . '"')
            ->setHeader('Cache-Control', 'no-store, private')->setBody($data['content']);
    }

    public function templateForVersion(string $versionId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        $result = (new PsychologyImportService())->templateForVersion((int) $versionId);
        if (!($result['ok'] ?? false))
            return $this->apiError($result['code'], $result['message'], $result['status']);
        $data = $result['data'];
        return $this->response->setHeader('Content-Type', $data['mime'])
            ->setHeader('Content-Disposition', 'attachment; filename="' . $data['filename'] . '"')
            ->setHeader('Cache-Control', 'no-store, private')->setBody($data['content']);
    }

    public function upload(string $versionId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyImportService())->upload(
            (int) $versionId, $this->request->getFile('file'), $this->actor()
        ));
    }

    public function show(string $versionId, string $jobId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyImportService())->job((int) $versionId, (int) $jobId));
    }

    public function validateJob(string $versionId, string $jobId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyImportService())->validate(
            (int) $versionId, (int) $jobId, $this->actor()
        ));
    }

    public function exclude(string $versionId, string $jobId, string $itemId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyImportService())->exclude(
            (int) $versionId, (int) $jobId, (int) $itemId, true, $this->actor()
        ));
    }

    public function includeItem(string $versionId, string $jobId, string $itemId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyImportService())->exclude(
            (int) $versionId, (int) $jobId, (int) $itemId, false, $this->actor()
        ));
    }

    public function commit(string $versionId, string $jobId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyImportService())->commit(
            (int) $versionId, (int) $jobId, $this->actor()
        ));
    }

    private function actor(): array
    {
        return [
            'user_id' => (int) (session()->get('manager_auth')['user_id'] ?? 0),
            'ip' => $this->request->getIPAddress(),
            'agent' => (string) $this->request->getUserAgent(),
        ];
    }

    private function respond(array $result)
    {
        return ($result['ok'] ?? false)
            ? $this->apiSuccess($result['data'] ?? [], $result['status'] ?? 200)
            : $this->apiError($result['code'], $result['message'], $result['status']);
    }
}

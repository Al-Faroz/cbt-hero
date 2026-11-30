<?php

namespace App\Controllers\Api\Manager\Psychology;

use App\Controllers\BaseController;
use App\Services\PsychologyResultService;
use App\Traits\ApiResponseTrait;

class PsychologyResultController extends BaseController
{
    use ApiResponseTrait;

    public function index(string $jadwalId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyResultService())->index((int) $jadwalId, $this->actor()));
    }

    public function pendingScoring(string $jadwalId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyResultService())->pendingScoring((int) $jadwalId, $this->actor()));
    }

    public function detail(string $snapshotId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyResultService())->detail((int) $snapshotId, $this->actor()));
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
            ? $this->apiSuccess($result['data'], $result['status'])
            : $this->apiError($result['code'], $result['message'], $result['status']);
    }
}

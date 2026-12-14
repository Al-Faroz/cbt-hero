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

    public function export(string $jadwalId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        $result = (new PsychologyResultService())->exportCsv((int) $jadwalId, $this->actor());
        if (!($result['ok'] ?? false))
            return $this->apiError($result['code'], $result['message'], $result['status']);
        return $this->response->setStatusCode(200)
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $result['data']['filename'] . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($result['data']['csv']);
    }

    public function exportXlsx(string $jadwalId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        $result = (new PsychologyResultService())->exportXlsx((int) $jadwalId, $this->actor());
        if (!($result['ok'] ?? false))
            return $this->apiError($result['code'], $result['message'], $result['status']);
        return $this->response->setStatusCode(200)
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $result['data']['filename'] . '"')
            ->setHeader('Cache-Control', 'no-store, private')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($result['data']['content']);
    }

    public function printable(string $jadwalId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Referrer-Policy', 'no-referrer');
        $result = (new PsychologyResultService())->printable((int) $jadwalId, $this->actor());
        if (!($result['ok'] ?? false)) {
            return $this->response->setStatusCode((int) $result['status'])->setBody(esc($result['message']));
        }
        return $this->response->setBody(view('manager/report/print', [
            'report' => $result['data'], 'pageTitle' => $result['data']['title'],
        ]));
    }

    public function individualPdf(string $snapshotId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Referrer-Policy', 'no-referrer');
        $result = (new PsychologyResultService())->detail((int) $snapshotId, $this->actor());
        if (!($result['ok'] ?? false)) {
            return $this->response->setStatusCode((int) $result['status'])->setBody(esc($result['message']));
        }
        return $this->response->setBody(view('manager/psychology/individual-print', [
            'data' => $result['data'], 'pageTitle' => 'Laporan Individu Psikologis',
        ]));
    }

    public function auditHistory(string $jadwalId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return $this->respond((new PsychologyResultService())->auditHistory((int) $jadwalId, $this->actor()));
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
            'role' => (string) (session()->get('manager_auth')['role'] ?? ''),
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

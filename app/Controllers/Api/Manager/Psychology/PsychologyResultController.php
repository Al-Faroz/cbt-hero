<?php

namespace App\Controllers\Api\Manager\Psychology;

use App\Controllers\BaseController;
use App\Services\PsychologyResultService;
use App\Services\PermissionService;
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
        if (!$this->canExportIndividualResults()) {
            return $this->apiError('FORBIDDEN',
                'Export hasil individual memerlukan izin export dan melihat detail respons Psikologi.', 403);
        }
        $this->response->setHeader('Cache-Control', 'no-store, private');
        $result = (new PsychologyResultService())->exportCsv((int) $jadwalId, $this->actor());
        if (!($result['ok'] ?? false))
            return $this->apiError($result['code'], $result['message'], $result['status']);
        $path = (string) ($result['data']['csv_path'] ?? '');
        if ($path === '' || !is_file($path)) {
            return $this->apiError('EXPORT_FAILED', 'File CSV sementara tidak ditemukan.', 500);
        }
        $response = $this->response->download($path, null)
            ->setFileName((string) $result['data']['filename'])
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Cache-Control', 'no-store, private')
            ->setHeader('X-Content-Type-Options', 'nosniff');
        register_shutdown_function(static function () use ($path): void {
            if (is_file($path)) @unlink($path);
        });
        return $response;
    }

    public function exportXlsx(string $jadwalId)
    {
        if (!$this->canExportIndividualResults()) {
            return $this->apiError('FORBIDDEN',
                'Export hasil individual memerlukan izin export dan melihat detail respons Psikologi.', 403);
        }
        $this->response->setHeader('Cache-Control', 'no-store, private');
        $result = (new PsychologyResultService())->exportXlsx((int) $jadwalId, $this->actor());
        if (!($result['ok'] ?? false))
            return $this->apiError($result['code'], $result['message'], $result['status']);
        $path = (string) ($result['data']['xlsx_path'] ?? '');
        if ($path === '' || !is_file($path)) {
            return $this->apiError('EXPORT_FAILED', 'File Excel sementara tidak ditemukan.', 500);
        }
        $filename = (string) $result['data']['filename'];
        $response = $this->response->download($path, null)
            ->setFileName($filename)
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Cache-Control', 'no-store, private')
            ->setHeader('X-Content-Type-Options', 'nosniff');
        register_shutdown_function(static function () use ($path): void {
            if (is_file($path)) @unlink($path);
        });
        return $response;
    }


    public function printSchedule(string $jadwalId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('X-Content-Type-Options', 'nosniff');
        $result = (new PsychologyResultService())->printableSchedule((int) $jadwalId, $this->actor());
        if (!($result['ok'] ?? false))
            return $this->apiError($result['code'], $result['message'], $result['status']);
        return view('manager/psychology/print', [
            'report' => $result['data'], 'pageTitle' => $result['data']['title'],
        ]);
    }

    public function printIndividual(string $snapshotId)
    {
        $this->response->setHeader('Cache-Control', 'no-store, private')
            ->setHeader('Pragma', 'no-cache')
            ->setHeader('X-Content-Type-Options', 'nosniff');
        $permissions = new PermissionService();
        $role = (string) ($this->actor()['role'] ?? '');
        if (!$permissions->hasPermission($role, PermissionService::PSYCHOLOGY_EXPORT)
            || !$permissions->hasPermission($role, PermissionService::PSYCHOLOGY_RESPONSES_VIEW)) {
            return $this->apiError('FORBIDDEN', 'PDF individual memerlukan izin export dan melihat detail respons Psikologi.', 403);
        }
        $result = (new PsychologyResultService())->printableIndividual((int) $snapshotId, $this->actor());
        if (!($result['ok'] ?? false))
            return $this->apiError($result['code'], $result['message'], $result['status']);
        return view('manager/psychology/print', [
            'report' => $result['data'], 'pageTitle' => $result['data']['title'],
        ]);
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

    private function canExportIndividualResults(): bool
    {
        $permissions = new PermissionService();
        $role = (string) (session()->get('manager_auth')['role'] ?? '');
        return $permissions->hasPermission($role, PermissionService::PSYCHOLOGY_EXPORT)
            && $permissions->hasPermission($role, PermissionService::PSYCHOLOGY_RESPONSES_VIEW);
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

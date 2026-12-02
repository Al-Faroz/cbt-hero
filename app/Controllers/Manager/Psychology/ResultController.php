<?php

namespace App\Controllers\Manager\Psychology;

use App\Controllers\BaseController;
use App\Services\PermissionService;

class ResultController extends BaseController
{
    public function index()
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        $role = (string) (session()->get('manager_auth')['role'] ?? '');
        $permissions = new PermissionService();
        return view('manager/psychology/results', [
            'auth' => session()->get('manager_auth'),
            'pageTitle' => 'Hasil Psikologis',
            'pageSubtitle' => 'Hasil & Laporan',
            'activeMenu' => 'report-psych',
            'canViewPsychologyResponses' => $permissions->hasPermission($role, PermissionService::PSYCHOLOGY_RESPONSES_VIEW),
            'canScorePsychology' => $permissions->hasPermission($role, PermissionService::PSYCHOLOGY_SCORING),
            'canExportPsychology' => $permissions->hasPermission($role, PermissionService::PSYCHOLOGY_EXPORT),
            'canFinalizePsychology' => $permissions->hasPermission($role, PermissionService::PSYCHOLOGY_FINALIZE),
            'canViewPsychologyAudit' => $permissions->hasPermission($role, PermissionService::PSYCHOLOGY_AUDIT_VIEW),
        ]);
    }
}

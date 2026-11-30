<?php

namespace App\Controllers\Manager\Psychology;

use App\Controllers\BaseController;

class ResultController extends BaseController
{
    public function index()
    {
        $this->response->setHeader('Cache-Control', 'no-store, private');
        return view('manager/psychology/results', [
            'auth' => session()->get('manager_auth'),
            'pageTitle' => 'Hasil Psikologis',
            'pageSubtitle' => 'Hasil & Laporan',
            'activeMenu' => 'report-psych',
        ]);
    }
}

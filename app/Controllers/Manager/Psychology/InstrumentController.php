<?php

namespace App\Controllers\Manager\Psychology;

use App\Controllers\BaseController;

class InstrumentController extends BaseController
{
    public function index()
    {
        return view('manager/psychology/instruments', [
            'auth' => session()->get('manager_auth'),
            'pageTitle' => 'Instrumen Psikologis',
            'pageSubtitle' => 'Master Ujian',
            'activeMenu' => 'exam-psychology',
        ]);
    }
}

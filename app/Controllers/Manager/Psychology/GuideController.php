<?php

namespace App\\Controllers\\Manager\\Psychology;

use App\\Controllers\\BaseController;

class GuideController extends BaseController
{
    public function index()
    {
        return view('manager/psychology/guide-poster', [
            'pageTitle' => 'Panduan Instrumen Psikologi',
        ]);
    }
}

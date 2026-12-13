<?php

namespace App\Controllers\Manager\Psychology;

use App\Controllers\BaseController;

final class GuideController extends BaseController
{
    public function index()
    {
        return view('manager/psychology/guide-poster');
    }
}

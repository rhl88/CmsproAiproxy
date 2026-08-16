<?php

namespace App\Apps\CmsproAiproxy\Controllers\User;

use Illuminate\Routing\Controller;

class ViewController extends Controller
{
    public function index()
    {
        return view('cmspro.aiproxy::User.index');
    }

    public function keys()
    {
        return view('cmspro.aiproxy::User.keys');
    }
}

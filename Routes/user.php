<?php

use App\Apps\CmsproAiproxy\Controllers\User\ViewController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ViewController::class, 'index']);
Route::get('/keys', [ViewController::class, 'keys']);

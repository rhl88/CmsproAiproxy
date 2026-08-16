<?php

use App\Apps\CmsproAiproxy\Controllers\User\UserKeyController;
use Illuminate\Support\Facades\Route;

Route::prefix('keys')->controller(UserKeyController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('{id}', 'show');
    Route::post('/', 'store');
    Route::delete('{id}', 'destroy');
    Route::put('{id}/status', 'updateStatus');
});

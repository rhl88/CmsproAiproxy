<?php

use App\Apps\CmsproAiproxy\Controllers\Admin\ApiKeyController;
use App\Apps\CmsproAiproxy\Controllers\Admin\CategoryController;
use App\Apps\CmsproAiproxy\Controllers\Admin\CategoryGroupController;
use App\Apps\CmsproAiproxy\Controllers\Admin\ChannelController;
use App\Apps\CmsproAiproxy\Controllers\Admin\GroupController;
use App\Apps\CmsproAiproxy\Controllers\Admin\LogController;
use App\Apps\CmsproAiproxy\Controllers\Admin\MappingController;
use App\Apps\CmsproAiproxy\Controllers\Admin\QuotaController;
use App\Apps\CmsproAiproxy\Controllers\Admin\SettingsController;
use App\Apps\CmsproAiproxy\Controllers\Admin\StatsController;
use App\Apps\CmsproAiproxy\Controllers\Admin\UserKeyAdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(function () {
    Route::prefix('categories')->controller(CategoryController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('all', 'all');
        Route::get('{id}', 'show');
        Route::post('/', 'store');
        Route::put('{id}', 'update');
        Route::delete('{id}', 'destroy');
        Route::put('{id}/status', 'updateStatus');
    });

    Route::prefix('category-groups')->controller(CategoryGroupController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('all', 'all');
        Route::get('{id}', 'show');
        Route::post('/', 'store');
        Route::put('{id}', 'update');
        Route::delete('{id}', 'destroy');
    });

    Route::prefix('channels')->controller(ChannelController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('all', 'all');
        Route::get('{id}', 'show');
        Route::get('{id}/models', 'models');
        Route::get('{id}/keys', 'keys');
        Route::post('/', 'store');
        Route::put('{id}', 'update');
        Route::delete('{id}', 'destroy');
        Route::put('{id}/status', 'updateStatus');
        Route::post('{id}/test', 'testConnection');
        Route::post('{id}/disable', 'disable');
        Route::post('{id}/enable', 'enable');
        Route::post('fix-abilities', 'fixAbilities');
    });

    Route::prefix('channel-keys')->controller(ChannelController::class)->group(function () {
        Route::put('{id}/enable', 'enableKey');
    });

    Route::prefix('mappings')->controller(MappingController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('{id}', 'show');
        Route::post('/', 'store');
        Route::post('probe', 'probe');
        Route::put('{id}', 'update');
        Route::delete('{id}', 'destroy');
        Route::put('{id}/status', 'updateStatus');
        Route::get('channels/{channelId}/used-models', 'usedModels');
    });

    Route::prefix('logs')->controller(LogController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('clear', 'clear');
    });

    Route::prefix('stats')->controller(StatsController::class)->group(function () {
        Route::get('dashboard', 'dashboard');
        Route::get('overview', 'overview');
        Route::get('by-channel', 'byChannel');
        Route::get('by-model-type', 'byModelType');
        Route::get('trend', 'trend');
        Route::get('by-api-key', 'byApiKey');
    });

    Route::prefix('quotas')->controller(QuotaController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('{id}/key-usage', 'keyUsage');
        Route::get('{id}', 'show');
        Route::post('/', 'store');
        Route::post('batch-delete', 'batchDelete');
        Route::put('{id}', 'update');
        Route::delete('{id}', 'destroy');
    });

    Route::prefix('apikeys')->controller(ApiKeyController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('{id}', 'show');
        Route::post('/', 'store');
        Route::put('{id}', 'update');
        Route::delete('{id}', 'destroy');
        Route::put('{id}/status', 'updateStatus');
    });

    Route::prefix('settings')->controller(SettingsController::class)->group(function () {
        Route::get('/', 'index');
        Route::put('/', 'update');
        Route::post('test-chat', 'testChat');
        Route::post('test-connection', 'testConnection');
        Route::post('probe-context', 'probeContext');
    });

    Route::prefix('debug')->controller(DebugController::class)->group(function () {
        Route::post('test', 'test');
    });

    Route::prefix('groups')->controller(GroupController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('all', 'all');
        Route::get('{id}', 'show');
        Route::post('/', 'store');
        Route::put('{id}', 'update');
        Route::delete('{id}', 'destroy');
    });

    Route::prefix('user-keys')->controller(UserKeyAdminController::class)->group(function () {
        Route::get('/', 'index');
        Route::delete('{id}', 'destroy');
        Route::put('{id}/status', 'updateStatus');
    });
});

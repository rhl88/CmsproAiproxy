<?php

use App\Apps\CmsproAiproxy\Controllers\Admin\DebugController;
use App\Apps\CmsproAiproxy\Controllers\Admin\ViewController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ViewController::class, 'categoryIndex']);
Route::get('/categories', [ViewController::class, 'categoryIndex']);
Route::get('/categories/form', [ViewController::class, 'categoryForm']);
Route::get('/channels', [ViewController::class, 'channelIndex']);
Route::get('/channels/form', [ViewController::class, 'channelForm']);
Route::get('/mappings', [ViewController::class, 'mappingIndex']);
Route::get('/mappings/form', [ViewController::class, 'mappingForm']);
Route::get('/logs', [ViewController::class, 'logIndex']);
Route::get('/dashboard', [ViewController::class, 'dashboardIndex']);
Route::get('/stats', [ViewController::class, 'statsIndex']);
Route::get('/quotas', [ViewController::class, 'quotaIndex']);
Route::get('/quotas/form', [ViewController::class, 'quotaForm']);
Route::get('/apikeys', [ViewController::class, 'apiKeyIndex']);
Route::get('/apikeys/form', [ViewController::class, 'apiKeyForm']);
Route::get('/settings', [ViewController::class, 'settingsIndex']);
Route::get('/test', [ViewController::class, 'testIndex']);
Route::get('/groups', [ViewController::class, 'groupIndex']);
Route::get('/groups/form', [ViewController::class, 'groupForm']);
Route::get('/category-groups', [ViewController::class, 'categoryGroupIndex']);
Route::get('/category-groups/form', [ViewController::class, 'categoryGroupForm']);
Route::get('/debug', [DebugController::class, 'index']);
Route::get('/user-keys', [ViewController::class, 'userKeyIndex']);

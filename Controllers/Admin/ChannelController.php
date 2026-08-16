<?php

namespace App\Apps\CmsproAiproxy\Controllers\Admin;

use App\Apps\CmsproAiproxy\Services\AbilityService;
use App\Apps\CmsproAiproxy\Services\ChannelKeyService;
use App\Apps\CmsproAiproxy\Services\ChannelService;
use App\Apps\CmsproAiproxy\Services\CircuitBreakerService;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ChannelController extends Controller
{
    protected $service;

    public function __construct(ChannelService $service) { $this->service = $service; }

    public function index(Request $request) { return response()->json($this->service->getList($request->all())); }
    public function all(Request $request) { return response()->json($this->service->getAll($request->all())); }
    public function show(int $id) { return response()->json($this->service->find($id)); }
    public function models(int $id) { return response()->json($this->service->getModels($id)); }
    public function store(Request $request) { return response()->json($this->service->create($request->all())); }
    public function update(Request $request, int $id) { return response()->json($this->service->update($id, $request->all())); }
    public function destroy(int $id) { return response()->json($this->service->delete($id)); }
    public function updateStatus(Request $request, int $id) { return response()->json($this->service->updateStatus($id, $request->input('status', 0))); }
    public function testConnection(int $id) { return response()->json($this->service->testConnection($id)); }

    public function fixAbilities()
    {
        $abilityService = app(AbilityService::class);
        [$success, $fail] = $abilityService->fixAbilities();
        return response()->json(ApiResponse::success([
            'success_count' => $success,
            'fail_count' => $fail,
        ]));
    }

    public function disable(int $id)
    {
        $channel = Channel::find($id);
        if (!$channel) {
            return response()->json(ApiResponse::error(50002, '渠道不存在'));
        }
        app(CircuitBreakerService::class)->disableChannel($channel, '手动禁用');
        return response()->json(ApiResponse::success());
    }

    public function enable(int $id)
    {
        $channel = Channel::find($id);
        if (!$channel) {
            return response()->json(ApiResponse::error(50002, '渠道不存在'));
        }
        app(CircuitBreakerService::class)->enableChannel($channel);
        return response()->json(ApiResponse::success());
    }

    /**
     * 获取渠道的 Key 列表（含禁用原因、禁用时间、自动恢复时间）
     */
    public function keys(int $id)
    {
        $channel = Channel::find($id);
        if (!$channel) {
            return response()->json(ApiResponse::error(50002, '渠道不存在'));
        }

        $keyService = app(ChannelKeyService::class);
        // 先激活已过期的临时禁用 Key，确保返回的状态是最新
        $keyService->reactivateExpiredKeys($channel);

        $keys = ChannelKey::where('channel_id', $id)
            ->orderBy('key_index')
            ->get()
            ->map(function (ChannelKey $key) {
                return [
                    'id' => $key->id,
                    'key_index' => $key->key_index,
                    'key_value' => $key->key_value,
                    'remark' => $key->remark,
                    'status' => $key->status,
                    'disabled_reason' => $key->disabled_reason,
                    'disabled_time' => $key->disabled_time ? $key->disabled_time->format('Y-m-d H:i:s') : null,
                    'disabled_until' => $key->disabled_until ? $key->disabled_until->format('Y-m-d H:i:s') : null,
                    'is_permanent_disabled' => $key->status === 0 && $key->disabled_until === null,
                    'create_time' => $key->create_time ? $key->create_time->format('Y-m-d H:i:s') : null,
                ];
            });

        return response()->json(ApiResponse::success([
            'channel_id' => $id,
            'channel_name' => $channel->name,
            'is_multi_key' => (bool) $channel->is_multi_key,
            'items' => $keys,
        ]));
    }

    /**
     * 手动启用指定 Key（用于恢复永久禁用或临时禁用的 Key）
     */
    public function enableKey(int $id)
    {
        $key = ChannelKey::find($id);
        if (!$key) {
            return response()->json(ApiResponse::error(50002, 'Key不存在'));
        }

        $keyService = app(ChannelKeyService::class);
        $keyService->enableKey($key);

        return response()->json(ApiResponse::success([
            'id' => $key->id,
            'key_index' => $key->key_index,
            'status' => $key->status,
        ]));
    }
}


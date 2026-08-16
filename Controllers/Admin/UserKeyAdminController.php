<?php

namespace App\Apps\CmsproAiproxy\Controllers\Admin;

use App\Apps\CmsproAiproxy\Models\ApiKey;
use App\Apps\CmsproAiproxy\Models\ApiKeyQuota;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class UserKeyAdminController extends Controller
{
    /**
     * 用户端密钥列表（仅筛选 user_id 不为空的密钥）
     */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        $query = ApiKey::whereNotNull('user_id')->with('quotas');

        $perPage = $request->input('per_page', 15);
        $items = $query->orderBy('id', 'desc')->paginate($perPage);

        $items->through(function ($item) {
            return [
                'id' => $item->id,
                'user_id' => $item->user_id,
                'name' => $item->name,
                'key' => $item->key,
                'key_masked' => $item->key_masked,
                'group_name' => $item->group_name ?? 'default',
                'status' => $item->status,
                'create_time' => $item->create_time ? $item->create_time->format('Y-m-d H:i:s') : null,
                'update_time' => $item->update_time ? $item->update_time->format('Y-m-d H:i:s') : null,
            ];
        });

        return response()->json(ApiResponse::paginate($items));
    }

    /**
     * 更新密钥状态
     */
    public function updateStatus(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $item = ApiKey::where('id', $id)->whereNotNull('user_id')->first();
        if (!$item) {
            return response()->json(ApiResponse::error(50002, '密钥不存在'));
        }

        $status = $request->input('status', 1);
        $item->update(['status' => $status]);

        return response()->json(ApiResponse::success());
    }

    /**
     * 删除密钥
     */
    public function destroy(int $id): \Illuminate\Http\JsonResponse
    {
        $item = ApiKey::where('id', $id)->whereNotNull('user_id')->first();
        if (!$item) {
            return response()->json(ApiResponse::error(50002, '密钥不存在'));
        }

        ApiKeyQuota::where('api_key_id', $id)->delete();
        $item->delete();

        return response()->json(ApiResponse::success());
    }
}

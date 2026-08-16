<?php

namespace App\Apps\CmsproAiproxy\Controllers\User;

use App\Apps\CmsproAiproxy\Models\ApiKey;
use App\Apps\CmsproAiproxy\Models\ApiKeyQuota;
use App\Apps\CmsproAiproxy\Models\Category;
use App\Http\Responses\ApiResponse;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class UserKeyController extends Controller
{
    /**
     * 当前登录用户
     */
    protected function user()
    {
        return Auth::guard('web')->user();
    }

    /**
     * 检查用户端密钥管理是否开启
     */
    protected function checkEnabled(): ?array
    {
        $enabled = ConfigItem::where('code', 'app_cmspro_aiproxy_user_key_enabled')->value('value');
        if ((string) $enabled !== '1') {
            return ApiResponse::error(50001, '用户端密钥管理未开启，请联系管理员');
        }
        return null;
    }

    /**
     * 获取用户最大密钥数
     */
    protected function getMaxKeyCount(): int
    {
        $value = ConfigItem::where('code', 'app_cmspro_aiproxy_user_key_max_count')->value('value');
        return max(1, min(100, (int) ($value ?? 5)));
    }

    /**
     * 当前用户是否属于允许申请密钥的用户组
     * 未配置任何用户组时不允许申请；配置后仅所选用户组的用户可申请
     */
    protected function isGroupAllowed(): bool
    {
        $allowedIds = array_filter(explode(',', (string) ConfigItem::where('code', 'app_cmspro_aiproxy_user_key_groups')->value('value')));
        if (empty($allowedIds)) {
            return false;
        }

        $groupId = (int) ($this->user()->group_id ?? 0);
        return in_array($groupId, array_map('intval', $allowedIds), true);
    }

    /**
     * 校验当前用户是否属于允许申请密钥的用户组
     */
    protected function checkGroupAllowed(): ?array
    {
        $allowedIds = array_filter(explode(',', (string) ConfigItem::where('code', 'app_cmspro_aiproxy_user_key_groups')->value('value')));
        if (empty($allowedIds)) {
            return ApiResponse::error(50004, '管理员未配置允许申请密钥的用户组，暂不可申请');
        }

        if (!$this->isGroupAllowed()) {
            return ApiResponse::error(50004, '你所在的用户组不允许自助申请密钥，请联系管理员');
        }
        return null;
    }

    /**
     * 当前用户的密钥列表
     */
    public function index(Request $request): array
    {
        $check = $this->checkEnabled();
        if ($check) return $check;

        $user = $this->user();
        $query = ApiKey::where('user_id', $user->id);

        $perPage = $request->input('per_page', 20);
        $items = $query->orderBy('id', 'desc')->paginate($perPage);

        $items->through(fn ($item) => $this->formatItem($item));

        $result = ApiResponse::paginate($items);
        // 附加可申请标志：前端据此控制「申请密钥」入口显隐
        $result['data']['can_create'] = $this->isGroupAllowed();

        return $result;
    }

    /**
     * 用户自助申请密钥
     */
    public function store(Request $request): array
    {
        $check = $this->checkEnabled();
        if ($check) return $check;

        $check = $this->checkGroupAllowed();
        if ($check) return $check;

        $user = $this->user();

        // 检查数量限制
        $currentCount = ApiKey::where('user_id', $user->id)->count();
        $maxCount = $this->getMaxKeyCount();
        if ($currentCount >= $maxCount) {
            return ApiResponse::error(50003, "密钥数量已达上限（{$maxCount}个），请先删除旧密钥再申请");
        }

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'group_name' => 'nullable|string|max:64',
        ]);

        // 生成密钥：sk-user-{32位随机hex}
        $rawKey = 'sk-user-' . Str::random(32);
        $secretHash = hash('sha256', $rawKey);

        $item = ApiKey::create([
            'user_id' => $user->id,
            'name' => $data['name'],
            'key' => $rawKey,
            'secret_hash' => $secretHash,
            'group_name' => $data['group_name'] ?? 'default',
            'status' => 1,
        ]);

        $result = $this->formatItem($item);
        $result['raw_key'] = $rawKey;

        return ApiResponse::success($result);
    }

    /**
     * 获取密钥详情（含完整密钥）
     */
    public function show(int $id): array
    {
        $check = $this->checkEnabled();
        if ($check) return $check;

        $user = $this->user();
        $item = ApiKey::where('id', $id)->where('user_id', $user->id)->first();
        if (!$item) {
            return ApiResponse::error(50002, '密钥不存在');
        }

        $result = $this->formatItem($item);
        $result['key'] = $item->key;

        return ApiResponse::success($result);
    }

    /**
     * 删除密钥
     */
    public function destroy(int $id): array
    {
        $check = $this->checkEnabled();
        if ($check) return $check;

        $user = $this->user();
        $item = ApiKey::where('id', $id)->where('user_id', $user->id)->first();
        if (!$item) {
            return ApiResponse::error(50002, '密钥不存在');
        }

        ApiKeyQuota::where('api_key_id', $id)->delete();
        $item->delete();

        return ApiResponse::success();
    }

    /**
     * 更新密钥状态（启用/禁用）
     */
    public function updateStatus(Request $request, int $id): array
    {
        $check = $this->checkEnabled();
        if ($check) return $check;

        $user = $this->user();
        $item = ApiKey::where('id', $id)->where('user_id', $user->id)->first();
        if (!$item) {
            return ApiResponse::error(50002, '密钥不存在');
        }

        $status = $request->input('status', 1);
        $item->update(['status' => $status]);

        return ApiResponse::success();
    }

    /**
     * 格式化密钥数据
     */
    protected function formatItem(ApiKey $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'key_masked' => $item->key_masked,
            'group_name' => $item->group_name ?? 'default',
            'status' => $item->status,
            'status_label' => $item->status === 1 ? '启用' : '禁用',
            'expires_at' => $item->expires_at ? $item->expires_at->format('Y-m-d H:i:s') : null,
            'create_time' => $item->create_time ? $item->create_time->format('Y-m-d H:i:s') : null,
            'update_time' => $item->update_time ? $item->update_time->format('Y-m-d H:i:s') : null,
        ];
    }
}

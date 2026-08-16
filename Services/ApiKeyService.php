<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\ApiKey;
use App\Apps\CmsproAiproxy\Models\ApiKeyQuota;
use App\Apps\CmsproAiproxy\Models\Category;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Str;

class ApiKeyService
{
    /**
     * 密钥列表
     */
    public function getList(array $params): array
    {
        $query = ApiKey::with('quotas');

        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }
        if (isset($params['name']) && $params['name'] !== '') {
            $query->where('name', 'like', '%' . $params['name'] . '%');
        }

        $perPage = $params['per_page'] ?? 20;
        $items = $query->orderBy('id', 'desc')->paginate($perPage);
        $items->through(fn ($item) => $this->formatItem($item));

        return ApiResponse::paginate($items);
    }

    /**
     * 密钥详情
     */
    public function find(int $id): array
    {
        $item = ApiKey::with('quotas')->find($id);
        if (!$item) {
            return ApiResponse::error(50002, '密钥不存在');
        }
        return ApiResponse::success($this->formatItem($item, true));
    }

    /**
     * 创建密钥
     */
    public function create(array $data): array
    {
        // 生成密钥：sk-aiproxy-{32位随机hex}
        $rawKey = 'sk-aiproxy-' . Str::random(32);
        $secretHash = hash('sha256', $rawKey);

        $data['key'] = $rawKey;
        $data['secret_hash'] = $secretHash;

        // 处理分类权限
        if (isset($data['allowed_categories']) && is_string($data['allowed_categories'])) {
            $data['allowed_categories'] = array_map('intval', explode(',', $data['allowed_categories']));
        }

        $item = ApiKey::create($data);

        // 创建额度配置
        $quotas = $data['quotas'] ?? [];
        foreach ($quotas as $quotaData) {
            $quotaData['api_key_id'] = $item->id;
            $quotaData['quota_remaining'] = ($quotaData['quota_limit'] ?? 0) - ($quotaData['quota_used'] ?? 0);
            ApiKeyQuota::create($quotaData);
        }

        $item->load('quotas');

        // 返回时包含完整密钥（仅此一次）
        $result = $this->formatItem($item, true);
        $result['raw_key'] = $rawKey;

        return ApiResponse::success($result);
    }

    /**
     * 更新密钥
     */
    public function update(int $id, array $data): array
    {
        $item = ApiKey::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '密钥不存在');
        }

        // 处理分类权限
        if (isset($data['allowed_categories']) && is_string($data['allowed_categories'])) {
            $data['allowed_categories'] = array_map('intval', explode(',', $data['allowed_categories']));
        }

        // 禁止通过更新修改密钥值和哈希
        unset($data['key'], $data['secret_hash']);

        $item->update($data);

        // 更新额度配置：先删后增
        if (isset($data['quotas'])) {
            ApiKeyQuota::where('api_key_id', $id)->delete();
            foreach ($data['quotas'] as $quotaData) {
                $quotaData['api_key_id'] = $id;
                $quotaData['quota_used'] = $quotaData['quota_used'] ?? 0;
                $quotaData['quota_remaining'] = ($quotaData['quota_limit'] ?? 0) - $quotaData['quota_used'];
                ApiKeyQuota::create($quotaData);
            }
        }

        $item->load('quotas');
        return ApiResponse::success($this->formatItem($item, true));
    }

    /**
     * 删除密钥
     */
    public function delete(int $id): array
    {
        $item = ApiKey::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '密钥不存在');
        }

        // 同时删除关联额度
        ApiKeyQuota::where('api_key_id', $id)->delete();
        $item->delete();

        return ApiResponse::success();
    }

    /**
     * 更新密钥状态
     */
    public function updateStatus(int $id, int $status): array
    {
        $item = ApiKey::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '密钥不存在');
        }
        $item->update(['status' => $status]);
        return ApiResponse::success();
    }

    /**
     * 通过 Bearer Token 验证密钥
     * @return ApiKey|null 验证通过返回密钥对象，失败返回null
     */
    public function validateBearerToken(?string $bearerToken): ?ApiKey
    {
        if (empty($bearerToken)) {
            return null;
        }

        $secretHash = hash('sha256', $bearerToken);

        return ApiKey::where('secret_hash', $secretHash)
            ->where('status', 1)
            ->first();
    }

    /**
     * 格式化密钥数据
     */
    protected function formatItem(ApiKey $item, bool $withDetail = false): array
    {
        // 将分类ID转为中文名称
        $categoryNames = [];
        $categoryIds = $item->allowed_categories ?? [];
        if (!empty($categoryIds)) {
            $categories = Category::whereIn('id', $categoryIds)->pluck('name', 'id');
            foreach ($categoryIds as $cid) {
                $categoryNames[] = $categories[$cid] ?? $cid;
            }
        }

        $result = [
            'id' => $item->id,
            'name' => $item->name,
            'key' => $item->key,
            'key_masked' => $item->key_masked,
            'group_name' => $item->group_name ?? 'default',
            'allowed_categories' => $categoryIds,
            'allowed_category_names' => $categoryNames,
            'status' => $item->status,
            'status_label' => $item->status === 1 ? '启用' : '禁用',
            'expires_at' => $item->expires_at ? $item->expires_at->format('Y-m-d H:i:s') : null,
            'is_expired' => $item->expires_at ? now()->isAfter($item->expires_at) : false,
            'create_time' => $item->create_time ? $item->create_time->format('Y-m-d H:i:s') : null,
            'update_time' => $item->update_time ? $item->update_time->format('Y-m-d H:i:s') : null,
        ];

        if ($withDetail) {
            $result['key'] = $item->key;
            $result['quotas'] = $item->quotas->map(function ($q) {
                return $this->formatQuota($q);
            })->toArray();
        }

        return $result;
    }

    /**
     * 格式化额度数据
     */
    protected function formatQuota(ApiKeyQuota $q): array
    {
        $resetLabels = [
            'rolling_window' => '滚动窗口',
            'daily' => '自然日重置',
            'monthly' => '自然月重置',
            'periodic' => '周期滚动',
        ];
        $resetDesc = $resetLabels[$q->reset_type] ?? $q->reset_type;
        if ($q->reset_type === 'rolling_window' && $q->window_minutes) {
            $desc = '每' . ($q->window_minutes >= 1440 ? ($q->window_minutes / 1440) . '天' : ($q->window_minutes >= 60 ? ($q->window_minutes / 60) . '小时' : $q->window_minutes . '分钟')) . '滚动';
        } elseif ($q->reset_type === 'daily' && $q->reset_hour !== null) {
            $desc = '每日 ' . sprintf('%02d:00 UTC', $q->reset_hour);
        } elseif ($q->reset_type === 'monthly' && $q->reset_day && $q->reset_hour !== null) {
            $desc = '每月 ' . $q->reset_day . '号 ' . sprintf('%02d:00 UTC', $q->reset_hour);
        } elseif ($q->reset_type === 'periodic' && $q->period_days) {
            $desc = '每 ' . $q->period_days . ' 天周期';
        } else {
            $desc = $resetDesc;
        }

        return [
            'id' => $q->id,
            'api_key_id' => $q->api_key_id,
            'quota_type' => $q->quota_type,
            'quota_limit' => $q->quota_limit,
            'quota_used' => $q->quota_used,
            'quota_remaining' => $q->quota_remaining,
            'usage_percent' => $q->quota_limit > 0 ? round($q->quota_used / $q->quota_limit * 100, 1) : 0,
            'reset_type' => $q->reset_type,
            'reset_type_label' => $desc,
            'window_minutes' => $q->window_minutes,
            'reset_hour' => $q->reset_hour,
            'reset_day' => $q->reset_day,
            'period_days' => $q->period_days,
            'reset_at' => $q->reset_at,
        ];
    }
}

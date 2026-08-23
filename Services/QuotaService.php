<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\Log;
use App\Apps\CmsproAiproxy\Models\Quota;
use App\Http\Responses\ApiResponse;

class QuotaService
{
    public function getList(array $params): array
    {
        $query = Quota::with('channel');

        if (isset($params['channel_id']) && $params['channel_id'] !== '') {
            $query->where('channel_id', $params['channel_id']);
        }
        if (isset($params['quota_type']) && $params['quota_type'] !== '') {
            $query->where('quota_type', $params['quota_type']);
        }
        if (isset($params['model']) && $params['model'] !== '') {
            $query->where('model', $params['model']);
        }

        $perPage = $params['per_page'] ?? 20;
        $items = $query->orderBy('id', 'desc')->paginate($perPage);

        $items->through(fn ($item) => $this->formatItem($item));

        return ApiResponse::paginate($items);
    }

    public function find(int $id): array
    {
        $item = Quota::with('channel')->find($id);
        if (!$item) {
            return ApiResponse::error(50002, '额度记录不存在');
        }
        return ApiResponse::success($this->formatItem($item));
    }

    public function create(array $data): array
    {
        $data['quota_remaining'] = max(0, $data['quota_limit'] - ($data['quota_used'] ?? 0));
        $item = Quota::create($data);
        $item->load('channel');
        return ApiResponse::success($this->formatItem($item));
    }

    public function update(int $id, array $data): array
    {
        $item = Quota::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '额度记录不存在');
        }

        if (isset($data['quota_limit'])) {
            $data['quota_remaining'] = max(0, $data['quota_limit'] - $item->quota_used);
        }

        $item->update($data);
        $item->load('channel');
        return ApiResponse::success($this->formatItem($item));
    }

    public function delete(int $id): array
    {
        $item = Quota::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '额度记录不存在');
        }

        $item->delete();
        return ApiResponse::success();
    }

    public function batchDelete(array $ids): array
    {
        $items = Quota::whereIn('id', $ids)->get();
        if ($items->isEmpty()) {
            return ApiResponse::error(50002, '未找到要删除的额度记录');
        }

        $deletedCount = $items->count();
        Quota::whereIn('id', $ids)->delete();
        
        return ApiResponse::success(['deleted_count' => $deletedCount]);
    }

    /**
     * 查询额度下各渠道Key的使用量明细（多Key渠道按Key维度统计成功调用量）
     *
     * 统计口径与额度消费一致：仅统计成功调用（含降级成功，status>=1），
     * 起点为额度上次重置时间（无重置记录时取额度创建时间），
     * 因此各Key用量之和与额度列表中的已使用量对齐。
     */
    public function keyUsage(int $id): array
    {
        $quota = Quota::with('channel')->find($id);
        if (!$quota) {
            return ApiResponse::error(50002, '额度记录不存在');
        }

        // 统计起点：上次重置时间，无则取额度创建时间
        $since = $quota->reset_at ?: $quota->create_time;

        $query = Log::where('channel_id', $quota->channel_id)
            ->where('status', '>=', 1)
            ->whereNotNull('key_index')
            ->where('create_time', '>=', $since);

        // 模型级额度按实际调用模型过滤；渠道级额度（model为空）统计全部模型
        if ($quota->model !== null && $quota->model !== '') {
            $query->where('actual_model', $quota->model);
        }

        $usageRows = $query->groupBy('key_index')
            ->selectRaw('key_index, COUNT(*) AS request_count, COALESCE(SUM(total_tokens), 0) AS token_count')
            ->get()
            ->keyBy('key_index');

        $keys = ChannelKey::where('channel_id', $quota->channel_id)
            ->orderBy('key_index')
            ->get();

        // 单Key渠道未启用Key池时无 channel_keys 记录，将全部用量归入默认Key #0
        if ($keys->isEmpty()) {
            $defaultKey = new ChannelKey();
            $defaultKey->key_index = 0;
            $defaultKey->remark = '默认Key';
            $defaultKey->status = 1;
            $defaultKey->disabled_reason = null;
            $keys = collect([$defaultKey]);
        }

        $items = $keys->map(function (ChannelKey $key) use ($usageRows, $quota) {
            $row = $usageRows->get($key->key_index);
            $requestCount = (int) ($row->request_count ?? 0);
            $tokenCount = (int) ($row->token_count ?? 0);

            // 各Key已使用量按额度类型对应：tokens按Token数，requests/rpm按请求次数
            $used = $quota->quota_type === 'tokens' ? $tokenCount : $requestCount;
            $remaining = max(0, $quota->quota_limit - $used);
            $percent = $quota->quota_limit > 0 ? round($used / $quota->quota_limit * 100, 1) : 0;

            return [
                'key_index' => $key->key_index,
                'remark' => $key->remark,
                'status' => $key->status,
                'disabled_reason' => $key->disabled_reason,
                'request_count' => $requestCount,
                'token_count' => $tokenCount,
                'quota_limit' => $quota->quota_limit,
                'used' => $used,
                'remaining' => $remaining,
                'usage_percent' => min(100.0, $percent),
            ];
        })->values()->all();

        return ApiResponse::success([
            'quota' => $this->formatItem($quota),
            'items' => $items,
        ]);
    }

    /**
     * 检查渠道+模型+类型的配额是否可用
     * @return array ['allowed' => bool, 'quota' => Quota|null, 'reason' => string]
     */
    public function checkQuota(int $channelId, ?string $model, string $quotaType): array
    {
        $quota = $this->findQuota($channelId, $model, $quotaType);
        if (!$quota) {
            return ['allowed' => true, 'quota' => null, 'reason' => ''];
        }

        // 检查是否需要重置
        $this->maybeResetQuota($quota);

        // 重新加载获取最新数据
        $quota->refresh();

        if ($quota->quota_used >= $quota->quota_limit) {
            $label = $model ?: $quota->channel?->name;
            return ['allowed' => false, 'quota' => $quota, 'reason' => "{$label} {$quotaType} 额度已用完 ({$quota->quota_used}/{$quota->quota_limit})"];
        }

        return ['allowed' => true, 'quota' => $quota, 'reason' => ''];
    }

    /**
     * 消费配额（原子化记账）
     *
     * 成功调用的用量是既成事实，无条件原子递增如实记账（含超限场景：
     * 如单次 tokens 用量超过额度上限，used 仍需累计，否则额度页恒显示 0）；
     * 是否放行的拦截职责在 checkQuota 预检，记账与拦截职责分离。
     * quota_remaining 为展示字段，递增后二次同步 max(0, ...) 防负数
     */
    public function consumeQuota(int $channelId, ?string $model, string $quotaType, int $amount = 1): void
    {
        $quota = $this->findQuota($channelId, $model, $quotaType);
        if (!$quota) {
            return;
        }

        // 先检查是否需要重置
        $this->maybeResetQuota($quota);

        $amount = max(0, $amount);
        if ($amount === 0) {
            return;
        }

        // 无条件原子递增（记账如实反映用量，拦截在预检层完成）
        Quota::where('id', $quota->id)
            ->update(['quota_used' => \Illuminate\Support\Facades\DB::raw('quota_used + ' . $amount)]);

        // 同步剩余量（展示用途，防负数）
        $quota->refresh();
        $quota->quota_remaining = max(0, $quota->quota_limit - $quota->quota_used);
        $quota->save();
    }

    /**
     * 查找渠道+模型+类型的配额记录
     * 优先匹配具体模型，未命中回退到渠道级（model 为空串或 NULL）
     *
     * 修复点：回退查询的 orWhereNull 必须用闭包分组，否则生成
     * `(channel_id=? AND quota_type=? AND model='') OR model IS NULL`，
     * 会命中任意渠道的 NULL 记录；同时避免复用同一 builder 导致
     * 模型条件叠加（model=? AND model=''）永远为假
     */
    protected function findQuota(int $channelId, ?string $model, string $quotaType): ?Quota
    {
        if ($model !== null && $model !== '') {
            $quota = Quota::where('channel_id', $channelId)
                ->where('quota_type', $quotaType)
                ->where('model', $model)
                ->first();
            if ($quota) {
                return $quota;
            }
        }

        return Quota::where('channel_id', $channelId)
            ->where('quota_type', $quotaType)
            ->where(fn ($q) => $q->where('model', '')->orWhereNull('model'))
            ->first();
    }

    /**
     * 根据 reset_type 判断是否需要重置额度
     */
    protected function maybeResetQuota(Quota $quota): void
    {
        $now = now();
        $resetAt = $quota->reset_at ? \Carbon\Carbon::parse($quota->reset_at) : null;

        $shouldReset = false;

        switch ($quota->reset_type) {
            case 'rolling_window':
                // 滚动窗口：reset_at 记录的是窗口起始时间，窗口过期则重置
                if ($resetAt && $now->greaterThanOrEqualTo($resetAt->copy()->addMinutes($quota->window_minutes ?? 60))) {
                    $shouldReset = true;
                } elseif (!$resetAt) {
                    $shouldReset = true;
                }
                break;

            case 'daily':
                // 自然日重置：检查是否已过重置小时点
                if ($resetAt) {
                    $nextReset = $resetAt->copy()->addDay()->setHour($quota->reset_hour ?? 0)->setMinute(0)->setSecond(0);
                    if ($now->greaterThanOrEqualTo($nextReset)) {
                        $shouldReset = true;
                    }
                } else {
                    $shouldReset = true;
                }
                break;

            case 'monthly':
                // 自然月重置：检查是否已过月重置日
                if ($resetAt && $quota->reset_day && $quota->reset_hour !== null) {
                    $nextReset = $resetAt->copy()->addMonthsNoOverflow(1)->setDay($quota->reset_day)->setHour($quota->reset_hour)->setMinute(0)->setSecond(0);
                    if ($now->greaterThanOrEqualTo($nextReset)) {
                        $shouldReset = true;
                    }
                } elseif (!$resetAt) {
                    $shouldReset = true;
                }
                break;

            case 'periodic':
                // 周期滚动：检查距离上次重置是否超过周期天数
                if ($resetAt && $quota->period_days) {
                    $nextReset = $resetAt->copy()->addDays($quota->period_days);
                    if ($now->greaterThanOrEqualTo($nextReset)) {
                        $shouldReset = true;
                    }
                } elseif (!$resetAt) {
                    $shouldReset = true;
                }
                break;
        }

        if ($shouldReset) {
            $quota->quota_used = 0;
            $quota->quota_remaining = $quota->quota_limit;
            $quota->reset_at = $now;
            $quota->save();
        }
    }

    protected function formatItem(Quota $item): array
    {
        $resetLabels = [
            'rolling_window' => '滚动窗口',
            'daily' => '自然日重置',
            'monthly' => '自然月重置',
            'periodic' => '周期滚动',
        ];
        $resetDesc = $resetLabels[$item->reset_type] ?? $item->reset_type;
        if ($item->reset_type === 'rolling_window' && $item->window_minutes) {
            $desc = '每' . ($item->window_minutes >= 1440 ? ($item->window_minutes / 1440) . '天' : ($item->window_minutes >= 60 ? ($item->window_minutes / 60) . '小时' : $item->window_minutes . '分钟')) . '滚动';
        } elseif ($item->reset_type === 'daily' && $item->reset_hour !== null) {
            $desc = '每日 ' . sprintf('%02d:00 UTC', $item->reset_hour);
        } elseif ($item->reset_type === 'monthly' && $item->reset_day && $item->reset_hour !== null) {
            $desc = '每月 ' . $item->reset_day . '号 ' . sprintf('%02d:00 UTC', $item->reset_hour);
        } elseif ($item->reset_type === 'periodic' && $item->period_days) {
            $desc = '每 ' . $item->period_days . ' 天周期';
        } else {
            $desc = $resetDesc;
        }

        // 多Key维度：查询该渠道下各Key的独立使用量，供前端按Key展示额度四列
        $keysUsage = $this->loadKeysUsage($item);

        return [
            'id' => $item->id,
            'channel_id' => $item->channel_id,
            'channel_name' => $item->channel?->name,
            'model' => $item->model,
            'model_label' => $item->model ?: '渠道级（全部模型）',
            'quota_type' => $item->quota_type,
            'quota_limit' => $item->quota_limit,
            'quota_used' => $item->quota_used,
            'quota_remaining' => $item->quota_remaining,
            'usage_percent' => $item->quota_limit > 0 ? round($item->quota_used / $item->quota_limit * 100, 1) : 0,
            'reset_type' => $item->reset_type,
            'reset_type_label' => $desc,
            'window_minutes' => $item->window_minutes,
            'reset_hour' => $item->reset_hour,
            'reset_day' => $item->reset_day,
            'period_days' => $item->period_days,
            'reset_at' => $item->reset_at,
            'create_time' => $item->create_time,
            'update_time' => $item->update_time,
            // 多Key渠道返回各Key独立用量；单Key渠道返回空数组，前端沿用聚合值
            'key_count' => $keysUsage['key_count'],
            'keys_usage' => $keysUsage['items'],
        ];
    }

    /**
     * 加载额度对应渠道下各Key的独立使用量
     *
     * 统计口径与keyUsage()一致：仅统计成功调用（status>=1），
     * 起点为额度上次重置时间（无重置记录时取额度创建时间），
     * 模型级额度按actual_model过滤，渠道级额度（model为空）统计全部模型。
     *
     * 单Key渠道（无 channel_keys 记录）返回 key_count=0、items=[]，
     * 前端据此沿用聚合值展示，避免为单Key渠道渲染冗余分项。
     */
    protected function loadKeysUsage(Quota $quota): array
    {
        $keys = ChannelKey::where('channel_id', $quota->channel_id)
            ->orderBy('key_index')
            ->get();

        // 单Key渠道未启用Key池时无 channel_keys 记录，无需按Key分项
        if ($keys->isEmpty()) {
            return ['key_count' => 0, 'items' => []];
        }

        $since = $quota->reset_at ?: $quota->create_time;

        $query = Log::where('channel_id', $quota->channel_id)
            ->where('status', '>=', 1)
            ->whereNotNull('key_index')
            ->where('create_time', '>=', $since);

        if ($quota->model !== null && $quota->model !== '') {
            $query->where('actual_model', $quota->model);
        }

        $usageRows = $query->groupBy('key_index')
            ->selectRaw('key_index, COUNT(*) AS request_count, COALESCE(SUM(total_tokens), 0) AS token_count')
            ->get()
            ->keyBy('key_index');

        $items = $keys->map(function (ChannelKey $key) use ($usageRows, $quota) {
            $row = $usageRows->get($key->key_index);
            $requestCount = (int) ($row->request_count ?? 0);
            $tokenCount = (int) ($row->token_count ?? 0);

            // 各Key已使用量按额度类型对应：tokens按Token数，requests/rpm按请求次数
            $used = $quota->quota_type === 'tokens' ? $tokenCount : $requestCount;
            // 各Key独立剩余量：总额度减去该Key已用（不低于0）
            $remaining = max(0, $quota->quota_limit - $used);
            // 各Key独立使用百分比：基于总额度
            $percent = $quota->quota_limit > 0 ? round($used / $quota->quota_limit * 100, 1) : 0;

            return [
                'key_index' => $key->key_index,
                'remark' => $key->remark,
                'status' => $key->status,
                'used' => $used,
                'remaining' => $remaining,
                'usage_percent' => min(100.0, $percent),
            ];
        })->values()->all();

        return ['key_count' => $keys->count(), 'items' => $items];
    }
}

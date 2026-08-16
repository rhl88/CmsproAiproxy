<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\Channel;

class AbilityService
{
    /**
     * 同步渠道的能力记录到 abilities 表
     * 解析 channel.models × channel.group_name 笛卡尔积
     */
    public function syncChannelAbilities(Channel $channel): void
    {
        // 先删除旧记录
        Ability::where('channel_id', $channel->id)->delete();

        $models = $channel->models ?? [];
        if (empty($models)) {
            return;
        }

        $groupName = $channel->group_name ?? 'default';
        $tag = $channel->tag;
        $priority = $channel->priority ?? 0;
        $weight = $channel->weight ?? 0;
        $enabled = $channel->status == 1;

        $abilities = [];
        foreach ($models as $modelItem) {
            $modelName = $modelItem['name'] ?? '';
            if (empty($modelName)) {
                continue;
            }

            $abilities[] = [
                'group_name' => $groupName,
                'model' => $modelName,
                'channel_id' => $channel->id,
                'enabled' => $enabled,
                'priority' => $priority,
                'weight' => $weight,
                'tag' => $tag,
            ];
        }

        if (!empty($abilities)) {
            Ability::insert($abilities);
        }
    }

    /**
     * 删除渠道的所有能力记录
     */
    public function deleteChannelAbilities(Channel $channel): void
    {
        Ability::where('channel_id', $channel->id)->delete();
    }

    /**
     * 模型名忽略大小写匹配查询条件
     * 客户端别名（如 GLM-5.2）与上游模型 ID（glm-5.2）大小写可能不一致，
     * 显式 LOWER 比较避免依赖数据库排序规则（MySQL ci 可匹配、SQLite cs 不可）
     */
    protected function whereModelInsensitive($query, string $model)
    {
        return $query->whereRaw('LOWER(model) = ?', [mb_strtolower($model)]);
    }

    /**
     * 根据分组+模型获取不同优先级列表(降序)
     */
    public function getDistinctPriorities(string $group, string $model): array
    {
        $query = $this->whereModelInsensitive(Ability::where('group_name', $group), $model);

        return $query->where('enabled', 1)
            ->whereHas('channel', function ($q) {
                $q->where('status', 1);
            })
            ->orderBy('priority', 'desc')
            ->pluck('priority')
            ->unique()
            ->values()
            ->toArray();
    }

    /**
     * 根据分组+模型获取优先级层级上的所有能力记录
     */
    protected function getAbilitiesByPriority(string $group, string $model, int $priority)
    {
        $query = $this->whereModelInsensitive(Ability::where('group_name', $group), $model);

        return $query->where('enabled', 1)
            ->where('priority', $priority)
            ->whereHas('channel', function ($q) {
                $q->where('status', 1);
            })
            ->with('channel')
            ->orderBy('weight', 'desc')
            ->get();
    }

    /**
     * 根据分组+模型获取最优渠道（加权随机选择 + 健康因子）
     *
     * 权重 = (weight + 10) × 健康因子：
     * - 健康因子综合"可用 Key 存量"与"requests 配额剩余比例"（60 秒缓存），
     *   实现"剩余配额多、可用 Key 多的渠道优先"，避免随机命中僵尸/濒死渠道
     * - 无可用 Key 的渠道（僵尸渠道）因子为 0，直接从候选中剔除
     * - 全部渠道因子为 0 时退化为原始权重随机（保持可用性兜底）
     *
     * @param string $group 分组名
     * @param string $model 模型名
     * @param int    $retry 重试次数(0=最高优先级, 1=次高, ...)
     * @return Channel|null
     */
    public function getChannel(string $group, string $model, int $retry = 0): ?Channel
    {
        $priorities = $this->getDistinctPriorities($group, $model);
        if (empty($priorities)) {
            return null;
        }

        // retry 索引对应的优先级层级
        $idx = min($retry, count($priorities) - 1);
        $targetPriority = $priorities[$idx];

        $abilities = $this->getAbilitiesByPriority($group, $model, $targetPriority);
        if ($abilities->isEmpty()) {
            return null;
        }

        // 计算健康因子并剔除僵尸渠道（因子为 0）
        $scored = [];
        foreach ($abilities as $ability) {
            $factor = $this->healthFactor($ability->channel);
            if ($factor <= 0) {
                continue;
            }
            $scored[] = [$ability, $factor];
        }

        // 全部渠道不健康：退化为原始加权随机（保持可用性，不因健康数据缺失拒绝服务）
        if (empty($scored)) {
            $picked = $this->weightedPick($abilities->values()->all(), fn ($a) => $a->weight + 10);
            return $picked?->channel;
        }

        // 健康加权随机：权重 = (weight + 10) × 已计算的健康因子（复用因子，避免二次查询）
        $picked = $this->weightedPick($scored, fn ($row) => ($row[0]->weight + 10) * $row[1]);

        return $picked ? $picked[0]->channel : null;
    }

    /**
     * 加权随机挑选
     *
     * @param array $items 候选列表
     * @param callable $weightFn 权重函数
     */
    protected function weightedPick(array $items, callable $weightFn)
    {
        if (empty($items)) {
            return null;
        }

        $weightSum = 0;
        foreach ($items as $item) {
            $weightSum += max(0, (float) $weightFn($item));
        }

        if ($weightSum <= 0) {
            return $items[0];
        }

        $random = mt_rand(0, (int) ceil($weightSum) - 1);
        foreach ($items as $item) {
            $random -= max(0, (float) $weightFn($item));
            if ($random <= 0) {
                return $item;
            }
        }

        return $items[count($items) - 1];
    }

    /**
     * 渠道健康因子（带缓存）：可用 Key 存量 × 配额剩余比例，范围 0~1
     */
    protected function healthFactor($channel): float
    {
        return (float) \Illuminate\Support\Facades\Cache::remember(
            "cmspro_aiproxy:health_factor:{$channel->id}",
            60,
            fn () => $this->computeHealthFactor($channel)
        );
    }

    /**
     * 计算渠道健康因子：可用 Key 存量因子 × 配额剩余比例因子
     *
     * - Key 因子：min(可用Key数/5, 1)，满 5 个视为 1；无可用 Key 为 0（僵尸渠道）
     * - 配额因子：requests 配额剩余比例，无配额记录视为 1（不限制）
     */
    protected function computeHealthFactor($channel): float
    {
        try {
            $keyCount = app(ChannelKeyService::class)->getEnabledKeyCount($channel);
        } catch (\Throwable $e) {
            $keyCount = 1;
        }

        if ($keyCount < 1) {
            return 0.0;
        }

        $keyFactor = min($keyCount / 5, 1.0);

        $quotaFactor = 1.0;
        try {
            $quota = \App\Apps\CmsproAiproxy\Models\Quota::where('channel_id', $channel->id)
                ->where('quota_type', 'requests')
                ->where(fn ($q) => $q->where('model', '')->orWhereNull('model'))
                ->first();
            if ($quota && $quota->quota_limit > 0) {
                $quotaFactor = max(0.0, min(1.0, ($quota->quota_limit - $quota->quota_used) / $quota->quota_limit));
            }
        } catch (\Throwable $e) {
            // 配额查询失败时按不限制处理
        }

        return round($keyFactor * $quotaFactor, 4);
    }

    /**
     * 获取同分组+模型的候选降级渠道（排除指定渠道）
     *
     * Ability 路由选中的主渠道失败后，按此列表顺序降级尝试：
     * 按优先级降序、权重降序排列；仅返回启用状态（enabled=1 且渠道 status=1）的渠道
     *
     * @return array<int, Channel>
     */
    public function getCandidateChannels(string $group, string $model, int $excludeChannelId): array
    {
        $query = $this->whereModelInsensitive(Ability::where('group_name', $group), $model);

        return $query->where('enabled', 1)
            ->where('channel_id', '!=', $excludeChannelId)
            ->whereHas('channel', function ($q) {
                $q->where('status', 1);
            })
            ->with('channel')
            ->orderBy('priority', 'desc')
            ->orderBy('weight', 'desc')
            ->get()
            ->pluck('channel')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * 修复/重建所有渠道的能力记录
     * @return array [successCount, failCount]
     */
    public function fixAbilities(): array
    {
        Ability::truncate();

        $channels = Channel::all();
        $success = 0;
        $fail = 0;

        foreach ($channels as $channel) {
            try {
                $this->syncChannelAbilities($channel);
                $success++;
            } catch (\Throwable $e) {
                $fail++;
            }
        }

        return [$success, $fail];
    }

    /**
     * 更新渠道状态对应的 Ability enabled 状态
     */
    public function updateAbilityStatus(int $channelId, bool $enabled): void
    {
        Ability::where('channel_id', $channelId)
            ->update(['enabled' => $enabled]);
    }
}

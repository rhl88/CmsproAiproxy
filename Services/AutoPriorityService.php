<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Models\ConfigItem;

/**
 * 渠道动态优先级服务
 *
 * 根据近期使用情况自动调整渠道 priority（围绕手工基线 base_priority 对称浮动）：
 * - 表现差（成功率 <90% 或均耗时 >15s）→ 降 2，下限 base-30
 * - 表现好（成功率 ≥98% 且均耗时 ≤8s）→ 升 1，回升至 base 为止（不超调）
 * - 中间表现 / 样本不足（<5 次）/ 窗口外无数据 → 不动
 *
 * 对称性保证：慢渠道恢复正常后按每轮 +1 逐步升回基线，
 * 手工编辑渠道优先级时基线同步更新（人工配置始终是锚点）。
 *
 * 统计口径：近 60 分钟 logs，status IN (1,2) 计成功（2 = 降级后成功）。
 * 由每小时定时任务调用（ServiceProvider 注册，开关控制）。
 */
class AutoPriorityService
{
    /** 统计窗口（分钟） */
    protected const WINDOW_MINUTES = 60;
    /** 最小样本数：窗口内请求数不足时不调整（避免小样本误判） */
    protected const MIN_SAMPLE = 5;
    /** 慢渠道阈值：平均耗时超过该值视为表现差（毫秒） */
    protected const SLOW_DURATION_MS = 15000;
    /** 好渠道阈值：平均耗时不超过该值才视为表现好（毫秒） */
    protected const GOOD_DURATION_MS = 8000;
    /** 成功率低于该值视为表现差 */
    protected const BAD_SUCCESS_RATE = 0.90;
    /** 成功率不低于该值且耗时不超 GOOD_DURATION_MS 视为表现好 */
    protected const GOOD_SUCCESS_RATE = 0.98;
    /** 表现差时单轮下调步长 */
    protected const DOWN_STEP = 2;
    /** 表现好时单轮回升步长（小于下调步长：降快升慢，故障渠道尽快让位） */
    protected const UP_STEP = 1;
    /** 相对基线的最大下调幅度 */
    protected const MAX_DROP = 30;

    /**
     * 调整所有启用渠道的优先级
     *
     * @return array{adjusted: int, skipped: int}
     */
    public function adjustAll(): array
    {
        if (!$this->isEnabled()) {
            return ['adjusted' => 0, 'skipped' => 0];
        }

        $adjusted = 0;
        $skipped = 0;

        Channel::query()->where('status', 1)->orderBy('id')->chunkById(100, function ($channels) use (&$adjusted, &$skipped) {
            foreach ($channels as $channel) {
                $stats = $this->getWindowStats($channel->id);
                if ($stats['total'] < self::MIN_SAMPLE) {
                    $skipped++;
                    continue;
                }

                $newPriority = $this->computePriority($channel, $stats);
                if ($newPriority === null || $newPriority === (int) $channel->priority) {
                    $skipped++;
                    continue;
                }

                $channel->update(['priority' => $newPriority]);
                app(AbilityService::class)->syncChannelAbilities($channel);
                $adjusted++;
            }
        });

        return ['adjusted' => $adjusted, 'skipped' => $skipped];
    }

    /**
     * 计算渠道本轮的目标优先级
     *
     * @return int|null null 表示本轮不调整
     */
    protected function computePriority(Channel $channel, array $stats): ?int
    {
        $priority = (int) $channel->priority;
        // 基线缺失（历史数据未回填）时以当前优先级为基线
        $base = (int) ($channel->base_priority ?? $channel->priority);

        $successRate = $stats['success'] / $stats['total'];

        // 表现差：降 DOWN_STEP，下限 base - MAX_DROP
        if ($successRate < self::BAD_SUCCESS_RATE || $stats['avg_duration_ms'] > self::SLOW_DURATION_MS) {
            return max($base - self::MAX_DROP, $priority - self::DOWN_STEP);
        }

        // 表现好且低于基线：升 UP_STEP，回到 base 为止（不超调）
        if ($successRate >= self::GOOD_SUCCESS_RATE
            && $stats['avg_duration_ms'] <= self::GOOD_DURATION_MS
            && $priority < $base) {
            return min($base, $priority + self::UP_STEP);
        }

        return null;
    }

    /**
     * 窗口内请求统计：总数、成功数（含降级成功）、平均耗时
     *
     * @return array{total: int, success: int, avg_duration_ms: float}
     */
    protected function getWindowStats(int $channelId): array
    {
        $since = now()->subMinutes(self::WINDOW_MINUTES);

        $row = \App\Apps\CmsproAiproxy\Models\Log::where('channel_id', $channelId)
            ->where('create_time', '>=', $since)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("SUM(CASE WHEN status IN (1, 2) THEN 1 ELSE 0 END) AS success")
            ->selectRaw('AVG(duration_ms) AS avg_duration')
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'success' => (int) ($row->success ?? 0),
            'avg_duration_ms' => (float) ($row->avg_duration ?? 0),
        ];
    }

    /**
     * 动态优先级开关（config_items，默认关闭）
     */
    protected function isEnabled(): bool
    {
        try {
            return ConfigItem::where('code', 'app_cmspro_aiproxy_auto_priority_enabled')->value('value') === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }
}

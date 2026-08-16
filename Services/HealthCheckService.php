<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Channel;
use Illuminate\Support\Facades\Log;

class HealthCheckService
{
    /**
     * 检查禁用的渠道是否可恢复
     * @return int 恢复的渠道数量
     */
    public function checkDisabledChannels(): int
    {
        $recovered = 0;

        $disabledChannels = Channel::where('status', 0)
            ->where('auto_ban', 1)
            // 手动禁用（manual）不被健康检查自动恢复；历史数据（NULL）保持原有行为
            ->where(fn ($q) => $q->whereNull('disabled_source')->orWhere('disabled_source', CircuitBreakerService::SOURCE_CIRCUIT))
            ->whereNotNull('last_failure_time')
            ->orderBy('last_failure_time', 'asc')
            ->limit(10)
            ->get();

        foreach ($disabledChannels as $channel) {
            $cooldownMinutes = config('aiproxy.circuit_breaker.cooldown_minutes', 5);
            $cooldownEnd = $channel->last_failure_time->copy()->addMinutes($cooldownMinutes);

            if (now()->lessThan($cooldownEnd)) {
                continue; // 还在冷却期，跳过
            }

            // 设为半开状态
            $channel->circuit_state = CircuitBreakerService::STATE_HALF_OPEN;
            $channel->save();

            try {
                $result = (new ChannelService())->testConnection($channel->id);
                $data = $result['data'] ?? [];

                $success = !(isset($data['success']) && $data['success'] === false);

                if ($success) {
                    app(CircuitBreakerService::class)->enableChannel($channel);
                    Log::info('健康检查：渠道已自动恢复', [
                        'channel_id' => $channel->id,
                        'name' => $channel->name,
                    ]);
                    $recovered++;
                } else {
                    // 测试失败，重置冷却时间
                    $channel->last_failure_time = now();
                    $channel->circuit_state = CircuitBreakerService::STATE_OPEN;
                    $channel->save();
                }
            } catch (\Throwable $e) {
                Log::warning('健康检查：渠道测试失败', [
                    'channel_id' => $channel->id,
                    'error' => $e->getMessage(),
                ]);
                $channel->last_failure_time = now();
                $channel->circuit_state = CircuitBreakerService::STATE_OPEN;
                $channel->save();
            }
        }

        return $recovered;
    }
}

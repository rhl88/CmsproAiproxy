<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\ApiKeyQuota;
use Illuminate\Support\Facades\Cache;

class ApiKeyQuotaService
{
    /**
     * 密钥级 RPM 闸门（互斥窗口折算）
     *
     * 额度配置的密钥级 rpm 记录按 60/rpm 折算为最小请求间隔（秒），
     * 通过缓存互斥窗口实现限频（保守近似：不允许突发）；
     * 无 rpm 记录或 quota_limit <= 0 时不限速。
     *
     * @return bool true=获得闸门可发起请求；false=间隔未到应拒绝
     */
    public function acquireRpmSlot(int $apiKeyId): bool
    {
        try {
            $quota = ApiKeyQuota::where('api_key_id', $apiKeyId)
                ->where('quota_type', 'rpm')
                ->first();

            if (!$quota || $quota->quota_limit <= 0) {
                return true;
            }

            $interval = round(60 / $quota->quota_limit, 3);
            $acquired = Cache::add("cmspro_aiproxy:apikey_rpm_gate:{$apiKeyId}", 1, $interval);

            // 过闸计数：额度页"已使用/剩余"可视（窗口重置按记录的重置规则处理）
            if ($acquired) {
                $this->consumeQuota($apiKeyId, 'rpm');
            }

            return $acquired;
        } catch (\Throwable $e) {
            // 查询/缓存异常时降级为不限速，不阻断请求
            return true;
        }
    }

    /**
     * 检查密钥额度是否可用
     * @return array ['allowed' => bool, 'reason' => string]
     */
    public function checkQuota(int $apiKeyId, string $quotaType): array
    {
        $quota = ApiKeyQuota::where('api_key_id', $apiKeyId)
            ->where('quota_type', $quotaType)
            ->first();

        if (!$quota) {
            return ['allowed' => true, 'reason' => ''];
        }

        $this->maybeResetQuota($quota);
        $quota->refresh();

        if ($quota->quota_used >= $quota->quota_limit) {
            return ['allowed' => false, 'reason' => "密钥 {$quotaType} 额度已用完 ({$quota->quota_used}/{$quota->quota_limit})"];
        }

        return ['allowed' => true, 'reason' => ''];
    }

    /**
     * 消费密钥额度
     */
    public function consumeQuota(int $apiKeyId, string $quotaType, int $amount = 1): void
    {
        $quota = ApiKeyQuota::where('api_key_id', $apiKeyId)
            ->where('quota_type', $quotaType)
            ->first();

        if (!$quota) {
            return;
        }

        $this->maybeResetQuota($quota);
        $quota->refresh();

        $quota->quota_used += $amount;
        $quota->quota_remaining = max(0, $quota->quota_limit - $quota->quota_used);
        $quota->save();
    }

    /**
     * 根据 reset_type 判断是否需要重置额度
     */
    protected function maybeResetQuota(ApiKeyQuota $quota): void
    {
        $now = now();
        $resetAt = $quota->reset_at ? \Carbon\Carbon::parse($quota->reset_at) : null;
        $shouldReset = false;

        switch ($quota->reset_type) {
            case 'rolling_window':
                if ($resetAt && $now->greaterThanOrEqualTo($resetAt->copy()->addMinutes($quota->window_minutes ?? 60))) {
                    $shouldReset = true;
                } elseif (!$resetAt) {
                    $shouldReset = true;
                }
                break;

            case 'daily':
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
}

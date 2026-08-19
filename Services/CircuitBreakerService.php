<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Channel;
use Illuminate\Support\Facades\Cache;

class CircuitBreakerService
{
    const STATE_OPEN = 0;       // 熔断开启(渠道禁用)
    const STATE_HALF_OPEN = 1;  // 半开(允许有限请求测试)
    const STATE_CLOSED = 2;     // 正常

    const FAILURE_THRESHOLD = 3;     // 连续失败阈值
    const COOLDOWN_MINUTES = 5;       // 冷却时间(分钟)
    const RATE_LIMIT_COOLDOWN_SECONDS = 60;  // 渠道级429限流冷却时长(秒)

    /**
     * 供应商级 429 触发窗口（秒）：窗口内统计同供应商不同渠道的 429 次数
     */
    const VENDOR_429_WINDOW_SECONDS = 60;
    /**
     * 供应商级 429 触发阈值：窗口内同供应商 ≥N 个不同渠道 429 判定为供应商级（IP级）限流。
     * 仅 1 个渠道 429 视为渠道/账号级限流（如 OpenAI 多 org），换渠道仍有效不误伤
     */
    const VENDOR_429_CHANNEL_THRESHOLD = 2;
    /**
     * 供应商级冷却时长上限（秒）：对齐渠道级 Retry-After 遵循上限
     */
    const VENDOR_COOLDOWN_MAX_SECONDS = 3600;

    // 禁用来源：手动禁用不被自动恢复任务拉起
    const SOURCE_MANUAL = 'manual';
    // 禁用来源：连续失败熔断，冷却期满可自动恢复
    const SOURCE_CIRCUIT = 'circuit';

    /**
     * 记录调用结果
     */
    public function recordAttempt(Channel $channel, bool $success): void
    {
        if ($success) {
            $this->recordSuccess($channel);
        } else {
            $this->recordFailure($channel);
        }
    }

    /**
     * 记录成功
     */
    protected function recordSuccess(Channel $channel): void
    {
        $channel->consecutive_failures = 0;
        $channel->last_success_time = now();
        // 成功即清除限流冷却标记
        $channel->rate_limited_until = null;

        // 如果渠道处于禁用状态，自动恢复（手动禁用除外——成功请求不越过人工决策）
        if ($channel->status == 0 && $channel->disabled_source !== self::SOURCE_MANUAL) {
            $channel->status = 1;
            $channel->circuit_state = self::STATE_CLOSED;
            $channel->disabled_source = null;
        }

        $channel->save();
    }

    /**
     * 标记渠道级限流冷却（上游 429 rate_limit）
     * 冷却期内该渠道不再发起请求（渠道级共享限流，换 Key 无意义）
     *
     * @param int|null $seconds 冷却时长；null 使用默认 RATE_LIMIT_COOLDOWN_SECONDS
     */
    public function markRateLimited(Channel $channel, ?int $seconds = null): void
    {
        $seconds = $seconds !== null ? max(1, $seconds) : self::RATE_LIMIT_COOLDOWN_SECONDS;
        $channel->rate_limited_until = now()->addSeconds($seconds);
        $channel->save();
    }

    /**
     * 渠道是否处于限流冷却期内
     * 若已过截止时间则自动清除标记（惰性恢复）
     */
    public function isRateLimited(Channel $channel): bool
    {
        if (!$channel->rate_limited_until) {
            return false;
        }

        if (now()->greaterThanOrEqualTo($channel->rate_limited_until)) {
            $channel->rate_limited_until = null;
            $channel->save();
            return false;
        }

        return true;
    }

    /**
     * 登记一次渠道 429，统计同供应商（api_base host）不同渠道的 429 连击。
     * 窗口内达到阈值（VENDOR_429_CHANNEL_THRESHOLD）时判定为供应商级（IP级）限流，
     * 对该供应商全部渠道统一冷却——渠道级冷却只能冷却单个渠道，降级链会继续
     * 撞同供应商其他渠道造成连环 429（如 sensenova token 免费平台按出口 IP 限流）。
     *
     * @param Channel $channel 触发 429 的渠道
     * @param int|null $retryAfterSeconds 上游 Retry-After 头秒数（触发冷却时优先遵循）
     * @return bool 是否触发了供应商级冷却
     */
    public function recordVendor429(Channel $channel, ?int $retryAfterSeconds = null): bool
    {
        $vendorKey = $this->vendorKey($channel);
        if ($vendorKey === null) {
            return false;
        }

        // 渠道去重：窗口内同一渠道重复 429（多 Key 切换重试等）只计数一次
        $channelMarkKey = "{$vendorKey}:ch:{$channel->id}";
        if (!Cache::add($channelMarkKey, 1, self::VENDOR_429_WINDOW_SECONDS)) {
            return false;
        }

        // 计数器先建带 TTL 的 0 值再自增（Redis INCR 不重置 TTL，add 保证 TTL 存在）
        $countKey = "{$vendorKey}:cnt";
        if (!Cache::has($countKey)) {
            Cache::add($countKey, 0, self::VENDOR_429_WINDOW_SECONDS);
        }
        $count = (int) Cache::increment($countKey);

        if ($count >= self::VENDOR_429_CHANNEL_THRESHOLD) {
            $this->markVendorRateLimited($channel, $retryAfterSeconds);
            return true;
        }

        return false;
    }

    /**
     * 标记供应商级限流冷却：该供应商（api_base host）全部渠道在冷却期内不再发起请求
     *
     * @param int|null $seconds 冷却时长；null 使用渠道级默认 RATE_LIMIT_COOLDOWN_SECONDS，
     *                          上游 Retry-After 优先（上限 VENDOR_COOLDOWN_MAX_SECONDS）
     */
    public function markVendorRateLimited(Channel $channel, ?int $seconds = null): void
    {
        $vendorKey = $this->vendorKey($channel);
        if ($vendorKey === null) {
            return;
        }

        $seconds = $seconds !== null
            ? max(1, min($seconds, self::VENDOR_COOLDOWN_MAX_SECONDS))
            : self::RATE_LIMIT_COOLDOWN_SECONDS;

        // add 语义：首个触发定冷却窗口，窗口内重复触发不延长（防连环刷新风暴）；
        // 窗口结束后若上游仍限流，会再次经历阈值判定自然进入新冷却
        Cache::add("{$vendorKey}:cooldown", 1, $seconds);
    }

    /**
     * 供应商是否处于限流冷却期内（冷却期内的渠道直接跳过降级其他供应商）
     */
    public function isVendorRateLimited(Channel $channel): bool
    {
        $vendorKey = $this->vendorKey($channel);
        if ($vendorKey === null) {
            return false;
        }

        return Cache::has("{$vendorKey}:cooldown");
    }

    /**
     * 渠道所属供应商标识（Cache key 前缀）：按 api_base 的 host 维度区分供应商。
     * IP 级限流作用在 host 目标 + 出口 IP 上，同 host 即共享限流桶；
     * host 解析失败时回退为归一化后的完整 base_url
     */
    public function vendorKey(Channel $channel): ?string
    {
        $base = trim((string) $channel->api_base);
        if ($base === '') {
            return null;
        }

        $host = parse_url($base, PHP_URL_HOST);
        $identifier = is_string($host) && $host !== ''
            ? strtolower($host)
            : md5(strtolower(rtrim($base, '/')));

        return 'aiproxy:vendor_rl:' . md5($identifier);
    }

    /**
     * 记录失败
     */
    protected function recordFailure(Channel $channel): void
    {
        $channel->consecutive_failures = ($channel->consecutive_failures ?? 0) + 1;
        $channel->last_failure_time = now();

        // 如果开启了自动禁用且达到阈值（手动禁用的渠道不再参与熔断计数）
        if ($channel->auto_ban && $channel->disabled_source !== self::SOURCE_MANUAL
            && $channel->consecutive_failures >= self::FAILURE_THRESHOLD) {
            $channel->status = 0;
            $channel->circuit_state = self::STATE_OPEN;
            $channel->disabled_source = self::SOURCE_CIRCUIT;
        }

        $channel->save();
    }

    /**
     * 检查渠道是否可用
     */
    public function isAvailable(Channel $channel): bool
    {
        if ($channel->status == 1) {
            return true;
        }

        // 停用（用户业务决策）与手动禁用的渠道永不自动可用：
        // 停用渠道退出调度；手动禁用需人工启用（半开试探仅面向熔断自动禁用的渠道）
        if ($channel->status == Channel::STATUS_STOPPED
            || $channel->disabled_source === self::SOURCE_MANUAL) {
            return false;
        }

        // 如果渠道被禁用但超过冷却期，设为半开状态允许测试
        if ($channel->last_failure_time) {
            $cooldownEnd = $channel->last_failure_time->copy()->addMinutes(self::COOLDOWN_MINUTES);
            if (now()->greaterThanOrEqualTo($cooldownEnd)) {
                $channel->circuit_state = self::STATE_HALF_OPEN;
                $channel->save();
                return true; // 半开状态下允许请求
            }
        }

        return false;
    }

    /**
     * 自动恢复禁用的渠道（定时任务调用）
     * 仅恢复熔断自动禁用（disabled_source=circuit）的渠道，手动禁用需人工启用
     * @return int 恢复的渠道数量
     */
    public function recoverChannels(): int
    {
        $recovered = 0;

        $disabledChannels = Channel::where('status', 0)
            ->where('auto_ban', 1)
            // 手动禁用（manual）不被自动恢复拉起；历史数据（NULL）保持原有自动恢复行为
            ->where(fn ($q) => $q->whereNull('disabled_source')->orWhere('disabled_source', self::SOURCE_CIRCUIT))
            ->where('last_failure_time', '<=', now()->subMinutes(self::COOLDOWN_MINUTES))
            ->get();

        foreach ($disabledChannels as $channel) {
            $channel->circuit_state = self::STATE_HALF_OPEN;
            $channel->save();

            // 尝试连通性测试
            try {
                $result = (new ChannelService())->testConnection($channel->id);
                $data = $result['data'] ?? [];

                if (!(isset($data['success']) && $data['success'] === false)) {
                    // 测试成功，恢复渠道
                    $channel->status = 1;
                    $channel->circuit_state = self::STATE_CLOSED;
                    $channel->consecutive_failures = 0;
                    $channel->save();

                    app(AbilityService::class)->updateAbilityStatus($channel->id, true);
                    $recovered++;
                } else {
                    // 测试失败，重置冷却时间
                    $channel->last_failure_time = now();
                    $channel->save();
                }
            } catch (\Throwable $e) {
                // 测试失败，保持禁用
                $channel->last_failure_time = now();
                $channel->save();
            }
        }

        return $recovered;
    }

    /**
     * 手动禁用渠道
     * 标记 disabled_source=manual，自动恢复任务与健康检查不再将其拉起
     */
    public function disableChannel(Channel $channel, string $reason): void
    {
        $channel->status = 0;
        $channel->circuit_state = self::STATE_OPEN;
        $channel->last_failure_time = now();
        $channel->disabled_source = self::SOURCE_MANUAL;
        $channel->save();

        app(AbilityService::class)->updateAbilityStatus($channel->id, false);
    }

    /**
     * 手动恢复渠道
     */
    public function enableChannel(Channel $channel): void
    {
        // 恢复渠道时若未绑定模型，降级为「未配置模型」状态，避免启用空渠道
        $channel->status = empty($channel->models) ? Channel::STATUS_NO_MODELS : Channel::STATUS_ENABLED;
        $channel->circuit_state = self::STATE_CLOSED;
        $channel->consecutive_failures = 0;
        $channel->disabled_source = null;
        $channel->save();

        app(AbilityService::class)->updateAbilityStatus($channel->id, $channel->status === Channel::STATUS_ENABLED);
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Services\CircuitBreakerService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Carbon;

/**
 * 渠道级限流冷却（429 rate_limit 背压）测试
 *
 * 覆盖 CircuitBreakerService 的渠道级限流冷却行为：
 * - markRateLimited 标记渠道限流冷却
 * - isRateLimited 冷却期内返回 true
 * - isRateLimited 冷却结束后自动清除（惰性恢复）
 * - recordSuccess 成功清零冷却标记
 *
 * 背景：上游对渠道的 429 rate_limit 是"渠道级共享限流"（同渠道所有 Key 同时被限），
 * 逐个切换 Key 重试只会制造海量无效 429 请求与失败日志。渠道级冷却期内跳过该渠道。
 */
class RateLimitBackoffTest extends AiproxyTestCase
{
    /**
     * 默认冷却时长标记与检测
     */
    public function test_标记冷却并检测(): void
    {
        $channel = $this->createChannel('渠道A');
        $service = new CircuitBreakerService();

        $this->assertFalse($service->isRateLimited($channel));
        $service->markRateLimited($channel);
        $this->assertTrue($service->isRateLimited($channel));
    }

    /**
     * 冷却过期后自动清除（惰性恢复）
     */
    public function test_冷却过期自动恢复(): void
    {
        $channel = $this->createChannel('渠道A');
        $service = new CircuitBreakerService();

        $service->markRateLimited($channel, 60);
        $channel->update(['rate_limited_until' => now()->subSeconds(1)]);

        $this->assertFalse($service->isRateLimited($channel));
        $this->assertNull($channel->refresh()->rate_limited_until);
    }

    /**
     * 成功记录清除冷却标记
     */
    public function test_成功清除冷却标记(): void
    {
        $channel = $this->createChannel('渠道A');
        $service = new CircuitBreakerService();

        $service->markRateLimited($channel, 60);
        $app = app();
        $ref = new \ReflectionMethod(CircuitBreakerService::class, 'recordSuccess');
        $ref->setAccessible(true);
        $ref->invoke($service, $channel);

        $this->assertNull($channel->refresh()->rate_limited_until);
    }

    // ---------- 数据构造 ----------

    protected function createChannel(string $name, int $status = 1): Channel
    {
        return Channel::create([
            'name' => $name,
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test',
            'status' => $status,
            'group_name' => 'default',
            'timeout' => 3,
        ]);
    }
}
<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 429 降级链退避回归测试
 *
 * 背景：sensenova 上游存在短时过载（429 + 过载响应体，秒级~十秒级自愈），
 * 原降级链零退避（渠道间仅隔约 0.8s），5 秒内打穿全部 6 个渠道并返回
 * "所有渠道均不可用"，把上游短抖动放大成终态失败。
 *
 * 修复：429 rate_limit 降级时挂起递增退避（1s/2s/3s...上限 5s），
 * 在下一渠道真正发起上游请求前等待，让上游短限流窗口过去。
 */
class RateLimitBackoffTest extends AiproxyTestCase
{
    /**
     * 退避秒数随 429 连续降级次数递增（1→1s、2→2s...），让上游短窗口过期
     */
    public function test_退避秒数按连续429降级次数递增(): void
    {
        $service = new ProxyService();

        $this->assertSame(1, $this->invoke($service, 'getRateLimitBackoffSeconds', [1]));
        $this->assertSame(2, $this->invoke($service, 'getRateLimitBackoffSeconds', [2]));
        $this->assertSame(3, $this->invoke($service, 'getRateLimitBackoffSeconds', [3]));
        $this->assertSame(4, $this->invoke($service, 'getRateLimitBackoffSeconds', [4]));
    }

    /**
     * 退避封顶 5 秒：避免极端多渠道场景下单请求累计等待过长
     */
    public function test_退避秒数封顶5秒(): void
    {
        $service = new ProxyService();

        $this->assertSame(5, $this->invoke($service, 'getRateLimitBackoffSeconds', [5]));
        $this->assertSame(5, $this->invoke($service, 'getRateLimitBackoffSeconds', [6]));
        $this->assertSame(5, $this->invoke($service, 'getRateLimitBackoffSeconds', [99]));
    }

    /**
     * 无 429 降级（0 次）时退避为 0，正常请求零影响
     */
    public function test_无429降级时退避为零(): void
    {
        $service = new ProxyService();

        $this->assertSame(0, $this->invoke($service, 'getRateLimitBackoffSeconds', [0]));
    }

    protected function invoke(object $object, string $method, array $args = []): mixed
    {
        $ref = new \ReflectionMethod($object, $method);

        return $ref->invokeArgs($object, $args);
    }
}

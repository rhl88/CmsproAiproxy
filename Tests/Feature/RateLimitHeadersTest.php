<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Middleware\RequestRateLimit;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * 请求级限流响应头 OpenAI 标准化回归测试
 *
 * 对齐 OpenAI 官方限流头约定（官方 SDK 依赖这些头做 429 自动退避重试）：
 * - 常规响应：x-ratelimit-limit-requests / x-ratelimit-remaining-requests / x-ratelimit-reset-requests
 * - 429 响应：上述头 + Retry-After（remaining 为 0）
 * - 未开启限流（配置 0）：不注入任何限流头
 */
class RateLimitHeadersTest extends AiproxyTestCase
{
    /** 测试用的限流维度标识（Bearer Token） */
    protected const TEST_KEY = 'sk-rate-limit-header-test';

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('aiproxy:' . self::TEST_KEY);
    }

    /**
     * 构造带 Bearer Token 的请求并直接过中间件（$next 返回固定 JSON，隔离上游代理链路）
     */
    protected function runThroughMiddleware(): \Illuminate\Http\JsonResponse
    {
        $middleware = new RequestRateLimit();
        $request = Request::create('/api/v1/chat/completions', 'POST');
        $request->headers->set('Authorization', 'Bearer ' . self::TEST_KEY);

        return $middleware->handle($request, fn () => response()->json(['ok' => true]));
    }

    /**
     * 写入限流配置（次/分钟，0 表示不限制）
     */
    protected function setLimit(int $limit): void
    {
        ConfigItem::create([
            'code' => 'app_cmspro_aiproxy_request_rate_limit',
            'name' => 'request_rate_limit',
            'value' => (string) $limit,
            'type' => 'number',
        ]);
    }

    /**
     * 常规请求携带 OpenAI 标准限流响应头
     */
    public function test_常规请求携带标准限流响应头(): void
    {
        $this->setLimit(10);

        $response = $this->runThroughMiddleware();

        $this->assertSame('10', $response->headers->get('x-ratelimit-limit-requests'));
        $this->assertSame('9', $response->headers->get('x-ratelimit-remaining-requests'));
        $this->assertMatchesRegularExpression('/^\d+s$/', (string) $response->headers->get('x-ratelimit-reset-requests'));
    }

    /**
     * 超限请求返回 429，remaining 为 0，reset 与 Retry-After 一致
     */
    public function test_超限请求返回429及标准限流头(): void
    {
        $this->setLimit(1);
        RateLimiter::hit('aiproxy:' . self::TEST_KEY, 60);

        $response = $this->runThroughMiddleware();

        $this->assertSame(429, $response->getStatusCode());
        $retryAfter = (string) $response->headers->get('Retry-After');
        $this->assertNotEquals('', $retryAfter);
        $this->assertSame('1', $response->headers->get('x-ratelimit-limit-requests'));
        $this->assertSame('0', $response->headers->get('x-ratelimit-remaining-requests'));
        $this->assertSame($retryAfter . 's', $response->headers->get('x-ratelimit-reset-requests'));

        $body = $response->getContent();
        $this->assertStringContainsString('rate_limit_error', $body);
        $this->assertStringContainsString('rate_limit_exceeded', $body);
    }

    /**
     * 配置为 0（不限制）时不注入限流头
     */
    public function test_不限流时不注入限流头(): void
    {
        $this->setLimit(0);

        $response = $this->runThroughMiddleware();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($response->headers->get('x-ratelimit-limit-requests'));
        $this->assertNull($response->headers->get('x-ratelimit-remaining-requests'));
        $this->assertNull($response->headers->get('x-ratelimit-reset-requests'));
    }
}

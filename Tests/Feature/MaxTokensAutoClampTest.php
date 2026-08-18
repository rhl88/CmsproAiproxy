<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * max_tokens 自动修正测试
 *
 * 背景：映射配置的 max_output_tokens 部分渠道上游不支持（如 Groq 的 qwen3.6-27b
 * 上限 16384 但映射配置 131072），导致上游返回 400 参数错误。修复方案为
 * 检测到此类错误时自动 clamp 到 16384 并同渠道重试，无需人工调整映射配置。
 */
class MaxTokensAutoClampTest extends AiproxyTestCase
{
    /** Groq 真实 400 错误（max_tokens 超限）应触发修正 */
    public function test_groq风格max_tokens超限错误触发修正(): void
    {
        $service = app(ProxyService::class);
        $method = new \ReflectionMethod($service, 'tryAutoClampMaxTokens');
        $method->setAccessible(true);

        $body = [
            'error' => [
                'message' => '`max_tokens` must be less than or equal to `16384`, the maximum value for `max_tokens` is less than the `context_window` for this model',
                'type' => 'invalid_request_error',
                'param' => 'max_tokens',
            ],
        ];

        $result = $method->invoke($service, $body, 131072);
        $this->assertSame(16384, $result, 'max_tokens=131072 应修正为 16384');
    }

    /** 非 max_tokens 相关的 400 错误不应触发修正 */
    public function test_非max_tokens的400错误不触发修正(): void
    {
        $service = app(ProxyService::class);
        $method = new \ReflectionMethod($service, 'tryAutoClampMaxTokens');
        $method->setAccessible(true);

        $body = [
            'error' => [
                'message' => 'Invalid model: qwen/qwen3.6-27b',
                'type' => 'invalid_request_error',
            ],
        ];

        $result = $method->invoke($service, $body, 131072);
        $this->assertNull($result, '非 max_tokens 错误不应触发修正');
    }

    /** 小值 max_tokens 不触发修正（避免误判正常值） */
    public function test_小值max_tokens不触发修正(): void
    {
        $service = app(ProxyService::class);
        $method = new \ReflectionMethod($service, 'tryAutoClampMaxTokens');
        $method->setAccessible(true);

        $body = [
            'error' => [
                'message' => '`max_tokens` must be less than or equal to `16384`',
                'type' => 'invalid_request_error',
            ],
        ];

        $result = $method->invoke($service, $body, 8192);
        $this->assertNull($result, 'max_tokens=8192 不应触发修正');
    }

    /** 空错误体不触发修正 */
    public function test_空错误体不触发修正(): void
    {
        $service = app(ProxyService::class);
        $method = new \ReflectionMethod($service, 'tryAutoClampMaxTokens');
        $method->setAccessible(true);

        $result = $method->invoke($service, [], 131072);
        $this->assertNull($result, '空错误体不应触发修正');
    }

    /** null max_tokens 不触发修正 */
    public function test_nullMaxTokens不触发修正(): void
    {
        $service = app(ProxyService::class);
        $method = new \ReflectionMethod($service, 'tryAutoClampMaxTokens');
        $method->setAccessible(true);

        $body = [
            'error' => [
                'message' => '`max_tokens` must be less than or equal to `16384`',
            ],
        ];

        $result = $method->invoke($service, $body, null);
        $this->assertNull($result, 'null max_tokens 不应触发修正');
    }
}
<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 400 错误降级策略测试
 *
 * 背景：此前 shouldFallback 把 400 硬编码为"客户端参数错误不降级，直接返回错误"，
 * 但实践中大量上游网关自身故障也返回 400（如 tokenrhythm.studio 中转渠道故障
 * 返回 400 Bad Request），参数本身无误；且不同渠道对同一模型参数支持不同，
 * A 渠道 400 的请求 B 渠道可能成功。对齐 CmsproClineproxy 的"尽量切换不中断"
 * 策略：400 纳入可降级，且跳过同渠道 Key 切换直接降级下一渠道（400 与 Key 无关）。
 */
class BadRequestFallbackTest extends AiproxyTestCase
{
    /** 400 应触发降级渠道（跳过 Key 切换）：与 404 同等处理 */
    public function test_400错误跳过Key切换直接降级渠道(): void
    {
        $service = app(ProxyService::class);
        $method = new \ReflectionMethod($service, 'shouldFallbackChannelImmediately');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($service, 400), '400 应跳过 Key 切换直接降级下一渠道');
        $this->assertTrue($method->invoke($service, 404), '404 维持原有直接降级渠道行为');
    }

    /** 非 400/404 的其他错误码不触发"立即降级渠道"（走 Key 切换等原有分支） */
    public function test_其他错误码不立即降级渠道(): void
    {
        $service = app(ProxyService::class);
        $method = new \ReflectionMethod($service, 'shouldFallbackChannelImmediately');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke($service, 500));
        $this->assertFalse($method->invoke($service, 429));
        $this->assertFalse($method->invoke($service, null));
    }
}

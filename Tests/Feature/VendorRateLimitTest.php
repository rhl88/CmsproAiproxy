<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Services\CircuitBreakerService;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Carbon;

/**
 * 供应商级限流冷却测试（按 api_base host 维度协同冷却）
 *
 * 背景：部分上游（如 sensenova token.sensenova.cn 免费平台）按出口 IP 维度限流，
 * 同一 api_base 下的所有渠道（不同账号）共享限流桶。原有的渠道级冷却
 * （rate_limited_until）无法阻止降级链连环撞同供应商其他渠道，造成：
 * 渠道A 429 → 降级渠道B（同 base_url）→ 又 429 → ... 连环失败烧光尝试预算。
 *
 * 修复：短窗口内同一供应商（host）出现 ≥2 个不同渠道 429 时，判定为
 * 供应商级（IP 级）限流，对该供应商全部渠道统一冷却，请求直接降级其他供应商。
 */
class VendorRateLimitTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * 单渠道 429（窗口内仅 1 个渠道）不触发供应商级冷却：
     * 上游按账号限流场景（如 OpenAI 多 org），换渠道仍有效，不应误伤
     */
    public function test_单渠道429不触发供应商级冷却(): void
    {
        $breaker = app(CircuitBreakerService::class);
        $channelA = $this->createChannel('渠道A', 'https://api.vendor-x.test/v1');

        $triggered = $breaker->recordVendor429($channelA);

        $this->assertFalse($triggered, '单渠道 429 不应触发供应商级冷却');
        $this->assertFalse($breaker->isVendorRateLimited($channelA));
    }

    /**
     * 同供应商（同 host）两个不同渠道先后 429 → 供应商级冷却生效，
     * 且覆盖该供应商后续所有渠道（含未触发过 429 的新渠道）
     */
    public function test_同供应商两渠道429触发整体冷却(): void
    {
        $breaker = app(CircuitBreakerService::class);
        $channelA = $this->createChannel('渠道A', 'https://token.sensenova.cn/v1');
        $channelB = $this->createChannel('渠道B', 'https://token.sensenova.cn/v1/');

        $breaker->recordVendor429($channelA);
        $triggered = $breaker->recordVendor429($channelB);

        $this->assertTrue($triggered, '同供应商第二个渠道 429 应触发供应商级冷却');
        $this->assertTrue($breaker->isVendorRateLimited($channelA), '触发渠道应处于供应商级冷却');
        $this->assertTrue($breaker->isVendorRateLimited($channelB), '同供应商渠道应处于供应商级冷却');

        // 同供应商的新渠道（未参与 429）同样被冷却覆盖 —— 降级链不再连环撞墙
        $channelC = $this->createChannel('渠道C', 'https://token.sensenova.cn/v1');
        $this->assertTrue($breaker->isVendorRateLimited($channelC), '供应商级冷却应覆盖该供应商全部渠道');
    }

    /**
     * 供应商级冷却不影响其他供应商渠道（不同 host 互不干扰）
     */
    public function test_供应商级冷却不影响其他供应商(): void
    {
        $breaker = app(CircuitBreakerService::class);
        $channelA = $this->createChannel('渠道A', 'https://token.sensenova.cn/v1');
        $channelB = $this->createChannel('渠道B', 'https://token.sensenova.cn/v1');
        $otherVendor = $this->createChannel('其他供应商', 'https://api.modelscope.cn/v1');

        $breaker->recordVendor429($channelA);
        $breaker->recordVendor429($channelB);

        $this->assertFalse($breaker->isVendorRateLimited($otherVendor), '其他供应商渠道不应被误伤');
    }

    /**
     * 同一渠道在窗口内重复 429 只计数一次（渠道去重）：
     * 多 Key 渠道切 Key 重试的 429 不应快速凑满阈值
     */
    public function test_同渠道重复429只计数一次(): void
    {
        $breaker = app(CircuitBreakerService::class);
        $channelA = $this->createChannel('渠道A', 'https://api.vendor-x.test/v1');

        $breaker->recordVendor429($channelA);
        $breaker->recordVendor429($channelA);
        $triggeredThird = $breaker->recordVendor429($channelA);

        $this->assertFalse($triggeredThird, '同渠道重复 429 不应累计触发供应商级冷却');
        $this->assertFalse($breaker->isVendorRateLimited($channelA));
    }

    /**
     * Retry-After 优先作为供应商级冷却时长：60 秒后仍未解除（默认 60 秒已过期）
     */
    public function test_retry_after优先作为冷却时长(): void
    {
        $breaker = app(CircuitBreakerService::class);
        $channelA = $this->createChannel('渠道A', 'https://api.vendor-x.test/v1');
        $channelB = $this->createChannel('渠道B', 'https://api.vendor-x.test/v1');

        $breaker->recordVendor429($channelA, 120);
        $breaker->recordVendor429($channelB, 120);

        $this->travel(61)->seconds();
        $this->assertTrue(
            $breaker->isVendorRateLimited($channelA),
            'Retry-After=120 时 61 秒后应仍处于冷却（默认 60 秒已过期）'
        );

        $this->travel(60)->seconds(); // 距触发约 121 秒
        $this->assertFalse($breaker->isVendorRateLimited($channelA), '超过 Retry-After 时长后应自动解除');
    }

    /**
     * 供应商级冷却到期后自动解除（Cache TTL 惰性过期），窗口结束后自然重试探
     */
    public function test_冷却到期自动解除(): void
    {
        $breaker = app(CircuitBreakerService::class);
        $channelA = $this->createChannel('渠道A', 'https://api.vendor-x.test/v1');
        $channelB = $this->createChannel('渠道B', 'https://api.vendor-x.test/v1');

        $breaker->recordVendor429($channelA);
        $breaker->recordVendor429($channelB);

        $this->assertTrue($breaker->isVendorRateLimited($channelA));

        $this->travel(61)->seconds();
        $this->assertFalse($breaker->isVendorRateLimited($channelA), '冷却到期后应自动解除');
    }

    /**
     * 集成：供应商级冷却中的渠道被降级循环跳过（不发起上游请求、不占尝试预算），
     * 请求直接降级到其他供应商渠道
     */
    public function test_供应商冷却中的渠道被降级循环跳过(): void
    {
        $breaker = app(CircuitBreakerService::class);
        // 同 host（127.0.0.1）三个渠道模拟同一供应商，第四个渠道为其他供应商
        $channelA = $this->createChannel('供应商X-渠道A', 'http://127.0.0.1:1/v1');
        $channelB = $this->createChannel('供应商X-渠道B', 'http://127.0.0.1:1/v2');
        $channelC = $this->createChannel('供应商X-渠道C', 'http://127.0.0.1:1/v3');
        $channelD = $this->createChannel('供应商Y-渠道D', 'http://127.0.0.2:1/v1');

        // 预先触发供应商 X 的整体冷却（模拟前序请求已连环 429）
        $breaker->recordVendor429($channelA);
        $breaker->recordVendor429($channelB);
        $this->assertTrue($breaker->isVendorRateLimited($channelC));

        $this->createAbility($channelA->id);
        $this->createAbility($channelB->id);
        $this->createAbility($channelC->id);
        $this->createAbility($channelD->id);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        // 供应商 X 的三个渠道全部被跳过，仅供应商 Y 的渠道被尝试（连接拒绝失败）
        $attempted = $this->attemptedChannelIds();
        $this->assertSame(
            [$channelD->id],
            $attempted,
            '供应商级冷却中的渠道应被跳过，仅其他供应商渠道被尝试'
        );
        $this->assertSame(503, $response->getStatusCode());
    }

    /**
     * 跨供应商退避豁免：429 来源与当前渠道同供应商时需退避等待，
     * 不同供应商时跳过等待（该供应商未受限流，等待只会白白增加客户端延迟）
     */
    public function test_跨供应商降级跳过退避等待(): void
    {
        $service = new ProxyService();
        $breaker = app(CircuitBreakerService::class);

        $rateLimitedChannel = $this->createChannel('429来源渠道', 'https://token.sensenova.cn/v1');
        $sameVendorChannel = $this->createChannel('同供应商渠道', 'https://token.sensenova.cn/v1');
        $otherVendorChannel = $this->createChannel('其他供应商渠道', 'https://api.modelscope.cn/v1');

        $vendorKey = $breaker->vendorKey($rateLimitedChannel);
        $this->assertNotNull($vendorKey);

        // 同供应商：不豁免退避（等待上游短限流窗口过去）
        $this->assertTrue(
            $this->invokeProtected($service, 'isSameVendor', [$sameVendorChannel, $vendorKey]),
            '同供应商渠道不应豁免退避'
        );
        // 不同供应商：豁免退避，立即请求
        $this->assertFalse(
            $this->invokeProtected($service, 'isSameVendor', [$otherVendorChannel, $vendorKey]),
            '其他供应商渠道应豁免退避'
        );
        // 无供应商信息（429 来源异常场景）：保守不豁免
        $this->assertTrue(
            $this->invokeProtected($service, 'isSameVendor', [$otherVendorChannel, null]),
            '无供应商信息时应保守保持退避'
        );
    }

    // ---------- 数据构造 ----------

    protected function createChannel(string $name, string $apiBase): Channel
    {
        return Channel::create([
            'name' => $name,
            'provider' => 'custom',
            'api_base' => $apiBase,
            'api_key' => 'sk-test',
            'status' => 1,
            'group_name' => 'default',
            'timeout' => 3,
        ]);
    }

    protected function createAbility(int $channelId): Ability
    {
        return Ability::create([
            'group_name' => 'default',
            'model' => 'test-model',
            'channel_id' => $channelId,
            'enabled' => 1,
            'priority' => 0,
            'weight' => 0,
        ]);
    }

    protected function attemptedChannelIds(): array
    {
        return \Illuminate\Support\Facades\DB::table('app_cmspro_aiproxy_logs')
            ->whereNotNull('channel_id')
            ->pluck('channel_id')
            ->unique()
            ->values()
            ->toArray();
    }

    protected function invokeProtected(object $object, string $method, array $args = []): mixed
    {
        $ref = new \ReflectionMethod($object, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($object, $args);
    }
}

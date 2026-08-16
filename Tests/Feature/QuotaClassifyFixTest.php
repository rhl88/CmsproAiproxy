<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\Quota;
use App\Apps\CmsproAiproxy\Services\ChannelKeyService;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Services\QuotaService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use App\Models\ConfigItem;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;

/**
 * 「所有渠道均不可用」根因修复回归测试
 *
 * 覆盖 2026-08-16 根因分析报告的修复点：
 * 1. 429 分类收窄：rpm exhausted 不再误判为额度耗尽（曾致 Key 被禁 24h 团灭）
 * 2. 额度耗尽禁用时长对齐上游窗口（330 分钟，弃用 24 小时）
 * 3. 全局重试预算（默认 6 次，可配置）
 * 4. 并发抢 Key 原子化（Cache::add 租约锁）
 * 5. QuotaService 渠道级配额回退查询（orWhereNull 分组 + builder 条件叠加）
 */
class QuotaClassifyFixTest extends AiproxyTestCase
{
    // ---------- 修复1：429 分类收窄 ----------

    /**
     * rpm exhausted（分钟级 RPM 限流）不得误判为额度耗尽
     * 历史事故：60 个 Key 因该误判被禁 24 小时
     */
    public function test_rpm_exhausted不误判为额度耗尽(): void
    {
        $service = new ProxyService();
        $body = [
            'error' => [
                'code' => 429,
                'type' => 'rate_limit_exceeded',
                'message' => 'rpm exhausted',
            ],
            // 全文含 quota 单词，但收窄后仅匹配结构化字段与明确短语
            'notice' => 'your quota plan will reset later',
        ];

        $this->assertFalse($this->invokeProtected($service, 'isQuotaExceededError', [$body]));
    }

    /**
     * 结构化标识 insufficient_quota 正确判定为额度耗尽
     */
    public function test_结构化insufficient_quota判定为额度耗尽(): void
    {
        $service = new ProxyService();
        $body = ['error' => ['code' => 'insufficient_quota', 'message' => 'You exceeded your current quota']];

        $this->assertTrue($this->invokeProtected($service, 'isQuotaExceededError', [$body]));
    }

    /**
     * "Workspace allocated quota exceeded" 属真实组配额耗尽，消息级短语命中
     */
    public function test_workspace配额耗尽判定为额度耗尽(): void
    {
        $service = new ProxyService();
        $body = ['error' => ['message' => 'Workspace allocated quota exceeded, please increase your quota limit.']];

        $this->assertTrue($this->invokeProtected($service, 'isQuotaExceededError', [$body]));
    }

    // ---------- 修复2：禁用时长对齐上游窗口 ----------

    /**
     * quota 类 429 的 Key 禁用时长为配额窗口（默认 330 分钟）而非 24 小时
     */
    public function test_quota429禁用时长为330分钟(): void
    {
        $e = $this->make429Exception(['error' => ['code' => 'insufficient_quota', 'message' => 'quota exceeded']]);
        $info = $this->invokeProtected(new ProxyService(), 'classifyKeyDisable', [429, $e]);

        $this->assertNotNull($info);
        $this->assertStringContainsString('额度耗尽(429)', $info['reason']);
        $this->assertEqualsWithDelta(now()->addMinutes(330)->getTimestamp(), $info['until']->getTimestamp(), 5);
    }

    /**
     * 普通 429（rate_limit）短期禁用 60 秒
     */
    public function test_普通429短期禁用60秒(): void
    {
        $e = $this->make429Exception(['error' => ['message' => 'rpm exhausted']]);
        $info = $this->invokeProtected(new ProxyService(), 'classifyKeyDisable', [429, $e]);

        $this->assertNotNull($info);
        $this->assertStringContainsString('速率限制(429)', $info['reason']);
        $this->assertEqualsWithDelta(now()->addSeconds(60)->getTimestamp(), $info['until']->getTimestamp(), 5);
    }

    // ---------- 修复5：全局重试预算 ----------

    /**
     * 默认单请求最大尝试 6 次，可经配置项调整
     */
    public function test_全局重试预算默认6次且可配置(): void
    {
        $service = new ProxyService();
        $this->assertSame(6, $this->invokeProtected($service, 'getMaxTotalAttempts'));

        ConfigItem::create([
            'code' => 'app_cmspro_aiproxy_max_total_attempts',
            'name' => 'max_total_attempts',
            'value' => '3',
            'type' => 'number',
        ]);

        $this->assertSame(3, $this->invokeProtected($service, 'getMaxTotalAttempts'));
    }

    /**
     * 额度耗尽禁用时长可经配置项调整，下限 10 分钟
     */
    public function test_禁用时长可配置且有下限(): void
    {
        ConfigItem::create([
            'code' => 'app_cmspro_aiproxy_quota_disable_minutes',
            'name' => 'quota_disable_minutes',
            'value' => '120',
            'type' => 'number',
        ]);
        $this->assertSame(120, $this->invokeProtected(new ProxyService(), 'getQuotaDisableMinutes'));

        ConfigItem::where('code', 'app_cmspro_aiproxy_quota_disable_minutes')->update(['value' => '1']);
        $this->assertSame(10, $this->invokeProtected(new ProxyService(), 'getQuotaDisableMinutes'));
    }

    // ---------- 修复4：并发抢 Key 租约锁 ----------

    /**
     * 同一 Key 的租约在冷却间隔内只能被获取一次，不同 Key 互不影响
     */
    public function test_并发租约锁同Key互斥(): void
    {
        Cache::flush();
        $service = new ChannelKeyService();
        $channel = Channel::create([
            'name' => '渠道A', 'provider' => 'custom', 'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test', 'status' => 1, 'group_name' => 'default',
        ]);
        $key0 = ChannelKey::create(['channel_id' => $channel->id, 'key_index' => 0, 'key_value' => 'sk-a', 'status' => 1]);
        $key1 = ChannelKey::create(['channel_id' => $channel->id, 'key_index' => 1, 'key_value' => 'sk-b', 'status' => 1]);

        // 首个请求成功获取 Key#0 租约
        $this->assertTrue($this->invokeProtected($service, 'acquireKeyLease', [$key0, 2]));
        // 并发请求不能再获取同一 Key（冷却间隔内互斥）
        $this->assertFalse($this->invokeProtected($service, 'acquireKeyLease', [$key0, 2]));
        // 但可以获取其他 Key
        $this->assertTrue($this->invokeProtected($service, 'acquireKeyLease', [$key1, 2]));
        // 间隔为 0（不限制）时无需租约
        $this->assertTrue($this->invokeProtected($service, 'acquireKeyLease', [$key0, 0]));
    }

    // ---------- 修复6：渠道级配额回退查询 ----------

    /**
     * 渠道级配额（model='' 或 NULL）能被正确命中，且不跨渠道污染
     */
    public function test_渠道级配额回退命中且不跨渠道(): void
    {
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');
        $service = new QuotaService();

        // 渠道A 只有渠道级配额（model 空串）
        $this->createQuota($channelA->id, '', 10, 5);
        // 渠道B 无任何配额

        // 渠道A 的任意模型命中渠道级配额（修复前 orWhereNull 无分组导致查询错乱）
        $result = $service->checkQuota($channelA->id, 'glm-5.2', 'requests');
        $this->assertTrue($result['allowed']);
        $this->assertNotNull($result['quota']);

        // 消费后配额正确扣减（修复前 builder 条件叠加导致回退查询永远为空、消费不生效）
        $service->consumeQuota($channelA->id, 'glm-5.2', 'requests');
        $this->assertSame(6, (int) Quota::where('channel_id', $channelA->id)->where('model', '')->value('quota_used'));

        // 渠道B 查不到渠道A 的配额（修复前 or 条件可能命中任意渠道的 NULL 记录）
        $resultB = $service->checkQuota($channelB->id, 'glm-5.2', 'requests');
        $this->assertNull($resultB['quota']);
    }

    /**
     * NULL model 的渠道级配额同样可命中
     */
    public function test_null_model渠道级配额命中(): void
    {
        $channel = $this->createChannel('渠道A');
        $this->createQuota($channel->id, null, 10, 0);
        $service = new QuotaService();

        $result = $service->checkQuota($channel->id, 'deepseek-v4-flash', 'requests');
        $this->assertNotNull($result['quota']);
        $this->assertTrue($result['allowed']);
    }

    /**
     * 具体模型配额优先于渠道级配额
     */
    public function test_模型级配额优先于渠道级(): void
    {
        $channel = $this->createChannel('渠道A');
        $modelQuota = $this->createQuota($channel->id, 'glm-5.2', 10, 10); // 模型级：已满
        $this->createQuota($channel->id, '', 100, 0);                     // 渠道级：未用

        $service = new QuotaService();
        $result = $service->checkQuota($channel->id, 'glm-5.2', 'requests');

        $this->assertFalse($result['allowed'], '模型级配额已满时应拒绝，而非回退到宽裕的渠道级');
        $this->assertSame($modelQuota->id, $result['quota']->id);
    }

    // ---------- 辅助方法 ----------

    protected function createChannel(string $name): Channel
    {
        return Channel::create([
            'name' => $name,
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test',
            'status' => 1,
            'group_name' => 'default',
        ]);
    }

    protected function createQuota(int $channelId, ?string $model, int $limit, int $used): Quota
    {
        $quota = Quota::create([
            'channel_id' => $channelId,
            'model' => $model,
            'quota_type' => 'requests',
            'quota_limit' => $limit,
            'quota_used' => $used,
            'quota_remaining' => max(0, $limit - $used),
            'reset_type' => 'daily',
            'reset_hour' => 0,
        ]);
        // reset_at 不在 fillable，forceFill 写入以避免 maybeResetQuota 将其视为"从未重置"而误清零
        $quota->forceFill(['reset_at' => now()])->save();
        return $quota->refresh();
    }

    /**
     * 构造带 JSON 响应体的 429 ClientException（extractErrorBody 可解析）
     */
    protected function make429Exception(array $errorBody): ClientException
    {
        $request = new Request('POST', 'http://upstream.test/v1/chat/completions');
        $response = new Response(429, ['Content-Type' => 'application/json'], json_encode($errorBody, JSON_UNESCAPED_UNICODE));
        return new ClientException('429 Too Many Requests', $request, $response);
    }

    protected function invokeProtected(object $object, string $method, array $args = []): mixed
    {
        $ref = new \ReflectionMethod($object, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($object, $args);
    }
}

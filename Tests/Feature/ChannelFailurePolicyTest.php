<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Adapters\BaseAdapter;
use App\Apps\CmsproAiproxy\Adapters\OpenAICompatibleAdapter;
use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Services\StatsService;
use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalStreamEvent;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\DB;

/**
 * 渠道失败处理策略测试（基于近2天线上失败日志诊断的三项优化）
 *
 * 诊断背景：新版本后 18 个失败请求 17 个降级成功，但仍有三类浪费：
 * - connect_error（连接拒绝）不标记渠道冷却 → AMD 渠道 6 连败每个新请求都重新撞
 * - 5xx 服务端错误切 Key 重试 → 基元律动 503 连切 4 Key 烧光预算导致彻底失败
 * - 日志页中间失败（降级轨迹）与最终失败混显 → 运营无法区分真实失败量
 */
class ChannelFailurePolicyTest extends AiproxyTestCase
{
    /**
     * 优化①：连接失败标记渠道 300 秒冷却（复用限流冷却字段）
     * 第一次请求连接失败 → rate_limited_until 被设置；第二次请求跳过该渠道不再尝试
     */
    public function test_连接失败标记渠道冷却且后续请求跳过该渠道(): void
    {
        $channelA = $this->createChannel('渠道A-连接拒绝');
        $channelB = $this->createChannel('渠道B-连接拒绝');
        $this->createAbility($channelA->id, ['priority' => 10]);
        $this->createAbility($channelB->id, ['priority' => 0]);

        // 第一次请求：两渠道均连接失败（127.0.0.1:1 连接拒绝）
        $response = app(ProxyService::class)->chatCompletions($this->streamParams(), '127.0.0.1');
        $this->assertSame(503, $response->getStatusCode());

        // 连接失败后渠道A 必须被标记冷却（约当前时间 +300 秒）
        $channelA->refresh();
        $this->assertNotNull($channelA->rate_limited_until, '连接失败应标记渠道冷却');
        $this->assertGreaterThan(now()->addSeconds(290)->getTimestamp(), $channelA->rate_limited_until->getTimestamp());

        // 第二次请求：冷却期内渠道A/渠道B 均被跳过（两渠道连接失败都触发了300秒冷却），
        // 无新增任何日志（不重复撞冷却期渠道）
        $aLogsBefore = DB::table('app_cmspro_aiproxy_logs')->where('channel_id', $channelA->id)->count();
        $totalBefore = DB::table('app_cmspro_aiproxy_logs')->count();
        $response2 = app(ProxyService::class)->chatCompletions($this->streamParams(), '127.0.0.1');
        $this->assertSame(503, $response2->getStatusCode());

        $aLogsAfter = DB::table('app_cmspro_aiproxy_logs')->where('channel_id', $channelA->id)->count();
        $totalAfter = DB::table('app_cmspro_aiproxy_logs')->count();
        $this->assertSame($aLogsBefore, $aLogsAfter, '冷却期内连接失败渠道不应被重复尝试');
        $this->assertSame($totalBefore, $totalAfter, '两渠道均在冷却期时应直接返回503，不产生新的失败日志');
    }

    /**
     * 优化②：5xx 服务端错误不切 Key 直接降级渠道
     * 多 Key 渠道 503 时仅尝试当前 Key（故障与 Key 无关，切 Key 必然同样失败浪费预算）
     */
    public function test_5xx服务端错误不切Key直接降级渠道(): void
    {
        $channelA = $this->createChannel('渠道A-503');
        $this->makeMultiKey($channelA->id, 2);
        $channelB = $this->createChannel('渠道B-正常');
        $this->createAbility($channelA->id, ['priority' => 10]);
        $this->createAbility($channelB->id, ['priority' => 0]);
        $this->createMapping($channelA->id, 'test-model');
        $this->createMapping($channelB->id, 'test-model');

        // 渠道A：任意调用抛 503 ServerException；渠道B：正常流承接
        $adapterA = new class($channelA) extends OpenAICompatibleAdapter {
            public function chatCompletionsStream(array $params): \Generator
            {
                // 模拟真实流程：请求发出前 Key 已被调度（Key#0）
                $this->setForcedKey('sk-test-0', 0);
                throw new \GuzzleHttp\Exception\ServerException(
                    'Server error: 503',
                    new \GuzzleHttp\Psr7\Request('POST', 'http://upstream/v1/chat/completions'),
                    new \GuzzleHttp\Psr7\Response(503)
                );
                yield; // 使其成为 Generator 函数
            }
        };
        $adapterB = new class($channelB) extends OpenAICompatibleAdapter {
            public int $callCount = 0;
            public function chatCompletionsStream(array $params): \Generator
            {
                $this->callCount++;
                yield CanonicalStreamEvent::messageStart('chatcmpl-1', 'test-model');
                yield CanonicalStreamEvent::deltaText('来自渠道B的内容');
                yield CanonicalStreamEvent::messageEnd('stop');
            }
        };
        $service = $this->makeProxyServiceWithAdapters([$channelA->id => $adapterA, $channelB->id => $adapterB]);

        $response = $service->chatCompletions($this->streamParams(), '127.0.0.1');
        $this->assertSame(1, $adapterB->callCount, '503 后应直接降级到渠道B');

        // 渠道A 仅 1 条失败日志：未切 Key（Key#0），降级去向为 channel_fallback
        $aLogs = DB::table('app_cmspro_aiproxy_logs')->where('channel_id', $channelA->id)->get();
        $this->assertCount(1, $aLogs, '5xx 不应切 Key 重试（原实现 2 Key 渠道会产生 2 条失败日志）');
        $this->assertSame(0, $aLogs[0]->key_index, '失败应记在首个尝试的 Key 上');
        $this->assertSame(503, $aLogs[0]->http_status);
        $this->assertSame('channel_fallback', $aLogs[0]->fallback_reason, '5xx 降级去向应为 channel_fallback 而非 switch_key');
    }

    /**
     * 优化②附带：5xx 直接降级仍计入渠道熔断计数（recordAttempt(false)）
     */
    public function test_5xx降级计入渠道熔断计数(): void
    {
        $channelA = $this->createChannel('渠道A-503');
        $channelB = $this->createChannel('渠道B-正常');
        $this->createAbility($channelA->id, ['priority' => 10]);
        $this->createAbility($channelB->id, ['priority' => 0]);
        $this->createMapping($channelA->id, 'test-model');
        $this->createMapping($channelB->id, 'test-model');

        $adapterA = new class($channelA) extends OpenAICompatibleAdapter {
            public function chatCompletionsStream(array $params): \Generator
            {
                throw new \GuzzleHttp\Exception\ServerException(
                    'Server error: 500',
                    new \GuzzleHttp\Psr7\Request('POST', 'http://upstream/v1/chat/completions'),
                    new \GuzzleHttp\Psr7\Response(500)
                );
                yield;
            }
        };
        $adapterB = new class($channelB) extends OpenAICompatibleAdapter {
            public function chatCompletionsStream(array $params): \Generator
            {
                yield CanonicalStreamEvent::messageStart('chatcmpl-1', 'test-model');
                yield CanonicalStreamEvent::deltaText('ok');
                yield CanonicalStreamEvent::messageEnd('stop');
            }
        };
        $service = $this->makeProxyServiceWithAdapters([$channelA->id => $adapterA, $channelB->id => $adapterB]);
        $service->chatCompletions($this->streamParams(), '127.0.0.1');

        $channelA->refresh();
        $this->assertSame(1, $channelA->consecutive_failures, '5xx 直接降级仍应计入熔断失败计数');
    }

    /**
     * 优化③：失败日志附加最终结局（区分中间失败与最终失败）
     * - 同 request_id 存在成功/降级记录 → final_outcome=recovered（用户无感知）
     * - 同 request_id 仅失败记录 → final_outcome=final_fail（彻底失败）
     * - 非失败日志不附加该字段
     */
    public function test_失败日志附加最终结局字段(): void
    {
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');
        $channelC = $this->createChannel('渠道C');

        // 请求R1：渠道A 失败 → 渠道B 降级成功（用户无感知）
        DB::table('app_cmspro_aiproxy_logs')->insert([
            ['request_id' => 'R1', 'channel_id' => $channelA->id, 'model' => 'm', 'status' => 0, 'create_time' => now()],
            ['request_id' => 'R1', 'channel_id' => $channelB->id, 'model' => 'm', 'status' => 2, 'create_time' => now()],
        ]);
        // 请求R2：渠道C 失败后无成功记录（彻底失败）
        DB::table('app_cmspro_aiproxy_logs')->insert([
            ['request_id' => 'R2', 'channel_id' => $channelC->id, 'model' => 'm', 'status' => 0, 'create_time' => now()],
        ]);

        $result = app(StatsService::class)->getLogList(['per_page' => 10]);
        $items = collect($result['data']['items'] ?? [])->keyBy(fn ($row) => $row['request_id'] . ':' . $row['status']);

        $r1Fail = $items->get('R1:0');
        $this->assertNotNull($r1Fail, '请求R1 的失败日志应存在');
        $this->assertSame('recovered', $r1Fail['final_outcome'], '同请求后续降级成功的失败日志应标记 recovered');

        $r2Fail = $items->get('R2:0');
        $this->assertNotNull($r2Fail, '请求R2 的失败日志应存在');
        $this->assertSame('final_fail', $r2Fail['final_outcome'], '无后续成功的失败日志应标记 final_fail');

        $r1Degraded = $items->get('R1:2');
        $this->assertNotNull($r1Degraded, '请求R1 的降级成功日志应存在');
        $this->assertArrayNotHasKey('final_outcome', $r1Degraded, '非失败日志不应附加 final_outcome 字段');
    }

    // ---------- 数据构造 ----------

    protected function makeProxyServiceWithAdapters(array $adaptersByChannelId): ProxyService
    {
        return new class($adaptersByChannelId) extends ProxyService {
            public function __construct(private array $adaptersByChannelId)
            {
            }

            protected function createAdapter(Channel $channel): BaseAdapter
            {
                return $this->adaptersByChannelId[$channel->id] ?? new OpenAICompatibleAdapter($channel);
            }
        };
    }

    protected function streamParams(): array
    {
        return [
            'model' => 'test-model',
            'stream' => true,
            'messages' => [
                ['role' => 'user', 'content_parts' => [['type' => 'text', 'text' => 'hi']]],
            ],
        ];
    }

    protected function createChannel(string $name): Channel
    {
        return Channel::create([
            'name' => $name,
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test',
            'status' => 1,
            'group_name' => 'default',
            'timeout' => 3,
        ]);
    }

    protected function makeMultiKey(int $channelId, int $keyCount): void
    {
        Channel::where('id', $channelId)->update(['is_multi_key' => 1]);
        for ($i = 0; $i < $keyCount; $i++) {
            ChannelKey::create([
                'channel_id' => $channelId,
                'key_index' => $i,
                'key_value' => 'sk-test-' . $i,
                'status' => 1,
            ]);
        }
    }

    protected function createAbility(int $channelId, array $overrides = []): Ability
    {
        return Ability::create(array_merge([
            'group_name' => 'default',
            'model' => 'test-model',
            'channel_id' => $channelId,
            'enabled' => 1,
            'priority' => 0,
            'weight' => 0,
        ], $overrides));
    }

    protected function createMapping(int $channelId, string $actualModel): ModelMapping
    {
        return ModelMapping::create([
            'category_id' => 0,
            'channel_id' => $channelId,
            'actual_model' => $actualModel,
            'priority' => 0,
            'status' => 1,
        ]);
    }
}

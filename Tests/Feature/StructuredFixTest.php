<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Services\ChannelKeyService;
use App\Apps\CmsproAiproxy\Services\CircuitBreakerService;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Services\StatsService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 结构化修复验证测试
 *
 * 覆盖本轮修复的关键点：
 * - 失败日志结构化字段（http_status/error_type/fallback_reason/attempt_no）
 * - 手动禁用与熔断自动禁用分离（disabled_source：成功请求不复活手动禁用渠道）
 * - 渠道级最小请求间隔闸门（组级 RPM 节流）
 * - 统计成功数 orWhere 分组修复（时间范围外的降级日志不计入成功数）
 */
class StructuredFixTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /**
     * 连接失败日志应记录结构化字段：
     * http_status=null（连接失败无响应）、error_type=connect_error、
     * fallback_reason=channel_fallback（单Key渠道失败降级下一渠道）、attempt_no=1
     */
    public function test_连接失败日志记录结构化字段(): void
    {
        $channel = $this->createChannel('连接失败渠道');
        $this->createAbilityFor($channel->id);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        $this->assertSame(503, $response->getStatusCode());

        $log = DB::table('app_cmspro_aiproxy_logs')->where('channel_id', $channel->id)->first();
        $this->assertNotNull($log, '应产生失败日志');
        $this->assertNull($log->http_status, '连接失败时上游HTTP状态码应为NULL');
        $this->assertSame('connect_error', $log->error_type, '连接失败应归类为connect_error');
        $this->assertSame('channel_fallback', $log->fallback_reason, '单Key渠道失败应降级下一渠道');
        $this->assertSame(1, $log->attempt_no, '首次上游尝试序号应为1');
    }

    /**
     * 手动禁用（disabled_source=manual）的渠道：成功请求不将其自动复活；
     * 熔断自动禁用（disabled_source=circuit）的渠道：成功请求可自动恢复
     */
    public function test_手动禁用渠道不被成功请求复活(): void
    {
        $manual = $this->createChannel('手动禁用渠道', 0);
        $manual->disabled_source = CircuitBreakerService::SOURCE_MANUAL;
        $manual->save();

        $circuit = $this->createChannel('熔断禁用渠道', 0);
        $circuit->disabled_source = CircuitBreakerService::SOURCE_CIRCUIT;
        $circuit->save();

        $breaker = app(CircuitBreakerService::class);
        $breaker->recordAttempt($manual, true);
        $breaker->recordAttempt($circuit, true);

        $this->assertSame(0, $manual->refresh()->status, '手动禁用的渠道不应被成功请求自动复活');
        $this->assertSame(1, $circuit->refresh()->status, '熔断自动禁用的渠道应被成功请求恢复');
        $this->assertNull($circuit->refresh()->disabled_source, '恢复后应清除禁用来源标记');
    }

    /**
     * 渠道级最小请求间隔闸门：配置 channel_min_interval 后，
     * 同一渠道在间隔内第二次获取闸门失败（返回false），间隔外可再次获取
     */
    public function test_渠道级闸门间隔内互斥(): void
    {
        $channel = $this->createChannel('闸门渠道');
        DB::table('config_items')->updateOrInsert(
            ['code' => 'app_cmspro_aiproxy_channel_min_interval'],
            ['value' => '60', 'name' => 'channel_min_interval']
        );

        $service = app(ChannelKeyService::class);

        $this->assertTrue($service->acquireChannelSlot($channel), '首次获取渠道闸门应成功');
        $this->assertFalse($service->acquireChannelSlot($channel), '间隔内再次获取渠道闸门应失败（组级RPM节流）');

        // 清除闸门缓存后可再次获取（模拟间隔到期）
        Cache::forget("cmspro_aiproxy:channel_gate:{$channel->id}");
        $this->assertTrue($service->acquireChannelSlot($channel), '间隔到期后应可再次获取闸门');
    }

    /**
     * 统计成功数orWhere分组修复：
     * 时间范围外的降级成功日志（status=2）不应被计入当前范围的成功数
     */
    public function test_统计成功数不含时间范围外记录(): void
    {
        $now = now();
        DB::table('app_cmspro_aiproxy_logs')->insert([
            ['request_id' => 'r1', 'channel_id' => 1, 'channel_name' => 'A', 'model' => 'm', 'status' => 1, 'total_tokens' => 10, 'duration_ms' => 100, 'create_time' => $now->copy()->subDay()->format('Y-m-d H:i:s')],
            ['request_id' => 'r2', 'channel_id' => 1, 'channel_name' => 'A', 'model' => 'm', 'status' => 2, 'total_tokens' => 10, 'duration_ms' => 100, 'create_time' => $now->copy()->subDay()->format('Y-m-d H:i:s')],
            // 30天前的降级成功日志：修复前 orWhere 无分组会被计入成功数
            ['request_id' => 'r3', 'channel_id' => 1, 'channel_name' => 'A', 'model' => 'm', 'status' => 2, 'total_tokens' => 10, 'duration_ms' => 100, 'create_time' => $now->copy()->subDays(30)->format('Y-m-d H:i:s')],
        ]);

        $result = app(StatsService::class)->getOverview([
            'start_date' => $now->copy()->subDays(7)->format('Y-m-d'),
            'end_date' => $now->format('Y-m-d'),
        ]);

        $data = $result['data'];
        $this->assertSame(2, $data['total_requests'], '仅统计时间范围内的请求');
        $this->assertSame(2, $data['success_requests'], '时间范围外的降级成功日志不应计入成功数');
        $this->assertSame(1, $data['fallback_requests'], '仅范围内的降级请求计入');
        $this->assertSame(100.0, $data['success_rate'], '成功率应基于范围记录计算');
    }

    /**
     * 统计概览平均耗时字段名修复：
     * 前端 stats/index.blade.php 读取 avg_duration，接口此前返回 avg_duration_ms 导致恒显示 0ms；
     * 应与其他统计接口（渠道/模型类型/密钥）命名统一为 avg_duration
     */
    public function test_概览统计返回平均耗时字段(): void
    {
        $now = now();
        DB::table('app_cmspro_aiproxy_logs')->insert([
            ['request_id' => 'r1', 'channel_id' => 1, 'channel_name' => 'A', 'model' => 'm', 'status' => 1, 'total_tokens' => 10, 'duration_ms' => 100, 'create_time' => $now->format('Y-m-d H:i:s')],
            ['request_id' => 'r2', 'channel_id' => 1, 'channel_name' => 'A', 'model' => 'm', 'status' => 1, 'total_tokens' => 10, 'duration_ms' => 300, 'create_time' => $now->format('Y-m-d H:i:s')],
        ]);

        $result = app(StatsService::class)->getOverview([
            'start_date' => $now->copy()->subDays(7)->format('Y-m-d'),
            'end_date' => $now->format('Y-m-d'),
        ]);

        $data = $result['data'];
        $this->assertArrayHasKey('avg_duration', $data, '概览应返回 avg_duration 字段（前端读取的字段名）');
        $this->assertEquals(200, $data['avg_duration'], '平均耗时应为 (100+300)/2 = 200ms');
        $this->assertArrayNotHasKey('avg_duration_ms', $data, '不应再返回 avg_duration_ms，避免字段名不一致');
    }

    /**
     * 连接层失败（连接拒绝/超时）是渠道网络路径故障，与 Key 无关：
     * 多 Key 渠道也不应切 Key 空烧全局尝试预算，应单次尝试后直接降级渠道
     */
    public function test_连接失败多Key渠道不切Key直接降级(): void
    {
        $channel = $this->createChannel('连接失败多Key渠道');
        $channel->is_multi_key = 1;
        $channel->multi_key_mode = 'polling';
        $channel->save();
        DB::table('app_cmspro_aiproxy_channel_keys')->insert([
            ['channel_id' => $channel->id, 'key_index' => 0, 'key_value' => 'sk-a', 'status' => 1, 'create_time' => now()->format('Y-m-d H:i:s')],
            ['channel_id' => $channel->id, 'key_index' => 1, 'key_value' => 'sk-b', 'status' => 1, 'create_time' => now()->format('Y-m-d H:i:s')],
        ]);
        $this->createAbilityFor($channel->id);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        $this->assertSame(503, $response->getStatusCode());

        $logs = DB::table('app_cmspro_aiproxy_logs')->where('channel_id', $channel->id)->get();
        $this->assertCount(1, $logs, '连接失败应对该渠道仅发起 1 次尝试（不切 Key）');
        $this->assertSame('connect_error', $logs[0]->error_type);
        $this->assertSame('channel_fallback', $logs[0]->fallback_reason);
        $this->assertSame(1, $logs[0]->attempt_no);
    }

    /**
     * 手动启用渠道时重置熔断残留（连续失败清零、熔断状态复位）：
     * 熔断后（fail=3/circuit=OPEN）手动启用，下一次失败不应立即再次熔断
     */
    public function test_手动启用渠道重置熔断残留(): void
    {
        $channel = $this->createChannel('熔断残留渠道', 0);
        // 绑定模型避免启用时被降级为「未配置模型」状态
        $channel->models = ['test-model'];
        $channel->consecutive_failures = 3;
        $channel->circuit_state = CircuitBreakerService::STATE_OPEN;
        $channel->disabled_source = CircuitBreakerService::SOURCE_CIRCUIT;
        $channel->save();

        $result = app(\App\Apps\CmsproAiproxy\Services\ChannelService::class)
            ->updateStatus($channel->id, 1);

        $this->assertSame(0, $result['code'], '启用操作应成功');
        $refreshed = $channel->refresh();
        $this->assertSame(1, $refreshed->status, '渠道应被启用');
        $this->assertSame(0, $refreshed->consecutive_failures, '启用时连续失败计数应清零');
        $this->assertSame(CircuitBreakerService::STATE_CLOSED, $refreshed->circuit_state, '启用时熔断状态应复位为正常');
        $this->assertNull($refreshed->disabled_source, '启用时应清除禁用来源标记');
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

    protected function createAbilityFor(int $channelId): void
    {
        DB::table('app_cmspro_aiproxy_abilities')->insert([
            'group_name' => 'default',
            'model' => 'test-model',
            'channel_id' => $channelId,
            'enabled' => 1,
            'priority' => 0,
            'weight' => 0,
            'create_time' => now()->format('Y-m-d H:i:s'),
            'update_time' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\ApiKey;
use App\Apps\CmsproAiproxy\Models\ApiKeyQuota;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\Quota;
use App\Apps\CmsproAiproxy\Services\ChannelKeyService;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 额度规则完整性应用测试
 *
 * 修复前额度页三类规则仅部分接入执行链路：
 * - requests：预检拦截 + 消费扣减（完整）
 * - tokens：仅消费扣减、无预检（半应用）——额度耗尽后请求仍放行，规则形同虚设
 * - rpm：完全不接入（未应用）——配置记录只存储展示，实际限速依赖全局 channel_min_interval 手工折算
 *
 * 修复目标（无感切换：已有配置不变自动生效）：
 * - tokens：渠道级预检拦截，超限跳过渠道降级下一渠道（与 requests 语义一致）
 * - rpm：渠道闸门优先读额度记录折算间隔（60/rpm 秒），模型级优先、渠道级次之、
 *   全局 channel_min_interval 兜底，渠道级与全局取更严格者
 * - 密钥级额度对称补齐：tokens 预检 429、rpm 闸门限频（互斥窗口折算）
 */
class QuotaEnforcementTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createApiKeyTables();
        DB::table('app_cmspro_aiproxy_api_key_quotas')->delete();
        DB::table('app_cmspro_aiproxy_api_keys')->delete();
        Cache::flush();
    }

    /**
     * 补建密钥与密钥额度表（结构对齐应用迁移，测试库默认未建）
     */
    protected function createApiKeyTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_api_keys')) {
            Schema::create('app_cmspro_aiproxy_api_keys', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('name', 100);
                $table->text('key')->nullable();
                $table->string('secret_hash', 128);
                $table->json('allowed_categories')->nullable();
                $table->string('group_name', 64)->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('app_cmspro_aiproxy_api_key_quotas')) {
            Schema::create('app_cmspro_aiproxy_api_key_quotas', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('api_key_id');
                $table->string('quota_type', 30);
                $table->unsignedBigInteger('quota_limit')->default(0);
                $table->unsignedBigInteger('quota_used')->default(0);
                $table->unsignedBigInteger('quota_remaining')->default(0);
                $table->string('reset_type', 30)->default('daily');
                $table->integer('window_minutes')->nullable();
                $table->integer('reset_hour')->nullable();
                $table->integer('reset_day')->nullable();
                $table->integer('period_days')->nullable();
                $table->timestamp('reset_at')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    // ---------- 渠道 tokens 预检 ----------

    public function test_渠道tokens额度耗尽时跳过渠道降级下一渠道(): void
    {
        $channelA = $this->createChannel('渠道A-tokens耗尽');
        $channelB = $this->createChannel('渠道B');
        $this->createAbility($channelA->id);
        $this->createAbility($channelB->id);
        $this->createQuota($channelA->id, '', 'tokens', 1000, 1000);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        // 渠道B 上游不可达仍 503，但渠道A 必须被 tokens 预检跳过（未被尝试）
        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame(
            [$channelB->id],
            $this->attemptedChannelIds(),
            'tokens 额度耗尽的渠道应被预检跳过，请求降级到下一渠道'
        );
    }

    public function test_渠道tokens额度未耗尽正常放行(): void
    {
        $channelA = $this->createChannel('渠道A-tokens未耗尽');
        $this->createAbility($channelA->id);
        $this->createQuota($channelA->id, '', 'tokens', 1000, 999);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame([$channelA->id], $this->attemptedChannelIds(), 'tokens 未耗尽时渠道应正常被尝试');
    }

    public function test_全部渠道tokens耗尽返回503(): void
    {
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');
        $this->createAbility($channelA->id);
        $this->createAbility($channelB->id);
        $this->createQuota($channelA->id, '', 'tokens', 100, 100);
        $this->createQuota($channelB->id, '', 'tokens', 100, 100);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame([], $this->attemptedChannelIds(), '两渠道均 tokens 耗尽时不应尝试任何上游');
        $this->assertStringContainsString('tokens', $response->getContent(), '最终错误应包含 tokens 额度信息');
    }

    // ---------- 渠道 RPM 闸门 ----------

    public function test_渠道级rpm记录折算闸门间隔(): void
    {
        $channel = $this->createChannel('渠道A-rpm');
        // rpm=60 → 间隔 1 秒：同渠道连续两次请求，第二次被闸门拦截
        $this->createQuota($channel->id, '', 'rpm', 60, 0);

        $service = app(ChannelKeyService::class);
        $this->assertTrue($service->acquireChannelSlot($channel), '首次请求应通过闸门');
        $this->assertFalse($service->acquireChannelSlot($channel), '间隔内第二次请求应被闸门拦截');
    }

    public function test_模型级rpm优先于渠道级rpm(): void
    {
        $channel = $this->createChannel('渠道A-模型级rpm');
        $this->createQuota($channel->id, '', 'rpm', 60, 0);       // 渠道级：1s
        $this->createQuota($channel->id, 'glm-5.2', 'rpm', 30, 0); // 模型级：2s

        // 反射读取闸门折算结果：模型级命中时按模型级间隔（2 秒）
        $ref = new \ReflectionMethod(ChannelKeyService::class, 'resolveChannelGate');
        $ref->setAccessible(true);
        [$interval, $modelScoped] = $ref->invoke(app(ChannelKeyService::class), $channel, 'glm-5.2');

        $this->assertEquals(2.0, $interval, '模型级 rpm=30 应折算为 2 秒间隔');
        $this->assertTrue($modelScoped, '命中模型级记录时闸门应为渠道+模型维度');

        // 模型维度独立闸门：不占用渠道级闸门
        $this->assertFalse(
            Cache::has("cmspro_aiproxy:channel_gate:{$channel->id}"),
            '模型级闸门不应占用渠道级闸门 key'
        );
    }

    public function test_无rpm记录且无全局间隔时不拦截(): void
    {
        $channel = $this->createChannel('渠道A-无rpm');
        $service = app(ChannelKeyService::class);

        $this->assertTrue($service->acquireChannelSlot($channel));
        $this->assertTrue($service->acquireChannelSlot($channel), '无 rpm 记录且无全局间隔时不限速');
    }

    public function test_rpm额度limit为零视为不限(): void
    {
        $channel = $this->createChannel('渠道A-rpm0');
        $this->createQuota($channel->id, '', 'rpm', 0, 0);

        $service = app(ChannelKeyService::class);
        $this->assertTrue($service->acquireChannelSlot($channel));
        $this->assertTrue($service->acquireChannelSlot($channel), 'rpm limit=0 应视为不限速');
    }

    // ---------- 密钥级额度 ----------

    public function test_密钥tokens额度耗尽返回429(): void
    {
        $channel = $this->createChannel('渠道A');
        $this->createAbility($channel->id);
        $apiKey = $this->createApiKey();
        $this->createApiKeyQuota($apiKey->id, 'tokens', 10000, 10000);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1', $apiKey);

        $this->assertSame(429, $response->getStatusCode());
        $this->assertStringContainsString('tokens', $response->getContent());
        $this->assertSame([], $this->attemptedChannelIds(), '密钥自身额度耗尽不应触发任何上游尝试');
    }

    public function test_密钥rpm额度闸门限频(): void
    {
        $channel = $this->createChannel('渠道A');
        $this->createAbility($channel->id);
        $apiKey = $this->createApiKey();
        // rpm=6 → 间隔 10 秒（大于首次请求全链路耗时，确保第二次请求时闸门仍在）
        $this->createApiKeyQuota($apiKey->id, 'rpm', 6, 0);

        $params = ['model' => 'test-model', 'messages' => [['role' => 'user', 'content' => 'hi']]];

        // 第一次请求正常走链路（上游不可达 503，闸门已占用）
        $first = app(ProxyService::class)->chatCompletions($params, '127.0.0.1', $apiKey);
        $this->assertSame(503, $first->getStatusCode());

        // 间隔内第二次请求被密钥级 RPM 闸门拦截（429，不再打上游）
        $second = app(ProxyService::class)->chatCompletions($params, '127.0.0.1', $apiKey);
        $this->assertSame(429, $second->getStatusCode(), '密钥级 rpm 记录应对应限频拦截');
    }

    public function test_密钥无额度记录不受影响(): void
    {
        $channel = $this->createChannel('渠道A');
        $this->createAbility($channel->id);
        $apiKey = $this->createApiKey();

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1', $apiKey);

        // 无额度记录：行为与无 Key 请求一致（正常尝试渠道）
        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame([$channel->id], $this->attemptedChannelIds());
    }

    // ---------- 已使用/剩余额度记账 ----------

    public function test_单次tokens用量超上限仍如实记账(): void
    {
        $channel = $this->createChannel('渠道A-记账');
        $quota = $this->createQuota($channel->id, '', 'tokens', 2000, 0);

        // 生产实测场景：limit=2000 而单次请求用量 7 万（此前条件更新永不命中，used 恒 0）
        app(\App\Apps\CmsproAiproxy\Services\QuotaService::class)
            ->consumeQuota($channel->id, null, 'tokens', 70000);

        $quota->refresh();
        $this->assertSame(70000, (int) $quota->quota_used, '已用量是既成事实，超限也应如实记账（拦截职责在预检）');
        $this->assertSame(0, (int) $quota->quota_remaining, '剩余额度不应为负');
    }

    public function test_渠道rpm闸门通过后已使用递增(): void
    {
        $channel = $this->createChannel('渠道A-rpm计数');
        $quota = $this->createQuota($channel->id, '', 'rpm', 60, 0);

        $service = app(ChannelKeyService::class);
        $this->assertTrue($service->acquireChannelSlot($channel));

        $quota->refresh();
        $this->assertSame(1, (int) $quota->quota_used, '闸门放行一次应计数一次');

        // 模拟窗口推进（闸门 key 过期）后再次放行
        Cache::forget("cmspro_aiproxy:channel_gate:{$channel->id}");
        $this->assertTrue($service->acquireChannelSlot($channel));
        $quota->refresh();
        $this->assertSame(2, (int) $quota->quota_used, '再次放行应累计计数');
    }

    public function test_模型级rpm计数记到模型级记录不污染渠道级(): void
    {
        $channel = $this->createChannel('渠道A-模型级rpm计数');
        $channelQuota = $this->createQuota($channel->id, '', 'rpm', 60, 0);
        $modelQuota = $this->createQuota($channel->id, 'glm-5.2', 'rpm', 30, 0);

        $this->assertTrue(app(ChannelKeyService::class)->acquireChannelSlot($channel, 'glm-5.2'));

        $channelQuota->refresh();
        $modelQuota->refresh();
        $this->assertSame(0, (int) $channelQuota->quota_used, '模型级闸门命中时渠道级记录不应被计数');
        $this->assertSame(1, (int) $modelQuota->quota_used, '计数应记到模型级记录');
    }

    public function test_密钥rpm闸门通过后已使用递增(): void
    {
        $apiKey = $this->createApiKey();
        $quota = $this->createApiKeyQuota($apiKey->id, 'rpm', 6, 0);

        $service = app(\App\Apps\CmsproAiproxy\Services\ApiKeyQuotaService::class);
        $this->assertTrue($service->acquireRpmSlot($apiKey->id));

        $quota->refresh();
        $this->assertSame(1, (int) $quota->quota_used, '密钥级闸门放行一次应计数一次');
    }

    public function test_同渠道同作用域tokens与rpm并行记录独立执行(): void
    {
        // 同一渠道同一模型作用域同时配置 tokens 与 rpm 两条记录：
        // 两规则并行生效——tokens 走预检+消费记账，rpm 走闸门+过闸计数，各自独立更新
        $channel = $this->createChannel('渠道A-并行');
        $this->createAbility($channel->id);
        $tokensQuota = $this->createQuota($channel->id, '', 'tokens', 2000, 1500);
        $rpmQuota = $this->createQuota($channel->id, '', 'rpm', 60, 0);

        // a) tokens 未耗尽（1500/2000）：预检放行；rpm 首次过闸也放行（请求本身因上游不可达 503）
        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');
        $this->assertSame(503, $response->getStatusCode());

        // b) tokens 耗尽（2000/2000）：预检拦截，渠道被跳过（无上游尝试）；
        //    rpm 记录不受 tokens 拦截影响，保持独立
        $tokensQuota->refresh();
        $tokensQuota->quota_used = 2000;
        $tokensQuota->quota_remaining = 0;
        $tokensQuota->save();

        $this->clearLogs();
        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');
        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame([], $this->attemptedChannelIds(), 'tokens 耗尽应预检拦截该渠道');

        // c) tokens 恢复少量余额 + 手动推进 rpm 闸门窗口：两规则再次并行放行，
        //    且过闸后 rpm 计数递增、tokens 记账独立进行。
        //    清除 a) 步连接失败自动产生的渠道冷却，避免渠道被跳过干扰额度断言
        $tokensQuota->quota_used = 1500;
        $tokensQuota->quota_remaining = 500;
        $tokensQuota->save();
        Cache::forget("cmspro_aiproxy:channel_gate:{$channel->id}");
        \App\Apps\CmsproAiproxy\Models\Channel::where('id', $channel->id)->update(['rate_limited_until' => null]);

        $rpmQuotaUsedBefore = (int) $rpmQuota->refresh()->quota_used;
        app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        $rpmQuota->refresh();
        $this->assertSame($rpmQuotaUsedBefore + 1, (int) $rpmQuota->quota_used, '过闸后 rpm 记录应计数');
        $this->assertNotSame(2000, (int) $tokensQuota->refresh()->quota_used, 'tokens 记账不因 rpm 计数被干扰');
    }

    // ---------- 数据构造 ----------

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

    protected function createQuota(int $channelId, string $model, string $type, int $limit, int $used): Quota
    {
        $quota = Quota::create([
            'channel_id' => $channelId,
            'model' => $model,
            'quota_type' => $type,
            'quota_limit' => $limit,
            'quota_used' => $used,
            'quota_remaining' => max(0, $limit - $used),
            'reset_type' => 'daily',
            'reset_hour' => 0,
        ]);
        // reset_at 不在 fillable，显式写入避免 maybeResetQuota 视为"从未重置"而清零
        $quota->forceFill(['reset_at' => now()])->save();
        return $quota->refresh();
    }

    protected function createApiKey(): ApiKey
    {
        return ApiKey::create([
            'user_id' => 1,
            'name' => '测试密钥',
            'key' => 'sk-user-test',
            'secret_hash' => hash('sha256', 'sk-user-test'),
            'group_name' => 'default',
            'status' => 1,
        ]);
    }

    protected function createApiKeyQuota(int $apiKeyId, string $type, int $limit, int $used): ApiKeyQuota
    {
        $quota = ApiKeyQuota::create([
            'api_key_id' => $apiKeyId,
            'quota_type' => $type,
            'quota_limit' => $limit,
            'quota_used' => $used,
            'quota_remaining' => max(0, $limit - $used),
            'reset_type' => 'daily',
            'reset_hour' => 0,
        ]);
        $quota->forceFill(['reset_at' => now()])->save();
        return $quota->refresh();
    }

    protected function attemptedChannelIds(): array
    {
        return DB::table('app_cmspro_aiproxy_logs')
            ->whereNotNull('channel_id')
            ->pluck('channel_id')
            ->unique()
            ->values()
            ->toArray();
    }

    protected function clearLogs(): void
    {
        DB::table('app_cmspro_aiproxy_logs')->delete();
    }
}

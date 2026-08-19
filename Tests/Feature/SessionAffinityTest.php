<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Services\SessionAffinityService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use App\Models\ConfigItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 会话亲和（粘性）调度测试
 *
 * 背景：上游供应商（如 sensenova token.sensenova.cn 等免费平台）多按 IP 级限流，
 * 宝塔等单会话低频客户端可正常使用，而本代理多渠道高频轮询极易触发 429。
 * 机制（对所有渠道通用，非针对特定供应商）：
 * 1. 同一会话粘住同一渠道：会话指纹 = 客户端身份（API Key/IP）+ 首条非 system 消息，
 *    多轮对话历史前缀稳定 → 各轮指纹一致 → 始终路由到同一渠道（低频不触发限流）
 * 2. 新会话无感分散：分配"当前活跃会话数最少"的渠道，避免全部流量压在同一渠道
 * 3. 降级成功后重绑：粘住渠道失败降级到其他渠道成功时，会话粘到实际成功渠道
 */
class SessionAffinityTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    // ---------- 指纹计算 ----------

    /**
     * 多轮对话历史前缀稳定：同一会话各轮指纹一致，新会话/不同身份指纹不同
     */
    public function test_指纹多轮对话保持稳定(): void
    {
        $service = app(SessionAffinityService::class);

        $round1 = [
            ['role' => 'system', 'content' => '你是助手'],
            ['role' => 'user', 'content' => '帮我写方案'],
        ];
        // 同一会话第二轮：携带完整历史 + 新回复与新提问
        $round2 = [
            ['role' => 'system', 'content' => '你是助手'],
            ['role' => 'user', 'content' => '帮我写方案'],
            ['role' => 'assistant', 'content' => '好的，以下是方案'],
            ['role' => 'user', 'content' => '再补充细节'],
        ];
        // 新会话：首条 user 消息不同
        $newSession = [
            ['role' => 'system', 'content' => '你是助手'],
            ['role' => 'user', 'content' => '翻译这段话'],
        ];

        $fp1 = $service->fingerprint(['messages' => $round1], '1.1.1.1', null);
        $fp2 = $service->fingerprint(['messages' => $round2], '1.1.1.1', null);
        $fpNew = $service->fingerprint(['messages' => $newSession], '1.1.1.1', null);
        $fpOtherIdentity = $service->fingerprint(['messages' => $round1], '2.2.2.2', null);

        $this->assertNotNull($fp1);
        $this->assertSame($fp1, $fp2, '同一会话多轮请求指纹应一致');
        $this->assertNotSame($fp1, $fpNew, '新会话指纹应不同');
        $this->assertNotSame($fp1, $fpOtherIdentity, '不同客户端身份指纹应不同');
    }

    /**
     * 无 system 前缀的多轮对话同样保持指纹稳定；空消息返回 null
     */
    public function test_无system对话指纹稳定且空消息返回null(): void
    {
        $service = app(SessionAffinityService::class);

        $round1 = [['role' => 'user', 'content' => '你好']];
        $round2 = [
            ['role' => 'user', 'content' => '你好'],
            ['role' => 'assistant', 'content' => '你好！'],
            ['role' => 'user', 'content' => '今天天气如何'],
        ];

        $this->assertSame(
            $service->fingerprint(['messages' => $round1], '1.1.1.1', null),
            $service->fingerprint(['messages' => $round2], '1.1.1.1', null),
            '无 system 前缀的同一会话各轮指纹应一致'
        );
        $this->assertNull($service->fingerprint(['messages' => []], '1.1.1.1', null), '空消息应返回 null');
    }

    // ---------- 调度重排（单元） ----------

    /**
     * 新会话分配当前活跃会话数最少的渠道并提升到首位
     */
    public function test_新会话分配活跃会话最少的渠道(): void
    {
        $service = app(SessionAffinityService::class);
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');
        $channelC = $this->createChannel('渠道C');

        // 预置渠道活跃会话计数：A=2、C=1、B=0
        Cache::put($service->channelCountKey($channelA->id), 2, 3600);
        Cache::put($service->channelCountKey($channelC->id), 1, 3600);

        $mappings = collect([$channelA, $channelB, $channelC])->map(fn ($ch) => $this->makeMapping($ch));
        $fp = 'fp-test-assign';

        $result = $service->apply($mappings, $fp);

        $this->assertSame($channelB->id, $result->first()->channel->id, '应首选活跃会话最少的渠道B');
        $this->assertSame(
            $channelB->id,
            (int) Cache::get($service->sessionKey($fp)),
            '新会话应绑定到分配的渠道B'
        );
        $this->assertSame(1, (int) Cache::get($service->channelCountKey($channelB->id)), '渠道B活跃会话计数应+1');
    }

    /**
     * 已绑定渠道仍在候选列表时提升到首位（不重复计数）
     */
    public function test_已绑定渠道提升到首位(): void
    {
        $service = app(SessionAffinityService::class);
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');

        $fp = 'fp-test-sticky';
        Cache::put($service->sessionKey($fp), $channelB->id, 3600);
        Cache::put($service->channelCountKey($channelB->id), 1, 3600);

        $mappings = collect([$channelA, $channelB])->map(fn ($ch) => $this->makeMapping($ch));
        $result = $service->apply($mappings, $fp);

        $this->assertSame($channelB->id, $result->first()->channel->id, '已绑定渠道B应提升到首位');
        $this->assertSame(1, (int) Cache::get($service->channelCountKey($channelB->id)), '命中绑定不应重复计数');
    }

    /**
     * 绑定渠道已不在候选列表（被禁用/模型变更）时清理旧绑定并重新分配
     */
    public function test_绑定渠道不在候选时重新分配(): void
    {
        $service = app(SessionAffinityService::class);
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');
        $gone = $this->createChannel('已移除渠道');

        $fp = 'fp-test-reassign';
        Cache::put($service->sessionKey($fp), $gone->id, 3600);
        Cache::put($service->channelCountKey($gone->id), 1, 3600);
        Cache::put($service->channelCountKey($channelA->id), 1, 3600);

        // 候选列表不含已移除渠道：B 计数 0 最少 → 首选 B
        $mappings = collect([$channelA, $channelB])->map(fn ($ch) => $this->makeMapping($ch));
        $result = $service->apply($mappings, $fp);

        $this->assertSame($channelB->id, $result->first()->channel->id, '应重新分配到活跃最少的渠道B');
        $this->assertSame(
            $channelB->id,
            (int) Cache::get($service->sessionKey($fp)),
            '绑定应更新为重新分配的渠道B'
        );
        $this->assertSame(0, (int) Cache::get($service->channelCountKey($gone->id)), '旧渠道计数应-1');
        $this->assertSame(1, (int) Cache::get($service->channelCountKey($channelB->id)), '新渠道计数应+1');
    }

    /**
     * 降级成功后重绑：会话绑定迁移到实际成功渠道，活跃计数同步迁移
     */
    public function test_rebind迁移绑定与计数(): void
    {
        $service = app(SessionAffinityService::class);
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');

        $fp = 'fp-test-rebind';
        Cache::put($service->sessionKey($fp), $channelA->id, 3600);
        Cache::put($service->channelCountKey($channelA->id), 1, 3600);

        $service->rebind($fp, $channelB->id);

        $this->assertSame($channelB->id, (int) Cache::get($service->sessionKey($fp)), '绑定应迁移到渠道B');
        $this->assertSame(0, (int) Cache::get($service->channelCountKey($channelA->id)), '旧渠道A计数应-1');
        $this->assertSame(1, (int) Cache::get($service->channelCountKey($channelB->id)), '新渠道B计数应+1');
    }

    /**
     * 成功渠道与绑定渠道相同时仅刷新 TTL，不重复计数
     */
    public function test_rebind同渠道仅刷新不重复计数(): void
    {
        $service = app(SessionAffinityService::class);
        $channelA = $this->createChannel('渠道A');

        $fp = 'fp-test-refresh';
        Cache::put($service->sessionKey($fp), $channelA->id, 3600);
        Cache::put($service->channelCountKey($channelA->id), 1, 3600);

        $service->rebind($fp, $channelA->id);

        $this->assertSame(1, (int) Cache::get($service->channelCountKey($channelA->id)), '同渠道成功不应重复计数');
    }

    // ---------- 集成（ProxyService 全失败场景，按日志尝试顺序断言首选渠道） ----------

    /**
     * 集成：同一会话第二轮仍首选首轮渠道（粘住），新会话分散到空闲渠道
     * 注意：每渠道最多失败 2 次（低于熔断阈值 3），保证后续请求渠道仍可尝试
     */
    public function test_集成_同会话粘住且新会话分散(): void
    {
        // 渠道A优先级最高（主渠道必选），B 为低优先级候选
        $channelA = $this->createChannel('渠道A', 'http://127.0.0.1:1/v1', 10);
        $channelB = $this->createChannel('渠道B', 'http://127.0.0.2:1/v1', 0);
        $this->createAbility($channelA->id, 10);
        $this->createAbility($channelB->id, 0);

        $proxy = app(ProxyService::class);

        // 会话1 首轮：无绑定，两渠道计数 0 平局取原首位（优先级最高的A）
        $this->chatAndAssertFirstChannel($proxy, '会话一的开场消息', $channelA->id, '会话1首轮应首选优先级最高的渠道A');

        // 会话1 第二轮：指纹相同 → 粘住渠道A
        $this->chatAndAssertFirstChannel($proxy, '会话一的开场消息', $channelA->id, '同会话第二轮应粘住渠道A');

        // 会话2（新会话）：A 已有活跃会话，B 空闲 → 首选 B
        $this->chatAndAssertFirstChannel($proxy, '完全不同的新话题', $channelB->id, '新会话2应分散到空闲的渠道B');
    }

    /**
     * 集成：关闭粘性开关后回归原优先级调度（所有会话首选优先级最高的渠道A）
     */
    public function test_集成_关闭开关回归优先级调度(): void
    {
        ConfigItem::create([
            'code' => 'app_cmspro_aiproxy_sticky_session_enabled',
            'value' => '0',
            'name' => 'sticky_session_enabled',
        ]);

        $channelA = $this->createChannel('渠道A', 'http://127.0.0.1:1/v1', 10);
        $channelB = $this->createChannel('渠道B', 'http://127.0.0.2:1/v1', 0);
        $this->createAbility($channelA->id, 10);
        $this->createAbility($channelB->id, 0);

        $proxy = app(ProxyService::class);

        // 两个不同会话都应首选优先级最高的渠道A（不分散）
        $this->chatAndAssertFirstChannel($proxy, '会话一的开场消息', $channelA->id, '关闭粘性后会话1应首选渠道A');
        $this->chatAndAssertFirstChannel($proxy, '完全不同的新话题', $channelA->id, '关闭粘性后会话2也应首选渠道A');
    }

    // ---------- 辅助 ----------

    /**
     * 发起一次代理请求（上游全部连接拒绝快速失败），断言本次请求日志中
     * 第一条尝试记录对应的渠道即"首选渠道"（粘性重排的直接体现）
     * 每次请求前清除渠道的连接失败冷却标记：本测试聚焦粘性调度逻辑，
     * 连接失败自动冷却（300秒）会使后续轮次跳过粘住渠道，干扰断言
     */
    protected function chatAndAssertFirstChannel(ProxyService $proxy, string $firstMessage, int $expectedChannelId, string $message): void
    {
        Channel::query()->update(['rate_limited_until' => null]);
        $beforeMaxId = (int) DB::table('app_cmspro_aiproxy_logs')->max('id');

        $proxy->chatCompletions([
            'model' => 'test-model',
            'messages' => [
                ['role' => 'system', 'content' => '你是助手'],
                ['role' => 'user', 'content' => $firstMessage],
            ],
        ], '9.9.9.9');

        $firstTried = DB::table('app_cmspro_aiproxy_logs')
            ->where('id', '>', $beforeMaxId)
            ->whereNotNull('channel_id')
            ->orderBy('id')
            ->value('channel_id');

        $this->assertSame($expectedChannelId, (int) $firstTried, $message);
    }

    protected function createChannel(string $name, string $apiBase = 'http://127.0.0.1:1/v1', int $priority = 0): Channel
    {
        return Channel::create([
            'name' => $name,
            'provider' => 'custom',
            'api_base' => $apiBase,
            'api_key' => 'sk-test',
            'status' => 1,
            'priority' => $priority,
            'group_name' => 'default',
            'timeout' => 3,
        ]);
    }

    protected function createAbility(int $channelId, int $priority = 0): Ability
    {
        return Ability::create([
            'group_name' => 'default',
            'model' => 'test-model',
            'channel_id' => $channelId,
            'enabled' => 1,
            'priority' => $priority,
            'weight' => 0,
        ]);
    }

    /**
     * 构造带 channel 关系的映射对象（对齐 buildAbilityMapping 返回结构）
     */
    protected function makeMapping(Channel $channel): ModelMapping
    {
        $mapping = new ModelMapping([
            'category_id' => 0,
            'channel_id' => $channel->id,
            'actual_model' => 'test-model',
            'priority' => $channel->priority,
            'status' => 1,
        ]);
        $mapping->setRelation('channel', $channel);

        return $mapping;
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Services\AbilityService;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\DB;

/**
 * Ability 路由渠道降级测试
 *
 * 覆盖 ProxyService Ability 路由分支的多渠道降级能力（单 Key / 多 Key 渠道）：
 * - 主渠道失败后应继续尝试同分组+模型的候选渠道（而非直接返回"所有渠道均不可用"）
 * - 多 Key 渠道：主渠道 Key 级重试耗尽后降级候选渠道
 * - 候选渠道按 Ability 优先级降序、权重降序排列，排除主渠道与禁用渠道
 * - 日志"实际模型"记录映射表的上游模型名，而非客户端分类别名（含大小写不一致场景）
 *
 * 上游均指向 127.0.0.1:1（连接拒绝快速失败），通过 logs 表断言实际尝试的渠道
 */
class ProxyFallbackTest extends AiproxyTestCase
{
    /**
     * 场景1：单 Key 渠道，Ability 路由主渠道失败后降级到候选渠道
     * 修复前：Ability 分支只构建单条映射，失败后直接 503，logs 仅 1 条
     * 修复后：候选渠道被尝试，logs 出现 2 个不同渠道的失败记录
     */
    public function test_单key主渠道失败后降级到候选渠道(): void
    {
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');
        $this->createAbility($channelA->id);
        $this->createAbility($channelB->id);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        // 两个渠道都不可达，最终仍失败
        $this->assertSame(503, $response->getStatusCode());

        // 但必须两个渠道都被尝试过（降级链路生效）
        $attemptedChannelIds = $this->attemptedChannelIds();
        sort($attemptedChannelIds);
        $this->assertSame(
            [$channelA->id, $channelB->id],
            $attemptedChannelIds,
            'Ability 路由主渠道失败后应降级尝试候选渠道'
        );
    }

    /**
     * 场景2：多 Key 渠道失败后降级到候选渠道
     * 渠道A 为 2 Key 多Key渠道：连接失败（渠道网络路径故障，与 Key 无关）→ 单次尝试直接降级 → 渠道B
     */
    public function test_多key主渠道key耗尽后降级到候选渠道(): void
    {
        $channelA = $this->createChannel('渠道A-多Key');
        $this->makeMultiKey($channelA->id, 2);
        $channelB = $this->createChannel('渠道B');
        $this->createAbility($channelA->id);
        $this->createAbility($channelB->id);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        $this->assertSame(503, $response->getStatusCode());

        // 两个渠道都被尝试（渠道A 失败后降级到渠道B）
        $attemptedChannelIds = $this->attemptedChannelIds();
        sort($attemptedChannelIds);
        $this->assertSame([$channelA->id, $channelB->id], $attemptedChannelIds);

        // 连接层失败（127.0.0.1:1 连接拒绝）是渠道网络路径故障而非 Key 问题：
        // 不切 Key 空烧全局尝试预算，单次尝试（Key#0）后直接降级渠道
        $channelALogs = DB::table('app_cmspro_aiproxy_logs')
            ->where('channel_id', $channelA->id)
            ->pluck('key_index')
            ->unique()
            ->values()
            ->toArray();
        $this->assertSame([0], $channelALogs, '连接失败时多Key渠道应单次尝试直接降级（不轮换Key）');
    }

    /**
     * 场景3：仅有一个渠道（无候选）时，失败后 logs 只记录该渠道
     */
    public function test_单渠道失败无候选(): void
    {
        $channelA = $this->createChannel('渠道A');
        $this->createAbility($channelA->id);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame([$channelA->id], $this->attemptedChannelIds());
    }

    /**
     * 场景4：候选渠道按优先级降序、权重降序排列，排除主渠道与禁用渠道
     */
    public function test_候选渠道按优先级权重排序并排除主渠道(): void
    {
        $main = $this->createChannel('主渠道');
        $lowPriority = $this->createChannel('低优先级');
        $highPriorityLowWeight = $this->createChannel('高优先级低权重');
        $highPriorityHighWeight = $this->createChannel('高优先级高权重');
        $disabled = $this->createChannel('禁用渠道', 0);

        $this->createAbility($main->id);
        $this->createAbility($lowPriority->id, ['priority' => 0, 'weight' => 50]);
        $this->createAbility($highPriorityLowWeight->id, ['priority' => 10, 'weight' => 1]);
        $this->createAbility($highPriorityHighWeight->id, ['priority' => 10, 'weight' => 99]);
        $this->createAbility($disabled->id, ['enabled' => 0]);

        $candidates = app(AbilityService::class)
            ->getCandidateChannels('default', 'test-model', $main->id);

        $this->assertSame(
            [$highPriorityHighWeight->id, $highPriorityLowWeight->id, $lowPriority->id],
            array_map(fn ($ch) => $ch->id, $candidates),
            '候选渠道应按优先级降序、权重降序排列，且排除主渠道与禁用渠道'
        );
    }

    /**
     * 场景5：主渠道与候选渠道中无可用 Key（全部被禁用/额度耗尽）不占 max_fallback 名额，
     * 后续有 Key 的渠道仍会被尝试（修复：无 Key 渠道跳过不计数）
     */
    public function test_无key渠道不占降级次数(): void
    {
        // 主渠道：is_multi_key 但 key 全部禁用 → 0 可用
        $main = $this->createChannel('主渠道-无key');
        Channel::where('id', $main->id)->update(['is_multi_key' => 1]);
        ChannelKey::create([
            'channel_id' => $main->id,
            'key_index' => 0,
            'key_value' => 'sk-disabled',
            'status' => 0,
        ]);

        // 候选：多个无 key 渠道 + 一个有 key 渠道（排在最后）
        $noKeyA = $this->createChannel('无key-A');
        Channel::where('id', $noKeyA->id)->update(['is_multi_key' => 1]);
        ChannelKey::create([
            'channel_id' => $noKeyA->id,
            'key_index' => 0,
            'key_value' => 'sk-disabled',
            'status' => 0,
        ]);
        $noKeyB = $this->createChannel('无key-B');
        Channel::where('id', $noKeyB->id)->update(['is_multi_key' => 1]);
        $hasKey = $this->createChannel('有key渠道');

        $this->createAbility($main->id);
        $this->createAbility($noKeyA->id);
        $this->createAbility($noKeyB->id);
        $this->createAbility($hasKey->id);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        // 有 key 的渠道必须被尝试到（不能被无 key 渠道占满 maxFallback 跳过）
        $attempted = $this->attemptedChannelIds();
        $this->assertContains($hasKey->id, $attempted, '有可用Key的渠道应被尝试，不能被无Key渠道占满降级次数');
        $this->assertSame(503, $response->getStatusCode());
    }

    /**
     * 场景6：日志"实际模型"记录映射表的上游模型名，而非客户端分类别名
     * 客户端用大写别名请求，Ability 表与映射表均为小写上游名（大小写不一致场景）
     */
    public function test_日志实际模型记录上游模型名而非分类别名(): void
    {
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');
        // Ability / 映射表配置的上游模型名为小写 glm-5.2
        $this->createAbility($channelA->id, ['model' => 'glm-5.2']);
        $this->createAbility($channelB->id, ['model' => 'glm-5.2']);
        $this->createMapping($channelA->id, 'glm-5.2');
        $this->createMapping($channelB->id, 'glm-5.2');

        // 客户端用大写分类别名请求（大小写与上游不一致）
        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'GLM-5.2',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        $this->assertSame(503, $response->getStatusCode());

        // 请求模型记录客户端别名，实际模型记录映射表的上游模型名
        $logs = DB::table('app_cmspro_aiproxy_logs')->get();
        $this->assertNotEmpty($logs);
        foreach ($logs as $log) {
            $this->assertSame('GLM-5.2', $log->model, '请求模型应记录客户端别名');
            $this->assertSame('glm-5.2', $log->actual_model, '实际模型应记录上游模型名，而非分类别名');
        }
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

    /**
     * 从日志中提取实际被尝试的渠道ID（去重）
     */
    protected function attemptedChannelIds(): array
    {
        return DB::table('app_cmspro_aiproxy_logs')
            ->whereNotNull('channel_id')
            ->pluck('channel_id')
            ->unique()
            ->values()
            ->toArray();
    }
}

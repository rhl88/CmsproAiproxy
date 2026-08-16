<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Category;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 无 Key 兜底路径（resolveMappings）同优先级渠道打散测试
 *
 * 背景：glm-5.2 分类下 11 个渠道映射 priority 全部为 0，
 * ORDER BY priority DESC 在全部同值时按固定顺序返回（ID 反序），
 * 导致降级链始终从同一渠道开始、后排渠道（如 34-42）永远无流量。
 *
 * 修复：同优先级映射查询后随机打散，同级渠道均匀分摊流量；
 * 不同优先级层级顺序保持不变（高优先级始终在前）。
 */
class ResolveMappingsShuffleTest extends AiproxyTestCase
{
    /**
     * 场景1：分类映射全同优先级时，多次调用的首渠道应分散（而非恒定同一个）
     */
    public function test_分类同级映射首渠道随机打散(): void
    {
        $category = Category::create(['name' => '智谱5.2', 'alias' => 'GLM-5.2', 'status' => 1]);
        $channelIds = [];
        for ($i = 0; $i < 6; $i++) {
            $channel = $this->createChannel("渠道{$i}");
            $channelIds[] = $channel->id;
            ModelMapping::create([
                'category_id' => $category->id,
                'channel_id' => $channel->id,
                'actual_model' => 'glm-5.2',
                'priority' => 0,
                'status' => 1,
            ]);
        }

        // 多次调用的首渠道集合应出现多种（6 渠道 60 次全同首渠道概率约 6^-59，可忽略）
        $firstChannelIds = [];
        for ($i = 0; $i < 60; $i++) {
            $firstChannelIds[] = $this->resolveFirstChannelId('GLM-5.2');
        }

        $distinct = array_unique($firstChannelIds);
        $this->assertGreaterThan(
            1,
            count($distinct),
            '同优先级映射的首渠道应随机打散，实际恒为 channel#' . reset($distinct)
        );

        // 打散不能引入映射之外的渠道
        $this->assertEmpty(
            array_diff($distinct, $channelIds),
            '打散后的首渠道应全部来自映射渠道集合'
        );
    }

    /**
     * 场景2：不同优先级层级顺序保持——高优先级渠道始终排在低优先级之前
     */
    public function test_打散不破坏优先级层级顺序(): void
    {
        $category = Category::create(['name' => '分层模型', 'alias' => 'LAYER', 'status' => 1]);
        $highIds = [];
        $lowIds = [];
        for ($i = 0; $i < 2; $i++) {
            $channel = $this->createChannel("高优{$i}");
            $highIds[] = $channel->id;
            ModelMapping::create([
                'category_id' => $category->id, 'channel_id' => $channel->id,
                'actual_model' => 'm', 'priority' => 10, 'status' => 1,
            ]);
        }
        for ($i = 0; $i < 3; $i++) {
            $channel = $this->createChannel("低优{$i}");
            $lowIds[] = $channel->id;
            ModelMapping::create([
                'category_id' => $category->id, 'channel_id' => $channel->id,
                'actual_model' => 'm', 'priority' => 0, 'status' => 1,
            ]);
        }

        for ($i = 0; $i < 20; $i++) {
            $order = $this->resolveChannelIdOrder('LAYER');
            $head = array_slice($order, 0, 2);
            sort($head);
            $sortedHigh = $highIds;
            sort($sortedHigh);
            $this->assertSame(
                $sortedHigh,
                $head,
                '高优先级层级应整体排在低优先级之前（层级内顺序可随机）'
            );
        }
    }

    /**
     * 场景3：非分类别名（按渠道 models 匹配分支）同级渠道同样打散
     */
    public function test_渠道模型分支同级渠道打散(): void
    {
        $channelIds = [];
        for ($i = 0; $i < 6; $i++) {
            $channel = $this->createChannel("模型渠道{$i}");
            $channelIds[] = $channel->id;
            Channel::where('id', $channel->id)->update([
                'models' => json_encode([['name' => 'glm-5.2', 'type' => 'text']]),
            ]);
        }

        $firstChannelIds = [];
        for ($i = 0; $i < 60; $i++) {
            $firstChannelIds[] = $this->resolveFirstChannelId('glm-5.2');
        }

        $this->assertGreaterThan(
            1,
            count(array_unique($firstChannelIds)),
            '渠道模型分支的同优先级渠道应随机打散'
        );
    }

    // ---------- 数据构造与辅助 ----------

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

    /**
     * 反射调用 resolveMappings 并返回首条映射的渠道ID
     */
    protected function resolveFirstChannelId(string $model): int
    {
        $order = $this->resolveChannelIdOrder($model);
        $this->assertNotEmpty($order, "模型 {$model} 应解析出至少一条映射");
        return $order[0];
    }

    /**
     * 反射调用 resolveMappings 并返回全部渠道ID顺序
     */
    protected function resolveChannelIdOrder(string $model): array
    {
        $proxy = app(ProxyService::class);
        $ref = new \ReflectionMethod($proxy, 'resolveMappings');
        $ref->setAccessible(true);
        $mappings = $ref->invoke($proxy, $model);

        return $mappings->map(fn ($m) => $m->channel_id)->values()->all();
    }
}

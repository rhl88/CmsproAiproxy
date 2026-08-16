<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Services\ChannelService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 渠道启用与模型映射循环依赖修复验证
 *
 * 修复前的死锁：渠道启用校验要求 channel.models 非空（该字段无 UI 填充途径），
 * 而映射表单只加载启用状态的渠道 → 无法加映射 → 无法启用 → 死锁。
 *
 * 修复后语义：「未绑定模型」= models 为空且无任何映射记录；
 * 渠道只要有映射即视为已配置模型，允许启用（Ability 表无记录时运行时自动走映射路由）。
 */
class ChannelMappingEnableTest extends AiproxyTestCase
{
    private function createChannel(array $overrides = []): Channel
    {
        return Channel::create(array_merge([
            'name' => '映射启用测试渠道',
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test',
            'models' => [],
            'priority' => 100,
            'status' => Channel::STATUS_NO_MODELS,
            'group_name' => 'default',
            'auto_ban' => 1,
        ], $overrides));
    }

    private function createMapping(int $channelId): ModelMapping
    {
        return ModelMapping::create([
            'category_id' => 0,
            'channel_id' => $channelId,
            'actual_model' => 'test-model',
            'priority' => 0,
            'status' => 1,
        ]);
    }

    public function test无模型无映射启用仍降级(): void
    {
        $channel = $this->createChannel();

        $result = (new ChannelService())->updateStatus($channel->id, Channel::STATUS_ENABLED);
        $this->assertSame(0, $result['code']);
        $this->assertSame(Channel::STATUS_NO_MODELS, (int) $channel->refresh()->status, '无模型且无映射的渠道启用应降级为未配置模型');
    }

    public function test无模型有映射可正常启用(): void
    {
        $channel = $this->createChannel();
        $this->createMapping($channel->id);

        $result = (new ChannelService())->updateStatus($channel->id, Channel::STATUS_ENABLED);
        $this->assertSame(0, $result['code']);
        $this->assertSame('success', $result['message'], '有映射的渠道启用不应返回降级提示');
        $this->assertSame(Channel::STATUS_ENABLED, (int) $channel->refresh()->status, '有映射的渠道应允许启用');
        $this->assertNull($channel->disabled_source, '启用后清除禁用来源标记');
    }

    public function test无模型有映射编辑渠道不降级(): void
    {
        $channel = $this->createChannel();
        $this->createMapping($channel->id);
        $channel->update(['status' => Channel::STATUS_ENABLED]);

        $result = (new ChannelService())->update($channel->id, ['name' => '改名后的渠道']);
        $this->assertSame(0, $result['code']);
        $this->assertSame(Channel::STATUS_ENABLED, (int) $channel->refresh()->status, '有映射的启用渠道编辑后不应降级');
    }

    public function test删除全部映射后编辑启用渠道降级(): void
    {
        $channel = $this->createChannel();
        $mapping = $this->createMapping($channel->id);
        $channel->update(['status' => Channel::STATUS_ENABLED]);
        $mapping->delete();

        $result = (new ChannelService())->update($channel->id, ['name' => '再改一次']);
        $this->assertSame(0, $result['code']);
        $this->assertSame(Channel::STATUS_NO_MODELS, (int) $channel->refresh()->status, '映射清空且无模型的渠道编辑时应降级');
    }

    public function test渠道全量接口默认返回所有状态(): void
    {
        $enabled = $this->createChannel(['name' => '启用渠道', 'models' => [['name' => 'm1', 'type' => 'text']], 'status' => Channel::STATUS_ENABLED]);
        $noModels = $this->createChannel(['name' => '未配置渠道']);
        $stopped = $this->createChannel(['name' => '停用渠道', 'status' => Channel::STATUS_STOPPED]);

        $result = (new ChannelService())->getAll();
        $this->assertSame(0, $result['code']);

        $ids = array_column($result['data'], 'id');
        $this->assertContains($enabled->id, $ids, '启用渠道应在全量列表');
        $this->assertContains($noModels->id, $ids, '未配置模型渠道应在全量列表（供映射表单选择）');
        $this->assertContains($stopped->id, $ids, '停用渠道应在全量列表');

        // 映射表单渲染所需字段齐备
        $item = $result['data'][array_search($noModels->id, $ids)];
        $this->assertArrayHasKey('status', $item, '渠道项需含 status 字段供前端标注状态');
    }
}

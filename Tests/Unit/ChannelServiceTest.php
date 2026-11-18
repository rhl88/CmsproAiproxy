<?php

namespace App\Apps\CmsproAiproxy\Tests\Unit;

use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Services\ChannelService;
use App\Apps\CmsproAiproxy\Tests\Unit\TestCase;

/**
 * 渠道服务测试
 * 验证 create/update 时多Key模式的 keys 数组（含备注）正确同步到 channel_keys 表
 */
class ChannelServiceTest extends TestCase
{
    /**
     * create：多Key模式传入带备注的 keys，应写入 channel_keys 表
     */
    public function test_create_multi_key_channel_with_remark(): void
    {
        $service = app(ChannelService::class);

        $result = $service->create([
            'name' => '多Key渠道',
            'provider' => 'deepseek',
            'api_base' => 'https://api.deepseek.com/v1',
            'api_key' => 'sk-placeholder',
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
            'status' => 1,
            'keys' => [
                ['key' => 'sk-aaa', 'remark' => '主账号'],
                ['key' => 'sk-bbb', 'remark' => '备用'],
            ],
        ]);

        $this->assertSame(0, $result['code']);
        $channelId = $result['data']['id'];

        $keys = ChannelKey::where('channel_id', $channelId)->orderBy('key_index')->get();
        $this->assertCount(2, $keys);
        $this->assertSame('sk-aaa', $keys[0]->key_value);
        $this->assertSame('主账号', $keys[0]->remark);
        $this->assertSame('sk-bbb', $keys[1]->key_value);
        $this->assertSame('备用', $keys[1]->remark);
    }

    /**
     * create：formatItem 返回的 keys 应包含 key 和 remark
     */
    public function test_create_returns_keys_with_remark(): void
    {
        $service = app(ChannelService::class);

        $result = $service->create([
            'name' => '多Key渠道2',
            'provider' => 'deepseek',
            'api_base' => 'https://api.deepseek.com/v1',
            'api_key' => 'sk-placeholder',
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
            'status' => 1,
            'keys' => [
                ['key' => 'sk-aaa', 'remark' => '备注A'],
            ],
        ]);

        $this->assertSame(0, $result['code']);
        $this->assertSame('sk-aaa', $result['data']['keys'][0]['key']);
        $this->assertSame('备注A', $result['data']['keys'][0]['remark']);
    }

    /**
     * update：多Key模式更新 keys，应替换 channel_keys 表记录
     */
    public function test_update_multi_key_channel_replaces_keys(): void
    {
        $service = app(ChannelService::class);

        $created = $service->create([
            'name' => '多Key渠道3',
            'provider' => 'deepseek',
            'api_base' => 'https://api.deepseek.com/v1',
            'api_key' => 'sk-placeholder',
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
            'status' => 1,
            'keys' => [
                ['key' => 'sk-old', 'remark' => '旧'],
            ],
        ]);
        $channelId = $created['data']['id'];

        $result = $service->update($channelId, [
            'is_multi_key' => 1,
            'keys' => [
                ['key' => 'sk-new1', 'remark' => '新1'],
                ['key' => 'sk-new2', 'remark' => '新2'],
            ],
        ]);

        $this->assertSame(0, $result['code']);
        $keys = ChannelKey::where('channel_id', $channelId)->orderBy('key_index')->get();
        $this->assertCount(2, $keys);
        $this->assertSame('sk-new1', $keys[0]->key_value);
        $this->assertSame('新1', $keys[0]->remark);
        $this->assertSame('sk-new2', $keys[1]->key_value);
        $this->assertSame('新2', $keys[1]->remark);
    }

    /**
     * create：未绑定模型时即使传 status=1 也应自动降级为「未配置模型」(status=2)
     */
    public function test_create_empty_models_forced_to_no_models_status(): void
    {
        $service = app(ChannelService::class);

        $result = $service->create([
            'name' => '空模型渠道',
            'provider' => 'deepseek',
            'api_base' => 'https://api.deepseek.com/v1',
            'api_key' => 'sk-placeholder',
            'status' => 1,
            'models' => [],
        ]);

        $this->assertSame(0, $result['code']);
        $this->assertSame(2, $result['data']['status']);
        $this->assertDatabaseHas('app_cmspro_aiproxy_channels', [
            'id' => $result['data']['id'],
            'status' => 2,
        ]);
    }

    /**
     * update：清空模型后，已启用渠道应自动降级为「未配置模型」(status=2)
     */
    public function test_update_clear_models_degrades_to_no_models_status(): void
    {
        $service = app(ChannelService::class);

        $created = $service->create([
            'name' => '有模型渠道',
            'provider' => 'deepseek',
            'api_base' => 'https://api.deepseek.com/v1',
            'api_key' => 'sk-placeholder',
            'status' => 1,
            'models' => [['name' => 'deepseek-chat', 'type' => '']],
        ]);
        $channelId = $created['data']['id'];

        $result = $service->update($channelId, [
            'models' => [],
        ]);

        $this->assertSame(0, $result['code']);
        $this->assertSame(2, $result['data']['status']);
        $this->assertDatabaseHas('app_cmspro_aiproxy_channels', [
            'id' => $channelId,
            'status' => 2,
        ]);
    }

    /**
     * updateStatus：启用未绑定模型的渠道应降级为「未配置模型」(status=2)，不会被启用
     */
    public function test_updateStatus_enable_empty_models_forced_to_no_models_status(): void
    {
        $service = app(ChannelService::class);

        $created = $service->create([
            'name' => '空模型渠道2',
            'provider' => 'deepseek',
            'api_base' => 'https://api.deepseek.com/v1',
            'api_key' => 'sk-placeholder',
            'status' => 0,
            'models' => [],
        ]);
        $channelId = $created['data']['id'];

        $result = $service->updateStatus($channelId, 1);

        $this->assertSame(0, $result['code']);
        $this->assertDatabaseHas('app_cmspro_aiproxy_channels', [
            'id' => $channelId,
            'status' => 2,
        ]);
    }

    /**
     * updateStatus：已绑定模型的渠道可正常启用(status=1)
     */
    public function test_updateStatus_enable_with_models_stays_enabled(): void
    {
        $service = app(ChannelService::class);

        $created = $service->create([
            'name' => '有模型渠道2',
            'provider' => 'deepseek',
            'api_base' => 'https://api.deepseek.com/v1',
            'api_key' => 'sk-placeholder',
            'status' => 0,
            'models' => [['name' => 'deepseek-chat', 'type' => '']],
        ]);
        $channelId = $created['data']['id'];

        $service->updateStatus($channelId, 1);

        $this->assertDatabaseHas('app_cmspro_aiproxy_channels', [
            'id' => $channelId,
            'status' => 1,
        ]);
    }

    /**
     * enableChannel：恢复未绑定模型的渠道应降级为「未配置模型」(status=2)
     */
    public function test_enableChannel_empty_models_forced_to_no_models_status(): void
    {
        $service = app(ChannelService::class);
        $breaker = app(\App\Apps\CmsproAiproxy\Services\CircuitBreakerService::class);

        $created = $service->create([
            'name' => '空模型渠道3',
            'provider' => 'deepseek',
            'api_base' => 'https://api.deepseek.com/v1',
            'api_key' => 'sk-placeholder',
            'status' => 0,
            'models' => [],
        ]);
        $channelId = $created['data']['id'];

        $channel = \App\Apps\CmsproAiproxy\Models\Channel::find($channelId);
        $breaker->enableChannel($channel);

        $this->assertDatabaseHas('app_cmspro_aiproxy_channels', [
            'id' => $channelId,
            'status' => 2,
        ]);
    }
}
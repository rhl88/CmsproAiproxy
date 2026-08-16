<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Services\ChannelService;
use App\Apps\CmsproAiproxy\Services\CircuitBreakerService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\DB;

/**
 * 渠道「停用」状态（STATUS_STOPPED=3）行为验证
 *
 * 停用为用户业务决策：持久退出调度（ability 关闭）、不被自动恢复任务拉起、
 * isAvailable 永远 false（冷却期过也不半开放行），需手动启用才能恢复参与路由。
 * 同时回归：手动禁用（manual）渠道冷却期过后不再被半开逻辑误判为可用。
 */
class ChannelStopStatusTest extends AiproxyTestCase
{
    private function createChannel(array $overrides = []): Channel
    {
        return Channel::create(array_merge([
            'name' => '停用测试渠道',
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test',
            'models' => '["test-model"]',
            'priority' => 100,
            'status' => Channel::STATUS_ENABLED,
            'group_name' => 'default',
            'auto_ban' => 1,
        ], $overrides));
    }

    public function test停用渠道写入manual标记并关闭ability(): void
    {
        $channel = $this->createChannel();
        DB::table('app_cmspro_aiproxy_abilities')->insert([
            'group_name' => 'default',
            'model' => 'test-model',
            'channel_id' => $channel->id,
            'enabled' => 1,
            'priority' => 100,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        $result = (new ChannelService())->updateStatus($channel->id, Channel::STATUS_STOPPED);
        $this->assertSame(0, $result['code']);

        $channel->refresh();
        $this->assertSame(Channel::STATUS_STOPPED, (int) $channel->status);
        // 双保险：停用同写 manual，旧数据自动恢复路径也无法拉起
        $this->assertSame(CircuitBreakerService::SOURCE_MANUAL, $channel->disabled_source);

        $enabled = DB::table('app_cmspro_aiproxy_abilities')
            ->where('channel_id', $channel->id)->where('enabled', 1)->count();
        $this->assertSame(0, $enabled);
    }

    public function test停用渠道不被自动恢复任务拉起(): void
    {
        // 冷却期早已过（last_failure_time 1 小时前），历史数据形态（disabled_source=manual 由停用写入）
        $channel = $this->createChannel([
            'status' => Channel::STATUS_STOPPED,
            'disabled_source' => CircuitBreakerService::SOURCE_MANUAL,
            'last_failure_time' => now()->subHour(),
            'circuit_state' => CircuitBreakerService::STATE_OPEN,
        ]);

        (new CircuitBreakerService())->recoverChannels();

        $channel->refresh();
        $this->assertSame(Channel::STATUS_STOPPED, (int) $channel->status, '停用渠道不应被自动恢复任务拉起');
        $this->assertSame(CircuitBreakerService::STATE_OPEN, (int) $channel->circuit_state, '停用渠道不应被置为半开');
    }

    public function test停用渠道冷却期过后isAvailable仍为false(): void
    {
        $breaker = new CircuitBreakerService();

        $stopped = $this->createChannel([
            'status' => Channel::STATUS_STOPPED,
            'disabled_source' => CircuitBreakerService::SOURCE_MANUAL,
            'last_failure_time' => now()->subHour(),
        ]);
        $this->assertFalse($breaker->isAvailable($stopped), '停用渠道永远不可用');

        // 未停用但手动禁用的渠道同样不被半开逻辑放行（需人工启用）
        $manualDisabled = $this->createChannel([
            'status' => Channel::STATUS_DISABLED,
            'disabled_source' => CircuitBreakerService::SOURCE_MANUAL,
            'last_failure_time' => now()->subHour(),
        ]);
        $this->assertFalse($breaker->isAvailable($manualDisabled), '手动禁用渠道冷却期过后不应被半开放行');
    }

    public function test熔断禁用渠道冷却期过后仍可半开放行(): void
    {
        $breaker = new CircuitBreakerService();

        $circuited = $this->createChannel([
            'status' => Channel::STATUS_DISABLED,
            'disabled_source' => CircuitBreakerService::SOURCE_CIRCUIT,
            'last_failure_time' => now()->subMinutes(CircuitBreakerService::COOLDOWN_MINUTES + 1),
        ]);
        $this->assertTrue($breaker->isAvailable($circuited), '熔断自动禁用的渠道冷却期过后应允许半开试探');
        $this->assertSame(CircuitBreakerService::STATE_HALF_OPEN, (int) $circuited->refresh()->circuit_state);
    }

    public function test停用渠道可再手动启用(): void
    {
        $channel = $this->createChannel([
            'status' => Channel::STATUS_STOPPED,
            'disabled_source' => CircuitBreakerService::SOURCE_MANUAL,
            'consecutive_failures' => 2,
        ]);

        $result = (new ChannelService())->updateStatus($channel->id, Channel::STATUS_ENABLED);
        $this->assertSame(0, $result['code']);

        $channel->refresh();
        $this->assertSame(Channel::STATUS_ENABLED, (int) $channel->status);
        $this->assertNull($channel->disabled_source, '启用后清除禁用来源标记');
        $this->assertSame(0, (int) $channel->consecutive_failures, '启用同时重置熔断残留');
    }

    public function test无效状态值被拒绝(): void
    {
        $channel = $this->createChannel();

        // 「未配置模型(2)」为系统内部降级态，不允许外部直接设置
        $result = (new ChannelService())->updateStatus($channel->id, Channel::STATUS_NO_MODELS);
        $this->assertNotSame(0, $result['code']);
        $this->assertSame(Channel::STATUS_ENABLED, (int) $channel->refresh()->status);
    }
}

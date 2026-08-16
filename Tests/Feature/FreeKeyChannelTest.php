<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Services\AbilityService;
use App\Apps\CmsproAiproxy\Services\ChannelKeyService;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\DB;

/**
 * 免 Key 渠道支持测试
 *
 * 背景：部分上游（如 Kilo 免费 gateway）按 IP 认证、无需 API Key。
 * 渠道 116（api_key 空、单 Key 模式）请求时报
 * 「所有渠道均不可用: 渠道没有可用的API密钥」——
 * ProxyService 预检 getEnabledKeyCount 把免 Key 渠道判为 0 可用 Key 跳过，
 * 而 BaseAdapter 层本就支持空 Key（不附加 Authorization 头）。
 *
 * 修复语义：
 * - 单 Key 模式 api_key 为空 = 免 Key 渠道，视为 1 个匿名槽位，请求正常发出
 * - 多 Key 模式 keys 全空仍是配置错误（预检跳过），语义不变
 */
class FreeKeyChannelTest extends AiproxyTestCase
{
    /** 端到端：免 Key 渠道应被实际尝试（连接失败而非预检跳过） */
    public function test免Key渠道请求不被无Key预检拦截(): void
    {
        $channel = $this->createFreeKeyChannel('免费渠道');
        $this->createAbility($channel->id);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        // 上游 127.0.0.1:1 连接拒绝，最终 503 属预期
        $this->assertSame(503, $response->getStatusCode());

        // 关键断言：渠道必须被实际尝试过（logs 有记录），而非被「无Key」预检跳过（logs 无记录）
        $attempted = DB::table('app_cmspro_aiproxy_logs')
            ->where('channel_id', $channel->id)
            ->count();
        $this->assertSame(1, $attempted, '免 Key 渠道应被实际尝试，而非预检跳过报「渠道没有可用的API密钥」');

        // 错误应为连接失败，而非「没有可用的API密钥」
        $errorMessage = (string) DB::table('app_cmspro_aiproxy_logs')
            ->where('channel_id', $channel->id)
            ->value('error_message');
        $this->assertStringNotContainsString('API密钥', $errorMessage, '免 Key 渠道的失败原因不应是密钥缺失');
    }

    /** 单元：getEnabledKeyCount 免 Key 单 Key 渠道返回 1（匿名槽位） */
    public function test免Key渠道可用Key计数为1(): void
    {
        $channel = $this->createFreeKeyChannel('免费渠道');

        $count = app(ChannelKeyService::class)->getEnabledKeyCount($channel);

        $this->assertSame(1, $count, '单 Key 模式 api_key 为空应视为免 Key 渠道（1 个匿名槽位）');
    }

    /** 单元：getNextEnabledKey 免 Key 单 Key 渠道返回空 Key 且无错误 */
    public function test免Key渠道获取Key返回空串无错误(): void
    {
        $channel = $this->createFreeKeyChannel('免费渠道');

        [$keyValue, $keyIndex, $error] = app(ChannelKeyService::class)->getNextEnabledKey($channel);

        $this->assertSame('', $keyValue, '免 Key 渠道返回空 Key（BaseAdapter 不附加 Authorization）');
        $this->assertSame(0, $keyIndex);
        $this->assertNull($error, '免 Key 渠道不应报密钥错误');
    }

    /** 回归：多 Key 渠道 keys 全空仍是配置错误（预检拦截语义不变） */
    public function test多Key渠道keys全空仍报无可用Key(): void
    {
        $channel = $this->createFreeKeyChannel('多Key配置错误渠道');
        Channel::where('id', $channel->id)->update(['is_multi_key' => 1]);
        $channel->refresh();

        $count = app(ChannelKeyService::class)->getEnabledKeyCount($channel);
        $this->assertSame(0, $count, '多 Key 渠道 keys 全空仍应判为 0 可用（配置错误）');

        [, , $error] = app(ChannelKeyService::class)->getNextEnabledKey($channel);
        $this->assertNotNull($error, '多 Key 渠道 keys 全空获取 Key 应报错');
    }

    /** 回归：多 Key 渠道 Key 全被禁用仍判 0 可用（Key 降级语义不变） */
    public function test多Key渠道Key全禁用仍判0可用(): void
    {
        $channel = $this->createFreeKeyChannel('Key全禁用渠道');
        Channel::where('id', $channel->id)->update(['is_multi_key' => 1]);
        $channel->refresh();
        ChannelKey::create([
            'channel_id' => $channel->id,
            'key_index' => 0,
            'key_value' => 'sk-disabled',
            'status' => 0,
        ]);

        $this->assertSame(0, app(ChannelKeyService::class)->getEnabledKeyCount($channel));
    }

    /** 回归：免 Key 渠道健康因子不为 0（不再被判为僵尸渠道） */
    public function test免Key渠道健康因子大于0(): void
    {
        $channel = $this->createFreeKeyChannel('免费渠道');

        // healthFactor 为 protected 且带缓存，反射直测无缓存的 computeHealthFactor
        $service = app(AbilityService::class);
        $method = new \ReflectionMethod($service, 'computeHealthFactor');
        $method->setAccessible(true);
        $factor = $method->invoke($service, $channel);

        $this->assertGreaterThan(0.0, $factor, '免 Key 渠道健康因子应大于 0（不再因无 Key 被判僵尸渠道）');
    }

    private function createFreeKeyChannel(string $name): Channel
    {
        return Channel::create([
            'name' => $name,
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => '',
            'is_multi_key' => 0,
            'status' => 1,
            'group_name' => 'default',
            'timeout' => 3,
        ]);
    }

    private function createAbility(int $channelId): Ability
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
}

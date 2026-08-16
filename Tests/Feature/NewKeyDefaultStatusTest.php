<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Services\ChannelKeyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 新增 Key 默认状态测试
 *
 * 背景：syncChannelKeys 此前让新增 Key 继承渠道生命周期状态
 * （$channel->status == 1 ? 1 : 0）。新建渠道初始 status=2（未配置模型），
 * 按「新建渠道→配置Key→添加映射→启用」流程操作时，Key 全部以 status=0
 * 禁用落库；渠道启用前点「映射」测试，getNextEnabledKey 取不到可用 Key，
 * 以空 Bearer 请求上游报 401 Invalid token（实测渠道 120 事故）。
 *
 * Key 的 status 应表达 Key 自身健康度（运行期由限流/quota 机制禁用/恢复），
 * 不继承渠道生命周期状态；渠道级调度控制由渠道状态与熔断器负责。
 */
class NewKeyDefaultStatusTest extends AiproxyTestCase
{
    public function test_未启用渠道新增多key默认启用(): void
    {
        $channel = Channel::create([
            'name' => '新建渠道',
            'status' => 2, // 未配置模型（新建渠道初始状态）
            'is_multi_key' => true,
        ]);

        $service = app(ChannelKeyService::class);
        $service->syncChannelKeys($channel, [
            ['key' => 'sk-new-aaa', 'remark' => '第一个'],
            ['key' => 'sk-new-bbb', 'remark' => ''],
        ]);

        $keys = ChannelKey::where('channel_id', $channel->id)->orderBy('key_index')->get();
        $this->assertCount(2, $keys);
        foreach ($keys as $key) {
            $this->assertSame(1, $key->status, '新增 Key 应默认启用，不受渠道未启用状态影响');
        }
    }

    public function test_未启用渠道新增单key默认启用(): void
    {
        $channel = Channel::create([
            'name' => '新建单Key渠道',
            'status' => 2,
            'is_multi_key' => false,
            'api_key' => 'sk-single-xxx',
        ]);

        $service = app(ChannelKeyService::class);
        $service->syncChannelKeys($channel);

        $key = ChannelKey::where('channel_id', $channel->id)->first();
        $this->assertNotNull($key);
        $this->assertSame(1, $key->status, '单 Key 模式新增记录应默认启用');
    }

    public function test_已存在key保留运行状态不受影响(): void
    {
        $channel = Channel::create([
            'name' => '差量同步渠道',
            'status' => 2,
            'is_multi_key' => true,
        ]);

        $service = app(ChannelKeyService::class);
        $service->syncChannelKeys($channel, [['key' => 'sk-old-aaa']]);

        // 模拟运行期被限流自动禁用（写 reason/until）
        $disabled = ChannelKey::where('channel_id', $channel->id)->first();
        $service->disableKey($disabled, 'rate_limited', now()->addMinutes(30));

        // 再次同步：已存在 Key 保留禁用状态，新增 Key 启用
        $service->syncChannelKeys($channel, [
            ['key' => 'sk-old-aaa'],
            ['key' => 'sk-fresh-ccc'],
        ]);

        $old = ChannelKey::where('channel_id', $channel->id)->where('key_value', 'sk-old-aaa')->first();
        $fresh = ChannelKey::where('channel_id', $channel->id)->where('key_value', 'sk-fresh-ccc')->first();

        $this->assertSame(0, $old->status, '运行期禁用的 Key 状态应保留');
        $this->assertSame('rate_limited', $old->disabled_reason);
        $this->assertSame(1, $fresh->status, '差量新增的 Key 应默认启用');
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\Quota;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 渠道列表额度数量列测试
 *
 * 覆盖 GET /admin/cmspro/aiproxy/api/channels：
 * - 列表项返回 quotas_count（该渠道已配置的额度条数），供渠道页「额度」列展示
 * - 点击数量弹层调用 GET /api/quotas?channel_id=x 按渠道过滤
 */
class ChannelQuotaCountTest extends AiproxyTestCase
{
    public function test_渠道列表返回额度数量(): void
    {
        $this->loginAsAdmin();

        $withQuotas = Channel::create(['name' => '有额度渠道', 'status' => 1]);
        Quota::create([
            'channel_id' => $withQuotas->id,
            'model' => 'gpt-4',
            'quota_type' => 'tokens',
            'quota_limit' => 1000,
            'quota_used' => 0,
            'quota_remaining' => 1000,
            'reset_type' => 'daily',
        ]);
        Quota::create([
            'channel_id' => $withQuotas->id,
            'model' => '',
            'quota_type' => 'requests',
            'quota_limit' => 100,
            'quota_used' => 0,
            'quota_remaining' => 100,
            'reset_type' => 'rolling_window',
        ]);

        $withoutQuotas = Channel::create(['name' => '无额度渠道', 'status' => 1]);

        $response = $this->getJson('/admin/cmspro/aiproxy/api/channels')
            ->assertOk()
            ->assertJsonPath('code', 0);

        $items = collect($response->json('data.items'))->keyBy('id');

        $this->assertSame(2, $items[$withQuotas->id]['quotas_count'], '渠道应返回正确的额度配置数量');
        $this->assertSame(0, $items[$withoutQuotas->id]['quotas_count'], '未配置额度的渠道数量为 0');
    }

    public function test_额度列表按渠道过滤(): void
    {
        $this->loginAsAdmin();

        $channelA = Channel::create(['name' => '渠道A', 'status' => 1]);
        $channelB = Channel::create(['name' => '渠道B', 'status' => 1]);
        Quota::create([
            'channel_id' => $channelA->id,
            'model' => '',
            'quota_type' => 'rpm',
            'quota_limit' => 60,
            'quota_used' => 0,
            'quota_remaining' => 60,
            'reset_type' => 'rolling_window',
        ]);
        Quota::create([
            'channel_id' => $channelB->id,
            'model' => '',
            'quota_type' => 'rpm',
            'quota_limit' => 30,
            'quota_used' => 0,
            'quota_remaining' => 30,
            'reset_type' => 'rolling_window',
        ]);

        $response = $this->getJson('/admin/cmspro/aiproxy/api/quotas?channel_id=' . $channelA->id)
            ->assertOk()
            ->assertJsonPath('code', 0);

        $items = $response->json('data.items');
        $this->assertCount(1, $items, '按渠道过滤应只返回该渠道的额度');
        $this->assertSame($channelA->id, $items[0]['channel_id']);
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 渠道多 Key 数据保护测试
 *
 * 背景：渠道 117 多 Key 保存成功后，后续任意一次不带 keys 字段的渠道更新
 * （或带 keys=null）会触发 syncChannelKeys 按「主表 api_key 换行分割」同步，
 * 而多 Key 渠道主表 api_key 恒为空 → newKeys=[] → 差量删除全部 Key（数据清空事故）。
 *
 * 修复语义：
 * - 多 Key 渠道更新未携带 keys（null）→ 跳过同步，保留现有 Key
 * - 多 Key 渠道显式携带 keys=[]（用户删光所有行再保存）→ 显式清空，正常执行
 * - 多 Key 渠道携带 keys 数组 → 正常差量同步
 * - 单 Key 渠道（含 0→1 模式切换）→ 维持原逻辑（null 时按 api_key 分割）
 */
class ChannelMultiKeyProtectionTest extends AiproxyTestCase
{
    private function createMultiKeyChannel(): Channel
    {
        $channel = Channel::create([
            'name' => '多Key渠道',
            'provider' => 'custom',
            'upstream_protocol' => 'openai_compatible',
            'api_base' => 'https://example.com/v1',
            'api_key' => '',
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
            'models' => ['test-model'],
            'priority' => 100,
            'status' => Channel::STATUS_ENABLED,
            'group_name' => 'default',
        ]);
        foreach (['sk-aaa', 'sk-bbb', 'sk-ccc'] as $index => $value) {
            ChannelKey::create([
                'channel_id' => $channel->id,
                'key_index' => $index,
                'key_value' => $value,
                'status' => 1,
            ]);
        }
        return $channel;
    }

    public function test更新不带keys字段时保留现有Key(): void
    {
        $channel = $this->createMultiKeyChannel();
        $this->loginAsAdmin();

        // 模拟任意一次不携带 keys 的局部更新（如状态、备注等）
        $response = $this->putJson("/admin/cmspro/aiproxy/api/channels/{$channel->id}", [
            'remark' => '更新备注',
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $this->assertSame(3, ChannelKey::where('channel_id', $channel->id)->count(), '未携带 keys 的更新不应清空 Key');
    }

    public function test更新携带keys为null时保留现有Key(): void
    {
        $channel = $this->createMultiKeyChannel();
        $this->loginAsAdmin();

        $response = $this->putJson("/admin/cmspro/aiproxy/api/channels/{$channel->id}", [
            'name' => '多Key渠道',
            'provider' => 'custom',
            'api_base' => 'https://example.com/v1',
            'keys' => null,
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $this->assertSame(3, ChannelKey::where('channel_id', $channel->id)->count(), 'keys=null 的更新不应清空 Key');
    }

    public function test更新携带空数组时显式清空Key(): void
    {
        $channel = $this->createMultiKeyChannel();
        $this->loginAsAdmin();

        // 用户在表单删光所有密钥行再保存 = 显式清空意图
        $response = $this->putJson("/admin/cmspro/aiproxy/api/channels/{$channel->id}", [
            'name' => '多Key渠道',
            'provider' => 'custom',
            'api_base' => 'https://example.com/v1',
            'is_multi_key' => 1,
            'keys' => [],
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $this->assertSame(0, ChannelKey::where('channel_id', $channel->id)->count(), '显式 keys=[] 应清空 Key');
    }

    public function test更新携带keys数组时正常差量同步(): void
    {
        $channel = $this->createMultiKeyChannel();
        $this->loginAsAdmin();

        $response = $this->putJson("/admin/cmspro/aiproxy/api/channels/{$channel->id}", [
            'name' => '多Key渠道',
            'provider' => 'custom',
            'api_base' => 'https://example.com/v1',
            'is_multi_key' => 1,
            'keys' => [
                ['key' => 'sk-aaa', 'remark' => '保留'],
                ['key' => 'sk-ddd', 'remark' => ''],
            ],
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $keys = ChannelKey::where('channel_id', $channel->id)->orderBy('key_index')->get();
        $this->assertSame(2, $keys->count(), '差量同步：删 bbb/ccc、留 aaa、增 ddd');
        $this->assertSame('sk-aaa', $keys[0]->key_value);
        $this->assertSame('sk-ddd', $keys[1]->key_value);
    }

    public function test单Key渠道切换多Key模式仍按apiKey分割(): void
    {
        $channel = Channel::create([
            'name' => '单Key渠道',
            'provider' => 'custom',
            'upstream_protocol' => 'openai_compatible',
            'api_base' => 'https://example.com/v1',
            'api_key' => "sk-single\nsk-second",
            'is_multi_key' => 0,
            'models' => ['test-model'],
            'priority' => 100,
            'status' => Channel::STATUS_ENABLED,
            'group_name' => 'default',
        ]);
        $this->loginAsAdmin();

        // 单Key → 多Key 切换，前端 payload 为 keys=null（历史 api_key 换行分割兼容逻辑）
        $response = $this->putJson("/admin/cmspro/aiproxy/api/channels/{$channel->id}", [
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
            'keys' => null,
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $count = ChannelKey::where('channel_id', $channel->id)->count();
        $this->assertSame(2, $count, '单Key→多Key 切换时应按历史 api_key 换行分割同步');
    }

    public function test多Key渠道切换单Key模式清空并重建(): void
    {
        $channel = $this->createMultiKeyChannel();
        $this->loginAsAdmin();

        $response = $this->putJson("/admin/cmspro/aiproxy/api/channels/{$channel->id}", [
            'is_multi_key' => 0,
            'api_key' => 'sk-single',
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $keys = ChannelKey::where('channel_id', $channel->id)->get();
        $this->assertSame(1, $keys->count(), '切换单Key模式应清空多条并重建1条');
        $this->assertSame('sk-single', $keys[0]->key_value);
    }
}

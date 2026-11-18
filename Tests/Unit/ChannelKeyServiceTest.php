<?php

namespace App\Apps\CmsproAiproxy\Tests\Unit;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Services\ChannelKeyService;
use App\Apps\CmsproAiproxy\Tests\Unit\TestCase;

/**
 * 渠道多Key同步测试
 * 验证带备注的密钥数组写入、旧格式（换行分割）兼容、单Key模式
 */
class ChannelKeyServiceTest extends TestCase
{
    protected function makeChannel(array $attrs = []): Channel
    {
        return Channel::create(array_merge([
            'name' => '测试渠道',
            'provider' => 'deepseek',
            'api_base' => 'https://api.deepseek.com/v1',
            'api_key' => 'sk-placeholder',
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
            'status' => 1,
        ], $attrs));
    }

    /**
     * 多Key模式：传入带备注的密钥数组，应正确写入 remark
     */
    public function test_sync_channel_keys_with_remark(): void
    {
        $channel = $this->makeChannel();
        $service = app(ChannelKeyService::class);

        $service->syncChannelKeys($channel, [
            ['key' => 'sk-aaa', 'remark' => '主账号'],
            ['key' => 'sk-bbb', 'remark' => '备用账号'],
        ]);

        $keys = ChannelKey::where('channel_id', $channel->id)->orderBy('key_index')->get();

        $this->assertCount(2, $keys);
        $this->assertSame('sk-aaa', $keys[0]->key_value);
        $this->assertSame('主账号', $keys[0]->remark);
        $this->assertSame('sk-bbb', $keys[1]->key_value);
        $this->assertSame('备用账号', $keys[1]->remark);
        $this->assertSame(0, $keys[0]->key_index);
        $this->assertSame(1, $keys[1]->key_index);
    }

    /**
     * 多Key模式：备注为空时 remark 应为 null
     */
    public function test_sync_channel_keys_empty_remark_is_null(): void
    {
        $channel = $this->makeChannel();
        $service = app(ChannelKeyService::class);

        $service->syncChannelKeys($channel, [
            ['key' => 'sk-aaa', 'remark' => ''],
            ['key' => 'sk-bbb'],
        ]);

        $keys = ChannelKey::where('channel_id', $channel->id)->get();
        $this->assertCount(2, $keys);
        $this->assertNull($keys[0]->remark);
        $this->assertNull($keys[1]->remark);
    }

    /**
     * 兼容旧数据：不传 keys 时，从 channel.api_key 按换行分割
     */
    public function test_sync_channel_keys_fallback_to_newline_split(): void
    {
        $channel = $this->makeChannel([
            'api_key' => "sk-aaa\nsk-bbb\nsk-ccc",
        ]);
        $service = app(ChannelKeyService::class);

        $service->syncChannelKeys($channel);

        $keys = ChannelKey::where('channel_id', $channel->id)->orderBy('key_index')->get();
        $this->assertCount(3, $keys);
        $this->assertSame('sk-aaa', $keys[0]->key_value);
        $this->assertSame('sk-bbb', $keys[1]->key_value);
        $this->assertSame('sk-ccc', $keys[2]->key_value);
        $this->assertNull($keys[0]->remark);
    }

    /**
     * 兼容旧数据：keys 元素为纯字符串时也能正确写入
     */
    public function test_sync_channel_keys_with_string_elements(): void
    {
        $channel = $this->makeChannel();
        $service = app(ChannelKeyService::class);

        $service->syncChannelKeys($channel, ['sk-aaa', 'sk-bbb']);

        $keys = ChannelKey::where('channel_id', $channel->id)->orderBy('key_index')->get();
        $this->assertCount(2, $keys);
        $this->assertSame('sk-aaa', $keys[0]->key_value);
        $this->assertNull($keys[0]->remark);
    }

    /**
     * 单Key模式：不写入 channel_keys 表的多Key记录
     */
    public function test_sync_channel_keys_single_key_mode(): void
    {
        $channel = $this->makeChannel([
            'is_multi_key' => 0,
            'api_key' => 'sk-single',
        ]);
        $service = app(ChannelKeyService::class);

        $service->syncChannelKeys($channel, [['key' => 'sk-ignored', 'remark' => 'x']]);

        $keys = ChannelKey::where('channel_id', $channel->id)->get();
        $this->assertCount(1, $keys);
        $this->assertSame('sk-single', $keys[0]->key_value);
        $this->assertSame(0, $keys[0]->key_index);
    }

    /**
     * 空密钥行应被跳过，索引连续
     */
    public function test_sync_channel_keys_skips_empty_rows(): void
    {
        $channel = $this->makeChannel();
        $service = app(ChannelKeyService::class);

        $service->syncChannelKeys($channel, [
            ['key' => 'sk-aaa', 'remark' => 'a'],
            ['key' => '', 'remark' => '空'],
            ['key' => 'sk-bbb', 'remark' => 'b'],
        ]);

        $keys = ChannelKey::where('channel_id', $channel->id)->orderBy('key_index')->get();
        $this->assertCount(2, $keys);
        $this->assertSame('sk-aaa', $keys[0]->key_value);
        $this->assertSame('sk-bbb', $keys[1]->key_value);
        $this->assertSame(1, $keys[1]->key_index);
    }
}
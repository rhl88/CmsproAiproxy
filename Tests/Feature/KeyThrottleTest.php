<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Services\ChannelKeyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\DB;

/**
 * Key级最小复用间隔（节流）调度测试
 *
 * 覆盖 ChannelKeyService 的节流调度逻辑：
 * - 轮询模式：优先选从未使用/冷却完毕的 Key，跳过冷却中的 Key
 * - 全部冷却中：等待并返回最早使用的 Key
 * - 选中后刷新 last_used_at
 * - 降级重试（排除失败 Key）同样应用节流
 * - 随机模式：从冷却完毕的 Key 中随机
 * - 间隔配置为 0 时保持原轮询行为（不节流）
 * - 无配置记录时默认间隔 2 秒生效
 */
class KeyThrottleTest extends AiproxyTestCase
{
    /**
     * 轮询模式：全部 Key 从未使用时按轮询顺序取第一个，并刷新 last_used_at
     */
    public function test_轮询模式优先选从未使用的key(): void
    {
        $channel = $this->createMultiKeyChannel(3);
        $service = new ChannelKeyService();

        [$keyValue, $keyIndex, $error] = $service->getNextEnabledKey($channel);

        $this->assertNull($error);
        $this->assertSame(0, $keyIndex);
        $this->assertSame('sk-test-0', $keyValue);

        // last_used_at 已刷新
        $row = DB::table('app_cmspro_aiproxy_channel_keys')
            ->where('channel_id', $channel->id)->where('key_index', 0)->first();
        $this->assertNotNull($row->last_used_at);
    }

    /**
     * 轮询模式：key0 处于冷却期（默认间隔2秒内刚用过），应跳过选 key1
     */
    public function test_轮询模式跳过冷却中的key(): void
    {
        $channel = $this->createMultiKeyChannel(3);
        $this->setLastUsedAt($channel->id, 0, now());
        $service = new ChannelKeyService();

        [, $keyIndex, $error] = $service->getNextEnabledKey($channel);

        $this->assertNull($error);
        $this->assertSame(1, $keyIndex);
    }

    /**
     * 轮询模式：所有 Key 均在冷却期时，等待最早使用的 Key 冷却完毕并返回它
     */
    public function test_全部冷却中时等待最早使用的key(): void
    {
        $channel = $this->createMultiKeyChannel(3);
        // key1 使用时间最早（1秒前），key0/key2 刚用过
        $this->setLastUsedAt($channel->id, 0, now());
        $this->setLastUsedAt($channel->id, 1, now()->subSecond());
        $this->setLastUsedAt($channel->id, 2, now());
        $service = new ChannelKeyService();

        $start = microtime(true);
        [, $keyIndex, $error] = $service->getNextEnabledKey($channel);
        $elapsed = microtime(true) - $start;

        $this->assertNull($error);
        $this->assertSame(1, $keyIndex);
        // 确认发生了冷却等待（key1 距冷却完毕约需 1 秒）
        $this->assertGreaterThan(0.5, $elapsed);
    }

    /**
     * 轮询模式：跳过冷却 Key 后 polling_index 推进到选中 Key 的下一位置
     */
    public function test_跳过冷却key后推进轮询索引(): void
    {
        $channel = $this->createMultiKeyChannel(3);
        $this->setLastUsedAt($channel->id, 0, now());
        $service = new ChannelKeyService();

        $service->getNextEnabledKey($channel);

        $this->assertEquals(2, $channel->fresh()->multi_key_polling_index);
    }

    /**
     * 降级重试：排除失败 Key 后，继续跳过冷却中的 Key
     */
    public function test_降级重试跳过失败key和冷却key(): void
    {
        $channel = $this->createMultiKeyChannel(3);
        // key0 刚失败（模拟已禁用），key1 冷却中，key2 可用
        DB::table('app_cmspro_aiproxy_channel_keys')
            ->where('channel_id', $channel->id)->where('key_index', 0)
            ->update(['status' => 0]);
        $this->setLastUsedAt($channel->id, 1, now());
        $service = new ChannelKeyService();

        [, $keyIndex, $error] = $service->getNextEnabledKeyExcluding($channel, 0);

        $this->assertNull($error);
        $this->assertSame(2, $keyIndex);
    }

    /**
     * 降级重试：候选 Key 均冷却中时，等待最早使用的并返回
     */
    public function test_降级重试全部冷却中等待最早key(): void
    {
        $channel = $this->createMultiKeyChannel(2);
        // key1 使用时间早于 key0
        $this->setLastUsedAt($channel->id, 0, now());
        $this->setLastUsedAt($channel->id, 1, now()->subSecond());
        $service = new ChannelKeyService();

        [, $keyIndex, $error] = $service->getNextEnabledKeyExcluding($channel, 0);

        $this->assertNull($error);
        $this->assertSame(1, $keyIndex);
    }

    /**
     * 随机模式：只从冷却完毕的 Key 中随机选择
     */
    public function test_随机模式仅从冷却完毕的key中选择(): void
    {
        $channel = $this->createMultiKeyChannel(3, 'random');
        $this->setLastUsedAt($channel->id, 0, now());
        $service = new ChannelKeyService();

        [, $keyIndex, $error] = $service->getNextEnabledKey($channel);

        $this->assertNull($error);
        $this->assertContains($keyIndex, [1, 2]);
    }

    /**
     * 配置间隔为 0 时不节流，保持原轮询行为（冷却中的 Key 仍按序选用）
     */
    public function test_间隔为0时保持原轮询行为(): void
    {
        $channel = $this->createMultiKeyChannel(3);
        $this->setLastUsedAt($channel->id, 0, now());
        $this->setKeyMinInterval(0);
        $service = new ChannelKeyService();

        [, $keyIndex, $error] = $service->getNextEnabledKey($channel);

        $this->assertNull($error);
        $this->assertSame(0, $keyIndex);
    }

    /**
     * 无配置记录时默认间隔 2 秒生效（key0 刚用过即被跳过）
     */
    public function test_无配置时默认间隔2秒生效(): void
    {
        $channel = $this->createMultiKeyChannel(2);
        $this->setLastUsedAt($channel->id, 0, now());
        // 1秒前用过：仍在默认 2 秒冷却期内，key1 也应被跳过，只剩 key2... 本用例仅 2 个 Key，
        // key0 刚用过、key1 未用过 → 应选 key1，证明默认间隔对 key0 生效
        $service = new ChannelKeyService();

        [, $keyIndex, $error] = $service->getNextEnabledKey($channel);

        $this->assertNull($error);
        $this->assertSame(1, $keyIndex);
    }

    // ---------- 数据构造 ----------

    protected function createMultiKeyChannel(int $keyCount, string $mode = 'polling'): Channel
    {
        $channel = Channel::create([
            'name' => '多Key测试渠道',
            'status' => 1,
            'is_multi_key' => 1,
            'multi_key_mode' => $mode,
            'multi_key_polling_index' => 0,
        ]);

        for ($i = 0; $i < $keyCount; $i++) {
            ChannelKey::create([
                'channel_id' => $channel->id,
                'key_index' => $i,
                'key_value' => 'sk-test-' . $i,
                'status' => 1,
            ]);
        }

        return $channel->fresh();
    }

    protected function setLastUsedAt(int $channelId, int $keyIndex, \Carbon\Carbon $time): void
    {
        DB::table('app_cmspro_aiproxy_channel_keys')
            ->where('channel_id', $channelId)->where('key_index', $keyIndex)
            ->update(['last_used_at' => $time->format('Y-m-d H:i:s')]);
    }

    protected function setKeyMinInterval(int $seconds): void
    {
        DB::table('config_items')->insert([
            'code' => 'app_cmspro_aiproxy_key_min_interval',
            'name' => 'key_min_interval',
            'value' => (string) $seconds,
            'type' => 'number',
        ]);
    }
}

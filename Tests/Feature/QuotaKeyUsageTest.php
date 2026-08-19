<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\Log;
use App\Apps\CmsproAiproxy\Models\Quota;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\DB;

/**
 * 额度Key使用明细测试
 *
 * 覆盖 GET /admin/cmspro/aiproxy/api/quotas/{id}/key-usage：
 * - 多Key渠道按Key维度聚合成功调用量（请求次数 / Token总量 / 占比）
 * - 模型级额度过滤其他模型、失败日志不计入
 * - 渠道级额度（model为空）统计全部模型
 * - 单Key渠道无Key池记录时合成默认Key
 * - 仅统计上次重置时间之后的日志
 * - 额度不存在返回错误、未登录被拦截
 */
class QuotaKeyUsageTest extends AiproxyTestCase
{
    public function test_多key渠道按key维度统计使用量(): void
    {
        $this->loginAsAdmin();
        $channel = $this->createChannel(['name' => '多Key渠道']);
        $this->createChannelKey($channel->id, 0, ['remark' => '主Key']);
        $this->createChannelKey($channel->id, 1, ['remark' => '备用Key']);

        // 先建额度再建日志，保证日志时间落在额度创建时间之后（统计起点）
        $quota = $this->createQuota($channel->id, [
            'model' => 'gpt-4', 'quota_type' => 'tokens', 'quota_used' => 150, 'quota_limit' => 1000,
        ]);

        $this->createLog($channel->id, ['key_index' => 0, 'actual_model' => 'gpt-4', 'total_tokens' => 100, 'status' => 1]);
        $this->createLog($channel->id, ['key_index' => 0, 'actual_model' => 'gpt-4', 'total_tokens' => 50, 'status' => 1]);
        // 失败日志不计入额度消耗，也不计入Key统计
        $this->createLog($channel->id, ['key_index' => 0, 'actual_model' => 'gpt-4', 'total_tokens' => 999, 'status' => 0]);
        // 其他模型的调用不计入模型级额度
        $this->createLog($channel->id, ['key_index' => 1, 'actual_model' => 'gpt-3.5', 'total_tokens' => 500, 'status' => 1]);

        $response = $this->getJson("/admin/cmspro/aiproxy/api/quotas/{$quota->id}/key-usage")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $items = $response->json('data.items');
        $this->assertCount(2, $items);

        $this->assertSame(0, $items[0]['key_index']);
        $this->assertSame('主Key', $items[0]['remark']);
        $this->assertSame(2, $items[0]['request_count']);
        $this->assertSame(150, $items[0]['token_count']);
        $this->assertSame(1000, $items[0]['quota_limit']);
        $this->assertSame(150, $items[0]['used']);
        $this->assertSame(850, $items[0]['remaining']);
        $this->assertEquals(15.0, $items[0]['usage_percent']);

        $this->assertSame(1, $items[1]['key_index']);
        $this->assertSame(0, $items[1]['request_count']);
        $this->assertSame(0, $items[1]['token_count']);
        $this->assertSame(1000, $items[1]['quota_limit']);
        $this->assertSame(0, $items[1]['used']);
        $this->assertSame(1000, $items[1]['remaining']);
        $this->assertEquals(0.0, $items[1]['usage_percent']);
    }

    public function test_渠道级额度统计全部模型(): void
    {
        $this->loginAsAdmin();
        $channel = $this->createChannel();
        $this->createChannelKey($channel->id, 0);
        $this->createChannelKey($channel->id, 1);

        $quota = $this->createQuota($channel->id, [
            'model' => '', 'quota_type' => 'requests', 'quota_used' => 3, 'quota_limit' => 100,
        ]);

        $this->createLog($channel->id, ['key_index' => 0, 'actual_model' => 'model-a', 'status' => 1]);
        $this->createLog($channel->id, ['key_index' => 0, 'actual_model' => 'model-b', 'status' => 1]);
        $this->createLog($channel->id, ['key_index' => 1, 'actual_model' => 'model-c', 'status' => 1]);

        $response = $this->getJson("/admin/cmspro/aiproxy/api/quotas/{$quota->id}/key-usage")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $items = $response->json('data.items');
        $this->assertCount(2, $items);
        $this->assertSame(2, $items[0]['request_count']);
        $this->assertSame(2, $items[0]['used']);
        $this->assertSame(98, $items[0]['remaining']);
        $this->assertEquals(2.0, $items[0]['usage_percent']);
        $this->assertSame(1, $items[1]['request_count']);
        $this->assertSame(1, $items[1]['used']);
        $this->assertSame(99, $items[1]['remaining']);
        $this->assertEquals(1.0, $items[1]['usage_percent']);
    }

    public function test_单key渠道合成默认key(): void
    {
        $this->loginAsAdmin();
        $channel = $this->createChannel();

        $quota = $this->createQuota($channel->id, [
            'model' => 'qwen-turbo', 'quota_type' => 'tokens', 'quota_used' => 100, 'quota_limit' => 1000,
        ]);

        $this->createLog($channel->id, ['key_index' => 0, 'actual_model' => 'qwen-turbo', 'total_tokens' => 100, 'status' => 1]);

        $response = $this->getJson("/admin/cmspro/aiproxy/api/quotas/{$quota->id}/key-usage")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $items = $response->json('data.items');
        $this->assertCount(1, $items);
        $this->assertSame(0, $items[0]['key_index']);
        $this->assertSame('默认Key', $items[0]['remark']);
        $this->assertSame(1, $items[0]['request_count']);
        $this->assertSame(100, $items[0]['token_count']);
        $this->assertSame(1000, $items[0]['quota_limit']);
        $this->assertSame(100, $items[0]['used']);
        $this->assertSame(900, $items[0]['remaining']);
        $this->assertEquals(10.0, $items[0]['usage_percent']);
    }

    public function test_仅统计重置时间之后的日志(): void
    {
        $this->loginAsAdmin();
        $channel = $this->createChannel();
        $this->createChannelKey($channel->id, 0);

        $quota = $this->createQuota($channel->id, [
            'quota_type' => 'tokens', 'quota_used' => 80, 'quota_limit' => 1000,
        ]);

        // 上次重置发生在1小时前
        DB::table('app_cmspro_aiproxy_quotas')
            ->where('id', $quota->id)
            ->update(['reset_at' => now()->subHour()->format('Y-m-d H:i:s')]);

        // 重置之前的日志不计入
        $oldLog = $this->createLog($channel->id, ['key_index' => 0, 'total_tokens' => 999, 'status' => 1]);
        DB::table('app_cmspro_aiproxy_logs')
            ->where('id', $oldLog->id)
            ->update(['create_time' => now()->subHours(2)->format('Y-m-d H:i:s')]);

        // 重置之后的日志计入
        $this->createLog($channel->id, ['key_index' => 0, 'total_tokens' => 80, 'status' => 1]);

        $response = $this->getJson("/admin/cmspro/aiproxy/api/quotas/{$quota->id}/key-usage")
            ->assertOk()
            ->assertJsonPath('code', 0);

        $items = $response->json('data.items');
        $this->assertCount(1, $items);
        $this->assertSame(1, $items[0]['request_count']);
        $this->assertSame(80, $items[0]['token_count']);
    }

    public function test_额度不存在返回错误(): void
    {
        $this->loginAsAdmin();

        $this->getJson('/admin/cmspro/aiproxy/api/quotas/999999/key-usage')
            ->assertOk()
            ->assertJsonPath('code', 50002);
    }

    public function test_未登录访问被拦截(): void
    {
        $this->getJson('/admin/cmspro/aiproxy/api/quotas/1/key-usage')
            ->assertUnauthorized();
    }

    // ---------- 数据构造 ----------

    protected function createChannel(array $overrides = []): Channel
    {
        return Channel::create(array_merge([
            'name' => '测试渠道',
            'status' => 1,
        ], $overrides));
    }

    protected function createChannelKey(int $channelId, int $keyIndex, array $overrides = []): ChannelKey
    {
        return ChannelKey::create(array_merge([
            'channel_id' => $channelId,
            'key_index' => $keyIndex,
            'key_value' => 'sk-test-' . $keyIndex,
            'status' => 1,
        ], $overrides));
    }

    protected function createQuota(int $channelId, array $overrides = []): Quota
    {
        return Quota::create(array_merge([
            'channel_id' => $channelId,
            'model' => '',
            'quota_type' => 'tokens',
            'quota_limit' => 1000,
            'quota_used' => 0,
            'quota_remaining' => 1000,
            'reset_type' => 'daily',
        ], $overrides));
    }

    protected function createLog(int $channelId, array $overrides = []): Log
    {
        return Log::create(array_merge([
            'request_id' => uniqid('req_'),
            'channel_id' => $channelId,
            'model' => 'gpt-4',
            'actual_model' => 'gpt-4',
            'status' => 1,
        ], $overrides));
    }
}

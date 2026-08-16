<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Category;
use App\Apps\CmsproAiproxy\Models\CategoryGroup;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\Log;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Models\Quota;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Str;

/**
 * 统计大屏接口测试：模型卡片聚合 + 渠道明细 + 健康评级 + 窗口过滤
 */
class DashboardStatsTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    /**
     * 直插日志（Log 模型 $fillable 不含 create_time，create() 会自动填当前时刻，
     * 历史时间窗口测试必须绕过模型直插才能保留指定的 create_time）
     */
    protected function insertLog(array $overrides): void
    {
        \DB::table('app_cmspro_aiproxy_logs')->insert(array_merge([
            'request_id' => (string) Str::uuid(),
            'channel_id' => 1,
            'model' => 'DeepSeek-v4-Flash',
            'actual_model' => 'deepseek-v4-flash',
            'status' => 1,
            'duration_ms' => 1000,
            'http_status' => 200,
            'total_tokens' => 0,
            'create_time' => now()->format('Y-m-d H:i:s'),
        ], $overrides));
    }

    /**
     * 构造一套「分类+分组+渠道+映射+Key+配额+日志」测试数据
     */
    protected function seedScene(): array
    {
        $group = CategoryGroup::create(['name' => 'DeepSeek', 'status' => 1]);
        $cat = Category::create([
            'name' => '深度求索V4快速模式', 'alias' => 'DeepSeek-v4-Flash',
            'model_type' => 'text', 'category_group_id' => $group->id, 'status' => 1,
        ]);
        $catIdle = Category::create([
            'name' => '无流量模型', 'alias' => 'Idle-Model',
            'model_type' => 'text', 'category_group_id' => 0, 'status' => 1,
        ]);

        $ch = Channel::create([
            'name' => '测试渠道A', 'status' => 1, 'group_name' => 'default',
            'circuit_state' => 2, 'priority' => 100,
        ]);

        ModelMapping::create([
            'category_id' => $cat->id, 'channel_id' => $ch->id,
            'actual_model' => 'deepseek-v4-flash', 'priority' => 100, 'status' => 1,
        ]);
        ModelMapping::create([
            'category_id' => $catIdle->id, 'channel_id' => $ch->id,
            'actual_model' => 'idle-actual', 'priority' => 50, 'status' => 1,
        ]);

        ChannelKey::create(['channel_id' => $ch->id, 'key_index' => 0, 'key_value' => 'k0', 'status' => 1]);
        ChannelKey::create(['channel_id' => $ch->id, 'key_index' => 1, 'key_value' => 'k1', 'status' => 1]);

        Quota::create([
            'channel_id' => $ch->id, 'model' => 'deepseek-v4-flash',
            'quota_limit' => 1000000, 'quota_used' => 991800, 'quota_remaining' => 8200,
        ]);

        // 窗口内日志：2成功 + 1降级 + 1失败(rate_limit)
        foreach ([[1, 5000, 200], [1, 7000, 200], [2, 9000, 200]] as [$status, $dur, $http]) {
            $this->insertLog([
                'channel_id' => $ch->id,
                'status' => $status, 'duration_ms' => $dur, 'http_status' => $http,
                'total_tokens' => 1000, 'prompt_tokens' => 200, 'completion_tokens' => 800,
                'create_time' => now()->subMinutes(10)->format('Y-m-d H:i:s'),
            ]);
        }
        $this->insertLog([
            'channel_id' => $ch->id,
            'status' => 0, 'duration_ms' => 400, 'http_status' => 429,
            'error_type' => 'rate_limit',
            'create_time' => now()->subMinutes(5)->format('Y-m-d H:i:s'),
        ]);

        return [$cat, $catIdle, $ch];
    }

    public function test_dashboard_aggregates_model_and_channels()
    {
        [$cat, $catIdle, $ch] = $this->seedScene();

        $res = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard?window=24h');
        $res->assertOk()->assertJsonPath('code', 0);

        $models = collect($res->json('data.models'))->keyBy('alias');
        $ds = $models->get('DeepSeek-v4-Flash');

        // 模型卡片聚合
        $this->assertSame(4, $ds['total']);
        $this->assertSame(2, $ds['success']);
        $this->assertSame(1, $ds['degraded']);
        $this->assertSame(1, $ds['failed']);
        $this->assertEquals(75.0, $ds['success_rate']);             // (2成功+1降级)/4
        $this->assertSame(5350, $ds['avg_duration_ms']);            // (5000+7000+9000+400)/4
        $this->assertSame(3000, $ds['total_tokens']);
        $this->assertSame('DeepSeek', $ds['group_name']);
        $this->assertSame(1, $ds['errors']['rate_limit']);

        // 75% 成功率 < 80% => bad
        $this->assertSame('bad', $ds['health']);

        // 渠道明细
        $this->assertCount(1, $ds['channels']);
        $row = $ds['channels'][0];
        $this->assertSame('测试渠道A', $row['channel_name']);
        $this->assertSame('deepseek-v4-flash', $row['actual_model']);
        $this->assertSame(991800, $row['quota_used']);
        $this->assertSame(8200, $row['quota_remaining']);
        $this->assertSame(4, $row['total']);
        $this->assertSame(2, $row['key_alive']);
        $this->assertSame(2, $row['key_total']);
        $this->assertSame('启用', $row['channel_status_label']);
        $this->assertSame('bad', $row['health']);

        // 无流量模型：idle 灰卡 + 渠道行存在
        $idle = $models->get('Idle-Model');
        $this->assertSame('idle', $idle['health']);
        $this->assertSame(0, $idle['total']);
        $this->assertCount(1, $idle['channels']);
    }

    public function test_dashboard_window_excludes_old_logs()
    {
        $this->seedScene();
        // 1 小时前的旧日志：不应计入 1h 窗口
        $this->insertLog([
            'total_tokens' => 10,
            'create_time' => now()->subHours(2)->format('Y-m-d H:i:s'),
        ]);

        $res = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard?window=1h');
        $models = collect($res->json('data.models'))->keyBy('alias');
        $this->assertSame(4, $models->get('DeepSeek-v4-Flash')['total']);

        $res7d = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard?window=7d');
        $models7d = collect($res7d->json('data.models'))->keyBy('alias');
        $this->assertSame(5, $models7d->get('DeepSeek-v4-Flash')['total']);
    }

    public function test_dashboard_invalid_window_falls_back_to_24h()
    {
        $this->seedScene();
        $this->insertLog([
            'total_tokens' => 10,
            'create_time' => now()->subHours(30)->format('Y-m-d H:i:s'), // 24h 窗口外、7d 窗口内
        ]);

        $res = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard?window=xxx');
        $this->assertSame('24h', $res->json('data.window.key'));
        $this->assertSame('最近24小时', $res->json('data.window.label'));
        $models = collect($res->json('data.models'))->keyBy('alias');
        $this->assertSame(4, $models->get('DeepSeek-v4-Flash')['total']);
    }

    public function test_dashboard_channel_hardware_state_priority()
    {
        [$cat, $catIdle, $ch] = $this->seedScene();

        // 限流冷却中：渠道行应为 warn（硬件状态优先于流量评级）
        $ch->update(['rate_limited_until' => now()->addMinutes(1)]);
        $res = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard');
        $models = collect($res->json('data.models'))->keyBy('alias');
        $row = $models->get('DeepSeek-v4-Flash')['channels'][0];
        $this->assertSame('warn', $row['health']);
        $this->assertSame('限流冷却中', $row['channel_status_label']);

        // 熔断禁用：bad + 熔断标签
        $ch->update(['status' => 0, 'disabled_source' => 'circuit', 'rate_limited_until' => null]);
        $res = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard');
        $models = collect($res->json('data.models'))->keyBy('alias');
        $row = $models->get('DeepSeek-v4-Flash')['channels'][0];
        $this->assertSame('bad', $row['health']);
        $this->assertSame('熔断禁用', $row['channel_status_label']);

        // 停用渠道：idle，不参与评级
        $ch->update(['status' => Channel::STATUS_STOPPED]);
        $res = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard');
        $models = collect($res->json('data.models'))->keyBy('alias');
        $row = $models->get('DeepSeek-v4-Flash')['channels'][0];
        $this->assertSame('idle', $row['health']);
        $this->assertSame('已停用', $row['channel_status_label']);
    }

    public function test_dashboard_good_and_warn_rating()
    {
        [$cat] = $this->seedScene();
        // 重置日志：全部成功且低延迟 => good
        Log::query()->update(['status' => 1, 'duration_ms' => 1000, 'error_type' => null]);
        $this->insertLog([
            'total_tokens' => 10,
            'create_time' => now()->subMinutes(3)->format('Y-m-d H:i:s'),
        ]);
        $res = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard?window=24h');
        $models = collect($res->json('data.models'))->keyBy('alias');
        $this->assertSame('good', $models->get('DeepSeek-v4-Flash')['health']);

        // 高成功率但平均延迟 45s（<60s）=> warn
        Log::query()->update(['duration_ms' => 45000]);
        $res = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard?window=24h');
        $models = collect($res->json('data.models'))->keyBy('alias');
        $this->assertSame('warn', $models->get('DeepSeek-v4-Flash')['health']);
    }

    public function test_dashboard_excludes_disabled_category_and_mapping()
    {
        $this->seedScene();
        // 禁用分类：不出现
        Category::where('alias', 'Idle-Model')->update(['status' => 0]);
        // 禁用映射：渠道行不出现
        $cat = Category::where('alias', 'DeepSeek-v4-Flash')->first();
        ModelMapping::where('category_id', $cat->id)->update(['status' => 0]);

        $res = $this->getJson('/admin/cmspro/aiproxy/api/stats/dashboard');
        $models = collect($res->json('data.models'))->keyBy('alias');
        $this->assertNull($models->get('Idle-Model'));
        $this->assertSame([], $models->get('DeepSeek-v4-Flash')['channels']);
    }

    public function test_dashboard_page_renders()
    {
        $this->get('/admin/cmspro/aiproxy/dashboard')->assertOk()->assertSee('模型统计大屏');
    }
}

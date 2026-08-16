<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Services\AbilityService;
use App\Apps\CmsproAiproxy\Services\AutoPriorityService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use App\Models\ConfigItem;
use Illuminate\Support\Facades\DB;

/**
 * 渠道动态优先级测试
 *
 * 基于使用情况自动调整渠道 priority（围绕手工基线 base_priority 对称浮动）：
 * - 表现差（成功率 <90% 或均耗时 >15s）→ 降 2，下限 base-30
 * - 表现好（成功率 ≥98% 且均耗时 ≤8s）→ 升 1，回升至 base 为止（不超调）
 * - 慢渠道恢复正常后逐轮升回基线（对称性：降得下去、升得回来）
 * - 样本不足（<5）不动；中间表现不动；开关关闭不动
 * - 手工编辑渠道 priority 时 base_priority 同步更新（人工配置始终是锚点）
 * - 调整后 Ability 路由表 priority 同步
 */
class AutoPriorityTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // 默认开启开关（个别用例自行关闭）
        $this->setAutoPriorityEnabled('1');
    }

    public function test慢渠道被降级2点(): void
    {
        $channel = $this->createChannelWithBase('慢渠道', 100);
        // 近 1h 内 10 次成功但全部耗时 20s
        $this->createLogs($channel->id, 10, 10, 20000);

        $result = app(AutoPriorityService::class)->adjustAll();

        $this->assertSame(1, $result['adjusted']);
        $this->assertDatabaseHas('app_cmspro_aiproxy_channels', [
            'id' => $channel->id,
            'priority' => 98,
            'base_priority' => 100,
        ]);
    }

    public function test恢复正常后逐轮升回基线且不超调(): void
    {
        $channel = $this->createChannelWithBase('恢复渠道', 100);
        // 已被降到 96
        $channel->update(['priority' => 96]);

        // 第一轮：表现好 → 升 1
        $this->createLogs($channel->id, 10, 10, 3000);
        app(AutoPriorityService::class)->adjustAll();
        $this->assertSame(97, (int) $channel->fresh()->priority, '表现恢复第一轮应 +1');

        // 第二轮：升回 98
        $this->createLogs($channel->id, 10, 10, 3000);
        app(AutoPriorityService::class)->adjustAll();
        $this->assertSame(98, (int) $channel->fresh()->priority);

        // 第三轮：升回 99
        $this->createLogs($channel->id, 10, 10, 3000);
        app(AutoPriorityService::class)->adjustAll();
        $this->assertSame(99, (int) $channel->fresh()->priority);

        // 第四轮：升回 base=100 后不再超调
        $this->createLogs($channel->id, 10, 10, 3000);
        $result = app(AutoPriorityService::class)->adjustAll();
        $this->assertSame(100, (int) $channel->fresh()->priority, '升回基线后不应超调');

        // 已在基线：即使持续表现好也不再调整
        $this->createLogs($channel->id, 10, 10, 3000);
        $result = app(AutoPriorityService::class)->adjustAll();
        $this->assertSame(0, $result['adjusted'], '已在基线且表现好时无调整动作');
        $this->assertSame(100, (int) $channel->fresh()->priority);
    }

    public function test降级下限为基线减30(): void
    {
        $channel = $this->createChannelWithBase('持续差渠道', 100);
        $channel->update(['priority' => 71]); // 已接近下限

        $this->createLogs($channel->id, 10, 0, 30000); // 全失败

        app(AutoPriorityService::class)->adjustAll();

        $this->assertSame(70, (int) $channel->fresh()->priority, '降级下限应为 base-30，不再继续下降');
    }

    public function test样本不足不调整(): void
    {
        $channel = $this->createChannelWithBase('低频渠道', 100);
        $this->createLogs($channel->id, 4, 0, 30000); // 仅 4 次全失败

        $result = app(AutoPriorityService::class)->adjustAll();

        $this->assertSame(0, $result['adjusted']);
        $this->assertSame(100, (int) $channel->fresh()->priority, '样本不足不应调整');
    }

    public function test中间表现不调整(): void
    {
        $channel = $this->createChannelWithBase('平庸渠道', 100);
        $channel->update(['priority' => 95]);
        // 成功率 95%（20 次 19 成）、耗时 10s：不满足差（<90%/15s）也不满足好（≥98%/8s）
        $this->createLogs($channel->id, 20, 19, 10000);

        $result = app(AutoPriorityService::class)->adjustAll();

        $this->assertSame(0, $result['adjusted']);
        $this->assertSame(95, (int) $channel->fresh()->priority, '中间表现不应调整');
    }

    public function test开关关闭不调整(): void
    {
        $this->setAutoPriorityEnabled('0');
        $channel = $this->createChannelWithBase('慢渠道', 100);
        $this->createLogs($channel->id, 10, 0, 30000);

        $result = app(AutoPriorityService::class)->adjustAll();

        $this->assertSame(0, $result['adjusted']);
        $this->assertSame(100, (int) $channel->fresh()->priority);
    }

    public function test降级失败但降级成功的请求计入成功(): void
    {
        $channel = $this->createChannelWithBase('降级渠道', 100);
        // 10 次 status=2（降级成功）：视为成功，表现好 → 若之前被降应回升
        $channel->update(['priority' => 95]);
        $this->createLogs($channel->id, 10, 10, 3000, 2);

        app(AutoPriorityService::class)->adjustAll();

        $this->assertSame(96, (int) $channel->fresh()->priority, '降级成功（status=2）应计入成功率');
    }

    public function test调整后Ability路由表同步(): void
    {
        // 渠道绑定模型（Ability 按 group×model 维度由 syncChannelAbilities 生成）
        $channel = $this->createChannelWithBase('同步渠道', 100);
        $channel->update(['models' => [['name' => 'test-model']]]);
        app(AbilityService::class)->syncChannelAbilities($channel);
        $this->createLogs($channel->id, 10, 0, 30000);

        app(AutoPriorityService::class)->adjustAll();

        $this->assertDatabaseHas('app_cmspro_aiproxy_abilities', [
            'channel_id' => $channel->id,
            'priority' => 98,
        ]);
    }

    public function test窗口外的旧日志不参与统计(): void
    {
        $channel = $this->createChannelWithBase('旧日志渠道', 100);
        // 2 小时前的失败日志（窗口外）+ 窗口内 10 次好表现
        DB::table('app_cmspro_aiproxy_logs')->insert([
            'request_id' => 'test-req-old-' . uniqid(),
            'channel_id' => $channel->id,
            'model' => 'test-model',
            'status' => 0,
            'duration_ms' => 30000,
            'create_time' => now()->subHours(2),
        ]);
        $this->createLogs($channel->id, 10, 10, 3000);

        app(AutoPriorityService::class)->adjustAll();

        // 窗口内表现好但已在基线 → 不动（关键：旧失败日志没把它拖下水）
        $this->assertSame(100, (int) $channel->fresh()->priority);
    }

    public function test手工编辑渠道优先级时基线同步更新(): void
    {
        $channel = $this->createChannelWithBase('手工调整渠道', 100);
        $this->loginAsAdmin();

        $response = $this->putJson("/admin/cmspro/aiproxy/api/channels/{$channel->id}", [
            'priority' => 200,
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $fresh = $channel->fresh();
        $this->assertSame(200, (int) $fresh->priority);
        $this->assertSame(200, (int) $fresh->base_priority, '手工编辑优先级时基线应同步更新');
    }

    public function test新建渠道基线等于优先级(): void
    {
        $this->loginAsAdmin();

        $response = $this->postJson('/admin/cmspro/aiproxy/api/channels', [
            'name' => '新渠道',
            'provider' => 'custom',
            'api_base' => 'https://example.com/v1',
            'priority' => 150,
            'models' => ['m1'],
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $channel = Channel::where('name', '新渠道')->first();
        $this->assertSame(150, (int) $channel->priority);
        $this->assertSame(150, (int) $channel->base_priority, '新建渠道基线应等于初始优先级');
    }

    public function test禁用渠道不参与调整(): void
    {
        $channel = $this->createChannelWithBase('禁用渠道', 100);
        $channel->update(['status' => 0]);
        $this->createLogs($channel->id, 10, 0, 30000);

        $result = app(AutoPriorityService::class)->adjustAll();

        $this->assertSame(0, $result['adjusted']);
        $this->assertSame(100, (int) $channel->fresh()->priority, '禁用渠道不应参与调整');
    }

    // ========== Helpers ==========

    private function createChannelWithBase(string $name, int $priority): Channel
    {
        return Channel::create([
            'name' => $name,
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test',
            'priority' => $priority,
            'base_priority' => $priority,
            'status' => 1,
            'group_name' => 'default',
        ]);
    }

    /**
     * 生成窗口内日志
     * @param int $total    总条数
     * @param int $success  成功条数（status=1）
     * @param int $durationMs 每条耗时
     * @param int $successStatus 成功日志的 status 值（1=直接成功 2=降级成功）
     */
    private function createLogs(int $channelId, int $total, int $success, int $durationMs, int $successStatus = 1): void
    {
        $rows = [];
        for ($i = 0; $i < $total; $i++) {
            $rows[] = [
                'request_id' => 'test-req-' . $channelId . '-' . uniqid() . '-' . $i,
                'channel_id' => $channelId,
                'model' => 'test-model',
                'status' => $i < $success ? $successStatus : 0,
                'duration_ms' => $durationMs,
                'create_time' => now()->subMinutes(30),
            ];
        }
        DB::table('app_cmspro_aiproxy_logs')->insert($rows);
    }

    private function setAutoPriorityEnabled(string $value): void
    {
        ConfigItem::updateOrCreate(
            ['code' => 'app_cmspro_aiproxy_auto_priority_enabled'],
            ['value' => $value]
        );
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Log;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 日志页面与API测试
 *
 * 继承 AiproxyTestCase：测试库无 app_installs 表时系统不会自动注册应用 Provider，
 * 需手动注册以加载后台页面/API路由（此前继承 Tests\TestCase 导致路由 404 的存量失败）
 */
class LogPageTest extends AiproxyTestCase
{
    public function test_log_page_renders(): void
    {
        $this->loginAsAdmin();
        $response = $this->get('/admin/cmspro/aiproxy/logs');

        $response->assertOk();
        $response->assertSee('log-table');
        $response->assertSee('table.render');
        $response->assertSee('/admin/cmspro/aiproxy/api/logs');
        $response->assertSee('layui.js');
    }

    public function test_log_api_returns_data(): void
    {
        Log::create([
            'request_id' => 'test-req-id',
            'channel_id' => 1,
            'channel_name' => '测试渠道',
            'model' => 'glm-5.2',
            'status' => 1,
            'create_time' => now(),
        ]);

        $this->loginAsAdmin();
        $response = $this->getJson('/admin/cmspro/aiproxy/api/logs');

        $response->assertOk();
        $response->assertJson(['code' => 0]);
        $response->assertJsonStructure([
            'code', 'message', 'data' => ['items', 'pagination']
        ]);
    }
}

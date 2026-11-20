<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

/**
 * 上下文上限探测接口参数校验测试
 *
 * 探测过程会真实请求上游，此处只验证入参校验在发起上游请求前生效，
 * 避免非法参数造成无效的长文本探测请求。
 */
class ContextProbeEndpointTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->loginAsAdmin();
    }

    /**
     * 缺少模型 ID 时拒绝请求
     */
    public function test_缺少模型ID时返回校验错误(): void
    {
        $this->postJson('/admin/cmspro/aiproxy/api/settings/probe-context', [
            'protocol' => 'openai',
            'base_url' => 'https://api.example.com/v1',
            'api_key' => 'sk-test',
        ])->assertStatus(422)
            ->assertJsonPath('code', 40201)
            ->assertJsonStructure(['data' => ['model']]);
    }

    /**
     * 非法协议类型时拒绝请求
     */
    public function test_非法协议类型时返回校验错误(): void
    {
        $this->postJson('/admin/cmspro/aiproxy/api/settings/probe-context', [
            'protocol' => 'unknown',
            'base_url' => 'https://api.example.com/v1',
            'model' => 'gpt-test',
        ])->assertStatus(422)
            ->assertJsonPath('code', 40201)
            ->assertJsonStructure(['data' => ['protocol']]);
    }

    /**
     * 探测上界超出允许范围时拒绝请求
     */
    public function test_探测上界超出范围时返回校验错误(): void
    {
        $this->postJson('/admin/cmspro/aiproxy/api/settings/probe-context', [
            'protocol' => 'openai',
            'base_url' => 'https://api.example.com/v1',
            'model' => 'gpt-test',
            'max_limit' => 10485760,
        ])->assertStatus(422)
            ->assertJsonPath('code', 40201)
            ->assertJsonStructure(['data' => ['max_limit']]);
    }
}
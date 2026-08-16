<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 渠道必填字段验证与空值规范化测试
 *
 * 背景：ConvertEmptyStringsToNull 中间件把空字符串转为 null 后，
 * upstream_protocol 等 NOT NULL 列（仅设 default）显式写入 null 绕过默认值，
 * 触发 SQLSTATE[23000] 500 错误。修复后：
 * - 必填字段（名称/供应商/API地址）缺失返回 40001 友好提示，不再触发数据库异常
 * - upstream_protocol 留空（「跟随供应商」）按 provider 推断写入
 * - tag/remark null 回落空字符串；数值空值回落库默认
 */
class ChannelValidationTest extends AiproxyTestCase
{
    /** 构造用户报错场景的完整合法载荷（upstream_protocol/tag/api_key 均为空） */
    private function kiloPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Kilo',
            'provider' => 'custom',
            'upstream_protocol' => '',
            'api_base' => 'https://api.kilo.ai/api/gateway',
            'is_multi_key' => 0,
            'multi_key_mode' => 'polling',
            'api_key' => '',
            'keys' => null,
            'auth_type' => 'bearer',
            'auth_config' => null,
            'headers_config' => null,
            'endpoint_config' => null,
            'protocol_config' => null,
            'discover_models_config' => null,
            'group_name' => '免费渠道',
            'tag' => '',
            'remark' => '含有free模型完全免费',
            'priority' => '999',
            'timeout' => '60',
            'max_retries' => '1',
            'status' => 1,
        ], $overrides);
    }

    public function test用户报错场景渠道创建成功(): void
    {
        $this->loginAsAdmin();

        $response = $this->postJson('/admin/cmspro/aiproxy/api/channels', $this->kiloPayload());

        $response->assertOk()->assertJson(['code' => 0]);
        $channel = Channel::where('name', 'Kilo')->first();
        $this->assertNotNull($channel, '渠道应创建成功');
        $this->assertSame('openai_compatible', $channel->upstream_protocol, '上游协议留空应按供应商推断为 openai_compatible');
        $this->assertSame('', $channel->api_key, '免费渠道允许空 API 密钥');
    }

    public function test缺名称返回友好错误(): void
    {
        $this->loginAsAdmin();

        $response = $this->postJson('/admin/cmspro/aiproxy/api/channels', $this->kiloPayload(['name' => '']));

        $response->assertOk()->assertJson(['code' => 40001, 'message' => '渠道名称不能为空']);
        $this->assertSame(0, Channel::count(), '校验失败不应创建记录');
    }

    public function test缺供应商返回友好错误(): void
    {
        $this->loginAsAdmin();

        $response = $this->postJson('/admin/cmspro/aiproxy/api/channels', $this->kiloPayload(['provider' => '']));

        $response->assertOk()->assertJson(['code' => 40001, 'message' => '供应商不能为空']);
        $this->assertSame(0, Channel::count());
    }

    public function test缺API地址返回友好错误(): void
    {
        $this->loginAsAdmin();

        $response = $this->postJson('/admin/cmspro/aiproxy/api/channels', $this->kiloPayload(['api_base' => '']));

        $response->assertOk()->assertJson(['code' => 40001, 'message' => 'API地址不能为空']);
        $this->assertSame(0, Channel::count());
    }

    public function testgemini供应商协议留空推断为gemini(): void
    {
        $this->loginAsAdmin();

        $response = $this->postJson('/admin/cmspro/aiproxy/api/channels', $this->kiloPayload([
            'provider' => 'gemini',
            'api_base' => 'https://generativelanguage.googleapis.com/v1beta',
        ]));

        $response->assertOk()->assertJson(['code' => 0]);
        $channel = Channel::where('name', 'Kilo')->first();
        $this->assertSame('gemini', $channel->upstream_protocol, 'gemini 供应商留空协议应推断为 gemini');
    }

    public function test显式协议不被推断覆盖(): void
    {
        $this->loginAsAdmin();

        // custom 供应商 + 显式 anthropic 协议（如第三方 Anthropic 兼容网关）
        $response = $this->postJson('/admin/cmspro/aiproxy/api/channels', $this->kiloPayload([
            'upstream_protocol' => 'anthropic',
        ]));

        $response->assertOk()->assertJson(['code' => 0]);
        $channel = Channel::where('name', 'Kilo')->first();
        $this->assertSame('anthropic', $channel->upstream_protocol, '显式指定的协议应原样保留');
    }

    public function test更新时协议传空按原供应商推断(): void
    {
        $channel = Channel::create([
            'name' => '原有渠道',
            'provider' => 'gemini',
            'upstream_protocol' => 'gemini',
            'api_base' => 'https://example.com/v1',
            'api_key' => 'sk-old',
            'models' => [],
            'priority' => 100,
            'status' => Channel::STATUS_DISABLED,
            'group_name' => 'default',
        ]);
        $this->loginAsAdmin();

        $response = $this->putJson("/admin/cmspro/aiproxy/api/channels/{$channel->id}", [
            'upstream_protocol' => '',
            'remark' => null,
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $channel->refresh();
        $this->assertSame('gemini', $channel->upstream_protocol, '更新协议留空应按原供应商推断回 gemini');
        $this->assertSame('', $channel->remark, 'remark null 应回落为空字符串');
    }

    public function test更新时名称传空被拦截(): void
    {
        $channel = Channel::create([
            'name' => '原有渠道',
            'provider' => 'custom',
            'upstream_protocol' => 'openai_compatible',
            'api_base' => 'https://example.com/v1',
            'api_key' => 'sk-old',
            'models' => [],
            'priority' => 100,
            'status' => Channel::STATUS_DISABLED,
            'group_name' => 'default',
        ]);
        $this->loginAsAdmin();

        $response = $this->putJson("/admin/cmspro/aiproxy/api/channels/{$channel->id}", ['name' => '']);

        $response->assertOk()->assertJson(['code' => 40001, 'message' => '渠道名称不能为空']);
        $this->assertSame('原有渠道', $channel->refresh()->name, '校验失败不应改动原记录');
    }
}

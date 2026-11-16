<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Adapters\ClineAdapter;
use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Services\ProtocolResolverService;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\DB;

/**
 * Cline 供应商适配测试
 *
 * 背景：Cline API（api.cline.bot）基于 OpenAI 兼容协议，但存在三点差异：
 * 1. 缺少产品标识头（X-CLIENT-TYPE 等）时受限模型返回 403
 *    "only available via Cline product surfaces"（如 deepseek/deepseek-v4-flash）
 * 2. 无标准 /models 端点（404），模型列表在 /ai/cline/recommended-models，
 *    响应为 recommended/free/clinePass 分组结构
 * 3. 非流式响应外层包 {"data": {...}, "success": true}，需解包
 *
 * 实测证据（2026-08-16，sk_ key）：
 * - 裸调 /chat/completions + deepseek-v4-flash → 403
 * - 附加产品标识头后同请求 → 200
 */
class ClineAdapterTest extends AiproxyTestCase
{
    /** 分发：provider=cline 解析为 cline 协议，显式 upstream_protocol 也不覆盖 */
    public function testCline供应商优先解析为Cline协议(): void
    {
        $channel = $this->createClineChannel();

        $code = (new ProtocolResolverService())->resolveUpstreamProtocolCode($channel);

        $this->assertSame('cline', $code, 'provider=cline 应最优先分发到 ClineAdapter');
    }

    /** 分发：makeUpstreamProtocol 返回 ClineAdapter 实例 */
    public function testCline供应商创建ClineAdapter实例(): void
    {
        $channel = $this->createClineChannel();

        $adapter = (new ProtocolResolverService())->makeUpstreamProtocol($channel);

        $this->assertInstanceOf(ClineAdapter::class, $adapter);
    }

    /** 分发：显式设置 upstream_protocol=openai_compatible 仍走 ClineAdapter（产品标识头不可缺） */
    public function test显式协议不覆盖Cline分发(): void
    {
        $channel = $this->createClineChannel();
        Channel::where('id', $channel->id)->update(['upstream_protocol' => 'openai_compatible']);
        $channel->refresh();

        $code = (new ProtocolResolverService())->resolveUpstreamProtocolCode($channel);

        $this->assertSame('cline', $code, 'Cline 渠道即使显式标注 openai_compatible 也必须走 ClineAdapter');
    }

    /** 回归：非 Cline 供应商分发不受影响 */
    public function test非Cline供应商分发不变(): void
    {
        $channel = $this->createClineChannel();
        Channel::where('id', $channel->id)->update(['provider' => 'openrouter']);
        $channel->refresh();

        $code = (new ProtocolResolverService())->resolveUpstreamProtocolCode($channel);

        $this->assertSame('openai_compatible', $code);
    }

    /** 请求头：ClineAdapter 自带 Cline 产品标识头（403 修复核心） */
    public function testClineAdapter携带产品标识头(): void
    {
        $channel = $this->createClineChannel();
        $adapter = new ClineAdapter($channel);

        $method = new \ReflectionMethod($adapter, 'extraHeaders');
        $method->setAccessible(true);
        $headers = $method->invoke($adapter);

        $this->assertSame('cline-sdk', $headers['X-CLIENT-TYPE'] ?? null, 'X-CLIENT-TYPE 必须为 cline-sdk，否则受限模型 403');
        $this->assertArrayHasKey('X-CLIENT-VERSION', $headers);
        $this->assertArrayHasKey('X-PLATFORM', $headers);
        $this->assertArrayHasKey('X-CORE-VERSION', $headers);
    }

    /** 请求头：渠道 headers_config 可覆盖默认产品标识头（如升级版本号） */
    public function test渠道自定义Header可覆盖默认标识头(): void
    {
        $channel = $this->createClineChannel();
        Channel::where('id', $channel->id)->update([
            'headers_config' => ['X-CLIENT-VERSION' => '9.9.9'],
        ]);
        $channel->refresh();

        // 反射调用 createClient 拿最终请求头配置
        $adapter = new ClineAdapter($channel);
        $method = new \ReflectionMethod($adapter, 'createClient');
        $method->setAccessible(true);
        $client = $method->invoke($adapter);

        $config = $client->getConfig();
        $headers = $config['headers'] ?? [];

        $this->assertSame('cline-sdk', $headers['X-CLIENT-TYPE'] ?? null, '默认标识头保留');
        $this->assertSame('9.9.9', $headers['X-CLIENT-VERSION'] ?? null, '渠道 headers_config 应覆盖默认版本号');
    }

    /** 解析：非流式响应解包 data 外层为标准 OpenAI 结构 */
    public function test非流式响应解包data外层(): void
    {
        $adapter = new ClineAdapter($this->createClineChannel());

        $wrapped = [
            'data' => [
                'id' => 'gen-123',
                'model' => 'deepseek/deepseek-v4-flash',
                'choices' => [
                    ['message' => ['role' => 'assistant', 'content' => 'hi'], 'finish_reason' => 'stop'],
                ],
                'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 2],
            ],
            'success' => true,
        ];

        $result = $adapter->unwrapResponse($wrapped);

        $this->assertSame('gen-123', $result['id']);
        $this->assertSame('deepseek/deepseek-v4-flash', $result['model']);
        $this->assertSame('hi', $result['choices'][0]['message']['content']);
        $this->assertArrayNotHasKey('success', $result, '解包后不应残留 Cline 外层字段');
    }

    /** 解析：已是标准结构的响应原样返回（健壮性） */
    public function test标准结构响应原样返回(): void
    {
        $adapter = new ClineAdapter($this->createClineChannel());

        $standard = [
            'id' => 'chatcmpl-1',
            'choices' => [['message' => ['content' => 'ok']]],
        ];

        $this->assertSame($standard, $adapter->unwrapResponse($standard));
    }

    /** 解析：模型列表分组响应解析（实测样本精简版） */
    public function test模型列表分组响应解析(): void
    {
        $adapter = new ClineAdapter($this->createClineChannel());

        $response = [
            'recommended' => [
                ['id' => 'anthropic/claude-opus-5', 'name' => 'claude-opus-5'],
            ],
            'free' => [
                ['id' => 'deepseek/deepseek-v4-flash', 'name' => 'deepseek-v4-flash'],
                ['id' => 'poolside/laguna-s-2.1:free', 'name' => 'laguna-s-2.1:free'],
            ],
            'clinePass' => [
                ['id' => 'cline-pass/glm-5.3', 'name' => 'glm-5.3'],
            ],
            'clineCloud' => [],
        ];

        $models = $adapter->parseModelsResponse($response);

        $this->assertCount(4, $models);
        $this->assertSame('deepseek/deepseek-v4-flash', $models[1]['name']);
        $this->assertSame('free', $models[1]['type'], '分组名应写入 type 字段便于区分免费/付费');
        $this->assertSame('recommended', $models[0]['type']);
        $this->assertSame('clinePass', $models[3]['type']);
    }

    /** 解析：脏数据（缺 id / 非数组项）跳过不报错 */
    public function test模型列表脏数据跳过(): void
    {
        $adapter = new ClineAdapter($this->createClineChannel());

        $models = $adapter->parseModelsResponse([
            'free' => [
                ['name' => 'no-id-model'],          // 缺 id，跳过
                'dirty-string-item',                 // 非数组，跳过
                ['id' => 'nvidia/nemotron-3.5-lightning'],
            ],
        ]);

        $this->assertCount(1, $models);
        $this->assertSame('nvidia/nemotron-3.5-lightning', $models[0]['name']);
    }

    /** 接口测试页：cline 协议对话请求携带产品标识头（403 修复） */
    public function test测试页cline对话请求携带标识头(): void
    {
        $controller = new \App\Apps\CmsproAiproxy\Controllers\Admin\SettingsController();

        $method = new \ReflectionMethod($controller, 'buildTestRequest');
        $method->setAccessible(true);
        [$url, $headers, $body] = $method->invoke($controller, [
            'protocol' => 'cline',
            'base_url' => 'https://api.cline.bot/api/v1',
            'api_key'  => 'sk-test',
            'model'    => 'deepseek/deepseek-v4-flash',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ]);

        $this->assertSame('https://api.cline.bot/api/v1/chat/completions', $url);
        $this->assertSame('cline-sdk', $headers['X-CLIENT-TYPE'] ?? null, '测试页 cline 对话必须带产品标识头');
        $this->assertSame('Bearer sk-test', $headers['Authorization'] ?? null);
        $this->assertSame('deepseek/deepseek-v4-flash', $body['model']);
    }

    /** 接口测试页：openai 协议选推理强度时随请求体下发，关闭（默认）时不下发 */
    public function test测试页openai协议下发推理强度(): void
    {
        $controller = new \App\Apps\CmsproAiproxy\Controllers\Admin\SettingsController();

        $method = new \ReflectionMethod($controller, 'buildTestRequest');
        $method->setAccessible(true);
        [, , $body] = $method->invoke($controller, [
            'protocol'         => 'openai',
            'base_url'         => 'https://api.example.com/v1',
            'api_key'          => 'sk-test',
            'model'            => 'gpt-5.6-terra',
            'messages'         => [['role' => 'user', 'content' => 'hi']],
            'reasoning_effort' => 'high',
        ]);
        $this->assertSame('high', $body['reasoning_effort'], '选定的推理强度应随请求体下发');

        [, , $body] = $method->invoke($controller, [
            'protocol' => 'openai',
            'base_url' => 'https://api.example.com/v1',
            'api_key'  => 'sk-test',
            'model'    => 'gpt-5.6-terra',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ]);
        $this->assertArrayNotHasKey('reasoning_effort', $body, '关闭（默认）时不下发推理强度');
    }

    /** 接口测试页：cline 协议模型列表走 recommended-models 端点并带标识头 */
    public function test测试页cline模型列表端点正确(): void
    {
        $controller = new \App\Apps\CmsproAiproxy\Controllers\Admin\SettingsController();

        $method = new \ReflectionMethod($controller, 'buildModelsRequest');
        $method->setAccessible(true);
        [$url, $headers] = $method->invoke($controller, 'cline', 'https://api.cline.bot/api/v1', 'sk-test');

        $this->assertSame('https://api.cline.bot/api/v1/ai/cline/recommended-models', $url, 'Cline 无 /models 端点，须走 recommended-models');
        $this->assertSame('cline-sdk', $headers['X-CLIENT-TYPE'] ?? null);
    }

    /** 接口测试页：cline 协议分组模型列表解析 */
    public function test测试页cline分组模型解析(): void
    {
        $controller = new \App\Apps\CmsproAiproxy\Controllers\Admin\SettingsController();

        $method = new \ReflectionMethod($controller, 'parseModelsResponse');
        $method->setAccessible(true);
        $models = $method->invoke($controller, 'cline', json_encode([
            'free' => [['id' => 'deepseek/deepseek-v4-flash', 'name' => 'deepseek-v4-flash']],
            'clinePass' => [['id' => 'cline-pass/glm-5.3']],
        ]));

        $this->assertCount(2, $models);
        $this->assertSame('deepseek/deepseek-v4-flash', $models[0]['id']);
        $this->assertSame('free', $models[0]['type']);
    }

    /** 端到端：Cline 渠道请求经 ProxyService 分发实际发出（连接失败而非分发错误） */
    public function testCline渠道请求被实际分发(): void
    {
        $channel = $this->createClineChannel();
        Ability::create([
            'group_name' => 'default',
            'model' => 'test-model',
            'channel_id' => $channel->id,
            'enabled' => 1,
            'priority' => 0,
            'weight' => 0,
        ]);

        $response = app(ProxyService::class)->chatCompletions([
            'model' => 'test-model',
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ], '127.0.0.1');

        // 上游 127.0.0.1:1 连接拒绝，最终 503 属预期
        $this->assertSame(503, $response->getStatusCode());

        // 关键断言：请求被 ClineAdapter 实际尝试（有日志），而非分发/预检阶段被跳过
        $attempted = DB::table('app_cmspro_aiproxy_logs')
            ->where('channel_id', $channel->id)
            ->count();
        $this->assertSame(1, $attempted, 'Cline 渠道应被实际分发尝试并记录日志');
    }

    private function createClineChannel(): Channel
    {
        return Channel::create([
            'name' => 'Cline测试渠道',
            'provider' => 'cline',
            'api_base' => 'http://127.0.0.1:1/api/v1',
            'api_key' => 'sk-test-cline-key',
            'is_multi_key' => 0,
            'status' => 1,
            'group_name' => 'default',
            'timeout' => 3,
        ]);
    }
}

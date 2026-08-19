<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Adapters\BaseAdapter;
use App\Apps\CmsproAiproxy\Adapters\OpenAICompatibleAdapter;
use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalStreamEvent;
use App\Apps\CmsproAiproxy\Support\Canonical\StreamFormatter;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;

/**
 * 流式错误处理测试（对齐宝塔"API 无有效返回抛异常"防护思路）
 *
 * 覆盖四项修复：
 * 1. Adapter 识别流内 error 抛异常 → 降级链换渠道（而非透传空流导致客户端 4028 解码错误）
 * 2. 空流检测：流结束无任何 delta 内容时抛异常触发降级
 * 3. 续接重构：finish_reason=length 时不发 finish chunk 和 [DONE]，续接流结束后统一收尾
 * 4. 错误 chunk 补全 OpenAI 格式结构（id/object/created/model/choices + error）
 *
 * 上游 HTTP 通过匿名类覆写 createClient() 注入 Guzzle MockHandler 伪造 SSE 响应；
 * ProxyService 层通过匿名类覆写 createAdapter() 注入伪造 Adapter，验证降级与续接行为。
 */
class StreamErrorHandlingTest extends AiproxyTestCase
{
    // ===== 修复1：Adapter 识别流内 error 抛异常 =====

    /** 流内 error 为首事件时，异常在 rewind() 阶段抛出，被降级循环捕获换渠道 */
    public function test流内error首事件在rewind阶段抛异常(): void
    {
        $adapter = $this->makeMockAdapter(
            $this->createChannel('渠道A'),
            'data: {"error":{"message":"model offline","code":"model_not_found"}}' . "\n\n"
        );

        $generator = $adapter->chatCompletionsStream($this->streamParams());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('上游流内错误');
        $generator->rewind();
    }

    /** 流内 error 出现在部分内容之后：已产出 delta 事件，迭代到 error 时抛异常 */
    public function test流内error中途出现时迭代抛异常(): void
    {
        $adapter = $this->makeMockAdapter(
            $this->createChannel('渠道A'),
            'data: {"id":"chatcmpl-1","model":"glm-5.2","choices":[{"index":0,"delta":{"content":"部分内容"}}]}' . "\n\n"
            . 'data: {"error":{"message":"content filter triggered"}}' . "\n\n"
        );

        $generator = $adapter->chatCompletionsStream($this->streamParams());
        $eventTypes = [];
        try {
            foreach ($generator as $event) {
                $eventTypes[] = $event->type;
            }
            $this->fail('流内 error 必须抛异常，禁止静默跳过');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('上游流内错误', $e->getMessage());
            $this->assertStringContainsString('content filter', $e->getMessage());
        }
        // error 前的 delta 已正常产出
        $this->assertContains('delta_text', $eventTypes);
    }

    /** 流内 error 消息为空时兜底输出 unknown，不抛空消息异常 */
    public function test流内error消息缺失时兜底unknown(): void
    {
        $adapter = $this->makeMockAdapter(
            $this->createChannel('渠道A'),
            'data: {"error":{"code":500}}' . "\n\n"
        );

        $generator = $adapter->chatCompletionsStream($this->streamParams());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('unknown');
        $generator->rewind();
    }

    /** Anthropic 协议流内 error 事件同样抛异常（原为 yield error 事件仅透传不降级） */
    public function testAnthropic流内error事件抛异常(): void
    {
        $channel = $this->createChannel('渠道A');
        Channel::where('id', $channel->id)->update(['upstream_protocol' => 'anthropic']);
        $channel->refresh();

        $adapter = new class($channel) extends \App\Apps\CmsproAiproxy\Adapters\AnthropicAdapter {
            protected function createAnthropicClient(array $options = []): \GuzzleHttp\Client
            {
                $mock = new \GuzzleHttp\Handler\MockHandler([
                    new Response(200, ['Content-Type' => 'text/event-stream'],
                        "event: error\n" . 'data: {"type":"error","error":{"type":"overloaded_error","message":"Overloaded"}}' . "\n\n"),
                ]);
                return new \GuzzleHttp\Client(['handler' => $mock]);
            }
        };

        $generator = $adapter->chatCompletionsStream($this->streamParams());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('上游流内错误');
        $generator->rewind();
    }

    // ===== 修复2：空流检测抛异常 =====

    /** 完全空流（响应体为空，无任何 yield）：Generator 主体在 rewind() 阶段执行到空流检测并抛异常 */
    public function test完全空流在rewind阶段抛异常(): void
    {
        $adapter = $this->makeMockAdapter($this->createChannel('渠道A'), '');

        $generator = $adapter->chatCompletionsStream($this->streamParams());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('上游空流');
        $generator->rewind();
    }

    /** 非 SSE 格式错误响应（如纯 JSON 错误体，无 data: 前缀）：同样判定为空流抛异常 */
    public function test非SSE格式响应判定为空流抛异常(): void
    {
        $adapter = $this->makeMockAdapter(
            $this->createChannel('渠道A'),
            '{"error":{"message":"model not found"}}'
        );

        $generator = $adapter->chatCompletionsStream($this->streamParams());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('上游空流');
        $generator->rewind();
    }

    /** 有 message_start 但无任何 delta 且无 [DONE]：EOF 补发 messageEnd 后迭代抛空流异常 */
    public function test有start无delta的流迭代抛空流异常(): void
    {
        $adapter = $this->makeMockAdapter(
            $this->createChannel('渠道A'),
            'data: {"id":"chatcmpl-1","model":"glm-5.2","choices":[{"index":0,"delta":{"role":"assistant"}}]}' . "\n\n"
        );

        $generator = $adapter->chatCompletionsStream($this->streamParams());
        $eventTypes = [];
        try {
            foreach ($generator as $event) {
                $eventTypes[] = $event->type;
            }
            $this->fail('无 delta 的流结束后必须抛空流异常');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('上游空流', $e->getMessage());
        }
        // messageStart 已产出，messageEnd 由 EOF 兜底补发
        $this->assertSame(['message_start', 'message_end'], $eventTypes);
    }

    /** 正常流（有 delta + [DONE]）不抛异常，事件序列完整（回归保护） */
    public function test正常流不抛异常且事件序列完整(): void
    {
        $adapter = $this->makeMockAdapter(
            $this->createChannel('渠道A'),
            'data: {"id":"chatcmpl-1","model":"glm-5.2","choices":[{"index":0,"delta":{"role":"assistant","content":""}}]}' . "\n\n"
            . 'data: {"id":"chatcmpl-1","model":"glm-5.2","choices":[{"index":0,"delta":{"content":"你好"}}]}' . "\n\n"
            . 'data: {"id":"chatcmpl-1","model":"glm-5.2","choices":[{"index":0,"delta":{},"finish_reason":"stop"}]}' . "\n\n"
            . 'data: [DONE]' . "\n\n"
        );

        $generator = $adapter->chatCompletionsStream($this->streamParams());
        $events = [];
        foreach ($generator as $event) {
            $events[] = $event;
        }

        $this->assertSame(
            ['message_start', 'delta_text', 'message_end'],
            array_map(fn ($e) => $e->type, $events),
            '正常流应产出完整事件序列且不抛异常'
        );
        $this->assertSame('你好', $events[1]->data['content']);
        $this->assertSame('stop', $events[2]->data['finish_reason']);
    }

    /** 纯工具调用流（无文本 delta）不算空流，正常结束不抛异常 */
    public function test纯工具调用流不算空流(): void
    {
        $adapter = $this->makeMockAdapter(
            $this->createChannel('渠道A'),
            'data: {"id":"chatcmpl-1","model":"glm-5.2","choices":[{"index":0,"delta":{"tool_calls":[{"index":0,"id":"call_1","function":{"name":"get_weather","arguments":"{}"}}]}}]}' . "\n\n"
            . 'data: {"id":"chatcmpl-1","model":"glm-5.2","choices":[{"index":0,"delta":{},"finish_reason":"tool_calls"}]}' . "\n\n"
            . 'data: [DONE]' . "\n\n"
        );

        $generator = $adapter->chatCompletionsStream($this->streamParams());
        $eventTypes = [];
        foreach ($generator as $event) {
            $eventTypes[] = $event->type;
        }

        $this->assertContains('delta_tool_call', $eventTypes, '工具调用流是有效输出，不应被判为空流');
        $this->assertNotContains('error', $eventTypes);
    }

    // ===== 修复1+2：流内错误/空流触发渠道降级 =====

    /** 流内 error 抛异常后走降级链：渠道A 失败（rewind 阶段抛出）→ 渠道B 承接 */
    public function test流内error触发渠道降级(): void
    {
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');
        $this->createAbility($channelA->id, ['priority' => 10]);
        $this->createAbility($channelB->id, ['priority' => 0]);
        $this->createMapping($channelA->id, 'test-model');
        $this->createMapping($channelB->id, 'test-model');

        // 渠道A：流内 error 在 rewind 阶段抛出
        $adapterA = new class($channelA) extends OpenAICompatibleAdapter {
            public function chatCompletionsStream(array $params): \Generator
            {
                throw new \RuntimeException('上游流内错误: model offline');
                yield; // 使其成为 Generator 函数
            }
        };
        // 渠道B：正常流
        $adapterB = new class($channelB) extends OpenAICompatibleAdapter {
            public int $callCount = 0;
            public function chatCompletionsStream(array $params): \Generator
            {
                $this->callCount++;
                yield CanonicalStreamEvent::messageStart('chatcmpl-1', 'test-model');
                yield CanonicalStreamEvent::deltaText('来自渠道B的内容');
                yield CanonicalStreamEvent::messageEnd('stop');
            }
        };

        $service = $this->makeProxyServiceWithAdapters([$channelA->id => $adapterA, $channelB->id => $adapterB]);

        $response = $service->chatCompletions($this->streamParams(), '127.0.0.1');

        // 渠道B 承接请求（降级链生效，未透传渠道A的空流）
        $this->assertSame(1, $adapterB->callCount, '渠道A 流内 error 后应降级到渠道B');
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);

        // 渠道A 的失败被记录（流内 error 而非静默成功）
        $failedLogs = DB::table('app_cmspro_aiproxy_logs')
            ->where('channel_id', $channelA->id)
            ->where('status', 0)
            ->get();
        $this->assertNotEmpty($failedLogs, '流内 error 必须记录失败日志');
        $this->assertStringContainsString('上游流内错误', $failedLogs[0]->error_message);
    }

    /** 空流抛异常后走降级链：渠道A 空流（rewind 阶段抛出）→ 渠道B 承接 */
    public function test空流触发渠道降级(): void
    {
        $channelA = $this->createChannel('渠道A');
        $channelB = $this->createChannel('渠道B');
        $this->createAbility($channelA->id, ['priority' => 10]);
        $this->createAbility($channelB->id, ['priority' => 0]);
        $this->createMapping($channelA->id, 'test-model');
        $this->createMapping($channelB->id, 'test-model');

        // 渠道A：空流在 rewind 阶段抛出（完全空响应体场景）
        $adapterA = new class($channelA) extends OpenAICompatibleAdapter {
            public function chatCompletionsStream(array $params): \Generator
            {
                throw new \RuntimeException('上游空流：流结束无任何 delta 内容');
                yield;
            }
        };
        $adapterB = new class($channelB) extends OpenAICompatibleAdapter {
            public int $callCount = 0;
            public function chatCompletionsStream(array $params): \Generator
            {
                $this->callCount++;
                yield CanonicalStreamEvent::messageStart('chatcmpl-1', 'test-model');
                yield CanonicalStreamEvent::deltaText('来自渠道B的内容');
                yield CanonicalStreamEvent::messageEnd('stop');
            }
        };

        $service = $this->makeProxyServiceWithAdapters([$channelA->id => $adapterA, $channelB->id => $adapterB]);

        $response = $service->chatCompletions($this->streamParams(), '127.0.0.1');

        $this->assertSame(1, $adapterB->callCount, '渠道A 空流后应降级到渠道B');
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);

        $failedLogs = DB::table('app_cmspro_aiproxy_logs')
            ->where('channel_id', $channelA->id)
            ->where('status', 0)
            ->get();
        $this->assertNotEmpty($failedLogs, '空流必须记录失败日志（原实现记录为成功 status=1）');
        $this->assertStringContainsString('上游空流', $failedLogs[0]->error_message);
    }

    // ===== 修复3：续接重构 =====

    /**
     * finish_reason=length 时自动续接：
     * - 续接请求 messages 末尾追加 已输出内容(assistant) + "继续"(user)
     * - 第一段流的消息内容基于 deltaText 事件累积（修复 data key bug：原读 'text' 恒为空导致续接永不触发）
     */
    public function testLength截断时自动续接且续接参数正确(): void
    {
        $channel = $this->createChannel('渠道A');
        $this->createAbility($channel->id);
        $this->createMapping($channel->id, 'test-model');

        // 第1次请求：length 截断；第2次（续接）请求：正常结束
        $adapter = new class($channel) extends OpenAICompatibleAdapter {
            public array $receivedParams = [];
            public function chatCompletionsStream(array $params): \Generator
            {
                $this->receivedParams[] = $params;
                yield CanonicalStreamEvent::messageStart('chatcmpl-1', 'test-model');
                if (count($this->receivedParams) === 1) {
                    yield CanonicalStreamEvent::deltaText('第一段输出');
                    yield CanonicalStreamEvent::messageEnd('length');
                } else {
                    yield CanonicalStreamEvent::deltaText('第二段输出');
                    yield CanonicalStreamEvent::messageEnd('stop');
                }
            }
        };

        $service = $this->makeProxyServiceWithAdapters([$channel->id => $adapter]);

        $response = $service->chatCompletions($this->streamParams(), '127.0.0.1');
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);

        // 续接逻辑在流式闭包内，必须执行闭包才触发：
        // 预开一层缓冲供闭包内部缓冲清理消耗，再补层保持 PHPUnit 层级计数平衡（消除 risky）
        $obBefore = ob_get_level();
        ob_start();
        $response->sendContent();
        while (ob_get_level() < $obBefore) {
            ob_start();
        }
        while (ob_get_level() > $obBefore) {
            @ob_end_clean();
        }

        $this->assertCount(2, $adapter->receivedParams, 'length 截断后应自动发起一次续接请求');

        $continuationParams = $adapter->receivedParams[1];
        $messages = $continuationParams['messages'];
        $this->assertCount(3, $messages, '续接请求 = 原始1条 + assistant已输出内容 + user继续');

        $assistantMsg = $messages[1];
        $this->assertSame('assistant', $assistantMsg['role']);
        $this->assertSame('第一段输出', $assistantMsg['content_parts'][0]['text'] ?? '', '续接应携带已输出的 assistant 内容（deltaText 累积）');

        $continueMsg = $messages[2];
        $this->assertSame('user', $continueMsg['role']);
        $this->assertSame('继续', $continueMsg['content_parts'][0]['text'] ?? '');
    }

    // ===== 修复4：错误 chunk 补全 OpenAI 格式结构 =====

    /** 错误 chunk 必须包含 id/object/created/model/choices 完整结构 + error 字段 */
    public function test错误chunk补全OpenAI格式结构(): void
    {
        $formatter = new StreamFormatter();

        // 先输出 messageStart 使 formatter 记录 id/model（对齐真实流：错误发生在流中途）
        $startLines = [...$formatter->toOpenAI([CanonicalStreamEvent::messageStart('chatcmpl-abc', 'glm-5.2')])];
        $this->assertNotEmpty($startLines);

        $errorLines = [...$formatter->toOpenAI([CanonicalStreamEvent::error('上游连接中断', 503)])];

        $this->assertCount(2, $errorLines, '错误输出 = 错误 chunk + [DONE]');
        $this->assertSame("data: [DONE]\n\n", $errorLines[1]);

        $payload = json_decode(substr($errorLines[0], 6), true);
        $this->assertSame('chatcmpl-abc', $payload['id'], '错误 chunk 必须携带消息 id');
        $this->assertSame('chat.completion.chunk', $payload['object']);
        $this->assertSame('glm-5.2', $payload['model']);
        $this->assertArrayHasKey('created', $payload);
        $this->assertArrayHasKey('choices', $payload, '缺失 choices 结构是客户端 4028 解码错误的主因');
        $this->assertSame('stop', $payload['choices'][0]['finish_reason']);
        $this->assertIsArray($payload['choices'][0]['delta'], 'delta 必须是对象（空数组会被编码为 JSON 数组）');
        $this->assertSame('上游连接中断', $payload['error']['message']);
        $this->assertSame('proxy_error', $payload['error']['type']);
        $this->assertSame(503, $payload['error']['code']);
    }

    /** formatter 无前置 messageStart 时错误 chunk 仍可输出（id/model 为空串兜底，不崩） */
    public function test无前置start时错误chunk兜底输出(): void
    {
        $formatter = new StreamFormatter();

        $errorLines = [...$formatter->toOpenAI([CanonicalStreamEvent::error('boom', 503)])];

        $payload = json_decode(substr($errorLines[0], 6), true);
        $this->assertSame('', $payload['id']);
        $this->assertArrayHasKey('choices', $payload);
        $this->assertSame('boom', $payload['error']['message']);
    }

    // ---------- 数据构造与工具 ----------

    /**
     * 构造注入 MockHandler 的 OpenAI 兼容 Adapter（伪造上游 SSE 响应体）
     */
    protected function makeMockAdapter(Channel $channel, string $sseBody): OpenAICompatibleAdapter
    {
        return new class($channel, $sseBody) extends OpenAICompatibleAdapter {
            public function __construct(Channel $channel, private string $sseBody)
            {
                parent::__construct($channel);
            }

            protected function createClient(array $options = []): \GuzzleHttp\Client
            {
                $mock = new \GuzzleHttp\Handler\MockHandler([
                    new Response(200, ['Content-Type' => 'text/event-stream'], $this->sseBody),
                ]);
                return new \GuzzleHttp\Client(['handler' => $mock]);
            }
        };
    }

    /**
     * 构造覆写 createAdapter 的 ProxyService（按渠道ID注入伪造 Adapter）
     */
    protected function makeProxyServiceWithAdapters(array $adaptersByChannelId): ProxyService
    {
        return new class($adaptersByChannelId) extends ProxyService {
            public function __construct(private array $adaptersByChannelId)
            {
            }

            protected function createAdapter(Channel $channel): BaseAdapter
            {
                return $this->adaptersByChannelId[$channel->id] ?? new OpenAICompatibleAdapter($channel);
            }
        };
    }

    /**
     * 标准流式请求参数（内部规范格式：messages 含 content_parts）
     */
    protected function streamParams(): array
    {
        return [
            'model' => 'test-model',
            'stream' => true,
            'messages' => [
                ['role' => 'user', 'content_parts' => [['type' => 'text', 'text' => 'hi']]],
            ],
        ];
    }

    protected function createChannel(string $name): Channel
    {
        return Channel::create([
            'name' => $name,
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test',
            'status' => 1,
            'group_name' => 'default',
            'timeout' => 3,
        ]);
    }

    protected function createAbility(int $channelId, array $overrides = []): Ability
    {
        return Ability::create(array_merge([
            'group_name' => 'default',
            'model' => 'test-model',
            'channel_id' => $channelId,
            'enabled' => 1,
            'priority' => 0,
            'weight' => 0,
        ], $overrides));
    }

    protected function createMapping(int $channelId, string $actualModel): ModelMapping
    {
        return ModelMapping::create([
            'category_id' => 0,
            'channel_id' => $channelId,
            'actual_model' => $actualModel,
            'priority' => 0,
            'status' => 1,
        ]);
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\OutboundProtocols\AnthropicOutboundProtocol;
use App\Apps\CmsproAiproxy\OutboundProtocols\GeminiOutboundProtocol;
use App\Apps\CmsproAiproxy\OutboundProtocols\OpenAICompatibleOutboundProtocol;
use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalStreamEvent;
use App\Apps\CmsproAiproxy\Support\Canonical\StreamFormatter;
use Tests\TestCase;

class ProtocolRoundTripTest extends TestCase
{
    /**
     * OpenAI 出站：标准请求正确转 OpenAI payload
     */
    public function test_openai_outbound_converts_canonical_request()
    {
        $channel = $this->makeChannel('openai_compatible');
        $protocol = new OpenAICompatibleOutboundProtocol($channel);
        $canonical = $this->makeCanonicalRequest('gpt-4o');

        $payload = $protocol->buildPayload($canonical);

        $this->assertEquals('gpt-4o', $payload['model']);
        $this->assertCount(3, $payload['messages']); // system + user1 + user2
        $this->assertEquals('system', $payload['messages'][0]['role']);
        $this->assertEquals('user', $payload['messages'][1]['role']);
        $this->assertEquals(0.7, $payload['temperature']);
        $this->assertFalse($payload['stream']);
    }

    /**
     * OpenAI 出站：必须完整转发 tools/tool_choice，否则上游模型退化为输出 DSML/XML 标签
     */
    public function test_openai_outbound_forwards_tools_and_tool_choice()
    {
        $channel = $this->makeChannel('openai_compatible');
        $protocol = new OpenAICompatibleOutboundProtocol($channel);

        $tools = [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_weather',
                    'description' => '获取天气',
                    'parameters' => ['type' => 'object', 'properties' => []],
                ],
            ],
        ];

        $canonical = $this->makeCanonicalRequest('gpt-4o');
        $canonical['tools'] = $tools;
        $canonical['tool_choice'] = 'auto';

        $payload = $protocol->buildPayload($canonical);

        $this->assertSame($tools, $payload['tools']);
        $this->assertSame('auto', $payload['tool_choice']);
    }

    /**
     * Anthropic 出站：必须完整转发 tools/tool_choice，否则模型退化为输出 XML 标签
     */
    public function test_anthropic_outbound_forwards_tools_and_tool_choice()
    {
        $channel = $this->makeChannel('anthropic');
        $protocol = new AnthropicOutboundProtocol($channel);

        $tools = [
            [
                'name' => 'get_weather',
                'description' => '获取天气',
                'input_schema' => ['type' => 'object', 'properties' => []],
            ],
        ];

        $canonical = $this->makeCanonicalRequest('claude-3-opus-20240229');
        $canonical['tools'] = $tools;
        $canonical['tool_choice'] = ['type' => 'auto'];

        $payload = $protocol->buildPayload($canonical);

        $this->assertSame($tools, $payload['tools']);
        $this->assertSame(['type' => 'auto'], $payload['tool_choice']);
    }

    /**
     * Gemini 出站：标准请求正确转 Gemini contents
     */
    public function test_gemini_outbound_converts_canonical_request()
    {
        $channel = $this->makeChannel('gemini');
        $protocol = new GeminiOutboundProtocol($channel);
        $canonical = $this->makeCanonicalRequest('gemini-pro');

        $payload = $protocol->buildPayload($canonical);

        $this->assertCount(2, $payload['contents']);
        $this->assertEquals('user', $payload['contents'][0]['role']);
        $this->assertNotEmpty($payload['systemInstruction']['parts']);
        $this->assertEquals(0.7, $payload['generationConfig']['temperature']);
    }

    /**
     * Anthropic 出站：标准请求正确转 Anthropic Messages
     */
    public function test_anthropic_outbound_converts_canonical_request()
    {
        $channel = $this->makeChannel('anthropic');
        $protocol = new AnthropicOutboundProtocol($channel);
        $canonical = $this->makeCanonicalRequest('claude-3-opus-20240229');

        $payload = $protocol->buildPayload($canonical);

        $this->assertEquals('claude-3-opus-20240229', $payload['model']);
        $this->assertArrayHasKey('system', $payload);
        $this->assertCount(2, $payload['messages']);
        $this->assertEquals(0.7, $payload['temperature']);
    }

    /**
     * 流式格式化：统一事件 → OpenAI SSE
     */
    public function test_stream_formatter_openai()
    {
        $formatter = new StreamFormatter();
        $events = [
            CanonicalStreamEvent::messageStart('test-id', 'gpt-4o'),
            CanonicalStreamEvent::deltaText('Hello'),
            CanonicalStreamEvent::deltaText(' World'),
            CanonicalStreamEvent::messageEnd('stop'),
        ];

        $lines = iterator_to_array($formatter->toOpenAI($events));

        // OpenAI 协议：role chunk + delta chunks + finish_reason chunk + [DONE]
        $this->assertCount(5, $lines);
        $this->assertStringContainsString('"role":"assistant"', $lines[0]);
        $this->assertStringContainsString('Hello', $lines[1]);
        $this->assertStringContainsString('World', $lines[2]);
        $this->assertStringContainsString('"finish_reason":"stop"', $lines[3]);
        $this->assertEquals("data: [DONE]\n\n", $lines[4]);
    }

    /**
     * 流式格式化：统一事件 → Gemini SSE
     */
    public function test_stream_formatter_gemini()
    {
        $formatter = new StreamFormatter();
        $events = [
            CanonicalStreamEvent::deltaText('你好'),
            CanonicalStreamEvent::messageEnd('stop'),
        ];

        $lines = iterator_to_array($formatter->toGemini($events));

        $this->assertCount(2, $lines);
        $this->assertStringContainsString('"candidates"', $lines[0]);
        $this->assertStringContainsString('你好', $lines[0]);
        $this->assertStringContainsString('"finishReason"', $lines[1]);
    }

    /**
     * 流式格式化：统一事件 → Anthropic 事件流
     */
    public function test_stream_formatter_anthropic()
    {
        $formatter = new StreamFormatter();
        $events = [
            CanonicalStreamEvent::messageStart('msg-1', 'claude-3'),
            CanonicalStreamEvent::deltaText('Hello'),
            CanonicalStreamEvent::messageEnd('end_turn'),
        ];

        $lines = iterator_to_array($formatter->toAnthropic($events));

        $this->assertCount(3, $lines);
        $this->assertStringContainsString('event: message_start', $lines[0]);
        $this->assertStringContainsString('event: content_block_delta', $lines[1]);
        $this->assertStringContainsString('event: message_stop', $lines[2]);
    }

    /**
     * 流式错误格式化
     */
    public function test_stream_formatter_error()
    {
        $formatter = new StreamFormatter();
        $events = [
            CanonicalStreamEvent::error('上游服务不可用', 503),
        ];

        // OpenAI error format
        $lines = iterator_to_array($formatter->toOpenAI($events));
        $this->assertStringContainsString('"error"', $lines[0]);
        $this->assertStringContainsString('503', $lines[0]);

        // Anthropic error format
        $lines = iterator_to_array($formatter->toAnthropic($events));
        $this->assertStringContainsString('event: error', $lines[0]);
    }

    /**
     * 工具调用消息往返：入站→canonical→出站必须保留 tool_calls / tool_call_id / name
     * 缺失 tool_call_id 会被上游严格校验拒绝（400 missing field `tool_call_id`）
     */
    public function test_tool_call_messages_round_trip_preserved()
    {
        $builder = new \App\Apps\CmsproAiproxy\Support\Canonical\CanonicalRequestBuilder();

        $payload = [
            'model' => 'gpt-4o',
            'messages' => [
                ['role' => 'user', 'content' => '北京天气怎么样'],
                [
                    'role' => 'assistant',
                    'content' => null,
                    'tool_calls' => [
                        [
                            'id' => 'call_abc123',
                            'type' => 'function',
                            'function' => ['name' => 'get_weather', 'arguments' => '{"city":"北京"}'],
                        ],
                    ],
                ],
                ['role' => 'tool', 'tool_call_id' => 'call_abc123', 'name' => 'get_weather', 'content' => '晴，25度'],
            ],
        ];

        $canonical = $builder->fromOpenAI($payload);

        $channel = $this->makeChannel('openai_compatible');
        $protocol = new OpenAICompatibleOutboundProtocol($channel);
        $out = $protocol->buildPayload($canonical);

        $msgs = $out['messages'];
        $this->assertCount(3, $msgs);

        // assistant 消息保留 tool_calls
        $this->assertSame('assistant', $msgs[1]['role']);
        $this->assertSame('call_abc123', $msgs[1]['tool_calls'][0]['id']);
        $this->assertSame('get_weather', $msgs[1]['tool_calls'][0]['function']['name']);
        $this->assertSame('{"city":"北京"}', $msgs[1]['tool_calls'][0]['function']['arguments']);

        // tool 消息保留 tool_call_id 和 name
        $this->assertSame('tool', $msgs[2]['role']);
        $this->assertSame('call_abc123', $msgs[2]['tool_call_id']);
        $this->assertSame('get_weather', $msgs[2]['name']);
        $this->assertSame('晴，25度', $msgs[2]['content']);
    }

    protected function makeCanonicalRequest(string $model): array
    {
        return [
            'operation' => 'chat',
            'client_protocol' => 'openai.chat_completions',
            'model' => $model,
            'actual_model' => $model,
            'system' => '你是一个助手',
            'messages' => [
                [
                    'role' => 'user',
                    'content_parts' => [['type' => 'text', 'text' => 'hello']],
                ],
                [
                    'role' => 'user',
                    'content_parts' => [['type' => 'text', 'text' => 'how are you']],
                ],
            ],
            'temperature' => 0.7,
            'max_tokens' => 4096,
            'stream' => false,
        ];
    }

    protected function makeChannel(string $protocol): \App\Apps\CmsproAiproxy\Models\Channel
    {
        $channel = new \App\Apps\CmsproAiproxy\Models\Channel([
            'name' => 'test-channel',
            'provider' => 'test',
            'upstream_protocol' => $protocol,
            'api_base' => 'https://test.api.example.com',
            'api_key' => 'test-key',
        ]);
        $channel->id = 1;

        return $channel;
    }
}

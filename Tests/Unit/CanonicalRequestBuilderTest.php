<?php

namespace App\Apps\CmsproAiproxy\Tests\Unit;

use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalRequestBuilder;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Services\ProtocolResolverService;
use PHPUnit\Framework\TestCase;

class CanonicalRequestBuilderTest extends TestCase
{
    public function test_build_from_openai_payload_normalizes_messages_and_stream_flag(): void
    {
        $builder = new CanonicalRequestBuilder();

        $result = $builder->fromOpenAI([
            'model' => 'gpt-4o-mini',
            'messages' => [
                ['role' => 'system', 'content' => '你是助手'],
                ['role' => 'user', 'content' => '你好'],
            ],
            'temperature' => 0.7,
            'stream' => true,
        ]);

        $this->assertSame('chat', $result['operation']);
        $this->assertSame('openai.chat_completions', $result['client_protocol']);
        $this->assertSame('gpt-4o-mini', $result['model']);
        $this->assertSame('你是助手', $result['system']);
        $this->assertTrue($result['stream']);
        $this->assertCount(1, $result['messages']);
        $this->assertSame('user', $result['messages'][0]['role']);
        $this->assertSame('你好', $result['messages'][0]['content_parts'][0]['text']);
        $this->assertSame(0.7, $result['temperature']);
    }

    /**
     * 入站协议必须完整解析 tools/tool_choice 等标准 OpenAI 参数
     * 缺失 tools 转发会导致上游模型退化为在 content 中输出 DSML/XML 工具调用标签
     */
    public function test_from_openai_preserves_tools_and_tool_choice_and_other_params(): void
    {
        $builder = new CanonicalRequestBuilder();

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

        $result = $builder->fromOpenAI([
            'model' => 'gpt-4o',
            'messages' => [['role' => 'user', 'content' => '天气如何']],
            'tools' => $tools,
            'tool_choice' => 'auto',
            'max_tokens' => 1024,
            'top_p' => 0.9,
            'stop' => ['<end>'],
        ]);

        $this->assertSame($tools, $result['tools']);
        $this->assertSame('auto', $result['tool_choice']);
        $this->assertSame(1024, $result['max_tokens']);
        $this->assertSame(0.9, $result['top_p']);
        $this->assertSame(['<end>'], $result['stop']);
    }

    public function test_resolve_upstream_protocol_prefers_channel_upstream_protocol_field(): void
    {
        $service = new ProtocolResolverService();

        $channel = new Channel([
            'provider' => 'gemini',
            'upstream_protocol' => 'anthropic',
        ]);

        $this->assertSame('anthropic', $service->resolveUpstreamProtocolCode($channel));
    }

    public function test_resolve_upstream_protocol_falls_back_to_provider_mapping(): void
    {
        $service = new ProtocolResolverService();

        $geminiChannel = new Channel(['provider' => 'gemini']);
        $defaultChannel = new Channel(['provider' => 'dashscope']);

        $this->assertSame('gemini', $service->resolveUpstreamProtocolCode($geminiChannel));
        $this->assertSame('openai_compatible', $service->resolveUpstreamProtocolCode($defaultChannel));
    }
}

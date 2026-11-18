<?php

namespace App\Apps\CmsproAiproxy\Tests\Unit;

use App\Apps\CmsproAiproxy\InboundProtocols\GeminiGenerateContentInboundProtocol;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class GeminiGenerateContentInboundProtocolTest extends TestCase
{
    /**
     * 入站协议必须完整解析 tools/toolConfig 等参数
     * 缺失会导致同协议中转时 tools 丢失，模型退化为输出 XML 工具调用标签
     */
    public function test_parse_preserves_tools_tool_config_and_other_params(): void
    {
        $protocol = new GeminiGenerateContentInboundProtocol();

        $tools = [
            [
                'functionDeclarations' => [
                    [
                        'name' => 'get_weather',
                        'description' => '获取天气',
                        'parameters' => ['type' => 'object', 'properties' => []],
                    ],
                ],
            ],
        ];

        $toolConfig = [
            'functionCallingConfig' => ['mode' => 'AUTO'],
        ];

        $payload = [
            'model' => 'gemini-2.0-flash',
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => '天气如何']]],
            ],
            'tools' => $tools,
            'toolConfig' => $toolConfig,
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => 256,
                'topP' => 0.9,
                'stopSequences' => ['<end>'],
            ],
        ];

        $request = Request::create('/api/gemini/v1beta/models/gemini-2.0-flash:generateContent', 'POST', $payload);
        $result = $protocol->parse($request);

        $this->assertSame($tools, $result['tools']);
        $this->assertSame($toolConfig, $result['toolConfig']);
        $this->assertSame(0.9, $result['top_p']);
        $this->assertSame(['<end>'], $result['stop']);
    }

    /**
     * Gemini 流式请求通过 streamGenerateContent 端点标识
     * 入站协议必须正确识别并设置 stream=true，不能硬编码 false
     */
    public function test_parse_detects_stream_from_stream_generate_content_endpoint(): void
    {
        $protocol = new GeminiGenerateContentInboundProtocol();

        $payload = [
            'model' => 'gemini-2.0-flash',
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => '你好']]],
            ],
        ];

        $request = Request::create('/api/gemini/v1beta/models/gemini-2.0-flash:streamGenerateContent', 'POST', $payload);
        $result = $protocol->parse($request);

        $this->assertTrue($result['stream']);
    }

    /**
     * 非流式 generateContent 端点应设置 stream=false
     */
    public function test_parse_sets_stream_false_for_generate_content_endpoint(): void
    {
        $protocol = new GeminiGenerateContentInboundProtocol();

        $payload = [
            'model' => 'gemini-2.0-flash',
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => '你好']]],
            ],
        ];

        $request = Request::create('/api/gemini/v1beta/models/gemini-2.0-flash:generateContent', 'POST', $payload);
        $result = $protocol->parse($request);

        $this->assertFalse($result['stream']);
    }
}

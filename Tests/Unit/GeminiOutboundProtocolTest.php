<?php

namespace App\Apps\CmsproAiproxy\Tests\Unit;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\OutboundProtocols\GeminiOutboundProtocol;
use PHPUnit\Framework\TestCase;

class GeminiOutboundProtocolTest extends TestCase
{
    public function test_build_payload_converts_system_and_messages_to_gemini_shape(): void
    {
        $protocol = new GeminiOutboundProtocol(new Channel([
            'api_base' => 'https://generativelanguage.googleapis.com/v1beta',
        ]));

        $payload = $protocol->buildPayload([
            'model' => 'gemini-2.0-flash',
            'system' => '你是助手',
            'messages' => [[
                'role' => 'user',
                'content_parts' => [[
                    'type' => 'text',
                    'text' => '你好',
                ]],
            ]],
            'temperature' => 0.7,
            'max_tokens' => 256,
        ]);

        $this->assertSame('你是助手', $payload['systemInstruction']['parts'][0]['text']);
        $this->assertSame('user', $payload['contents'][0]['role']);
        $this->assertSame('你好', $payload['contents'][0]['parts'][0]['text']);
        $this->assertSame(0.7, $payload['generationConfig']['temperature']);
        $this->assertSame(256, $payload['generationConfig']['maxOutputTokens']);
    }

    /**
     * Gemini 出站：必须完整转发 tools/toolConfig，否则模型退化为输出 XML 标签
     */
    public function test_build_payload_forwards_tools_and_tool_config(): void
    {
        $protocol = new GeminiOutboundProtocol(new Channel([
            'api_base' => 'https://generativelanguage.googleapis.com/v1beta',
        ]));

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

        $payload = $protocol->buildPayload([
            'model' => 'gemini-2.0-flash',
            'messages' => [[
                'role' => 'user',
                'content_parts' => [['type' => 'text', 'text' => '天气如何']],
            ]],
            'tools' => $tools,
            'toolConfig' => $toolConfig,
            'top_p' => 0.9,
            'stop' => ['<end>'],
            'stream' => true,
        ]);

        $this->assertSame($tools, $payload['tools']);
        $this->assertSame($toolConfig, $payload['toolConfig']);
        $this->assertSame(0.9, $payload['generationConfig']['topP']);
        $this->assertSame(['<end>'], $payload['generationConfig']['stopSequences']);
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Tests\Unit;

use App\Apps\CmsproAiproxy\InboundProtocols\AnthropicMessagesInboundProtocol;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class AnthropicMessagesInboundProtocolTest extends TestCase
{
    /**
     * 入站协议必须完整解析 tools/tool_choice 等参数
     * 缺失会导致同协议中转时 tools 丢失，模型退化为输出 XML 工具调用标签
     */
    public function test_parse_preserves_tools_tool_choice_and_other_params(): void
    {
        $protocol = new AnthropicMessagesInboundProtocol();

        $tools = [
            [
                'name' => 'get_weather',
                'description' => '获取天气',
                'input_schema' => ['type' => 'object', 'properties' => []],
            ],
        ];

        $payload = [
            'model' => 'claude-3-opus-20240229',
            'messages' => [
                ['role' => 'user', 'content' => [['type' => 'text', 'text' => '天气如何']]],
            ],
            'tools' => $tools,
            'tool_choice' => ['type' => 'auto'],
            'top_p' => 0.9,
            'stop_sequences' => ['<end>'],
            'max_tokens' => 1024,
        ];

        $request = Request::create('/api/anthropic/v1/messages', 'POST', $payload);
        $result = $protocol->parse($request);

        $this->assertSame($tools, $result['tools']);
        $this->assertSame(['type' => 'auto'], $result['tool_choice']);
        $this->assertSame(0.9, $result['top_p']);
        $this->assertSame(['<end>'], $result['stop_sequences']);
        $this->assertSame(1024, $result['max_tokens']);
    }
}

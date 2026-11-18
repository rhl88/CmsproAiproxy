<?php

namespace App\Apps\CmsproAiproxy\Tests\Unit;

use App\Apps\CmsproAiproxy\InboundProtocols\OpenAIChatInboundProtocol;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class OpenAIChatInboundProtocolTest extends TestCase
{
    public function test_parse_uses_canonical_request_builder_for_openai_payload(): void
    {
        $protocol = new OpenAIChatInboundProtocol();
        $request = Request::create('/api/v1/chat/completions', 'POST', [
            'model' => 'gpt-4o-mini',
            'messages' => [
                ['role' => 'system', 'content' => '你是助手'],
                ['role' => 'user', 'content' => '你好'],
            ],
            'stream' => true,
        ]);

        $result = $protocol->parse($request);

        $this->assertSame('openai.chat_completions', $result['client_protocol']);
        $this->assertSame('gpt-4o-mini', $result['model']);
        $this->assertSame('你是助手', $result['system']);
        $this->assertTrue($result['stream']);
        $this->assertSame('你好', $result['messages'][0]['content_parts'][0]['text']);
    }
}

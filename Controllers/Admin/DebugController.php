<?php

namespace App\Apps\CmsproAiproxy\Controllers\Admin;

use App\Apps\CmsproAiproxy\Services\ChannelService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class DebugController extends Controller
{
    public function index(Request $request)
    {
        $channelService = new ChannelService();
        $channels = $channelService->getList($request);

        return view('cmspro.aiproxy::Admin.debug.index', [
            'channels' => $channels['data']['items'] ?? $channels['items'] ?? [],
        ]);
    }

    /**
     * 执行一次协议调试请求
     */
    public function test(Request $request)
    {
        $channelId = $request->input('channel_id');
        $protocol = $request->input('protocol', 'openai.chat_completions');
        $model = $request->input('model', '');
        $message = $request->input('message', 'Hello');

        if (empty($channelId) || empty($model)) {
            return response()->json(['code' => 1, 'message' => '请选择渠道和模型']);
        }

        $channel = \App\Apps\CmsproAiproxy\Models\Channel::find($channelId);
        if (!$channel) {
            return response()->json(['code' => 1, 'message' => '渠道不存在']);
        }

        $debug = [
            'step1_inbound_raw' => null,
            'step2_canonical_request' => null,
            'step3_upstream_request' => null,
            'step4_upstream_response' => null,
            'step5_canonical_response' => null,
            'step6_final_response' => null,
            'error' => null,
        ];

        try {
            // Step 1: 构建入站原始请求
            $inboundRaw = $this->buildInboundRequest($protocol, $model, $message);
            $debug['step1_inbound_raw'] = $inboundRaw;

            // Step 2: 入站协议解析
            $canonicalRequest = $this->parseInbound($protocol, $inboundRaw);
            $debug['step2_canonical_request'] = $canonicalRequest;

            // Step 3: 构建上游请求
            $upstreamRequest = $this->buildUpstreamRequest($channel, $canonicalRequest);
            $debug['step3_upstream_request'] = $upstreamRequest;

            // Step 4: 发送上游请求获取响应
            $upstreamResponse = $this->sendUpstreamRequest($channel, $upstreamRequest);
            $debug['step4_upstream_response'] = $upstreamResponse;

            // Step 5: 上游响应 → 标准响应
            $canonicalResponse = $this->normalizeUpstreamResponse($channel, $upstreamResponse, $canonicalRequest['model']);
            $debug['step5_canonical_response'] = $canonicalResponse;

            // Step 6: 标准响应 → 客户端格式
            $debug['step6_final_response'] = $canonicalResponse;

        } catch (\Throwable $e) {
            $debug['error'] = [
                'message' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
            ];
        }

        return response()->json(['code' => 0, 'data' => $debug]);
    }

    protected function buildInboundRequest(string $protocol, string $model, string $message): array
    {
        return match ($protocol) {
            'gemini.generate_content' => [
                'model' => $model,
                'contents' => [['role' => 'user', 'parts' => [['text' => $message]]]],
            ],
            'anthropic.messages' => [
                'model' => $model,
                'messages' => [['role' => 'user', 'content' => [['type' => 'text', 'text' => $message]]]],
                'max_tokens' => 4096,
            ],
            default => [
                'model' => $model,
                'messages' => [['role' => 'user', 'content' => $message]],
            ],
        };
    }

    protected function parseInbound(string $protocol, array $raw): array
    {
        $request = \Illuminate\Http\Request::create('/test', 'POST', $raw);

        return match ($protocol) {
            'gemini.generate_content' => (new \App\Apps\CmsproAiproxy\InboundProtocols\GeminiGenerateContentInboundProtocol())->parse($request),
            'anthropic.messages' => (new \App\Apps\CmsproAiproxy\InboundProtocols\AnthropicMessagesInboundProtocol())->parse($request),
            default => (new \App\Apps\CmsproAiproxy\InboundProtocols\OpenAIChatInboundProtocol())->parse($request),
        };
    }

    protected function buildUpstreamRequest($channel, array $canonical): array
    {
        $resolver = new \App\Apps\CmsproAiproxy\Services\ProtocolResolverService();
        $code = $resolver->resolveUpstreamProtocolCode($channel);

        return match ($code) {
            'gemini' => (new \App\Apps\CmsproAiproxy\OutboundProtocols\GeminiOutboundProtocol($channel))->buildPayload($canonical),
            'anthropic' => (new \App\Apps\CmsproAiproxy\OutboundProtocols\AnthropicOutboundProtocol($channel))->buildPayload($canonical),
            default => (new \App\Apps\CmsproAiproxy\OutboundProtocols\OpenAICompatibleOutboundProtocol($channel))->buildPayload($canonical),
        };
    }

    protected function sendUpstreamRequest($channel, array $payload): array
    {
        $resolver = new \App\Apps\CmsproAiproxy\Services\ProtocolResolverService();
        $adapter = $resolver->makeUpstreamProtocol($channel);

        return $adapter->chatCompletions($payload);
    }

    protected function normalizeUpstreamResponse($channel, array $response, string $model): array
    {
        return [
            'id' => $response['id'] ?? 'N/A',
            'model' => $model,
            'content' => $response['choices'][0]['message']['content'] ?? ($response['output_text'] ?? ''),
            'usage' => $response['usage'] ?? null,
        ];
    }
}

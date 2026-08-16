<?php

namespace App\Apps\CmsproAiproxy\InboundProtocols;

use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalRequestBuilder;
use App\Apps\CmsproAiproxy\Contracts\InboundProtocolInterface;
use Illuminate\Http\Request;

class GeminiGenerateContentInboundProtocol implements InboundProtocolInterface
{
    public function supports(Request $request): bool
    {
        return $request->is('api/gemini/*');
    }

    /**
     * 将 Gemini generateContent 请求解析为统一标准请求
     * 支持 text 和 inlineData（图片/音频/视频 base64）
     */
    public function parse(Request $request): array
    {
        $payload = $request->all();

        $system = null;
        $messages = [];

        // Gemini 的 systemInstruction 在顶层
        if (!empty($payload['systemInstruction']['parts'])) {
            $texts = [];
            foreach ($payload['systemInstruction']['parts'] as $part) {
                if (isset($part['text'])) {
                    $texts[] = $part['text'];
                }
            }
            $system = implode('', $texts);
        }

        // Gemini 的 contents 是对话轮次
        foreach ($payload['contents'] ?? [] as $item) {
            $role = ($item['role'] ?? '') === 'model' ? 'assistant' : 'user';

            $messages[] = [
                'role' => $role,
                'content_parts' => $this->parseGeminiParts($item['parts'] ?? []),
            ];
        }

        return [
            'operation' => 'chat',
            'client_protocol' => 'gemini.generate_content',
            'model' => (string) ($payload['model'] ?? ''),
            'system' => $system,
            'messages' => $messages,
            'temperature' => $payload['generationConfig']['temperature'] ?? null,
            'max_tokens' => $payload['generationConfig']['maxOutputTokens'] ?? null,
            // Gemini 流式通过 streamGenerateContent 端点标识，不能硬编码 false
            'stream' => str_contains($request->path(), 'streamGenerateContent'),
            // 完整透传 Gemini 协议特有参数
            // 缺失 tools/toolConfig 转发会导致同协议中转时模型退化为输出 XML 工具调用标签
            'tools' => $payload['tools'] ?? null,
            'toolConfig' => $payload['toolConfig'] ?? null,
            'top_p' => $payload['generationConfig']['topP'] ?? null,
            'stop' => $payload['generationConfig']['stopSequences'] ?? null,
            'raw_request' => $payload,
        ];
    }

    /**
     * 解析 Gemini parts 为统一的 content_parts
     * 支持: text, inlineData(image/audio/video), fileData
     */
    private function parseGeminiParts(array $parts): array
    {
        $result = [];

        foreach ($parts as $part) {
            if (!is_array($part)) {
                continue;
            }

            if (isset($part['text'])) {
                $result[] = [
                    'type' => 'text',
                    'text' => $part['text'],
                ];
            } elseif (isset($part['inlineData'])) {
                $mimeType = $part['inlineData']['mimeType'] ?? 'application/octet-stream';
                $data = $part['inlineData']['data'] ?? '';
                $result[] = $this->classifyInlineData($mimeType, $data);
            } elseif (isset($part['fileData'])) {
                // Gemini fileData → 按 URL 处理
                $mimeType = $part['fileData']['mimeType'] ?? 'image/png';
                $url = $part['fileData']['fileUri'] ?? '';
                $result[] = [
                    'type' => 'image_url',
                    'image_url' => ['url' => $url, 'detail' => 'auto'],
                ];
            }
        }

        return $result;
    }

    /**
     * 根据 MIME 类型分类 inlineData 到对应的标准类型
     */
    private function classifyInlineData(string $mimeType, string $data): array
    {
        if (str_starts_with($mimeType, 'image/')) {
            return ['type' => 'image_base64', 'image_base64' => ['data' => $data, 'mime_type' => $mimeType]];
        }
        if (str_starts_with($mimeType, 'audio/')) {
            return ['type' => 'audio_base64', 'audio_base64' => ['data' => $data, 'mime_type' => $mimeType]];
        }
        if (str_starts_with($mimeType, 'video/')) {
            return ['type' => 'video_base64', 'video_base64' => ['data' => $data, 'mime_type' => $mimeType]];
        }
        return ['type' => 'image_base64', 'image_base64' => ['data' => $data, 'mime_type' => $mimeType]];
    }
}
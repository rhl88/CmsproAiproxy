<?php

namespace App\Apps\CmsproAiproxy\OutboundProtocols;

use App\Apps\CmsproAiproxy\Models\Channel;

class GeminiOutboundProtocol
{
    public function __construct(protected Channel $channel)
    {
    }

    /**
     * 将标准请求转为 Gemini generateContent 格式
     * 支持 text 和 inlineData/fileData 多模态
     */
    public function buildPayload(array $canonicalRequest): array
    {
        $contents = [];

        foreach ($canonicalRequest['messages'] ?? [] as $message) {
            $contents[] = [
                'role' => ($message['role'] ?? 'user') === 'assistant' ? 'model' : 'user',
                'parts' => $this->buildGeminiParts($message['content_parts'] ?? []),
            ];
        }

        $payload = [
            'contents' => $contents,
        ];

        if (!empty($canonicalRequest['system'])) {
            $payload['systemInstruction'] = [
                'parts' => [[
                    'text' => (string) $canonicalRequest['system'],
                ]],
            ];
        }

        if (isset($canonicalRequest['temperature'])) {
            $payload['generationConfig']['temperature'] = (float) $canonicalRequest['temperature'];
        }

        if (isset($canonicalRequest['max_tokens'])) {
            $payload['generationConfig']['maxOutputTokens'] = (int) $canonicalRequest['max_tokens'];
        }

        if (isset($canonicalRequest['top_p'])) {
            $payload['generationConfig']['topP'] = (float) $canonicalRequest['top_p'];
        }

        if (!empty($canonicalRequest['stop'])) {
            $payload['generationConfig']['stopSequences'] = is_array($canonicalRequest['stop'])
                ? $canonicalRequest['stop']
                : [$canonicalRequest['stop']];
        }

        // 完整转发 tools/toolConfig：缺失会导致模型退化为在 content 中输出 XML 工具调用标签
        if (!empty($canonicalRequest['tools'])) {
            $payload['tools'] = $canonicalRequest['tools'];
        }

        if (isset($canonicalRequest['toolConfig'])) {
            $payload['toolConfig'] = $canonicalRequest['toolConfig'];
        }

        return $payload;
    }

    /**
     * 将 content_parts 转为 Gemini parts 数组
     */
    private function buildGeminiParts(array $contentParts): array
    {
        $parts = [];

        foreach ($contentParts as $part) {
            $type = $part['type'] ?? 'text';
            switch ($type) {
                case 'text':
                    $parts[] = ['text' => $part['text'] ?? ''];
                    break;
                case 'image_url':
                    // Gemini 不支持直接 URL，用 fileData
                    $url = $part['image_url']['url'] ?? '';
                    if ($url !== '') {
                        $parts[] = [
                            'fileData' => [
                                'mimeType' => 'image/png',
                                'fileUri' => $url,
                            ],
                        ];
                    }
                    break;
                case 'image_base64':
                    $parts[] = [
                        'inlineData' => [
                            'mimeType' => $part['image_base64']['mime_type'] ?? 'image/jpeg',
                            'data' => $part['image_base64']['data'] ?? '',
                        ],
                    ];
                    break;
                case 'audio_base64':
                    $parts[] = [
                        'inlineData' => [
                            'mimeType' => $part['audio_base64']['mime_type'] ?? 'audio/mp3',
                            'data' => $part['audio_base64']['data'] ?? '',
                        ],
                    ];
                    break;
                case 'video_base64':
                    $parts[] = [
                        'inlineData' => [
                            'mimeType' => $part['video_base64']['mime_type'] ?? 'video/mp4',
                            'data' => $part['video_base64']['data'] ?? '',
                        ],
                    ];
                    break;
                default:
                    break;
            }
        }

        return $parts;
    }
}

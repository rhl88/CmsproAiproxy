<?php

namespace App\Apps\CmsproAiproxy\OutboundProtocols;

use App\Apps\CmsproAiproxy\Models\Channel;

class AnthropicOutboundProtocol
{
    public function __construct(protected Channel $channel)
    {
    }

    /**
     * 将标准请求转为 Anthropic Messages 格式
     * 支持 text 和 image(source=base64/url) 多模态
     */
    public function buildPayload(array $canonicalRequest): array
    {
        $messages = [];
        $system = $canonicalRequest['system'] ?? '';

        foreach ($canonicalRequest['messages'] ?? [] as $msg) {
            $messages[] = [
                'role' => $msg['role'] ?? 'user',
                'content' => $this->buildAnthropicContent($msg['content_parts'] ?? []),
            ];
        }

        $payload = [
            'model' => $canonicalRequest['actual_model'] ?? $canonicalRequest['model'] ?? '',
            'messages' => $messages,
            'max_tokens' => (int) ($canonicalRequest['max_tokens'] ?? 4096) ?: 4096,
        ];

        if ($system !== '') {
            $payload['system'] = $system;
        }

        if (isset($canonicalRequest['temperature'])) {
            $payload['temperature'] = (float) $canonicalRequest['temperature'];
        }

        if (isset($canonicalRequest['top_p'])) {
            $payload['top_p'] = (float) $canonicalRequest['top_p'];
        }

        if (isset($canonicalRequest['stream'])) {
            $payload['stream'] = (bool) $canonicalRequest['stream'];
        }

        if (!empty($canonicalRequest['stop'])) {
            $payload['stop_sequences'] = is_array($canonicalRequest['stop'])
                ? $canonicalRequest['stop']
                : [$canonicalRequest['stop']];
        }

        // 完整转发 tools/tool_choice：缺失会导致模型退化为在 content 中输出 XML 工具调用标签
        // Anthropic 协议 stop_sequences 已是标准字段名，直接透传
        if (!empty($canonicalRequest['stop_sequences'])) {
            $payload['stop_sequences'] = $canonicalRequest['stop_sequences'];
        }

        if (!empty($canonicalRequest['tools'])) {
            $payload['tools'] = $canonicalRequest['tools'];
        }

        if (isset($canonicalRequest['tool_choice'])) {
            $payload['tool_choice'] = $canonicalRequest['tool_choice'];
        }

        if (isset($canonicalRequest['top_p'])) {
            $payload['top_p'] = (float) $canonicalRequest['top_p'];
        }

        return $payload;
    }

    /**
     * 将 content_parts 转为 Anthropic content blocks 数组
     */
    private function buildAnthropicContent(array $contentParts): array
    {
        $blocks = [];

        foreach ($contentParts as $part) {
            $type = $part['type'] ?? 'text';
            switch ($type) {
                case 'text':
                    $blocks[] = [
                        'type' => 'text',
                        'text' => $part['text'] ?? '',
                    ];
                    break;
                case 'image_url':
                    $url = $part['image_url']['url'] ?? '';
                    if ($url !== '') {
                        $blocks[] = [
                            'type' => 'image',
                            'source' => [
                                'type' => 'url',
                                'url' => $url,
                            ],
                        ];
                    }
                    break;
                case 'image_base64':
                    $blocks[] = [
                        'type' => 'image',
                        'source' => [
                            'type' => 'base64',
                            'media_type' => $part['image_base64']['mime_type'] ?? 'image/jpeg',
                            'data' => $part['image_base64']['data'] ?? '',
                        ],
                    ];
                    break;
                default:
                    break;
            }
        }

        return $blocks;
    }
}

<?php

namespace App\Apps\CmsproAiproxy\OutboundProtocols;

use App\Apps\CmsproAiproxy\Models\Channel;

class OpenAICompatibleOutboundProtocol
{
    public function __construct(protected Channel $channel)
    {
    }

    /**
     * 将标准请求转为 OpenAI Compatible 格式
     * 纯文本消息用 string content，含图片消息用 array content
     */
    public function buildPayload(array $canonicalRequest): array
    {
        $messages = [];

        foreach ($canonicalRequest['messages'] ?? [] as $msg) {
            $contentParts = $msg['content_parts'] ?? [];
            $role = $msg['role'] ?? 'user';
            $message = [
                'role' => $role,
                'content' => $this->buildOpenAIContent($contentParts),
            ];

            // 还原工具调用关联字段：
            // - assistant 的 tool_calls（content 无文本时按规范置 null）
            // - tool 消息的 tool_call_id / name（缺失会被上游严格校验拒绝，400）
            if ($role === 'assistant' && !empty($msg['tool_calls'])) {
                if ($message['content'] === '') {
                    $message['content'] = null;
                }
                $message['tool_calls'] = $msg['tool_calls'];
            }
            if ($role === 'tool') {
                if (isset($msg['tool_call_id'])) {
                    $message['tool_call_id'] = $msg['tool_call_id'];
                }
                if (isset($msg['name'])) {
                    $message['name'] = $msg['name'];
                }
            }

            $messages[] = $message;
        }

        $payload = [
            'model' => $canonicalRequest['actual_model'] ?? $canonicalRequest['model'] ?? '',
            'messages' => $messages,
        ];

        if (!empty($canonicalRequest['system'])) {
            array_unshift($payload['messages'], [
                'role' => 'system',
                'content' => $canonicalRequest['system'],
            ]);
        }

        if (isset($canonicalRequest['temperature'])) {
            $payload['temperature'] = (float) $canonicalRequest['temperature'];
        }

        if (isset($canonicalRequest['top_p'])) {
            $payload['top_p'] = (float) $canonicalRequest['top_p'];
        }

        if (isset($canonicalRequest['max_tokens']) && $canonicalRequest['max_tokens'] !== null) {
            $payload['max_tokens'] = (int) $canonicalRequest['max_tokens'];
        } else {
            // 客户端未设置 max_tokens 时使用默认值
            // 上游默认值通常为 4096，对于复杂任务（如代码分析、问题清单、修复方案）输出会被截断
            // 设置为 8192 覆盖大多数使用场景，避免 AI 对话任务因 token 限制中断
            // 注意：如果模型最大输出 < 8192，上游会报错，需在客户端显式设置 max_tokens
            $payload['max_tokens'] = 8192;
        }

        if (isset($canonicalRequest['stream'])) {
            $payload['stream'] = (bool) $canonicalRequest['stream'];
        }

        if (!empty($canonicalRequest['stop'])) {
            $payload['stop'] = $canonicalRequest['stop'];
        }

        // 完整转发 tools/tool_choice：缺失会导致上游模型退化为在 content 中输出 DSML/XML 工具调用标签
        // 用 !empty 跳过空数组（部分上游 API 不支持 tools:[]）
        if (!empty($canonicalRequest['tools'])) {
            $payload['tools'] = $canonicalRequest['tools'];
        }

        if (isset($canonicalRequest['tool_choice'])) {
            $payload['tool_choice'] = $canonicalRequest['tool_choice'];
        }

        return $payload;
    }

    /**
     * 将 content_parts 转为 OpenAI content 格式
     * 纯文本 → string，含多模态 → array of content blocks
     */
    private function buildOpenAIContent(array $contentParts): string|array
    {
        $blocks = [];
        $texts = [];

        foreach ($contentParts as $part) {
            $type = $part['type'] ?? 'text';
            switch ($type) {
                case 'text':
                    $texts[] = $part['text'] ?? '';
                    break;
                case 'image_url':
                    $blocks[] = [
                        'type' => 'text',
                        'text' => implode('', $texts),
                    ];
                    $texts = [];
                    $blocks[] = [
                        'type' => 'image_url',
                        'image_url' => $part['image_url'] ?? [],
                    ];
                    break;
                case 'image_base64':
                    $blocks[] = [
                        'type' => 'text',
                        'text' => implode('', $texts),
                    ];
                    $texts = [];
                    $mime = $part['image_base64']['mime_type'] ?? 'image/jpeg';
                    $data = $part['image_base64']['data'] ?? '';
                    $blocks[] = [
                        'type' => 'image_url',
                        'image_url' => [
                            'url' => 'data:' . $mime . ';base64,' . $data,
                            'detail' => $part['image_base64']['detail'] ?? 'auto',
                        ],
                    ];
                    break;
                default:
                    break;
            }
        }

        // 拼接剩余文本
        $remainingText = implode('', $texts);

        if (empty($blocks)) {
            // 纯文本：返回字符串
            return $remainingText;
        }

        // 多模态：返回数组
        if ($remainingText !== '') {
            $blocks[] = ['type' => 'text', 'text' => $remainingText];
        }
        return $blocks;
    }
}

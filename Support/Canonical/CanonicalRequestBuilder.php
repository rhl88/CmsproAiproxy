<?php

namespace App\Apps\CmsproAiproxy\Support\Canonical;

class CanonicalRequestBuilder
{
    /**
     * 标准 content_parts 类型，与各协议之间的映射关系：
     *
     * 类型标识           | 来源协议                        | 目标协议
     * text              | OpenAI text / Gemini text / Anthropic text    → 全部
     * image_url         | OpenAI image_url                                → Gemini fileData / Anthropic image(source=url)
     * image_base64      | Gemini inlineData / Anthropic image(source=base64) → OpenAI image_url(data:uri) / 互转
     * audio_base64      | Gemini inlineData                                → Gemini inlineData
     * video_base64      | Gemini inlineData                                → Gemini inlineData
     */

    /**
     * 将 OpenAI Chat Completions 请求转为标准请求
     * 支持纯文本 content(string) 和多模态 content(array)
     */
    public function fromOpenAI(array $payload): array
    {
        $system = null;
        $messages = [];

        foreach ($payload['messages'] ?? [] as $item) {
            $role = (string) ($item['role'] ?? 'user');

            if ($role === 'system') {
                $system = is_string($item['content'] ?? '')
                    ? $item['content']
                    : $this->extractTextFromOpenAIContent($item['content'] ?? []);
                continue;
            }

            $message = [
                'role' => $role,
                'content_parts' => $this->parseOpenAIContent($item['content'] ?? ''),
            ];

            // 保留工具调用关联字段：丢弃会导致多轮工具对话被上游拒绝
            // （400 missing field `tool_call_id` / assistant 的 tool_calls 记录丢失）
            if ($role === 'assistant' && !empty($item['tool_calls'])) {
                $message['tool_calls'] = $item['tool_calls'];
            }
            if ($role === 'tool') {
                if (isset($item['tool_call_id'])) {
                    $message['tool_call_id'] = (string) $item['tool_call_id'];
                }
                if (isset($item['name'])) {
                    $message['name'] = (string) $item['name'];
                }
            }

            $messages[] = $message;
        }

        return [
            'operation' => 'chat',
            'client_protocol' => 'openai.chat_completions',
            'model' => (string) ($payload['model'] ?? ''),
            'system' => $system,
            'messages' => $messages,
            'temperature' => $payload['temperature'] ?? null,
            'stream' => (bool) ($payload['stream'] ?? false),
            // 完整透传标准 OpenAI 参数
            // 缺失 tools/tool_choice 转发会导致上游模型退化为在 content 中输出 DSML/XML 工具调用标签
            'tools' => $payload['tools'] ?? null,
            'tool_choice' => $payload['tool_choice'] ?? null,
            'max_tokens' => $payload['max_tokens'] ?? null,
            'top_p' => $payload['top_p'] ?? null,
            'stop' => $payload['stop'] ?? null,
            'raw_request' => $payload,
        ];
    }

    /**
     * 解析 OpenAI content（string 或 array）为统一的 content_parts
     */
    public function parseOpenAIContent($content): array
    {
        $parts = [];

        if (is_string($content)) {
            if ($content !== '') {
                $parts[] = ['type' => 'text', 'text' => $content];
            }
            return $parts;
        }

        if (!is_array($content)) {
            return $parts;
        }

        foreach ($content as $block) {
            if (!is_array($block)) {
                continue;
            }
            $type = $block['type'] ?? '';
            switch ($type) {
                case 'text':
                    $parts[] = [
                        'type' => 'text',
                        'text' => $block['text'] ?? '',
                    ];
                    break;
                case 'image_url':
                    $parts[] = [
                        'type' => 'image_url',
                        'image_url' => $block['image_url'] ?? [],
                    ];
                    break;
                // 未来可扩展 input_audio 等
                default:
                    break;
            }
        }

        return $parts;
    }

    /**
     * 从 OpenAI content array 中提取纯文本（用于 system 消息）
     */
    private function extractTextFromOpenAIContent(array $content): string
    {
        $texts = [];
        foreach ($content as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $texts[] = $block['text'] ?? '';
            }
        }
        return implode('', $texts);
    }
}

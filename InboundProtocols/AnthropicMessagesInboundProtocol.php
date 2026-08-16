<?php

namespace App\Apps\CmsproAiproxy\InboundProtocols;

use App\Apps\CmsproAiproxy\Contracts\InboundProtocolInterface;
use Illuminate\Http\Request;

class AnthropicMessagesInboundProtocol implements InboundProtocolInterface
{
    public function supports(Request $request): bool
    {
        return $request->is('api/anthropic/*');
    }

    /**
     * 将 Anthropic Messages 请求解析为统一标准请求
     * 支持 text 和 image(source=base64/url) 类型的 content block
     */
    public function parse(Request $request): array
    {
        $payload = $request->all();

        $system = null;
        $messages = [];

        // Anthropic 的 system 可以是字符串或数组
        if (is_string($payload['system'] ?? null)) {
            $system = $payload['system'];
        } elseif (is_array($payload['system'] ?? null)) {
            $parts = [];
            foreach ($payload['system'] as $block) {
                if (($block['type'] ?? '') === 'text') {
                    $parts[] = $block['text'] ?? '';
                }
            }
            $system = implode("\n", $parts);
        }

        // Anthropic 的 messages 格式
        // content 可以是字符串（纯文本）或数组（content blocks 多模态）
        foreach ($payload['messages'] ?? [] as $item) {
            $role = $item['role'] ?? 'user';
            $content = $item['content'] ?? [];

            $messages[] = [
                'role' => $role,
                'content_parts' => $this->parseAnthropicContent($content),
            ];
        }

        return [
            'operation' => 'chat',
            'client_protocol' => 'anthropic.messages',
            'model' => (string) ($payload['model'] ?? ''),
            'system' => $system,
            'messages' => $messages,
            'temperature' => $payload['temperature'] ?? null,
            'max_tokens' => (int) ($payload['max_tokens'] ?? 0) ?: null,
            'stream' => (bool) ($payload['stream'] ?? false),
            // 完整透传 Anthropic 协议特有参数
            // 缺失 tools/tool_choice 转发会导致同协议中转时模型退化为输出 XML 工具调用标签
            'tools' => $payload['tools'] ?? null,
            'tool_choice' => $payload['tool_choice'] ?? null,
            'top_p' => $payload['top_p'] ?? null,
            'stop_sequences' => $payload['stop_sequences'] ?? null,
            'raw_request' => $payload,
        ];
    }

    /**
     * 解析 Anthropic content 为统一的 content_parts
     * 支持: text, image(source=base64/url)；兼容纯字符串 content
     *
     * @param string|array $blocks content 可以是字符串（纯文本）或数组（content blocks）
     */
    private function parseAnthropicContent(string|array $blocks): array
    {
        $parts = [];

        // content 为字符串时（Anthropic 协议允许），转为单个 text part
        if (is_string($blocks)) {
            if ($blocks !== '') {
                $parts[] = ['type' => 'text', 'text' => $blocks];
            }
            return $parts;
        }

        foreach ($blocks as $block) {
            // 兼容旧格式：content 为字符串时按纯文本处理
            if (is_string($block)) {
                if ($block !== '') {
                    $parts[] = ['type' => 'text', 'text' => $block];
                }
                continue;
            }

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
                case 'image':
                    $source = $block['source'] ?? [];
                    if (($source['type'] ?? '') === 'base64') {
                        $parts[] = [
                            'type' => 'image_base64',
                            'image_base64' => [
                                'data' => $source['data'] ?? '',
                                'mime_type' => $source['media_type'] ?? 'image/jpeg',
                            ],
                        ];
                    } elseif (($source['type'] ?? '') === 'url') {
                        $parts[] = [
                            'type' => 'image_url',
                            'image_url' => [
                                'url' => $source['url'] ?? '',
                                'detail' => 'auto',
                            ],
                        ];
                    }
                    break;
                default:
                    break;
            }
        }

        return $parts;
    }
}
<?php

namespace App\Apps\CmsproAiproxy\Support\Canonical;

/**
 * 流事件格式化 —— 把统一流事件按入站协议编码为客户端格式
 */
class StreamFormatter
{
    /**
     * 最近一次 message_start 携带的 id 和 model
     * 用于在 message_end 时构造带 finish_reason 的最终 chunk，保证 OpenAI 协议流完整性
     */
    private string $lastId = '';
    private string $lastModel = '';

    /**
     * 编码为 OpenAI SSE 格式：data: {...}\n\n
     * 严格遵循 OpenAI 流式协议：
     *   1. delta chunks（content/tool_calls）
     *   2. finish_reason chunk（delta 空，finish_reason: stop）
     *   3. usage chunk（choices 空数组，仅 stream_options.include_usage=true 时）
     *   4. data: [DONE]
     */
    public function toOpenAI(iterable $events): \Generator
    {
        $pendingUsage = null;

        foreach ($events as $event) {
            if (!$event instanceof CanonicalStreamEvent) {
                continue;
            }

            // 保存 id 和 model，供后续 chunk 使用，保证流式响应 id 一致
            if (isset($event->data['id'])) {
                $this->lastId = $event->data['id'];
            }
            if (isset($event->data['model'])) {
                $this->lastModel = $event->data['model'];
            }

            // usage 事件先缓存，在 message_end 之后按 OpenAI 协议顺序输出
            if ($event->type === 'usage') {
                $pendingUsage = $event->data;
                continue;
            }

            if ($event->type === 'message_end') {
                // 1. 先发送带 finish_reason 和空 delta 的最终 chunk
                // delta 必须是对象（new \stdClass()），不能用 []（会被编码成 JSON 数组而非对象）
                yield "data: " . json_encode([
                    'id' => $this->lastId,
                    'object' => 'chat.completion.chunk',
                    'created' => time(),
                    'model' => $this->lastModel,
                    'choices' => [[
                        'index' => 0,
                        'delta' => new \stdClass(),
                        'finish_reason' => $event->data['finish_reason'] ?? 'stop',
                    ]],
                ]) . "\n\n";

                // 2. 如果有缓存的 usage，发送带空 choices 的 usage chunk
                if ($pendingUsage !== null) {
                    yield "data: " . json_encode([
                        'id' => $this->lastId,
                        'object' => 'chat.completion.chunk',
                        'created' => time(),
                        'model' => $this->lastModel,
                        'choices' => [],
                        'usage' => [
                            'prompt_tokens' => $pendingUsage['prompt_tokens'],
                            'completion_tokens' => $pendingUsage['completion_tokens'],
                            'total_tokens' => $pendingUsage['total_tokens'],
                        ],
                    ]) . "\n\n";
                }

                // 3. 发送流结束标记
                yield "data: [DONE]\n\n";
                return;
            }

            if ($event->type === 'error') {
                // 错误 chunk 补全 OpenAI 格式结构（id/object/created/model/choices）：
                // 仅含 error 字段的裸 chunk 会让严格按 OpenAI 协议解析的客户端解码失败
                yield "data: " . json_encode([
                    'id' => $this->lastId,
                    'object' => 'chat.completion.chunk',
                    'created' => time(),
                    'model' => $this->lastModel,
                    'choices' => [[
                        'index' => 0,
                        'delta' => new \stdClass(),
                        'finish_reason' => 'stop',
                    ]],
                    'error' => [
                        'message' => $event->data['message'] ?? '',
                        'type' => 'proxy_error',
                        'code' => $event->data['code'] ?? 503,
                    ],
                ], JSON_UNESCAPED_UNICODE) . "\n\n";
                yield "data: [DONE]\n\n";
                return;
            }

            yield "data: " . json_encode($this->eventToOpenAIChoice($event)) . "\n\n";
        }
    }

    /**
     * 编码为 Gemini SSE 格式
     */
    public function toGemini(iterable $events): \Generator
    {
        foreach ($events as $event) {
            if (!$event instanceof CanonicalStreamEvent) {
                continue;
            }

            if ($event->type === 'error') {
                yield json_encode(['error' => $event->data]) . "\n";
                return;
            }

            if ($event->type === 'delta_text') {
                yield json_encode([
                    'candidates' => [[
                        'content' => [
                            'role' => 'model',
                            'parts' => [['text' => $event->data['content']]],
                        ],
                    ]],
                ], JSON_UNESCAPED_UNICODE) . "\n";
            }

            if ($event->type === 'message_end') {
                yield json_encode([
                    'candidates' => [[
                        'finishReason' => $event->data['finish_reason'] ?? 'STOP',
                    ]],
                ], JSON_UNESCAPED_UNICODE) . "\n";
            }
        }
    }

    /**
     * 编码为 Anthropic 事件流格式
     */
    public function toAnthropic(iterable $events): \Generator
    {
        foreach ($events as $event) {
            if (!$event instanceof CanonicalStreamEvent) {
                continue;
            }

            if ($event->type === 'message_start') {
                yield "event: message_start\ndata: " . json_encode([
                    'type' => 'message_start',
                    'message' => ['id' => $event->data['id'], 'model' => $event->data['model']],
                ]) . "\n\n";
                continue;
            }

            if ($event->type === 'delta_text') {
                yield "event: content_block_delta\ndata: " . json_encode([
                    'type' => 'content_block_delta',
                    'delta' => ['type' => 'text_delta', 'text' => $event->data['content']],
                ]) . "\n\n";
                continue;
            }

            if ($event->type === 'usage') {
                yield "event: message_delta\ndata: " . json_encode([
                    'type' => 'message_delta',
                    'usage' => [
                        'input_tokens' => $event->data['prompt_tokens'],
                        'output_tokens' => $event->data['completion_tokens'],
                    ],
                ]) . "\n\n";
                continue;
            }

            if ($event->type === 'message_end') {
                yield "event: message_stop\ndata: " . json_encode([
                    'type' => 'message_stop',
                ]) . "\n\n";
                return;
            }

            if ($event->type === 'error') {
                yield "event: error\ndata: " . json_encode([
                    'type' => 'error',
                    'error' => $event->data,
                ]) . "\n\n";
                return;
            }
        }
    }

    /**
     * 将单个统一事件转为 OpenAI choice delta 块
     * 所有 chunk 统一使用 lastId/lastModel，保证流式响应 id 一致
     * 每个 choice 必须包含 finish_reason 字段（OpenAI 协议要求）
     */
    protected function eventToOpenAIChoice(CanonicalStreamEvent $event): array
    {
        $chunk = [
            'id' => $this->lastId,
            'object' => 'chat.completion.chunk',
            'created' => time(),
            'model' => $this->lastModel,
            'choices' => [[
                'index' => 0,
                'delta' => new \stdClass(),
                'finish_reason' => null,
            ]],
        ];

        switch ($event->type) {
            case 'message_start':
                $chunk['choices'][0]['delta'] = ['role' => 'assistant', 'content' => ''];
                break;
            case 'delta_text':
                $chunk['choices'][0]['delta'] = ['content' => $event->data['content']];
                break;
            case 'delta_thinking':
                $chunk['choices'][0]['delta'] = ['reasoning_content' => $event->data['content']];
                break;
            case 'delta_tool_call':
                // OpenAI 流式 tool_calls 协议：
                // 首个 chunk 包含 id + type + function.name + function.arguments
                // 后续 chunk 只有 index + function.arguments（增量）
                // 客户端按 index 匹配并拼接 arguments
                $toolCall = [
                    'index' => $event->data['index'] ?? 0,
                ];
                // 首个 chunk 有 id（上游首次发送时携带），后续 chunk id 为空
                if (!empty($event->data['id'])) {
                    $toolCall['id'] = $event->data['id'];
                    $toolCall['type'] = 'function';
                }
                // 首个 chunk 有 name，后续 chunk name 为空
                if (!empty($event->data['name'])) {
                    $toolCall['function']['name'] = $event->data['name'];
                }
                $toolCall['function']['arguments'] = $event->data['arguments'] ?? '';
                $chunk['choices'][0]['delta'] = ['tool_calls' => [$toolCall]];
                break;
            // usage 事件在 toOpenAI 中单独处理（缓存后在 message_end 后输出）
            // 不再走 eventToOpenAIChoice
        }

        return $chunk;
    }
}

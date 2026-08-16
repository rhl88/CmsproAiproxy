<?php

namespace App\Apps\CmsproAiproxy\Support\Canonical;

/**
 * 统一流事件 —— 屏蔽不同上游供应商的流式输出差异
 *
 * 五种事件类型覆盖所有上游的对话流场景：
 *   message_start  - 流开始，携带消息 ID 和模型
 *   delta_text     - 文本增量
 *   delta_tool_call - 工具调用增量
 *   usage          - 用量统计
 *   message_end    - 流结束，包含 finish_reason
 *   error          - 流中的错误
 */
class CanonicalStreamEvent
{
    public function __construct(
        public readonly string $type,
        public readonly array  $data = [],
    ) {
    }

    public static function messageStart(string $messageId, string $model): self
    {
        return new self('message_start', [
            'id' => $messageId,
            'model' => $model,
        ]);
    }

    public static function deltaText(string $content): self
    {
        return new self('delta_text', [
            'content' => $content,
        ]);
    }

    public static function deltaThinking(string $content): self
    {
        return new self('delta_thinking', [
            'content' => $content,
        ]);
    }

    public static function deltaToolCall(int $index, string $callId, string $name, string $arguments): self
    {
        return new self('delta_tool_call', [
            'index' => $index,
            'id' => $callId,
            'name' => $name,
            'arguments' => $arguments,
        ]);
    }

    public static function usage(int $promptTokens, int $completionTokens, int $totalTokens): self
    {
        return new self('usage', [
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
        ]);
    }

    public static function messageEnd(?string $finishReason = null): self
    {
        return new self('message_end', [
            'finish_reason' => $finishReason ?? 'stop',
        ]);
    }

    public static function error(string $message, int $code = 500): self
    {
        return new self('error', [
            'message' => $message,
            'code' => $code,
        ]);
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Support\Canonical;

class CanonicalResponseFactory
{
    /**
     * 构建标准响应结构
     */
    public function make(array $data, string $model, ?array $usage = null): array
    {
        return [
            'id' => 'chatcmpl-' . bin2hex(random_bytes(12)),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => $model,
            'choices' => [[
                'index' => 0,
                'message' => [
                    'role' => 'assistant',
                    'content' => $data['output_text'] ?? '',
                ],
                'finish_reason' => $data['finish_reason'] ?? 'stop',
            ]],
            'usage' => $usage,
        ];
    }
}
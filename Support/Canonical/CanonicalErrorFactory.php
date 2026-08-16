<?php

namespace App\Apps\CmsproAiproxy\Support\Canonical;

class CanonicalErrorFactory
{
    /**
     * 生成标准错误响应
     */
    public function make(string $type, string $message, int $httpCode): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'error' => [
                'message' => $message,
                'type' => $type,
                'code' => $httpCode,
            ],
        ], $httpCode);
    }
}
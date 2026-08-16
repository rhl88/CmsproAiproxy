<?php

namespace App\Apps\CmsproAiproxy\Controllers\Proxy;

use App\Apps\CmsproAiproxy\Services\ProxyService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AiproxyController extends Controller
{
    protected $service;

    public function __construct(ProxyService $service) { $this->service = $service; }

    /**
     * Chat补全
     */
    public function chatCompletions(Request $request): mixed
    {
        $apiKey = null;
        $bearerToken = $request->bearerToken();

        // 1. 先检查全局超级密钥
        if ($this->service->validateGlobalApiKey($bearerToken)) {
            // 全局密钥通过，不受密钥表限制
        } else {
            // 2. 查密钥表验证
            $apiKeyService = new \App\Apps\CmsproAiproxy\Services\ApiKeyService();
            $apiKey = $apiKeyService->validateBearerToken($bearerToken);

            if (!$apiKey) {
                return response()->json(['error' => ['message' => '无效的API密钥', 'type' => 'auth_error', 'code' => 401]], 401);
            }

            if (!$apiKey->isActive()) {
                return response()->json(['error' => ['message' => 'API密钥已禁用或过期', 'type' => 'auth_error', 'code' => 401]], 401);
            }
        }

        // 使用入站协议解析器统一解析
        $inboundProtocol = new \App\Apps\CmsproAiproxy\InboundProtocols\OpenAIChatInboundProtocol();
        $canonicalRequest = $inboundProtocol->parse($request);

        if (empty($canonicalRequest['model'])) {
            return response()->json(['error' => ['message' => 'model参数不能为空', 'type' => 'invalid_request', 'code' => 400]], 400);
        }

        return $this->service->chatCompletions($canonicalRequest, $request->ip(), $apiKey);
    }

    /**
     * 模型列表
     */
    public function models(): \Illuminate\Http\JsonResponse
    {
        return response()->json($this->service->listModels());
    }

    /**
     * 用量统计（兼容部分客户端）
     */
    public function billingUsage(Request $request): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'object' => 'list',
            'data' => [],
        ]);
    }
}

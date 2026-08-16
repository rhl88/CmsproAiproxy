<?php

namespace App\Apps\CmsproAiproxy\Controllers\Proxy;

use App\Apps\CmsproAiproxy\InboundProtocols\AnthropicMessagesInboundProtocol;
use App\Apps\CmsproAiproxy\Services\ApiKeyService;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AnthropicProxyController extends Controller
{
    protected ProxyService $service;

    public function __construct(ProxyService $service)
    {
        $this->service = $service;
    }

    /**
     * Anthropic Messages 代理入口
     */
    public function messages(Request $request): mixed
    {
        $apiKey = null;
        $bearerToken = $request->bearerToken();
        // Anthropic 兼容 x-api-key header
        if (!$bearerToken) {
            $bearerToken = $request->header('x-api-key');
        }

        if ($this->service->validateGlobalApiKey($bearerToken)) {
            // 全局密钥通过，不受密钥表限制
        } else {
            $apiKeyService = new ApiKeyService();
            $apiKey = $apiKeyService->validateBearerToken($bearerToken);

            if (!$apiKey) {
                return response()->json(['error' => ['message' => '无效的API密钥', 'type' => 'auth_error', 'code' => 401]], 401);
            }

            if (!$apiKey->isActive()) {
                return response()->json(['error' => ['message' => 'API密钥已禁用或过期', 'type' => 'auth_error', 'code' => 401]], 401);
            }
        }

        $inboundProtocol = new AnthropicMessagesInboundProtocol();
        $canonicalRequest = $inboundProtocol->parse($request);

        if (empty($canonicalRequest['model'])) {
            return response()->json(['error' => ['message' => 'model参数不能为空', 'type' => 'invalid_request', 'code' => 400]], 400);
        }

        return $this->service->chatCompletions($canonicalRequest, $request->ip(), $apiKey);
    }
}

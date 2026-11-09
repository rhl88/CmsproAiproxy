<?php

namespace App\Apps\CmsproAiproxy\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * 代理API请求级限流中间件
 *
 * 替代框架 throttle:aiproxy 中间件：全局异常兜底渲染器（bootstrap/app.php）
 * 会把 ThrottleRequestsException 在非 JSON 请求下渲染成 500 调试页，丢失 429
 * 语义。本中间件在超限时直接返回 OpenAI 兼容的 429 JSON 响应（不走异常路径），
 * 限流维度与配置与原 limiter 保持一致：
 * - 配置 app_cmspro_aiproxy_request_rate_limit（默认 200/分钟，0 表示不限制）
 * - 维度优先级：Bearer Token > x-api-key（Anthropic）> x-goog-api-key（Gemini）> 客户端IP
 */
class RequestRateLimit
{
    /** 限流配置 code */
    protected const CONFIG_CODE = 'app_cmspro_aiproxy_request_rate_limit';

    /** 配置默认值（每分钟） */
    protected const DEFAULT_LIMIT = 200;

    /** 配置上限保护（防误配超大值失去保护意义） */
    protected const MAX_LIMIT = 100000;

    /** 窗口时长（秒） */
    protected const DECAY_SECONDS = 60;

    public function handle(Request $request, Closure $next): mixed
    {
        // Go 透传内部接口（决策/日志回调）豁免：与客户端实际请求 1:1 配套
        // 且携带客户端原样 Authorization 头，重复计数会折半有效限额
        if (str_starts_with($request->path(), 'api/aiproxy/internal/')) {
            return $next($request);
        }

        $limit = $this->resolveLimit();

        // 0 表示不限制
        if ($limit <= 0) {
            return $next($request);
        }

        $key = 'aiproxy:' . $this->resolveKey($request);

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $retryAfter = max(1, RateLimiter::availableIn($key));

            return response()->json([
                'error' => [
                    'message' => "请求过于频繁，请在 {$retryAfter} 秒后重试",
                    'type' => 'rate_limit_error',
                    'code' => 'rate_limit_exceeded',
                ],
            ], 429, [
                'Retry-After' => (string) $retryAfter,
                'x-ratelimit-limit-requests' => (string) $limit,
                'x-ratelimit-remaining-requests' => '0',
                'x-ratelimit-reset-requests' => $retryAfter . 's',
            ]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        $response = $next($request);
        $remaining = max(0, $limit - RateLimiter::attempts($key));

        // 响应头对齐 OpenAI 标准（官方 SDK 依赖这些头做 429 自动退避重试），
        // 仅请求级（RPM）维度；Token 级（TPM）头未限流不返回，避免虚假信息。
        // 流式响应（SSE）为 Symfony StreamedResponse，无 withHeaders 方法，
        // 统一通过 headers Bag 写入（对 Illuminate Response 同样适用，此时流尚未开始发送）
        $response->headers->set('x-ratelimit-limit-requests', (string) $limit);
        $response->headers->set('x-ratelimit-remaining-requests', (string) $remaining);
        $response->headers->set('x-ratelimit-reset-requests', RateLimiter::availableIn($key) . 's');

        return $response;
    }

    /**
     * 读取限流配置（读取失败按默认值）
     */
    protected function resolveLimit(): int
    {
        try {
            $configured = (int) (\App\Models\ConfigItem::where('code', self::CONFIG_CODE)->value('value') ?? self::DEFAULT_LIMIT);
        } catch (\Throwable $e) {
            return self::DEFAULT_LIMIT;
        }

        if ($configured <= 0) {
            return 0;
        }

        return min($configured, self::MAX_LIMIT);
    }

    /**
     * 限流维度：API Key 优先、IP 兜底
     */
    protected function resolveKey(Request $request): string
    {
        $key = $request->bearerToken()
            ?: $request->header('x-api-key')
            ?: $request->header('x-goog-api-key')
            ?: $request->ip();

        return (string) $key;
    }
}

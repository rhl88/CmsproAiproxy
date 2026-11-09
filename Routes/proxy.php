<?php

use App\Apps\CmsproAiproxy\Controllers\Proxy\AiproxyController;
use App\Apps\CmsproAiproxy\Controllers\Proxy\AnthropicProxyController;
use App\Apps\CmsproAiproxy\Controllers\Proxy\GeminiProxyController;
use App\Apps\CmsproAiproxy\Controllers\Proxy\InternalController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

// Go 透传内部接口（仅供本机 CmsproLocalservice 的 Go AI 透传处理器回调）：
// 决策/日志回调与客户端实际请求 1:1 配套，鉴权由决策接口按客户端原样
// Authorization 头完成，不占请求级限流（见 RequestRateLimit 路径豁免）
Route::prefix('api/aiproxy/internal')->controller(InternalController::class)->group(function () {
    Route::post('dispatch', 'dispatch');
    Route::post('log-callback', 'logCallback');
});

// OpenAI Compatible 入口
Route::prefix('api/v1')->group(function () {
    Route::get('/', [AiproxyController::class, 'models']);
    Route::post('chat/completions', [AiproxyController::class, 'chatCompletions']);
    Route::get('models', [AiproxyController::class, 'models']);
    Route::get('dashboard/billing/usage', [AiproxyController::class, 'billingUsage']);
});

// Gemini 入口
Route::prefix('api/gemini/v1beta')->group(function () {
    Route::post('models/{model}:generateContent', [GeminiProxyController::class, 'generateContent']);
    Route::post('models/{model}:streamGenerateContent', [GeminiProxyController::class, 'generateContent']);
});

// Anthropic 入口
Route::prefix('api/anthropic/v1')->group(function () {
    Route::post('messages', [AnthropicProxyController::class, 'messages']);
});

// ===== 压测专用 Mock 上游 =====
// 仅开发环境注册 + 仅本机 IP 可访问（双重守卫，生产环境路由不存在）。
// 模拟上游「组级限流」行为，用于高压下验证熔断/降级/止损/限流机制：
// - 剧本 rpm（默认）：每渠道每 60 秒窗口前 N 次（N=X-Mock-Budget，默认30）返回 200，
//   超出返回 429，响应体刻意携带 quota 字样（复现日日新真实特征，验证不误判额度耗尽）
// - 剧本 quota：全部返回结构化 quota_exceeded（验证 330 分钟禁用 + 连击止损）
// - 剧本 ok：全部 200（验证健康链路吞吐）
// 渠道归属按 Bearer Key 中的 ch{n} 前缀识别（测试 Key 命名 sk-mock-ch{n}-key{j}）
if (app()->environment('local')) {
    Route::prefix('api/v1/mock-upstream')->group(function () {
        // 剧本切换/查询/计数重置（GET ?script=rpm|quota|ok，&reset=1 重置计数）
        Route::get('script', function (Request $request) {
            if (!in_array($request->ip(), ['127.0.0.1', '::1'])) {
                return response()->json(['error' => ['message' => 'forbidden']], 403);
            }
            if ($request->get('reset')) {
                $keys = Cache::get('aiproxy_mock:channels', []);
                foreach ($keys as $ch) {
                    Cache::forget("aiproxy_mock:count:{$ch}");
                }
            }
            if ($script = $request->get('script')) {
                Cache::put('aiproxy_mock:script', $script, 3600);
            }
            return response()->json([
                'script' => Cache::get('aiproxy_mock:script', 'rpm'),
                'budget' => Cache::get('aiproxy_mock:budget', 30),
            ]);
        });

        // 预算调整（每渠道每窗口成功配额，默认 30）
        Route::get('budget', function (Request $request) {
            if (!in_array($request->ip(), ['127.0.0.1', '::1'])) {
                return response()->json(['error' => ['message' => 'forbidden']], 403);
            }
            if ($budget = (int) $request->get('value')) {
                Cache::put('aiproxy_mock:budget', max(1, $budget), 3600);
            }
            return response()->json(['budget' => Cache::get('aiproxy_mock:budget', 30)]);
        });

        Route::post('chat/completions', function (Request $request) {
            if (!in_array($request->ip(), ['127.0.0.1', '::1'])) {
                return response()->json(['error' => ['message' => 'forbidden']], 403);
            }

            // 模拟真实上游时延（50ms），让 FPM 并发瓶颈更贴近真实
            usleep(50000);

            $script = Cache::get('aiproxy_mock:script', 'rpm');
            $bearer = $request->bearerToken() ?: '';

            if ($script === 'quota') {
                // 结构化额度耗尽（明确短语 insufficient_quota / quota_exceeded，验证真 quota 分支）
                return response()->json([
                    'error' => [
                        'message' => 'Workspace allocated quota exceeded, please increase your quota limit.',
                        'type' => 'quota_exceeded',
                        'code' => 'insufficient_quota',
                    ],
                ], 429);
            }

            if ($script === 'ok') {
                return response()->json(mockCompletion($bearer));
            }

            // rpm 剧本：按渠道（ch 前缀）独立计数，窗口 60 秒（原子自增防高压竞态）
            $channelNo = 'unknown';
            if (preg_match('/ch(\d+)/', $bearer, $m)) {
                $channelNo = $m[1];
            }
            $countKey = "aiproxy_mock:count:{$channelNo}";
            $count = (int) Cache::increment($countKey);
            if ($count === 1) {
                Cache::put($countKey, 1, 60);
            }

            // 登记渠道号（供重置）
            $channels = Cache::get('aiproxy_mock:channels', []);
            if (!in_array($channelNo, $channels)) {
                $channels[] = $channelNo;
                Cache::put('aiproxy_mock:channels', $channels, 3600);
            }

            $budget = (int) Cache::get('aiproxy_mock:budget', 30);
            if ($count < $budget) {
                return response()->json(mockCompletion($bearer));
            }

            // 复现日日新特征：rpm exhausted 响应体携带 quota 字样（子串命中但非精确短语）
            return response()->json([
                'error' => [
                    'message' => 'rpm exhausted: workspace quota window reached, retry later',
                    'type' => 'rate_limit_error',
                    'code' => 1002,
                ],
            ], 429);
        });
    });
}

if (!function_exists('mockCompletion')) {
    /**
     * 构造 OpenAI 兼容的 chat completion 成功响应（压测 Mock 用）
     */
    function mockCompletion(string $key): array
    {
        return [
            'id' => 'chatcmpl-mock-' . substr(md5($key . microtime()), 0, 12),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => 'stress-model',
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => 'ok'],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 2, 'total_tokens' => 12],
        ];
    }
}

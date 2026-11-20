<?php

namespace App\Apps\CmsproAiproxy\Controllers\Admin;

use App\Apps\CmsproAiproxy\Adapters\ClineAdapter;
use App\Apps\CmsproAiproxy\Services\ContextProbeService;
use App\Enums\Status;
use App\Http\Responses\ApiResponse;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

class SettingsController extends Controller
{
    public function index(): array
    {
        $settings = [];
        $keys = ['api_key', 'global_timeout', 'max_fallback_channels', 'log_retention_days', 'enable_stats', 'verify_ssl',
                 'user_key_enabled', 'user_key_max_count', 'key_min_interval', 'user_key_groups',
                 'max_total_attempts', 'quota_disable_minutes', 'channel_min_interval', 'request_rate_limit',
                 'debug_logs', 'auto_priority_enabled', 'sticky_session_enabled', 'sticky_session_ttl',
                 'forward_channel'];

        foreach ($keys as $key) {
            $item = ConfigItem::where('code', 'app_cmspro_aiproxy_' . $key)->first();
            $settings[$key] = $item ? $item->value : '';
        }

        // 用户组选项：允许申请密钥的用户组复选框数据源
        $settings['user_group_options'] = \App\Models\UserGroup::query()
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->toArray();

        // api_key 脱敏（保留完整值供前端回填）
        if (!empty($settings['api_key']) && strlen($settings['api_key']) >= 8) {
            $settings['api_key_masked'] = substr($settings['api_key'], 0, 4) . '****' . substr($settings['api_key'], -4);
        } else {
            $settings['api_key_masked'] = empty($settings['api_key']) ? '' : '****';
        }

        // 同步用户端菜单显隐状态
        $userKeyEnabled = (string) ($settings['user_key_enabled'] ?? '') === '1';
        \App\Models\AdminMenu::where('app_id', 'cmspro.aiproxy')
            ->where('terminal_type', 'user')
            ->update(['visible' => $userKeyEnabled ? 1 : 0, 'status' => $userKeyEnabled ? 1 : 0]);

        // 本地服务应用（cmspro.localservice）状态：控制「转发通道」开关可用性与 Go 接入地址展示
        $localserviceInstalled = $this->isLocalserviceAvailable();
        $settings['localservice_installed'] = $localserviceInstalled;
        $settings['localservice_running'] = false;
        $settings['go_relay_url'] = '';
        if ($localserviceInstalled) {
            $manager = app(\App\Apps\CmsproLocalservice\Services\ServiceManager::class);
            $settings['localservice_running'] = $manager->isRunning();
            // Aiproxy 对外入口固定 /api/v1/*，Go 端点按透传通用路由拼装
            $settings['go_relay_url'] = $manager->relayBaseUrl() . '/open/llm/aiproxy/v1/chat/completions';
        }

        return ApiResponse::success($settings);
    }

    public function update(Request $request): array
    {
        $data = $request->all();

        // 转发通道由 switch 开关提交（'1'/'go'），归一化为通道值 go/php；
        // 开启 Go 通道前校验本地服务应用可用，避免切换后透传端点不存在
        if (array_key_exists('forward_channel', $data)) {
            if (in_array((string) $data['forward_channel'], ['1', 'go', 'true', 'on'], true)) {
                if (!$this->isLocalserviceAvailable()) {
                    return ApiResponse::error(400, '本地服务应用（cmspro.localservice）未安装或未启用，无法开启 Go 通道；请先在「应用」中安装并启用后再操作');
                }
                $data['forward_channel'] = 'go';
            } else {
                $data['forward_channel'] = 'php';
            }
        }

        // 挂到应用自身配置分组（框架按 manifest 注册，app_id 非空），
        // 避免创建 app_id 为空的分组泄露到系统设置/系统配置页面
        $group = ConfigGroup::firstOrCreate(
            ['code' => 'app_cmspro_aiproxy_proxy_settings'],
            ['name' => '代理设置', 'app_id' => 'cmspro.aiproxy', 'sort' => 0, 'status' => Status::ENABLED]
        );

        foreach ($data as $key => $value) {
            if (in_array($key, ['api_key', 'global_timeout', 'max_fallback_channels', 'log_retention_days', 'enable_stats', 'verify_ssl',
                                 'user_key_enabled', 'user_key_max_count', 'key_min_interval', 'user_key_groups',
                                 'max_total_attempts', 'quota_disable_minutes', 'channel_min_interval', 'request_rate_limit',
                                 'auto_priority_enabled', 'sticky_session_enabled', 'sticky_session_ttl',
                                 'forward_channel'])) {
                // 允许申请用户组：数组转为逗号分隔的组ID字符串存储
                if ($key === 'user_key_groups' && is_array($value)) {
                    $value = implode(',', array_filter($value, 'is_numeric'));
                }
                $type = match ($key) {
                    'api_key' => 'password',
                    'global_timeout', 'max_fallback_channels', 'log_retention_days', 'user_key_max_count', 'key_min_interval', 'max_total_attempts', 'quota_disable_minutes', 'channel_min_interval', 'request_rate_limit', 'sticky_session_ttl' => 'number',
                    default => 'text',
                };

                ConfigItem::updateOrCreate(
                    ['code' => 'app_cmspro_aiproxy_' . $key],
                    [
                        'group_id' => $group->id,
                        'value' => (string) $value,
                        'type' => $type,
                        'name' => $key,
                    ]
                );
            }
        }

        // 同步用户端菜单显隐：user_key_enabled 开启时显示，关闭时隐藏
        if (array_key_exists('user_key_enabled', $data)) {
            $enabled = (string) $data['user_key_enabled'] === '1';
            \App\Models\AdminMenu::where('app_id', 'cmspro.aiproxy')
                ->where('terminal_type', 'user')
                ->update(['visible' => $enabled ? 1 : 0, 'status' => $enabled ? 1 : 0]);
        }

        return ApiResponse::success();
    }

    /**
     * 检查本地服务应用（cmspro.localservice）是否可用（Go 通道依赖）
     *
     * 先查类可加载，再查应用安装状态。
     */
    protected function isLocalserviceAvailable(): bool
    {
        if (!class_exists(\App\Apps\CmsproLocalservice\Services\ServiceManager::class)) {
            return false;
        }

        try {
            return \App\Models\AppModel::where('app_id', 'cmspro.localservice')
                ->installed()
                ->exists();
        } catch (\Throwable $e) {
            // 应用安装表不可用时按未安装处理，避免阻断设置页
            return false;
        }
    }

    /**
     * 接口测试：由后端 PHP 代理请求上游接口并转发 SSE 流式响应
     * 避免浏览器直接请求上游时因 CORS / Mixed Content 被拦截
     */
    public function testChat(Request $request)
    {
        $data = $request->validate([
            'protocol' => 'required|in:openai,gemini,anthropic,cline',
            'base_url' => 'required|string',
            'api_key' => 'nullable|string',
            'model' => 'required|string',
            'messages' => 'required|array',
            'reasoning_effort' => 'nullable|in:low,medium,high',
        ]);

        [$url, $headers, $body] = $this->buildTestRequest($data);

        return response()->stream(
            function () use ($url, $headers, $body) {
                $this->forwardUpstreamStream($url, $headers, $body);
            },
            200,
            [
                'Content-Type' => 'text/event-stream',
                'Cache-Control' => 'no-cache',
                'X-Accel-Buffering' => 'no',
            ]
        );
    }

    /**
     * 接口测试：探测模型真实可用上下文上限
     *
     * 策略（参考 OpenAI 兼容生态通用做法）：
     * 1. 优先读取上游 /models 元信息中的标称上下文，作为二分上界初值；
     * 2. 二分构造「干草堆 + needle」长文本请求，识别硬超限（报错）与静默截断（响应正常但丢失编码）；
     * 3. 输出实测安全输入上限，并按「总窗口 = 输入 + 输出」给出网关 guard_limit 建议。
     *
     * 探测会消耗较多 token，仅供后台手动触发，不进入线上请求链路。
     */
    public function probeContext(Request $request)
    {
        $data = $request->validate([
            'protocol' => 'required|in:openai,gemini,anthropic,cline',
            'base_url' => 'required|string',
            'api_key' => 'nullable|string',
            'model' => 'required|string|max:255',
            'max_limit' => 'nullable|integer|min:2048|max:4194304',
        ]);

        return response()->stream(
            function () use ($data) {
                $this->runContextProbe($data);
            },
            200,
            [
                'Content-Type' => 'text/event-stream',
                'Cache-Control' => 'no-cache',
                'X-Accel-Buffering' => 'no',
            ]
        );
    }

    /**
     * 执行上下文探测主流程，通过 SSE 逐步推送进度
     */
    protected function runContextProbe(array $data): void
    {
        // 探测由多次上游长请求组成，需忽略 PHP 默认脚本超时
        @set_time_limit(0);

        try {
            $probe = $this->bootProbe($data);
            $result = $this->runProbeLoop($probe);

            if ($result['error'] !== null) {
                // 非上下文类错误（鉴权/路径/限流等）无法继续二分，直接终止并提示原因
                $this->emitProbeEvent(['type' => 'error', 'message' => $result['error']]);
            } elseif ($result['low'] <= 0) {
                $this->emitProbeEvent([
                    'type' => 'error',
                    'message' => '所有探测请求均未通过（最小探测规模 512 token 亦失败）。'
                        . $this->describeLastProbe($result['last'] ?? null)
                        . '；请检查协议、接口地址、密钥与模型 ID，或更换能按指令回显的模型重试',
                ]);
            } else {
                $this->emitProbeDone($probe, $result);
            }

            $this->finishProbeStream();
        } catch (ConnectException $e) {
            $this->emitProbeEvent(['type' => 'error', 'message' => '连接上游失败：' . $e->getMessage()]);
            $this->finishProbeStream();
        } catch (\Throwable $e) {
            $this->emitProbeEvent(['type' => 'error', 'message' => '探测异常：' . $e->getMessage()]);
            $this->finishProbeStream();
        }
    }

    /**
     * 初始化探测上下文：读取元信息、生成 needle、确定二分上界
     */
    protected function bootProbe(array $data): array
    {
        $service = app(ContextProbeService::class);
        $emit = fn (array $payload) => $this->emitProbeEvent($payload);

        $emit(['type' => 'stage', 'message' => '读取上游模型元信息…']);
        [$nominalContext, $nominalOutput] = $this->fetchNominalContext($data);
        $emit([
            'type' => 'nominal',
            'context' => $nominalContext,
            'max_output' => $nominalOutput,
        ]);

        $upper = $this->resolveProbeUpperBound($data, $nominalContext);
        $emit(['type' => 'stage', 'message' => '开始二分探测，上界 ' . $upper . ' token…']);

        return [
            'service' => $service,
            'data' => $data,
            'needle' => $service->makeNeedle(),
            'emit' => $emit,
            'factor' => 1.0,
            'attempt' => 0,
            'upper' => $upper,
            'nominal_context' => $nominalContext,
            'nominal_max_output' => $nominalOutput,
            'started_at' => microtime(true),
        ];
    }

    /**
     * 执行二分探测循环
     *
     * @return array{low: int, high: int, error: string|null, last: array|null}
     */
    protected function runProbeLoop(array &$probe): array
    {
        $low = 0;
        $high = $probe['upper'];
        $last = null;

        // 区间收敛到 1K 内即停止；最多 14 次请求（覆盖 4M 上界）
        while ($high - $low > ContextProbeService::CONVERGENCE
            && $probe['attempt'] < 14
            && connection_aborted() === 0
        ) {
            $mid = $this->nextProbeTarget($low, $high);
            $probe['attempt']++;
            $result = $this->probeOnce($probe, $mid);
            $last = ['target' => $mid] + $result;

            if ($result['result'] === 'error') {
                return ['low' => $low, 'high' => $high, 'error' => $result['message'], 'last' => $last];
            }

            if ($result['result'] === 'ok') {
                $low = $mid;
                $probe['factor'] = $this->calibrateFactor($result, $probe['factor']);
            } else {
                // 硬超限与静默截断都说明该规模不可用
                $high = $mid;
            }
        }

        return ['low' => $low, 'high' => $high, 'error' => null, 'last' => $last];
    }

    /**
     * 描述最后一次探测结果，供全部失败时诊断
     */
    protected function describeLastProbe(?array $last): string
    {
        if (empty($last)) {
            return '未获取到有效响应';
        }

        $reply = trim((string) ($last['reply'] ?? ''));
        $detail = $reply === ''
            ? '模型回复为空（可能思考 token 占满输出或上游截断）'
            : '最后回复：' . $reply;

        return '最后探测规模 ' . (int) ($last['target'] ?? 0) . ' token，' . $detail;
    }

    /**
     * 计算下一个二分探测目标（按 512 token 对齐）
     */
    protected function nextProbeTarget(int $low, int $high): int
    {
        $mid = (int) (floor((($low + $high) / 2) / 512) * 512);

        return $mid <= $low ? $low + 512 : $mid;
    }

    /**
     * 推送探测完成事件
     */
    protected function emitProbeDone(array $probe, array $result): void
    {
        $limits = $probe['service']->computeGuardLimit($result['low']);
        $probe['emit']([
            'type' => 'done',
            'safe_max_input' => $result['low'],
            'upper_bound' => $result['high'],
            'guard_limit' => $limits['guard_limit'],
            'reserve_output' => $limits['reserve_output'],
            'safety_gap' => $limits['safety_gap'],
            'nominal_context' => $probe['nominal_context'],
            'nominal_max_output' => $probe['nominal_max_output'],
            'attempts' => $probe['attempt'],
            'duration_ms' => (int) round((microtime(true) - $probe['started_at']) * 1000),
        ]);
    }

    /**
     * 读取上游 /models 元信息中的标称上下文与最大输出
     *
     * @return array{0: int|null, 1: int|null}
     */
    protected function fetchNominalContext(array $data): array
    {
        try {
            [$url, $headers] = $this->buildModelsRequest(
                $data['protocol'],
                rtrim($data['base_url'], '/'),
                $data['api_key'] ?? ''
            );
            $client = new Client([
                'timeout' => 20,
                'connect_timeout' => 10,
                'http_errors' => false,
                'verify' => $this->shouldVerifySsl(),
                'allow_redirects' => false,
            ]);
            $response = $client->get($url, ['headers' => $headers]);
            if ($response->getStatusCode() >= 400) {
                return [null, null];
            }

            return app(ContextProbeService::class)->extractNominalContext(
                $data['protocol'],
                (string) $response->getBody(),
                $data['model']
            );
        } catch (\Throwable $e) {
            // 元信息缺失不影响二分探测（仅上界初值保守化），记录日志即可
            Log::info('SettingsController::fetchNominalContext 模型元信息读取失败（非致命）', [
                'model' => $data['model'] ?? '',
                'error' => $e->getMessage(),
            ]);
            return [null, null];
        }
    }

    /**
     * 解析探测上界：显式参数 > 元信息标称值 > 默认 128k
     */
    protected function resolveProbeUpperBound(array $data, ?int $nominalContext): int
    {
        $upper = $data['max_limit'] ?? $nominalContext ?? ContextProbeService::DEFAULT_MAX_LIMIT;
        $upper = (int) $upper;

        return min(
            max($upper, ContextProbeService::MIN_LIMIT * 2),
            ContextProbeService::ABSOLUTE_MAX_LIMIT
        );
    }

    /**
     * 发起一次探测请求并返回判定结果
     *
     * @return array{result: string, message: string, prompt_tokens: int|null, reply: string, estimated: int}
     */
    protected function probeOnce(array $probe, int $target): array
    {
        $service = $probe['service'];
        // 按上游真实计费口径校准干草堆规模，减少估算偏差
        $factor = max(0.2, min(3.0, (float) $probe['factor']));
        $haystack = $service->buildHaystack((int) round($target / $factor), $probe['needle']);
        [$url, $headers, $body] = $service->buildRequest($probe['data'], $haystack['prompt']);

        $probe['emit']([
            'type' => 'probe_start',
            'attempt' => $probe['attempt'],
            'target' => $target,
            'estimated' => $haystack['estimated_tokens'],
        ]);

        $client = new Client([
            'timeout' => 300,
            'connect_timeout' => 15,
            'http_errors' => false,
            'verify' => $this->shouldVerifySsl(),
            'allow_redirects' => false,
        ]);

        $startedAt = microtime(true);
        $response = $client->post($url, ['headers' => $headers, 'json' => $body]);
        $elapsed = (int) round((microtime(true) - $startedAt) * 1000);

        $judge = $service->judge(
            $probe['data']['protocol'],
            $response->getStatusCode(),
            (string) $response->getBody(),
            $probe['needle']
        );
        $judge['duration_ms'] = $elapsed;
        $judge['estimated'] = $haystack['estimated_tokens'];

        $probe['emit']([
            'type' => 'probe_result',
            'attempt' => $probe['attempt'],
            'target' => $target,
            'result' => $judge['result'],
            'message' => $judge['message'],
            'prompt_tokens' => $judge['prompt_tokens'],
            'reply' => $judge['reply'] ?? '',
            'estimated' => $haystack['estimated_tokens'],
            'duration_ms' => $elapsed,
        ]);

        return $judge;
    }

    /**
     * 依据上游 usage.prompt_tokens 校准本地 token 估算系数
     */
    protected function calibrateFactor(array $result, float $current): float
    {
        $promptTokens = $result['prompt_tokens'] ?? null;
        $estimated = $result['estimated'] ?? 0;
        if (!is_numeric($promptTokens) || $estimated <= 0) {
            return $current;
        }

        $ratio = (float) $promptTokens / (float) $estimated;

        return $ratio >= 0.3 && $ratio <= 3.0 ? $ratio : $current;
    }

    /**
     * 输出 SSE 探测事件
     */
    protected function emitProbeEvent(array $payload): void
    {
        echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }

    /**
     * 结束探测 SSE 流
     */
    protected function finishProbeStream(): void
    {
        echo 'data: [DONE]' . "\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }

    /**
     * 接口测试：测试连接并获取上游模型列表
     * 由后端 PHP 请求上游 /models 接口，避免浏览器 CORS 限制
     */
    public function testConnection(Request $request): array
    {
        $data = $request->validate([
            'protocol' => 'required|in:openai,gemini,anthropic,cline',
            'base_url' => 'required|string',
            'api_key' => 'nullable|string',
        ]);

        [$url, $headers] = $this->buildModelsRequest(
            $data['protocol'],
            rtrim($data['base_url'], '/'),
            $data['api_key'] ?? ''
        );

        try {
            $client = new Client([
                'timeout' => 30,
                'connect_timeout' => 10,
                'http_errors' => false,
                'verify' => $this->shouldVerifySsl(),
            ]);

            $response = $client->get($url, ['headers' => $headers]);
            $statusCode = $response->getStatusCode();
            $body = $response->getBody()->getContents();

            if ($statusCode >= 400) {
                return ApiResponse::error(50003, '上游返回 HTTP ' . $statusCode . '：' . $body);
            }

            $models = $this->parseModelsResponse($data['protocol'], $body);

            if (empty($models)) {
                return ApiResponse::error(50004, '未能获取到模型列表，请检查接口地址和协议');
            }

            return ApiResponse::success([
                'models' => $models,
                'count' => count($models),
            ]);
        } catch (ConnectException $e) {
            return ApiResponse::error(50005, '连接上游失败：' . $e->getMessage());
        } catch (\Throwable $e) {
            return ApiResponse::error(50006, '测试请求异常：' . $e->getMessage());
        }
    }

    /**
     * 根据协议构造上游测试请求的 URL、headers、body
     */
    /**
     * 按协议构造上游测试请求（地址、请求头、请求体）
     *
     * @param array $data 测试参数：protocol/base_url/api_key/model/messages/reasoning_effort
     */
    protected function buildTestRequest(array $data): array
    {
        $protocol = $data['protocol'];
        $baseUrl = rtrim($data['base_url'], '/');
        $apiKey = $data['api_key'] ?? '';
        $model = $data['model'];
        $messages = $data['messages'];

        switch ($protocol) {
            case 'gemini':
                $url = $baseUrl . '/' . $model . ':streamGenerateContent?alt=sse';
                $body = [
                    'contents' => array_map(function ($m) {
                        return [
                            'role' => ($m['role'] ?? 'user') === 'assistant' ? 'model' : 'user',
                            'parts' => [['text' => $m['content'] ?? '']],
                        ];
                    }, $messages),
                ];
                $headers = [
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $apiKey,
                ];
                break;
            case 'anthropic':
                $url = $baseUrl . '/messages';
                $filtered = array_values(array_filter(
                    $messages,
                    fn ($m) => ($m['role'] ?? '') !== 'system'
                ));
                $body = [
                    'model' => $model,
                    'messages' => $filtered,
                    'max_tokens' => 4096,
                    'stream' => true,
                ];
                $headers = [
                    'Content-Type' => 'application/json',
                    'x-api-key' => $apiKey,
                    'anthropic-version' => '2023-06-01',
                ];
                break;
            default: // openai / cline
                $url = $baseUrl . '/chat/completions';
                $body = [
                    'model' => $model,
                    'messages' => $messages,
                    'stream' => true,
                ];
                // 推理强度：非空时下发，由上游以 reasoning_content 返回思考过程
                if (!empty($data['reasoning_effort'])) {
                    $body['reasoning_effort'] = $data['reasoning_effort'];
                }
                $headers = [
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $apiKey,
                ];
                // Cline：附加产品标识头，否则受限模型返回 403
                // （"only available via Cline product surfaces"）
                if ($protocol === 'cline') {
                    $headers += ClineAdapter::PRODUCT_HEADERS;
                }
        }

        return [$url, $headers, $body];
    }

    /**
     * 发起 Guzzle 流式请求并转发 SSE 数据到客户端
     */
    protected function forwardUpstreamStream(string $url, array $headers, array $body): void
    {
        try {
            $client = new Client([
                'timeout' => 60,
                'connect_timeout' => 10,
                'http_errors' => false,
                'verify' => $this->shouldVerifySsl(),
                // 禁用重定向：测试连接时不跟随 302，避免重定向到登录页被误认为成功
                'allow_redirects' => false,
            ]);

            $response = $client->post($url, [
                'headers' => $headers,
                'json' => $body,
                'stream' => true,
            ]);

            $statusCode = $response->getStatusCode();
            // SSE 流式响应应为 200，3xx（重定向）视为错误（避免登录页 HTML 被原样转发导致前端无响应）
            if ($statusCode !== 200) {
                $errorBody = '';
                try {
                    $errorBody = $response->getBody()->getContents();
                } catch (\Throwable) {
                }
                $this->emitSseError('上游返回 HTTP ' . $statusCode, 'upstream_error', $statusCode, $errorBody);
                return;
            }

            $stream = $response->getBody();
            while (!$stream->eof()) {
                $chunk = $stream->read(1024);
                if ($chunk !== '') {
                    echo $chunk;
                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();
                }
            }
        } catch (ConnectException $e) {
            $this->emitSseError('连接上游失败：' . $e->getMessage(), 'connect_error');
        } catch (\Throwable $e) {
            $this->emitSseError('测试请求异常：' . $e->getMessage(), 'test_error');
        }
    }

    /**
     * 输出 SSE 格式的错误事件并结束流
     */
    protected function emitSseError(string $message, string $type, int $code = 0, string $detail = ''): void
    {
        // 尝试从 detail（JSON 响应体）中提取上游/代理的错误消息，拼接到 message 中
        // 让前端能直接看到 503/4xx 的具体原因，而非仅看到 "上游返回 HTTP 503"
        if ($detail !== '') {
            $decoded = json_decode($detail, true);
            if (is_array($decoded)) {
                $upstreamMsg = $decoded['error']['message']
                    ?? $decoded['message']
                    ?? $decoded['error']
                    ?? null;
                if (is_string($upstreamMsg) && $upstreamMsg !== '') {
                    $message .= '：' . $upstreamMsg;
                    $detail = ''; // 已合并到 message，不再单独传 detail
                }
            }
        }

        $payload = [
            'error' => [
                'message' => $message,
                'type' => $type,
                'code' => $code,
            ],
        ];
        if ($detail !== '') {
            $payload['error']['detail'] = mb_substr($detail, 0, 500);
        }
        echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n\n";
        echo 'data: [DONE]' . "\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();
    }

    /**
     * 根据协议构造获取模型列表的请求 URL 和 headers
     */
    protected function buildModelsRequest(string $protocol, string $baseUrl, string $apiKey): array
    {
        // Cline 无标准 /models 端点（404），模型列表在 /ai/cline/recommended-models
        $url = $protocol === 'cline'
            ? $baseUrl . '/ai/cline/recommended-models'
            : $baseUrl . '/models';
        $headers = ['Accept' => 'application/json'];

        switch ($protocol) {
            case 'anthropic':
                $headers['x-api-key'] = $apiKey;
                $headers['anthropic-version'] = '2023-06-01';
                break;
            case 'cline':
                $headers['Authorization'] = 'Bearer ' . $apiKey;
                $headers += ClineAdapter::PRODUCT_HEADERS;
                break;
            case 'gemini':
            default: // openai
                $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        return [$url, $headers];
    }

    /**
     * 按协议解析上游模型列表响应，统一返回 [{id, name, type}] 格式
     */
    protected function parseModelsResponse(string $protocol, string $body): array
    {
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return [];
        }

        $models = [];

        switch ($protocol) {
            case 'cline':
                // Cline: /ai/cline/recommended-models 分组结构
                // { "recommended": [...], "free": [...], "clinePass": [...], "clineCloud": [...] }
                // 分组名写入 type 字段，便于区分免费与付费模型
                foreach (['recommended', 'free', 'clinePass', 'clineCloud'] as $group) {
                    foreach (($data[$group] ?? []) as $m) {
                        if (!is_array($m)) {
                            continue;
                        }
                        $id = (string) ($m['id'] ?? '');
                        if ($id !== '') {
                            $models[] = [
                                'id' => $id,
                                'name' => (string) ($m['name'] ?? $id),
                                'type' => $group,
                            ];
                        }
                    }
                }
                break;
            case 'gemini':
                // Gemini: { "models": [{ "name": "models/gemini-pro", "displayName": "Gemini Pro" }] }
                foreach ($data['models'] ?? [] as $m) {
                    $name = (string) ($m['name'] ?? '');
                    if (str_starts_with($name, 'models/')) {
                        $name = substr($name, 7);
                    }
                    if ($name !== '') {
                        $models[] = [
                            'id' => $name,
                            'name' => (string) ($m['displayName'] ?? $name),
                            'type' => '',
                        ];
                    }
                }
                break;
            case 'anthropic':
                // Anthropic: { "data": [{ "id": "claude-3-5-sonnet-20241022", "display_name": "Claude 3.5 Sonnet" }] }
                foreach ($data['data'] ?? [] as $m) {
                    $id = (string) ($m['id'] ?? '');
                    if ($id !== '') {
                        $models[] = [
                            'id' => $id,
                            'name' => (string) ($m['display_name'] ?? $id),
                            'type' => (string) ($m['type'] ?? ''),
                        ];
                    }
                }
                break;
            default: // openai
                // OpenAI 官方: { "data": [{ "id": "gpt-4", "owned_by": "openai" }] }
                // 兼容带友好名称的 OpenAI 兼容服务（本代理/vLLM/OpenRouter 等）：
                // name 优先取 name / display_name，缺失时回退 id；
                // type 优先取上游 type 字段（本代理输出分类分组名），缺失时回退 owned_by
                foreach ($data['data'] ?? [] as $m) {
                    $id = (string) ($m['id'] ?? '');
                    if ($id !== '') {
                        $models[] = [
                            'id' => $id,
                            'name' => (string) ($m['name'] ?? $m['display_name'] ?? $id),
                            'type' => (string) ($m['type'] ?? $m['owned_by'] ?? ''),
                        ];
                    }
                }
        }

        return $models;
    }

    /**
     * 是否启用 SSL 证书校验
     * 生产环境必须开启；本地开发若遇 cURL error 60 可临时关闭
     */
    protected function shouldVerifySsl(): bool
    {
        try {
            $value = ConfigItem::where('code', 'app_cmspro_aiproxy_verify_ssl')->value('value');
            return (bool) (int) ($value ?? 1);
        } catch (\Throwable $e) {
            return true;
        }
    }
}

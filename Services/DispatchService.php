<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Adapters\ClineAdapter;
use App\Apps\CmsproAiproxy\Models\ApiKey;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\Category;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Go 透传决策服务（CmsproLocalservice AI 透传处理器 CmsPro 侧对接层）
 *
 * 职责：
 * - dispatch：本机 Go 透传处理器收到客户端请求后调用本接口完成决策——
 *   鉴权、模型映射解析、渠道/Key 调度，返回上游地址/凭证/流控策略
 * - logCallback：Go 流转发结束后回调本接口，落调用日志并按结果维护
 *   渠道熔断/限流冷却与 Key 禁用状态
 *
 * 与 PHP 通道（ProxyService::chatCompletions）的关系：调度决策/日志/维护
 * 逻辑同源（继承 ProxyService 复用），仅 SSE 转发由 Go 承接
 * （goroutine 流式转发，不占用 php-cgi worker，解决长流填满进程池问题）。
 * PHP 通道入口行为完全不变，客户端手动替换接入地址即走 Go 通道。
 *
 * 协议范围约束：Go 透传处理器为 OpenAI SSE 格式，无 Gemini/Anthropic
 * 协议转换能力，因此决策调度仅选择 OpenAI 兼容（含 Cline，产品标识头经
 * auth_extra 下发）的上游渠道；Gemini/Anthropic 上游渠道自动跳过，其请求
 * 继续走 PHP 通道入口（PHP 侧有协议转换适配器）。
 *
 * 重试语义：Go 侧连接失败/空闲超时/401/403/429/402/5xx 且未向客户端输出
 * 实质数据时自动换号重试，重试请求携带 tried_account_ids（本应用语义为
 * 已试 channel_keys.id），决策时排除后按优先级继续调度，客户端全程无感。
 */
class DispatchService extends ProxyService
{
    /**
     * dispatch 租约缓存 key 前缀与 TTL
     *
     * 租约在 log-callback 时被 pull 消费（原子，天然防重放/防重复回调）；
     * Go 崩溃未回调时租约自动过期，防止状态悬挂
     */
    protected const CACHE_PREFIX = 'aiproxy:dispatch:';
    protected const CACHE_TTL = 900; // 15 分钟

    /**
     * 决策：为 Go 透传请求分配渠道与 Key
     *
     * @param string $rawBody    Go 决策请求原始 body（JSON）：保留原始字节供
     *                           客户端请求体对象模式保真解码（见 body 改写段）
     * @param string $authHeader 客户端原样透传的 Authorization 头（PHP 侧统一鉴权）
     * @param string $path       Go 解析出的转发路径（如 v1/chat/completions）
     * @return array ApiResponse 结构（code=0 时 data 含决策结果）
     */
    public function dispatch(string $rawBody, string $authHeader, string $path): array
    {
        // 调度字段（关联模式解码；body 的改写另行对象模式保真处理）
        $payload = json_decode($rawBody, true) ?: [];

        // 1. models 管理类端点本地短路：与 PHP 通道 GET /api/v1/models 一致
        //    （公开端点无需鉴权），不选 Key、不建租约、不发日志回调
        if ($this->isModelsPath($path)) {
            return ApiResponse::success([
                'local_response' => [
                    'status' => 200,
                    'body'   => $this->listModels(),
                ],
            ]);
        }

        // 2. 对外鉴权（与 PHP 通道 AiproxyController 同一开关、同一密钥语义）：
        //    全局超级密钥优先，其次查密钥表
        $token = str_starts_with($authHeader, 'Bearer ') ? substr($authHeader, 7) : $authHeader;
        $apiKey = null;
        if (!$this->validateGlobalApiKey($token !== '' ? $token : null)) {
            $apiKey = app(ApiKeyService::class)->validateBearerToken($token !== '' ? $token : null);
            if (!$apiKey) {
                return ApiResponse::error(401, '无效的API密钥');
            }
        }

        // 3. 客户端请求体：关联模式取调度字段，对象模式保真改写（见下方 body_override）
        $decoded = json_decode($rawBody);
        $bodyObj = is_object($decoded) ? ($decoded->body ?? null) : null;
        $bodyArray = is_array($payload['body'] ?? null) ? $payload['body'] : [];

        $clientModel = (string) ($payload['model'] ?? ($bodyArray['model'] ?? ''));
        if ($clientModel === '') {
            return ApiResponse::error(400, 'model参数不能为空');
        }

        $triedIds = array_map('intval', (array) ($payload['tried_account_ids'] ?? []));
        $clientIp = (string) ($payload['client_ip'] ?? '');

        // 4. 密钥级 RPM 闸门（与 PHP 通道同语义，仅首轮抢占：
        //    换号重试的后续决策不计入，避免重试放大限流计数）
        if ($apiKey && empty($triedIds) && !(new ApiKeyQuotaService())->acquireRpmSlot($apiKey->id)) {
            return ApiResponse::error(429, '请求频率超过该密钥 RPM 限制，请稍后重试');
        }

        $group = $apiKey ? ($apiKey->group_name ?? 'default') : 'default';
        $quotaMultiplier = $this->getGroupMultiplier($group);

        // 密钥额度预检：requests 与 tokens 均预检（对齐 PHP 通道）
        if ($apiKey) {
            $apiKeyQuotaService = new ApiKeyQuotaService();
            foreach (['requests', 'tokens'] as $quotaType) {
                $quotaResult = $apiKeyQuotaService->checkQuota($apiKey->id, $quotaType);
                if (!$quotaResult['allowed']) {
                    return ApiResponse::error(429, $quotaResult['reason']);
                }
            }
        }

        // 5. 候选渠道映射解析（与 PHP 通道 chatCompletions 同源）：
        //    Ability 路由命中的渠道优先，追加同分组+模型的候选降级渠道；
        //    未命中回退 resolveMappings 兜底
        $abilityService = app(AbilityService::class);
        $channel = $abilityService->getChannel($group, $clientModel, 0);
        if ($channel) {
            $mappings = collect([$this->buildAbilityMapping($channel, $clientModel)]);
            foreach ($abilityService->getCandidateChannels($group, $clientModel, $channel->id) as $candidate) {
                $mappings->push($this->buildAbilityMapping($candidate, $clientModel));
            }
        } else {
            $mappings = $this->resolveMappings($clientModel);
        }

        // 密钥分类权限检查（对齐 PHP 通道）
        if ($apiKey) {
            $mappings = $mappings->filter(function ($mapping) use ($apiKey) {
                return !$mapping->category_id || $apiKey->isCategoryAllowed($mapping->category_id);
            });
            if ($mappings->isEmpty()) {
                return ApiResponse::error(403, '该密钥无权访问模型 ' . $clientModel);
            }
        }

        if ($mappings->isEmpty()) {
            return ApiResponse::error(404, "模型 '{$clientModel}' 没有可用的渠道映射");
        }

        // 6. 会话亲和（粘性）调度：仅首轮应用（与 PHP 通道一致），
        //    换号重试的决策保持候选顺序由失败排除自然推进
        $sessionAffinity = app(SessionAffinityService::class);
        $sessionFingerprint = null;
        if ($sessionAffinity->isEnabled()) {
            $sessionFingerprint = $sessionAffinity->fingerprint($bodyArray, $clientIp, $apiKey);
            if ($sessionFingerprint !== null && empty($triedIds)) {
                $mappings = $sessionAffinity->apply($mappings, $sessionFingerprint);
            }
        }

        // 7. 渠道遍历调度：熔断/限流冷却/协议过滤/配额/闸门逐一检查，
        //    命中第一个可用渠道+Key 即返回决策（后续失败由 Go 换号重试重新决策）
        $circuitBreaker = app(CircuitBreakerService::class);
        $keyService = app(ChannelKeyService::class);
        $quotaService = new QuotaService();
        $protocolResolver = app(ProtocolResolverService::class);
        $maxFallback = max(1, (int) $this->getConfig('max_fallback_channels', 3));
        $attempted = 0;
        $lastMessage = null;

        foreach ($mappings as $mapping) {
            if ($attempted >= $maxFallback) {
                break;
            }

            $channel = $mapping->channel;
            if (!$channel || $channel->status !== 1) {
                continue;
            }

            // 熔断检查
            if (!$circuitBreaker->isAvailable($channel)) {
                continue;
            }

            // 渠道级限流冷却检查
            if ($circuitBreaker->isRateLimited($channel)) {
                $lastMessage = $lastMessage ?? '渠道处于限流冷却期，跳过';
                continue;
            }

            // 供应商级限流冷却检查
            if ($circuitBreaker->isVendorRateLimited($channel)) {
                $lastMessage = $lastMessage ?? '供应商处于限流冷却期，跳过该渠道';
                continue;
            }

            // 协议范围过滤：Go 透传仅支持 OpenAI 兼容上游（含 Cline），
            // Gemini/Anthropic 上游的原始协议响应客户端无法解析，跳过
            // （这些渠道的请求继续走 PHP 通道，由适配器完成协议转换）
            $protocolCode = $protocolResolver->resolveUpstreamProtocolCode($channel);
            if (!in_array($protocolCode, ['openai_compatible', 'cline'], true)) {
                continue;
            }

            // 无可用 API Key 的渠道：跳过不计数（对齐 PHP 通道，避免占满降级预算）
            if ($keyService->getEnabledKeyCount($channel) < 1) {
                $lastMessage = $lastMessage ?? '渠道没有可用的API密钥';
                continue;
            }

            $attempted++;

            // 渠道配额预检：requests 与 tokens 均超限即跳过该渠道
            foreach (['requests', 'tokens'] as $quotaType) {
                $quotaResult = $quotaService->checkQuota($channel->id, $mapping->actual_model, $quotaType);
                if (!$quotaResult['allowed']) {
                    $this->debugLog('warning', 'AI代理Go通道配额不足', [
                        'model' => $clientModel,
                        'channel' => $channel->name,
                        'quota_type' => $quotaType,
                        'reason' => $quotaResult['reason'],
                    ]);
                    $lastMessage = $quotaResult['reason'];
                    continue 2;
                }
            }

            // 渠道级（组级）RPM 闸门：间隔未到跳过该渠道（对齐 PHP 通道）
            if (!$keyService->acquireChannelSlot($channel, $mapping->actual_model)) {
                $lastMessage = $lastMessage ?? '渠道级请求间隔未到，跳过该渠道';
                continue;
            }

            // Key 调度（含换号重试已试 Key 排除）
            [$keyRecord, $keyValue, $keyError] = $this->pickChannelKey($channel, $triedIds);
            if ($keyError !== null) {
                $lastMessage = $keyError;
                continue;
            }

            // 统一兜底：parameter_rules 缺失时从映射表补齐（对齐 PHP 通道），
            // 供 max_output_tokens 截断逻辑读取
            if (empty($mapping->parameter_rules)) {
                $dbMapping = ModelMapping::where('channel_id', $channel->id)
                    ->where('actual_model', $mapping->actual_model)
                    ->where('status', 1)
                    ->orderBy('priority', 'desc')
                    ->first();
                if ($dbMapping) {
                    $mapping->parameter_rules = $dbMapping->parameter_rules;
                }
            }

            // 8. 客户端原始请求体改写（Go 决策请求随 body 上送原始请求体）：
            //    上游模型名回写；流式请求未显式传 include_usage 时兜底注入；
            //    按映射 max_output_tokens 截断客户端 max_tokens（对齐 PHP 通道）。
            //    对象模式（stdClass）解码保真嵌套空对象——关联数组模式会把
            //    tools[].function.parameters:{} 等空对象变形为空数组，严格上游
            //    （JSON Schema 校验）直接 400
            $bodyOverride = null;
            if ($bodyObj instanceof \stdClass) {
                $bodyObj->model = $mapping->actual_model;
                if (!empty($bodyObj->stream)) {
                    $streamOptions = (isset($bodyObj->stream_options) && $bodyObj->stream_options instanceof \stdClass)
                        ? $bodyObj->stream_options
                        : new \stdClass();
                    if (!property_exists($streamOptions, 'include_usage')) {
                        $streamOptions->include_usage = true;
                    }
                    $bodyObj->stream_options = $streamOptions;
                }
                $maxOutput = $mapping->max_output_tokens;
                if ($maxOutput !== null && $maxOutput > 0) {
                    $clientMax = isset($bodyObj->max_tokens) ? (int) $bodyObj->max_tokens : null;
                    if ($clientMax === null || $clientMax > $maxOutput) {
                        $bodyObj->max_tokens = $maxOutput;
                    }
                }
                $bodyOverride = $bodyObj;
            }

            // 9. 生成 dispatch 租约（回调时用于日志上下文与状态维护）
            $dispatchId = 'dp-' . bin2hex(random_bytes(16));
            Cache::put(self::CACHE_PREFIX . $dispatchId, [
                'request_id'         => Str::uuid()->toString(),
                'channel_id'         => (int) $channel->id,
                'channel_name'       => $channel->name,
                'channel_key_id'     => $keyRecord?->id,
                'key_index'          => $keyRecord?->key_index ?? 0,
                'api_key_id'         => $apiKey?->id,
                'model'              => $clientModel,
                'actual_model'       => $mapping->actual_model,
                'category_id'        => $mapping->category_id,
                'model_type'         => $mapping->category?->model_type,
                'stream'             => !empty($payload['stream']) ? 1 : 0,
                'client_ip'          => $clientIp,
                'quota_multiplier'   => $quotaMultiplier,
                'session_fingerprint' => $sessionFingerprint,
                'start_time'         => microtime(true),
            ], self::CACHE_TTL);

            $this->debugLog('info', 'AI代理Go通道决策完成', [
                'dispatch_id' => $dispatchId,
                'channel_id' => $channel->id,
                'channel_key_id' => $keyRecord?->id,
                'model' => $clientModel,
                'actual_model' => $mapping->actual_model,
            ]);

            $data = [
                'dispatch_id'  => $dispatchId,
                'upstream_url' => rtrim((string) $channel->api_base, '/') . '/chat/completions',
                // 免密钥渠道（api_key 为空）auth_header 置空：Go 侧空值不附加 Authorization 头
                'auth_header'  => $keyValue !== '' ? 'Bearer ' . $keyValue : '',
                // 附加请求头：Cline 产品标识头 + 渠道自定义 headers_config（后者优先）
                'auth_extra'   => $this->buildAuthExtra($channel, $protocolCode),
                // 出口代理：Aiproxy 无代理池，恒为 null（Go 直连）
                'proxy'        => null,
                'proxy_ip'     => '',
                // account_id 语义为本次调度的 channel_keys.id（Go 重试时经
                // tried_account_ids 回传排除）
                'account_id'   => (int) ($keyRecord?->id ?? 0),
                'retry_policy' => $this->buildRetryPolicy($channel),
            ];
            // 改写后的请求体仅在实际改写时下发（不下发 null——Go 侧 RawMessage
            // 收到 "null" 字面量会误判非空并转发坏 body）
            if ($bodyOverride !== null) {
                $data['body_override'] = $bodyOverride;
            }

            return ApiResponse::success($data);
        }

        return ApiResponse::error(503, '所有渠道均不可用: ' . ($lastMessage ?? '未知错误'));
    }

    /**
     * 日志回调：Go 流结束后落日志并维护渠道/Key 状态
     *
     * @param array $payload 请求体：dispatch_id/status/error_kind/attempt/stream/
     *                       model/account_id/proxy_ip/prompt_tokens/completion_tokens/
     *                       total_tokens/http_code/error_message
     * @return array ApiResponse 结构
     */
    public function logCallback(array $payload): array
    {
        $dispatchId = (string) ($payload['dispatch_id'] ?? '');
        if ($dispatchId === '') {
            return ApiResponse::error(400, '缺少 dispatch_id');
        }

        // pull 原子消费租约：重复回调/伪造 dispatch_id 均无法命中
        $record = Cache::pull(self::CACHE_PREFIX . $dispatchId);
        if ($record === null) {
            return ApiResponse::error(404, 'dispatch 记录不存在或已过期');
        }

        $status = (string) ($payload['status'] ?? 'failed');
        $errorKind = (string) ($payload['error_kind'] ?? '');
        $errorMsg = (string) ($payload['error_message'] ?? '');
        $attemptNo = (int) ($payload['attempt'] ?? 0);
        $channel = Channel::find($record['channel_id'] ?? 0);
        $keyRecord = !empty($record['channel_key_id']) ? ChannelKey::find($record['channel_key_id']) : null;
        $duration = (int) ((microtime(true) - (float) ($record['start_time'] ?? microtime(true))) * 1000);
        $tokens = [
            'prompt_tokens' => $payload['prompt_tokens'] ?? null,
            'completion_tokens' => $payload['completion_tokens'] ?? null,
            'total_tokens' => $payload['total_tokens'] ?? null,
        ];

        // interrupted（客户端中断）与 success 同为正常收尾：对齐 PHP 通道语义
        // （connection_aborted 中断流后仍走成功路径落日志/记熔断成功/消费配额），
        // 避免用户主动停止生成被计为失败污染成功率统计
        $success = in_array($status, ['success', 'interrupted'], true);

        if ($success) {
            if ($channel) {
                // 熔断成功 + 会话亲和重绑（对齐 PHP 通道"连接确认后粘住实际渠道"）
                app(CircuitBreakerService::class)->recordAttempt($channel, true);
                $fingerprint = $record['session_fingerprint'] ?? null;
                if ($fingerprint !== null) {
                    app(SessionAffinityService::class)->rebind($fingerprint, (int) $channel->id);
                }
                $this->consumeQuotas($record, $tokens, $channel);
            }

            $this->recordRelayLog($record, $channel, 1, $duration, $tokens, 200, null, null, $attemptNo);
        } else {
            $errorType = $this->mapErrorKind($errorKind);
            // 上游状态码：优先 Go 回传的 http_code（含 SSE 流内错误 code），
            // 缺失时从错误消息「上游返回 NNN: ...」提取
            $httpStatus = isset($payload['http_code']) && (int) $payload['http_code'] > 0
                ? (int) $payload['http_code']
                : $this->extractUpstreamStatus($errorMsg);

            $this->recordRelayLog($record, $channel, 0, $duration, $tokens, $httpStatus, $errorType, $errorMsg !== '' ? $errorMsg : '调用失败', $attemptNo);

            if ($channel) {
                app(CircuitBreakerService::class)->recordAttempt($channel, false);
                $this->handleRelayFailure($channel, $keyRecord, $errorKind, $errorMsg);
            }
        }

        return ApiResponse::success();
    }

    /**
     * Key 调度：为指定渠道选取可用 Key（含换号重试已试 Key 排除）
     *
     * @param Channel $channel 目标渠道
     * @param array  $triedIds Go 回传的已试账号 ID（channel_keys.id）
     * @return array [?ChannelKey, string keyValue, ?string error]
     */
    protected function pickChannelKey(Channel $channel, array $triedIds): array
    {
        $keyService = app(ChannelKeyService::class);

        if (!$channel->is_multi_key) {
            // 单 Key 渠道：Key 记录兜底同步后取唯一记录（id 供重试排除）；
            // 记录已试过即本渠道重试无意义
            $record = ChannelKey::where('channel_id', $channel->id)->orderBy('key_index')->first();
            if (!$record) {
                $keyService->syncChannelKeys($channel);
                $record = ChannelKey::where('channel_id', $channel->id)->orderBy('key_index')->first();
            }
            if ($record && in_array((int) $record->id, $triedIds, true)) {
                return [null, '', '渠道 Key 已重试失败，无可用 Key'];
            }
            return [$record, (string) ($channel->api_key ?? ''), null];
        }

        // 多 Key 渠道：复用既有节流选 Key（冷却/租约/阻塞等待），
        // 已试 Key（tried ids）映射为本渠道 key_index 后整体排除
        $triedIndexes = ChannelKey::whereIn('id', $triedIds)
            ->where('channel_id', $channel->id)
            ->pluck('key_index')
            ->map(fn ($v) => (int) $v)
            ->all();

        [$keyValue, $keyIndex, $error] = $keyService->getNextEnabledKeyExcluding($channel, null, $triedIndexes);
        if ($error !== null) {
            return [null, '', $error->getMessage()];
        }

        $record = ChannelKey::where('channel_id', $channel->id)
            ->where('key_index', $keyIndex)
            ->first();

        return [$record, (string) $keyValue, null];
    }

    /**
     * Go 通道失败结果维护：按错误归类映射到 Key 禁用/渠道冷却
     *
     * 归类（Go 侧 statusErrKind / streamForward 赋值）语义对齐 PHP 通道
     * chatCompletions 的降级分支：
     * - auth：上游 401/403 → 多 Key 渠道永久禁用当前 Key（classifyKeyDisable）
     * - rate_limit：上游 429 → 渠道级共享限流，不禁 Key，渠道冷却 + 供应商级 429 协同
     * - quota：402/额度耗尽 → 连击止损（渠道级共享计数，连续 2 次判定组级耗尽
     *   渠道冷却，首次仅禁用当前 Key）
     * - connect：连接层失败 → 渠道冷却 300 秒（对齐 connect_error 分支）
     * - upstream / timeout：上游服务/链路问题，不归因 Key（对齐 5xx/超时不禁用）
     */
    protected function handleRelayFailure(Channel $channel, ?ChannelKey $keyRecord, string $errorKind, string $errorMsg): void
    {
        $circuitBreaker = app(CircuitBreakerService::class);
        $keyService = app(ChannelKeyService::class);

        if ($errorKind === 'connect') {
            if (!$circuitBreaker->isRateLimited($channel)) {
                $circuitBreaker->markRateLimited($channel, 300);
                $this->debugLog('warning', 'AI代理Go通道渠道连接失败冷却', [
                    'channel' => $channel->name,
                    'cooldown_seconds' => 300,
                    'error' => $errorMsg,
                ]);
            }
            return;
        }

        if ($errorKind === 'auth') {
            if ($channel->is_multi_key && $keyRecord) {
                $keyService->disableKey($keyRecord, '鉴权失败(401/403): ' . $errorMsg, null);
                $this->debugLog('warning', 'AI代理Go通道禁用Key', [
                    'channel' => $channel->name,
                    'key_index' => $keyRecord->key_index,
                    'reason' => '鉴权失败',
                ]);
            }
            return;
        }

        if ($errorKind === 'rate_limit') {
            // 渠道级共享限流：禁 Key 属冗余动作且制造禁用告警噪音（对齐 PHP 通道）
            if (!$circuitBreaker->isRateLimited($channel)) {
                $circuitBreaker->markRateLimited($channel);
                $this->debugLog('warning', 'AI代理Go通道渠道级限流冷却', [
                    'channel' => $channel->name,
                    'cooldown_seconds' => CircuitBreakerService::RATE_LIMIT_COOLDOWN_SECONDS,
                ]);
            }
            // 供应商级 429 协同：同 api_base 多渠道短窗口连击 429 统一冷却
            $circuitBreaker->recordVendor429($channel);
            return;
        }

        // 额度耗尽（Go quota 归类：402 与流内额度语义错误；兜底按消息「上游返回 402」识别）
        if ($errorKind === 'quota' || $this->isQuotaExhaustedMessage($errorMsg)) {
            // quota 连击计数（渠道级共享原子自增，窗口 120 秒）：对齐 PHP 通道，
            // 连续 2 次判定为渠道/组级配额耗尽，渠道冷却对齐禁用时长后止损
            $streakKey = 'aiproxy:quota_streak:ch:' . $channel->id;
            Cache::add($streakKey, 0, 120);
            $streak = (int) Cache::increment($streakKey);

            if ($streak >= 2) {
                if (!$circuitBreaker->isRateLimited($channel)) {
                    $circuitBreaker->markRateLimited($channel, $this->getQuotaDisableMinutes() * 60);
                    $this->debugLog('warning', 'AI代理Go通道渠道组级额度耗尽冷却', [
                        'channel' => $channel->name,
                        'quota_streak' => $streak,
                        'cooldown_seconds' => $this->getQuotaDisableMinutes() * 60,
                    ]);
                }
            } elseif ($channel->is_multi_key && $keyRecord) {
                $keyService->disableKey(
                    $keyRecord,
                    '额度耗尽(429/402): ' . $errorMsg,
                    now()->addMinutes($this->getQuotaDisableMinutes())
                );
                $this->debugLog('warning', 'AI代理Go通道禁用Key', [
                    'channel' => $channel->name,
                    'key_index' => $keyRecord->key_index,
                    'reason' => '额度耗尽',
                    'until' => now()->addMinutes($this->getQuotaDisableMinutes())->toDateTimeString(),
                ]);
            }
            return;
        }

        // upstream / timeout：仅记录日志，不维护 Key/渠道状态（对齐 PHP 通道 5xx 不禁用）
    }

    /**
     * 消费配额（成功/interrupted 收尾时调用）：渠道 requests/tokens + 密钥额度
     * （应用分组倍率），口径与 PHP 通道一致
     */
    protected function consumeQuotas(array $record, array $tokens, Channel $channel): void
    {
        $quotaService = new QuotaService();
        $tokensUsed = (int) ($tokens['total_tokens'] ?? 0);
        $quotaService->consumeQuota($channel->id, $record['actual_model'] ?? null, 'requests');
        if ($tokensUsed > 0) {
            $quotaService->consumeQuota($channel->id, $record['actual_model'] ?? null, 'tokens', $tokensUsed);
        }

        $apiKeyId = $record['api_key_id'] ?? null;
        if ($apiKeyId) {
            $apiKeyQuotaService = new ApiKeyQuotaService();
            $apiKeyQuotaService->consumeQuota((int) $apiKeyId, 'requests');
            if ($tokensUsed > 0) {
                $billedTokens = (int) ceil($tokensUsed * (float) ($record['quota_multiplier'] ?? 1.0));
                $apiKeyQuotaService->consumeQuota((int) $apiKeyId, 'tokens', $billedTokens);
            }
        }
    }

    /**
     * 落调用日志（字段与 PHP 通道 recordLog 一致，isFallback 恒 false）
     */
    protected function recordRelayLog(array $record, ?Channel $channel, int $status, int $durationMs, array $tokens, ?int $httpStatus, ?string $errorType, ?string $errorMessage, int $attemptNo): void
    {
        if (!$channel) {
            return;
        }

        $category = !empty($record['category_id']) ? Category::find($record['category_id']) : null;

        $this->recordLog(
            (string) ($record['request_id'] ?? Str::uuid()->toString()),
            $channel,
            (string) ($record['model'] ?? ''),
            (string) ($record['actual_model'] ?? ''),
            $category,
            $status,
            (int) ($record['stream'] ?? 0),
            $tokens['total_tokens'] !== null || $tokens['prompt_tokens'] !== null ? $tokens : null,
            $durationMs,
            false,
            $errorMessage,
            (string) ($record['client_ip'] ?? ''),
            $record['api_key_id'] ?? null,
            (float) ($record['quota_multiplier'] ?? 1.0),
            $record['key_index'] ?? null,
            $httpStatus,
            $errorType,
            null,
            $attemptNo,
        );
    }

    /**
     * Go error_kind → PHP 通道错误分类（调用日志 error_type 字段）
     *
     * auth→auth_error；rate_limit→rate_limit；quota→quota_exceeded；
     * connect→connect_error；timeout→stream_error（连接已建立后的流空闲超时，
     * 对齐 stream_error"流式输出阶段失败"语义）；其余归 upstream_error
     */
    protected function mapErrorKind(string $errorKind): string
    {
        return match ($errorKind) {
            'auth' => 'auth_error',
            'rate_limit' => 'rate_limit',
            'quota' => 'quota_exceeded',
            'connect' => 'connect_error',
            'timeout' => 'stream_error',
            default => 'upstream_error',
        };
    }

    /**
     * 402 额度耗尽消息兜底判定：Go 错误消息格式为「上游返回 402: {body}」
     */
    protected function isQuotaExhaustedMessage(string $errorMsg): bool
    {
        return (bool) preg_match('/上游返回\s*402\b/u', $errorMsg);
    }

    /**
     * 从 Go 错误消息中提取上游状态码（「上游返回 402: ...」→ 402），无则 null
     */
    protected function extractUpstreamStatus(string $errorMsg): ?int
    {
        if (preg_match('/上游返回\s*(\d{3})/u', $errorMsg, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    /**
     * 构造附加请求头：Cline 产品标识头（通过 ClineAdapter 验证的产品身份，
     * 缺失时受限模型返回 403）+ 渠道自定义 headers_config（用户配置优先级最高）
     */
    protected function buildAuthExtra(Channel $channel, string $protocolCode): array|\stdClass
    {
        $extra = [];
        if ($protocolCode === 'cline') {
            $extra = ClineAdapter::PRODUCT_HEADERS;
        }
        $extra = array_merge($extra, $channel->headers_config ?? []);

        // 空数组须显式转 stdClass：关联空数组 JSON 编码为 []，
        // Go 侧 map[string]string 解码 [] 会失败
        return $extra === [] ? new \stdClass() : $extra;
    }

    /**
     * 构造 Go 流控/重试策略（秒 → 毫秒）
     *
     * 渠道 timeout 为 PHP 通道的 Guzzle 总超时，此处映射：
     * - header_timeout_ms：等待上游响应头超时（覆盖大上下文 prefill 完整耗时）
     * - read_timeout_ms：流空闲超时（对齐 Guzzle timeout 的上限语义）
     * - 其余沿用透传契约的通用默认值（心跳/长流预警）
     */
    protected function buildRetryPolicy(Channel $channel): array
    {
        $timeoutSeconds = ($channel->timeout ?: 60) * 1000;

        return [
            // 单请求换号重试上限：对齐 PHP 通道全局尝试预算
            'max_retries'             => $this->getMaxTotalAttempts(),
            'header_timeout_ms'       => $timeoutSeconds,
            'first_byte_timeout_ms'   => 30 * 1000,
            'read_timeout_ms'         => $timeoutSeconds,
            'heartbeat_interval_ms'   => 10 * 1000,
            'first_byte_heartbeat_ms' => 3 * 1000,
            'long_task_threshold_ms'  => 60 * 1000,
        ];
    }

    /**
     * 判定是否 models 管理类端点（剥离对外版本前缀后比较）
     *
     * Aiproxy 对外入口固定 /api/v1/*，Go 端点为 /open/llm/aiproxy/v1/*path
     */
    protected function isModelsPath(string $path): bool
    {
        $path = ltrim($path, '/');
        if (str_starts_with($path, 'v1/')) {
            $path = substr($path, 3);
        }
        return $path === 'models';
    }
}

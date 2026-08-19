<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Adapters\AnthropicAdapter;
use App\Apps\CmsproAiproxy\Adapters\BaseAdapter;
use App\Apps\CmsproAiproxy\Adapters\ClineAdapter;
use App\Apps\CmsproAiproxy\Adapters\GeminiAdapter;
use App\Apps\CmsproAiproxy\Adapters\OpenAICompatibleAdapter;
use App\Apps\CmsproAiproxy\Models\ApiKey;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\Group;
use App\Apps\CmsproAiproxy\Services\AbilityService;
use App\Apps\CmsproAiproxy\Services\ChannelKeyService;
use App\Apps\CmsproAiproxy\Services\CircuitBreakerService;
use App\Apps\CmsproAiproxy\Services\ProtocolResolverService;
use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalStreamEvent;
use App\Apps\CmsproAiproxy\Support\Canonical\StreamFormatter;
use App\Apps\CmsproAiproxy\Models\Category;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\Log;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Services\ApiKeyQuotaService;
use App\Apps\CmsproAiproxy\Services\QuotaService;
use App\Apps\CmsproAiproxy\Services\SessionAffinityService;
use App\Models\ConfigItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log as LaravelLog;
use Illuminate\Support\Str;

class ProxyService
{
    /**
     * 429 降级链单次退避上限（秒）：上游短时过载（秒级~十秒级自愈）时，
     * 渠道间递增等待（1s/2s/3s...）避免零退避快速打穿全部渠道
     */
    protected const MAX_RATE_LIMIT_BACKOFF_SECONDS = 5;

    /**
     * 调试日志开关缓存（请求级，避免多条过程日志重复查库）
     */
    protected ?bool $debugLogsEnabled = null;

    /**
     * 处理Chat补全请求（含降级逻辑）
     */
    public function chatCompletions(array $params, string $clientIp, ?ApiKey $apiKey = null): mixed
    {
        $model = $params['model'] ?? '';
        $isStream = $params['stream'] ?? false;
        $startTime = microtime(true);
        $requestId = Str::uuid()->toString();

        // 获取 API Key 的分组，用于 Ability 路由
        $group = $apiKey ? ($apiKey->group_name ?? 'default') : 'default';

        // 密钥级 RPM 闸门（入口处单次抢占，避免渠道降级重试时重复计数）：
        // 配置了密钥级 rpm 额度记录的 Key 按 60/rpm 折算间隔限频
        if ($apiKey && !(new ApiKeyQuotaService())->acquireRpmSlot($apiKey->id)) {
            return $this->errorResponse('rate_limited', '请求频率超过该密钥 RPM 限制，请稍后重试', 429);
        }

        // 获取分组倍率
        $quotaMultiplier = $this->getGroupMultiplier($group);

        // 尝试 Ability 表路由
        $abilityService = app(AbilityService::class);
        $channel = $abilityService->getChannel($group, $model, 0);

        if ($channel) {
            // 使用 Ability 路由找到的渠道构建映射，并追加同分组+模型的候选降级渠道：
            // 主渠道失败后按 Ability 优先级/权重顺序继续尝试（受 max_fallback_channels 上限约束），
            // 避免同模型还有可用渠道时直接返回"所有渠道均不可用"
            $mappings = collect([$this->buildAbilityMapping($channel, $model)]);

            foreach ($abilityService->getCandidateChannels($group, $model, $channel->id) as $candidate) {
                $mappings->push($this->buildAbilityMapping($candidate, $model));
            }
        } else {
            // 兜底：使用原有的 resolveMappings
            $mappings = $this->resolveMappings($model);
        }

        // 密钥分类权限检查
        if ($apiKey) {
            $mappings = $mappings->filter(function ($mapping) use ($apiKey) {
                $categoryId = $mapping->category_id;
                if ($categoryId && !$apiKey->isCategoryAllowed($categoryId)) {
                    return false;
                }
                return true;
            });

            if ($mappings->isEmpty()) {
                return $this->errorResponse('permission_denied', '该密钥无权访问模型 ' . $model, 403);
            }
        }

        if ($mappings->isEmpty()) {
            return $this->errorResponse('model_not_found', "模型 '{$model}' 没有可用的渠道映射", 404);
        }

        // ===== 会话亲和（粘性）调度 =====
        // 同一会话粘住同一渠道（对上游等效"单用户单会话低频请求"，不触发 IP 级限流），
        // 新会话优先分配当前活跃会话最少的渠道（分散负载，避免流量压在同一渠道放大请求频率）；
        // 粘住渠道失败降级成功后由 rebind 无感切换到实际成功渠道
        $sessionAffinity = app(SessionAffinityService::class);
        $sessionFingerprint = null;
        if ($sessionAffinity->isEnabled()) {
            $sessionFingerprint = $sessionAffinity->fingerprint($params, $clientIp, $apiKey);
            if ($sessionFingerprint !== null) {
                $mappings = $sessionAffinity->apply($mappings, $sessionFingerprint);
            }
        }

        $maxFallback = $this->getConfig('max_fallback_channels', 3);
        // 单请求全局尝试预算：跨渠道 + 跨 Key 统一计数，防止 Key 数 × 渠道数的重试风暴
        $maxTotalAttempts = $this->getMaxTotalAttempts();
        $totalAttempts = 0;
        $attempted = 0;
        $lastError = null;
        $isFallback = false;
        // 429 短时抖动挂起退避：上游 429 降级后暂不等待，直到确定要向下一可用渠道发请求时再递增等待，
        // 避免对"后续渠道全部冷却/无 Key"的无效场景空等
        $pendingRateLimitBackoff = 0;
        // 429 来源供应商标识（vendor key）：跨供应商降级时豁免退避等待
        $rateLimitBackoffVendorKey = null;
        $circuitBreaker = app(CircuitBreakerService::class);
        $keyService = app(ChannelKeyService::class);

        foreach ($mappings as $mapping) {
            if ($attempted >= $maxFallback || $totalAttempts >= $maxTotalAttempts) {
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

            // 渠道级限流冷却检查（上游 429 共享限流，冷却期跳过该渠道）
            if ($circuitBreaker->isRateLimited($channel)) {
                $lastError = $lastError ?? new \RuntimeException('渠道处于限流冷却期，跳过');
                continue;
            }

            // 供应商级限流冷却检查：同一 api_base 上游（如 sensenova 按出口 IP 限流）整体冷却时，
            // 跳过该供应商全部渠道直接降级其他供应商，避免降级链连环 429 烧光尝试预算
            if ($circuitBreaker->isVendorRateLimited($channel)) {
                $lastError = $lastError ?? new \RuntimeException('供应商处于限流冷却期，跳过该渠道');
                continue;
            }

            // 无可用 API Key 的渠道：无法发起请求，跳过不计数（避免占满 max_fallback 导致
            // 真正有 Key 的后续渠道不被尝试 —— 上游 Key 可能整体被额度耗尽/禁用）
            $keyCount = $keyService->getEnabledKeyCount($channel);
            if ($keyCount < 1) {
                $lastError = $lastError ?? new \RuntimeException('渠道没有可用的API密钥');
                continue;
            }

            $attempted++;

            // 密钥额度检查：requests 与 tokens 均预检（tokens 此前仅消费不预检，额度耗尽仍放行）
            if ($apiKey) {
                $apiKeyQuotaService = new ApiKeyQuotaService();
                foreach (['requests', 'tokens'] as $apiKeyQuotaType) {
                    $apiKeyQuotaResult = $apiKeyQuotaService->checkQuota($apiKey->id, $apiKeyQuotaType);
                    if (!$apiKeyQuotaResult['allowed']) {
                        return $this->errorResponse('quota_exceeded', $apiKeyQuotaResult['reason'], 429);
                    }
                }
            }

            // 检查配额：requests 与 tokens 均超限即跳过渠道降级下一渠道
            $quotaService = new QuotaService();
            foreach (['requests', 'tokens'] as $quotaType) {
                $quotaResult = $quotaService->checkQuota($channel->id, $mapping->actual_model, $quotaType);

                if (!$quotaResult['allowed']) {
                    $this->debugLog('warning', 'AI代理配额不足', [
                        'model' => $model,
                        'channel' => $channel->name,
                        'actual_model' => $mapping->actual_model,
                        'quota_type' => $quotaType,
                        'reason' => $quotaResult['reason'],
                    ]);
                    $lastError = new \RuntimeException($quotaResult['reason']);
                    $isFallback = true;
                    continue 2;
                }
            }

            // ===== 429 降级退避 =====
            // 前序渠道因 429 降级时，在确定要向当前渠道发请求后按递增秒数等待，
            // 让上游短限流窗口（秒级~十秒级）过去再尝试，提高降级成功率
            if ($pendingRateLimitBackoff > 0) {
                // 跨供应商退避豁免：429 来自供应商 A 而当前渠道属于供应商 B 时，
                // B 未被限流，等待只是白白增加客户端延迟 → 清零退避立即请求
                if ($this->isSameVendor($channel, $rateLimitBackoffVendorKey)) {
                    $backoffSeconds = $this->getRateLimitBackoffSeconds($pendingRateLimitBackoff);
                    $this->debugLog('warning', 'AI代理429降级退避等待', [
                        'model' => $model,
                        'channel' => $channel->name,
                        'backoff_seconds' => $backoffSeconds,
                        'rate_limit_fallbacks' => $pendingRateLimitBackoff,
                    ]);
                    sleep($backoffSeconds);
                }
                $pendingRateLimitBackoff = 0;
            }

            // ===== Key 级降级循环 =====
            // 多 Key 渠道：单 Key 失败时切换同渠道下一个 Key 重试
            // 单 Key 渠道：失败时直接降级到下一个渠道
            $isMultiKey = (bool) $channel->is_multi_key;
            $maxKeyRetries = $isMultiKey ? $keyCount : 1;

            if ($maxKeyRetries < 1) {
                $lastError = new \RuntimeException('渠道没有可用的API密钥');
                $isFallback = true;
                continue;
            }

            $excludeKeyIndex = null;
            // 本渠道内已尝试过的 Key 索引集合（随机模式切换时整体排除，避免同一请求重复命中已失败 Key）
            $triedKeyIndexes = [];
            $keyAttempted = 0;
            $channelFailed = false;
            // quota 类 429 连击计数：连续多个 Key 报额度耗尽说明是渠道/组级配额问题（组内 Key 共享额度）。
            // 计数器为渠道级共享（缓存原子自增）：请求局部计数在高并发下失效——N 个并发请求
            // 各自连击 2 次会禁掉 2N 个 Key，Key 池团灭问题复现
            $quotaStreakKey = 'aiproxy:quota_streak:ch:' . $channel->id;
            // Key 循环失败标志：切 Key 用尽/无 Key 可切时置 true，循环后计入渠道熔断
            $keyLoopFailed = false;
            $adapter = null;
            // 跳过闸门/预算检查标志：max_tokens 自动修正重试时复用同一渠道同一 Key
            $skipSlotCheck = false;

            while ($keyAttempted < $maxKeyRetries && !$channelFailed) {
                // 组级 RPM 闸门：上游限流作用域常为渠道（组）级（全部 Key 共享 RPM），
                // 渠道级最小间隔未到时跳过该渠道降级下一渠道（不计熔断、不占尝试预算）；
                // 间隔优先按额度页 rpm 记录折算（模型级优先、渠道级次之），全局配置兜底
                if (!$skipSlotCheck && !$keyService->acquireChannelSlot($channel, $mapping->actual_model)) {
                    $lastError = $lastError ?? new \RuntimeException('渠道级请求间隔未到，跳过该渠道');
                    break;
                }

                // 全局尝试预算检查：单请求上游尝试总数超限后停止（客户端早已超时，继续重试无意义）
                if (!$skipSlotCheck && $totalAttempts >= $maxTotalAttempts) {
                    $keyLoopFailed = true;
                    $lastError = $lastError ?? new \RuntimeException('已达单请求最大上游尝试次数(' . $maxTotalAttempts . ')');
                    break;
                }
                if (!$skipSlotCheck) {
                    $totalAttempts++;
                }
                $skipSlotCheck = false;
                $keyAttempted++;

                try {
                    $adapter = $this->createAdapter($channel);

                    // 重试时强制指定下一个 Key（排除本请求已尝试过的全部 Key）
                    if ($excludeKeyIndex !== null && $isMultiKey) {
                        [$forcedKey, $forcedKeyIndex, $keyErr] = $keyService->getNextEnabledKeyExcluding($channel, $excludeKeyIndex, $triedKeyIndexes);
                        if ($keyErr !== null) {
                            // 没有更多可用 Key：Key 池耗尽属于渠道级故障，计入熔断后降级到下一渠道
                            $keyLoopFailed = true;
                            break;
                        }
                        $adapter->setForcedKey($forcedKey, $forcedKeyIndex);
                    }

                    $params['model'] = $mapping->actual_model;

                    // 统一兜底：如果 $mapping 没有 parameter_rules（来自 Ability 路由或 resolveMappings 兜底构建），
                    // 从 model_mappings 表查询该渠道+模型的映射记录，获取用户配置的上下文能力
                    // 这样无论走哪条路由路径，截断逻辑都能读到 max_output_tokens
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

                    // 按映射的 max_output_tokens 限制客户端 max_tokens，从源头避免 finish_reason=length 截断
                    // - 客户端未传：使用映射配置作为默认值；映射未配置时保持原 8192 默认（OpenAICompatibleOutboundProtocol 中处理）
                    // - 客户端传入但超过上限：自动截断为 max_output_tokens
                    // - 客户端传入且未超上限：原样透传
                    $maxOutput = $mapping->max_output_tokens;
                    if ($maxOutput !== null && $maxOutput > 0) {
                        $clientMax = $params['max_tokens'] ?? null;
                        if ($clientMax === null || (int) $clientMax > $maxOutput) {
                            $originalMax = $params['max_tokens'] ?? '未设置';
                            $params['max_tokens'] = $maxOutput;
                            $this->debugLog('info', 'AI代理按映射配置截断max_tokens', [
                                'request_id' => $requestId,
                                'model' => $model,
                                'actual_model' => $mapping->actual_model,
                                'channel' => $channel->name,
                                'client_max_tokens' => $originalMax,
                                'applied_max_tokens' => $maxOutput,
                                'reason' => $clientMax === null ? '客户端未设置，使用映射默认' : '客户端超过上限，自动截断',
                            ]);
                        }
                    }

                    if ($isStream) {
                        // 请求API返回流式usage数据
                        $params['stream_options'] = ['include_usage' => true];

                        // 流式响应前置：取消 PHP max_execution_time 限制
                        // Generator::rewind() 会触发 HTTP 请求并阻塞到上游首个 yield，
                        // 多模态模型首字节延迟可能较高（输入处理+模型推理开始），
                        // 若 rewind() 期间受 max_execution_time（默认 30s）限制，
                        // 脚本会被强杀，客户端收到不完整响应或连接中断。
                        // 注意：闭包内的 set_time_limit(0) 已无法保护 rewind() 阶段，
                        // 必须在此处提前调用。
                        @set_time_limit(0);
                        @ini_set('max_execution_time', '0');

                        // 触发 Generator 执行到第一个 yield，连接/鉴权失败在此抛出
                        // Generator 主体惰性执行，不调用 rewind() 则不会发起 HTTP 请求，
                        // 上层的 try-catch 无法捕获连接异常，降级机制失效
                        $generator = $adapter->chatCompletionsStream($params);
                        $generator->rewind();

                        // 防御性检测：上游返回 200 但响应体为空 / 非 SSE 格式时，
                        // Generator 主体可能执行完毕无 yield，rewind() 不抛异常但 Generator 已关闭。
                        // 此时不降级（HTTP 200 表示连接正常），直接返回友好错误给客户端
                        if (!$generator->valid()) {
                            throw new \RuntimeException('上游返回空响应或非 SSE 格式，请检查渠道 api_base 路径和上游服务状态');
                        }

                        // 连接建立成功，进入流式输出阶段（之后失败由流内错误处理，无法再降级）
                        if ($sessionFingerprint !== null) {
                            $sessionAffinity->rebind($sessionFingerprint, (int) $channel->id);
                        }
                        return $this->handleStreamResponse($generator, $params, $requestId, $mapping, $model, $clientIp, $startTime, $isFallback, $apiKey, $quotaMultiplier, $adapter->getCurrentKeyIndex(), $adapter);
                    }

                    $result = $adapter->chatCompletions($params);
                    $duration = (int) ((microtime(true) - $startTime) * 1000);

                    // 熔断成功
                    $circuitBreaker->recordAttempt($channel, true);

                    // 会话亲和：请求成功即确认渠道可用，粘住该渠道
                    // （降级到非首选渠道成功时同时完成绑定迁移，下轮直接首选实际可用渠道）
                    if ($sessionFingerprint !== null) {
                        $sessionAffinity->rebind($sessionFingerprint, (int) $channel->id);
                    }

                    // 渠道内有 Key 成功：此前 quota 连击不成立（属 Key 级问题），清零共享计数避免误判组级
                    Cache::forget($quotaStreakKey);

                    // 消费配额
                    $tokensUsed = 0;
                    if (isset($result['usage'])) {
                        $tokensUsed = ($result['usage']['prompt_tokens'] ?? 0) + ($result['usage']['completion_tokens'] ?? 0);
                    }
                    $quotaService->consumeQuota($channel->id, $mapping->actual_model, 'requests');
                    if ($tokensUsed > 0) {
                        $quotaService->consumeQuota($channel->id, $mapping->actual_model, 'tokens', $tokensUsed);
                    }

                    // 消费密钥额度（应用分组倍率）
                    if ($apiKey) {
                        $apiKeyQuotaService = new ApiKeyQuotaService();
                        $apiKeyQuotaService->consumeQuota($apiKey->id, 'requests');
                        if ($tokensUsed > 0) {
                            $billedTokens = (int) ceil($tokensUsed * $quotaMultiplier);
                            $apiKeyQuotaService->consumeQuota($apiKey->id, 'tokens', $billedTokens);
                        }
                    }

                    $this->recordLog($requestId, $channel, $model, $mapping->actual_model, $mapping->category, 1, $isStream, $result['usage'] ?? null, $duration, $isFallback, null, $clientIp, $apiKey?->id, $quotaMultiplier, $adapter->getCurrentKeyIndex(), 200, null, null, $totalAttempts);

                    return response()->json($result);
                } catch (\Throwable $e) {
                    $duration = (int) ((microtime(true) - $startTime) * 1000);
                    $currentKeyIndex = $adapter?->getCurrentKeyIndex();
                    $errorCode = $this->resolveErrorCode($e);
                    $errorBody = $this->extractErrorBody($e);
                    $errorType = $this->classifyErrorType($errorCode, $e, $errorBody);
                    $isQuota429 = $errorCode === 429 && $this->isQuotaExceededError($errorBody);

                    // === max_tokens 自动修正（400 参数校验失败，同渠道同 Key 重试） ===
                    // 映射配置的 max_output_tokens 部分渠道上游不支持（如 Groq 的 qwen3.6-27b
                    // 上限 16384 但映射配置 131072），导致 400 参数错误。检测到此类错误时
                    // 自动 clamp 到上游允许值并同渠道同 Key 重试（不计尝试预算、不加闸门），
                    // 无需人工排查或修改映射配置
                    $clampedMaxTokens = $this->tryAutoClampMaxTokens($errorBody, $params['max_tokens'] ?? null);
                    if ($clampedMaxTokens !== null) {
                        $params['max_tokens'] = $clampedMaxTokens;
                        $skipSlotCheck = true;
                        if ($keyAttempted > 0) {
                            $keyAttempted--;
                        }
                        $this->debugLog('info', 'AI代理max_tokens自动修正', [
                            'request_id' => $requestId,
                            'model' => $model,
                            'actual_model' => $mapping->actual_model,
                            'channel' => $channel->name,
                            'clamped_to' => $clampedMaxTokens,
                        ]);
                        continue;
                    }

                    // quota 连击计数（渠道级共享原子自增，窗口 120 秒）：
                    // 窗口覆盖切 Key 重试间隔；渠道长冷却 330 分钟后计数早已过期，不会误伤恢复后的渠道
                    $quotaStreak = 0;
                    if ($isQuota429) {
                        Cache::add($quotaStreakKey, 0, 120);
                        $quotaStreak = (int) Cache::increment($quotaStreakKey);
                    }

                    // 登记本请求已尝试的 Key（随机模式切换时整体排除，避免重复命中已失败 Key）
                    if ($currentKeyIndex !== null && !in_array($currentKeyIndex, $triedKeyIndexes)) {
                        $triedKeyIndexes[] = $currentKeyIndex;
                    }

                    // 降级去向预判（与后续实际处理分支一致），写入日志 fallback_reason 字段
                    // 所有上游错误均可降级（含 400，详见 shouldFallbackChannelImmediately 注释）
                    if ($errorCode === 429 && !$isQuota429) {
                        $fallbackReason = 'rate_limited';
                    } elseif ($isQuota429 && $quotaStreak >= 2) {
                        $fallbackReason = 'quota_exhausted';
                    } elseif ($this->shouldFallbackChannelImmediately($errorCode)) {
                        $fallbackReason = 'http_error';
                    } elseif ($errorType === 'connect_error') {
                        $fallbackReason = 'channel_fallback';
                    } elseif ($errorCode !== null && $errorCode >= 500) {
                        $fallbackReason = 'channel_fallback';
                    } elseif ($isMultiKey && $currentKeyIndex !== null) {
                        $fallbackReason = 'switch_key';
                    } else {
                        $fallbackReason = 'channel_fallback';
                    }

                    // 记录失败日志（含结构化字段：上游HTTP状态码/错误分类/降级去向/尝试序号）
                    $this->recordLog($requestId, $channel, $model, $mapping->actual_model, $mapping->category, 0, $isStream, null, $duration, false, $e->getMessage(), $clientIp, $apiKey?->id, $quotaMultiplier, $currentKeyIndex, $errorCode, $errorType, $fallbackReason, $totalAttempts);

                    // 走到这里的都是可降级失败：无论后续走哪条分支，Key 循环都算失败过
                    $keyLoopFailed = true;

                    // 错误分类：根据错误类型决定是否禁用 Key 及禁用时长
                    $disableInfo = $this->classifyKeyDisable($errorCode, $e);
                    // 渠道级共享限流（429 rate_limit）不禁 Key：限流针对整渠道而非单个 Key，
                    // 该分支随后会标记渠道限流冷却并直接降级渠道，禁 Key 属冗余动作且制造禁用告警噪音
                    // quota 连击 ≥2（渠道级共享计数）判定为组级配额耗尽，Key 无辜，同样跳过禁用
                    $skipKeyDisable = ($errorCode === 429 && !$isQuota429)
                        || ($isQuota429 && $quotaStreak >= 2);
                    if ($isMultiKey && $currentKeyIndex !== null && $disableInfo !== null && !$skipKeyDisable) {
                        $keyModel = ChannelKey::where('channel_id', $channel->id)
                            ->where('key_index', $currentKeyIndex)
                            ->first();
                        if ($keyModel) {
                            $keyService->disableKey($keyModel, $disableInfo['reason'], $disableInfo['until']);
                            $this->debugLog('warning', 'AI代理禁用Key', [
                                'model' => $model,
                                'channel' => $channel->name,
                                'key_index' => $currentKeyIndex,
                                'reason' => $disableInfo['reason'],
                                'until' => $disableInfo['until'] ? $disableInfo['until']->toDateTimeString() : '永久',
                            ]);
                        }
                    }

                    // 404：模型不存在，换 Key 没用，但换渠道可能有用 → 直接降级渠道
                    if ($this->shouldFallbackChannelImmediately($errorCode)) {
                        $channelFailed = true;
                        $lastError = $e;
                        $isFallback = true;
                        break;
                    }

                    // 连接层失败（连接拒绝/超时/DNS）：故障在渠道网络路径而非 Key，
                    // 同渠道换 Key 重试必然同样失败、白白消耗全局尝试预算 → 直接降级渠道；
                    // 并标记渠道冷却（复用限流冷却字段）：连接拒绝/超时短期无法自愈，
                    // 不冷却会导致每个新请求都重复撞同一渠道浪费尝试预算与连接等待时间
                    if ($errorType === 'connect_error') {
                        if (!$circuitBreaker->isRateLimited($channel)) {
                            $circuitBreaker->markRateLimited($channel, 300);
                            $this->debugLog('warning', 'AI代理渠道连接失败冷却', [
                                'model' => $model,
                                'channel' => $channel->name,
                                'cooldown_seconds' => 300,
                                'error' => $e->getMessage(),
                            ]);
                        }
                        $channelFailed = true;
                        $lastError = $e;
                        $isFallback = true;
                        break;
                    }

                    // 429 rate_limit：上游对渠道是"共享限流"（同渠道所有 Key 同时被限），
                    // 切换 Key 重试只会制造海量无效 429 请求 → 不切 Key，标记渠道限流冷却后直接降级渠道
                    if ($errorCode === 429 && !$isQuota429) {
                        // 优先遵循上游 Retry-After 头（上限 1 小时），无头时渠道级默认 60 秒
                        $retryAfter = $this->extractRetryAfterSeconds($e);
                        $rateLimitCooldown = $retryAfter !== null ? min($retryAfter, 3600) : null;

                        if (!$circuitBreaker->isRateLimited($channel)) {
                            $circuitBreaker->markRateLimited($channel, $rateLimitCooldown);
                            $this->debugLog('warning', 'AI代理渠道级限流冷却', [
                                'model' => $model,
                                'channel' => $channel->name,
                                'cooldown_seconds' => $rateLimitCooldown,
                                'error' => $e->getMessage(),
                            ]);
                        }

                        // 供应商级 429 协同：短窗口内同 api_base 多个不同渠道 429，判定为
                        // 供应商级（IP级）限流 → 该供应商全部渠道统一冷却，降级链不再连环撞墙
                        if ($circuitBreaker->recordVendor429($channel, $rateLimitCooldown)) {
                            $this->debugLog('warning', 'AI代理供应商级限流冷却', [
                                'model' => $model,
                                'channel' => $channel->name,
                                'api_base' => $channel->api_base,
                                'cooldown_seconds' => $rateLimitCooldown,
                                'error' => $e->getMessage(),
                            ]);
                        }

                        // 挂起递增退避：sensenova 等上游的 429 常为平台短时过载（秒级~十秒级自愈），
                        // 零退避降级会在数秒内打穿全部候选渠道放大为"所有渠道均不可用"
                        $pendingRateLimitBackoff++;
                        $rateLimitBackoffVendorKey = $circuitBreaker->vendorKey($channel);
                        $channelFailed = true;
                        $lastError = $e;
                        $isFallback = true;
                        break;
                    }

                    // 429 额度耗尽（quota）：组级配额模式下组内所有 Key 共享额度，换 Key 大概率同样失败。
                    // 连击止损：渠道级共享计数窗口内连续 2 次 quota 失败即判定为渠道/组级配额耗尽，
                    // 渠道冷却对齐禁用时长后直接降级，防止高并发请求连环禁光整个 Key 池
                    // （请求局部计数在并发下失效：N 个并发各连击 2 次会禁 2N 个 Key）；
                    // 首次失败（streak=1）仅禁用当前 Key 并切下一个 Key 验证（保留 Key 级额度问题的正常切换能力）
                    if ($isQuota429 && $quotaStreak >= 2) {
                        $quotaCooldown = $this->getQuotaDisableMinutes() * 60;
                        if (!$circuitBreaker->isRateLimited($channel)) {
                            $circuitBreaker->markRateLimited($channel, $quotaCooldown);
                            $this->debugLog('warning', 'AI代理渠道组级额度耗尽冷却', [
                                'model' => $model,
                                'channel' => $channel->name,
                                'quota_streak' => $quotaStreak,
                                'cooldown_seconds' => $quotaCooldown,
                                'error' => $e->getMessage(),
                            ]);
                        }
                        $channelFailed = true;
                        $lastError = $e;
                        $isFallback = true;
                        break;
                    }

                    // 5xx 服务端错误（过载/内部故障）：故障在上游服务本身与 Key 无关，
                    // 切 Key 重试必然同样失败、快速烧光尝试预算（实测基元律动 503 连切
                    // 4 个 Key 耗尽预算导致请求彻底失败）→ 直接降级渠道
                    if ($errorCode !== null && $errorCode >= 500) {
                        $channelFailed = true;
                        $lastError = $e;
                        $isFallback = true;
                        break;
                    }

                    // 其他可降级错误（超时/429额度耗尽）：多 Key 渠道切下一个 Key 重试
                    if ($isMultiKey && $currentKeyIndex !== null) {
                        $excludeKeyIndex = $currentKeyIndex;
                        $lastError = $e;
                        $isFallback = true;
                        $this->debugLog('warning', 'AI代理切换Key重试', [
                            'model' => $model,
                            'channel' => $channel->name,
                            'failed_key_index' => $currentKeyIndex,
                            'error' => $e->getMessage(),
                        ]);
                        continue;
                    }

                    // 单 Key 渠道：直接降级到下一渠道
                    $channelFailed = true;
                    $lastError = $e;
                    $isFallback = true;
                    break;
                }
            }

            // Key 循环自然耗尽（切 Key 次数用尽/预算耗尽）且未成功：同样计入渠道失败，
            // 避免多 Key 全失败时熔断计数不增长、渠道外表正常实则 Key 池已耗尽的僵尸状态
            if ($keyLoopFailed && !$channelFailed) {
                $channelFailed = true;
            }

            // 渠道内所有 Key 都失败（或不可切 Key 的错误），记录渠道熔断
            if ($channelFailed) {
                $circuitBreaker->recordAttempt($channel, false);
                $this->debugLog('warning', 'AI代理降级到下一渠道', [
                    'model' => $model,
                    'channel' => $channel->name,
                    'error' => $lastError?->getMessage(),
                ]);
            }
        }

        return $this->errorResponse('all_channels_failed', '所有渠道均不可用: ' . ($lastError?->getMessage() ?? '未知错误'), 503);
    }

    /**
     * 获取可用模型列表
     */
    public function listModels(): array
    {
        $categories = Category::where('status', 1)
            ->with(['categoryGroup'])
            ->with(['mappings' => function ($query) {
                $query->where('status', 1)
                    ->whereHas('channel', function ($q) {
                        $q->where('status', 1);
                    })
                    ->with('channel');
            }])
            ->orderBy('sort')
            ->get();

        $models = [];
        foreach ($categories as $category) {
            $models[] = [
                'id' => $category->alias,
                'object' => 'model',
                'created' => time(),
                'owned_by' => 'aiproxy',
                // 对外类型展示分类所属分组名称（分类管理页的「所属分组」）；未分组时回退模型类型
                'type' => $category->categoryGroup?->name ?: $category->model_type,
                'name' => $category->name,
                'description' => $category->description,
                'channels_count' => $category->mappings->count(),
            ];
        }

        return [
            'object' => 'list',
            'data' => $models,
        ];
    }

    /**
     * 为 Ability 路由命中的渠道构建模型映射
     *
     * 查询 model_mappings 表中该渠道+模型的映射记录，获取 parameter_rules 与上游真实模型名：
     * - 上游模型名区分大小写，客户端别名（如 GLM-5.2）与上游模型 ID（glm-5.2）大小写可能不一致，
     *   优先使用映射表配置的 actual_model（同时用于发往上游的 model 参数与日志的"实际模型"字段），
     *   避免上游返回 404 model not found、日志实际模型记录成分类别名
     * - 匹配采用显式 LOWER 比较，不依赖数据库排序规则（MySQL ci / SQLite cs 行为一致）
     * - 无映射记录时回退为客户端模型名，parameter_rules 为空（max_output_tokens 截断逻辑跳过）
     *
     * @param string $clientModel 客户端请求的模型名（分类别名）
     */
    protected function buildAbilityMapping(Channel $channel, string $clientModel): ModelMapping
    {
        $existingMapping = ModelMapping::with('category')
            ->where('channel_id', $channel->id)
            ->whereRaw('LOWER(actual_model) = ?', [mb_strtolower($clientModel)])
            ->orderBy('priority', 'desc')
            ->first();

        // 无映射记录时按客户端模型名（分类别名，忽略大小写）查分类，保证日志 model_type 有值
        $category = $existingMapping?->category
            ?? Category::whereRaw('LOWER(alias) = ?', [mb_strtolower($clientModel)])->where('status', 1)->first();

        $mapping = new ModelMapping([
            'category_id' => $category?->id ?? 0,
            'channel_id' => $channel->id,
            'actual_model' => $existingMapping?->actual_model ?? $clientModel,
            'priority' => $channel->priority,
            'status' => 1,
            'parameter_rules' => $existingMapping?->parameter_rules,
        ]);
        $mapping->setRelation('channel', $channel);
        $mapping->setRelation('category', $category);

        return $mapping;
    }

    /**
     * 解析模型对应的渠道映射
     */
    protected function resolveMappings(string $model)
    {
        // 1. 按分类别名查找
        $category = Category::where('alias', $model)->where('status', 1)->first();

        if ($category) {
            // 优先级方向与 Ability 路由统一：数值大=优先级高，降序排列
            $mappings = ModelMapping::where('category_id', $category->id)
                ->where('status', 1)
                ->whereHas('channel', function ($q) {
                    $q->where('status', 1);
                })
                ->with('channel')
                ->orderBy('priority', 'desc')
                ->get();

            return $this->shuffleSamePriority($mappings);
        }

        // 2. 按渠道中具体模型名查找（优先级降序，与 Ability 路由方向一致）
        $channels = Channel::where('status', 1)->orderByDesc('priority')->get();
        $mappings = collect();

        foreach ($channels as $channel) {
            $models = $channel->models ?? [];
            foreach ($models as $modelItem) {
                if (($modelItem['name'] ?? '') === $model) {
                    $mapping = new ModelMapping([
                        'category_id' => 0,
                        'channel_id' => $channel->id,
                        'actual_model' => $model,
                        'priority' => $channel->priority,
                        'status' => 1,
                    ]);
                    $mapping->setRelation('channel', $channel);
                    $mappings->push($mapping);
                }
            }
        }

        return $this->shuffleSamePriority($mappings);
    }

    /**
     * 同优先级映射随机打散（无 Key 兜底路径流量均衡）
     *
     * 同级映射数量多时（如 glm-5.2 下 11 个渠道全为 priority=0），
     * ORDER BY 同值返回顺序固定，降级链始终从同一渠道开始、后排渠道永远无流量；
     * 组内随机打散后同级渠道均匀分摊，优先级层级间顺序保持不变。
     */
    protected function shuffleSamePriority($mappings)
    {
        return $mappings
            ->groupBy(fn ($mapping) => (int) ($mapping->priority ?? 0))
            ->sortKeysDesc()
            ->flatMap(function ($group) {
                return $group->count() > 1 ? $group->shuffle()->values() : $group->values();
            })
            ->values();
    }

    /**
     * 创建适配器实例（使用协议解析服务）
     */
    protected function createAdapter(Channel $channel): BaseAdapter
    {
        $resolver = new ProtocolResolverService();
        $protocolCode = $resolver->resolveUpstreamProtocolCode($channel);

        return match ($protocolCode) {
            'gemini' => new GeminiAdapter($channel),
            'anthropic' => new AnthropicAdapter($channel),
            'cline' => new ClineAdapter($channel),
            default => new OpenAICompatibleAdapter($channel),
        };
    }

    /**
     * 处理流式响应
     *
     * 调用方需先调用 $generator->rewind() 触发 Generator 主体执行到第一个 yield，
     * 这样连接/鉴权阶段失败会抛出异常被 chatCompletions 的 Key 级降级循环捕获；
     * 本方法只在连接已建立后进入流式输出阶段，之后失败由闭包内 catch 处理（无法再降级）。
     */
    protected function handleStreamResponse(\Generator $generator, array $params, string $requestId, ModelMapping $mapping, string $model, string $clientIp, float $startTime, bool $isFallback, ?ApiKey $apiKey = null, float $quotaMultiplier = 1.0, ?int $keyIndex = null, ?BaseAdapter $adapter = null)
    {
        $channel = $mapping->channel;
        $quotaService = new QuotaService();
        $circuitBreaker = app(CircuitBreakerService::class);
        $errorMessage = null;
        $usage = null;
        $finishReason = null;
        $clientProtocol = $params['client_protocol'] ?? 'openai.chat_completions';

        // 服务端自动续接配置
        // 当上游返回 finish_reason=length（输出被 max_tokens 截断）时，
        // 服务端自动发送续接请求（messages + 已输出内容 + "继续"），让上游继续输出
        // 这样客户端看到的是一个连续的流，不会因 max_tokens 限制中断
        $maxContinuations = 5;        // 最大续接次数，防止无限循环
        $continuationCount = 0;       // 当前续接次数
        $accumulatedContent = '';     // 累积的文本输出（用于续接时拼接 assistant 消息）
        $totalOutputContent = '';     // 全部输出文本（含续接前内容，用于 usage 估算）
        $hasDeltaOutput = false;      // 是否输出过任何 delta 内容（text/thinking/tool_call），空流检测用

        return response()->stream(function () use ($generator, $params, $requestId, $channel, $model, $mapping, $clientIp, $startTime, $isFallback, $quotaService, $circuitBreaker, $apiKey, $clientProtocol, $quotaMultiplier, $keyIndex, $adapter, $maxContinuations, &$errorMessage, &$usage, &$finishReason, &$continuationCount, &$accumulatedContent, &$totalOutputContent, &$hasDeltaOutput) {
            // 关闭所有 PHP 输出缓冲层，确保 SSE 数据即时发送
            // PHP-FPM 默认 output_buffering=4096，会缓冲小块 SSE 数据，
            // 导致客户端在等待期间收不到任何字节，触发超时重试
            while (ob_get_level() > 0) {
                ob_end_flush();
            }

            // 流式响应可能持续很久（多模态/长输出模型单次可能 5-10 分钟），
            // 取消 PHP max_execution_time 限制，否则脚本会被强杀
            @set_time_limit(0);
            @ini_set('max_execution_time', '0');

            // 流事件格式化器实例化到循环外，保持 lastId/lastModel 状态用于构造最终 chunk
            $formatter = new StreamFormatter();

            // 立即发送按客户端协议格式化的初始 chunk，让客户端确认连接已建立
            // 避免上游首字节延迟较高时客户端超时重试
            // 上游的 message_start 事件会在主循环中被跳过，避免重复（Anthropic 协议要求 message_start 只发一次）
            $initialEvent = CanonicalStreamEvent::messageStart($requestId, $model);
            foreach ($this->formatStreamEvent($formatter, $initialEvent, $clientProtocol) as $line) {
                echo $line;
                flush();
            }

            // 注意：keep-alive 心跳由 Adapter 层在 Generator 中实现
            // 上游长时间无数据时 Adapter 会 yield ": keep-alive\n\n" 注释行
            // 防止 Nginx/反向代理/客户端因空闲超时关闭连接

            try {
                // $generator 已由调用方 rewind，foreach 从 current() 开始迭代第一个 yield 值
                // 外层 while 支持服务端自动续接：finish_reason=length 时自动发起新请求继续输出
                $currentGenerator = $generator;
                $needContinuation = true;

                while ($needContinuation) {
                    $needContinuation = false;

                    foreach ($currentGenerator as $chunk) {
                        // 客户端已断开：停止拉取上游，避免浪费资源
                        if (connection_aborted()) {
                            break 2;
                        }

                        // 兼容旧格式：原始 SSE 字符串直接输出（含 keep-alive 注释行）
                        if (is_string($chunk)) {
                            echo $chunk;
                            flush();

                            if ($usage === null && preg_match('/"usage"\s*:\s*\{/', $chunk)) {
                                if (preg_match('/"usage"\s*:\s*\{[^}]*"prompt_tokens"\s*:\s*(\d+)[^}]*"completion_tokens"\s*:\s*(\d+)[^}]*"total_tokens"\s*:\s*(\d+)/', $chunk, $matches)) {
                                    $usage = [
                                        'prompt_tokens' => (int) $matches[1],
                                        'completion_tokens' => (int) $matches[2],
                                        'total_tokens' => (int) $matches[3],
                                    ];
                                }
                            }
                            continue;
                        }

                        // 新格式：统一流事件 → 按入站协议格式化
                        if ($chunk instanceof CanonicalStreamEvent) {
                            // 跳过上游的 message_start 事件，初始 chunk 已在闭包起始发送
                            // Anthropic 协议要求 message_start 只能出现一次，重复会破坏流
                            // 续接时上游会再次发 message_start，同样需要跳过
                            if ($chunk->type === 'message_start') {
                                continue;
                            }

                            // 收集文本内容用于续接（deltaText 事件携带文本片段）
                            if ($chunk->type === 'delta_text') {
                                $accumulatedContent .= $chunk->data['content'] ?? '';
                                $hasDeltaOutput = true;
                            }

                            // 推理模型的思考文本仅纳入 usage 估算（不参与续接拼接）
                            if ($chunk->type === 'delta_thinking') {
                                $totalOutputContent .= $chunk->data['content'] ?? '';
                                $hasDeltaOutput = true;
                            }

                            // 工具调用增量同样属于有效输出（空流检测不误伤纯工具调用流）
                            if ($chunk->type === 'delta_tool_call') {
                                $hasDeltaOutput = true;
                            }

                            // message_end 必须先于格式化输出处理：
                            // 1. 续接场景跳过输出（不发 finish chunk 和 [DONE]），续接流结束后才统一收尾，
                            //    客户端看到的是单条连续流，不会收到"已结束+新数据"的矛盾流
                            // 2. 空流场景直接抛异常走流内错误处理，避免透传空流导致客户端解码报错
                            if ($chunk->type === 'message_end') {
                                $finishReason = $chunk->data['finish_reason'] ?? null;

                                // 服务端自动续接：上游输出被 max_tokens 截断时，自动追加 assistant 消息 + "继续" 重新请求
                                // 解决 Trae IDE 等客户端无续接逻辑导致任务中断的问题
                                if ($finishReason === 'length'
                                    && $adapter !== null
                                    && $continuationCount < $maxContinuations
                                    && $accumulatedContent !== ''
                                    && !connection_aborted()) {

                                    $continuationCount++;
                                    $this->debugLog('info', 'AI代理流式自动续接', [
                                        'request_id' => $requestId,
                                        'model' => $model,
                                        'continuation' => $continuationCount,
                                        'accumulated_length' => strlen($accumulatedContent),
                                    ]);

                                    // 构建续接请求：在原 messages 基础上追加已输出的 assistant 消息 + "继续" user 消息
                                    $continuationParams = $params;
                                    $continuationParams['messages'][] = [
                                        'role' => 'assistant',
                                        'content_parts' => [['type' => 'text', 'text' => $accumulatedContent]],
                                    ];
                                    $continuationParams['messages'][] = [
                                        'role' => 'user',
                                        'content_parts' => [['type' => 'text', 'text' => '继续']],
                                    ];

                                    // 重置前保留总输出内容（用于上游未返回 usage 时的 token 估算）
                                    $totalOutputContent .= $accumulatedContent;

                                    // 重置累积内容，准备收集续接输出
                                    $accumulatedContent = '';

                                    // 发起新的流式请求
                                    $currentGenerator = $adapter->chatCompletionsStream($continuationParams);
                                    $currentGenerator->rewind();

                                    // 标记需要继续外层循环（迭代新的 Generator）
                                    $needContinuation = true;
                                    break;  // 跳出内层 foreach 且跳过 message_end 输出，外层 while 续接
                                }

                                // 空流检测（对齐宝塔"API 无任何返回抛异常"防护思路）：
                                // 流结束无任何 delta 内容（text/thinking/tool_call 均无）时，
                                // 不发 finish chunk 和 [DONE]，直接抛异常走流内错误处理；
                                // 完全空流（无任何事件）已在 Adapter 层 rewind() 阶段抛出并触发渠道降级
                                if (!$hasDeltaOutput) {
                                    throw new \RuntimeException('上游空流：流结束无任何 delta 内容');
                                }
                            }

                            $output = $this->formatStreamEvent($formatter, $chunk, $clientProtocol);
                            foreach ($output as $line) {
                                echo $line;
                                flush();
                            }

                            if ($chunk->type === 'usage') {
                                $usage = [
                                    'prompt_tokens' => $chunk->data['prompt_tokens'],
                                    'completion_tokens' => $chunk->data['completion_tokens'],
                                    'total_tokens' => $chunk->data['total_tokens'],
                                ];
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                $errorMessage = $e->getMessage();
                // 流式输出阶段失败：计入渠道熔断（与非流式失败同等对待，避免流式渠道永不熔断）
                $circuitBreaker->recordAttempt($channel, false);

                // 错误 chunk 按客户端协议输出并补全 OpenAI 格式结构（id/object/created/model/choices + error）：
                // 仅含 error 字段的裸 chunk 会让严格按 OpenAI 协议解析的客户端解码失败
                $errorEvent = CanonicalStreamEvent::error($errorMessage, 503);
                foreach ($this->formatStreamEvent($formatter, $errorEvent, $clientProtocol) as $line) {
                    echo $line;
                    flush();
                }
            }

            $duration = (int) ((microtime(true) - $startTime) * 1000);

            if ($errorMessage) {
                // 流式请求失败，记录失败日志（error_type=stream_error：连接已建立后流内失败，无法再降级）
                $this->recordLog($requestId, $channel, $model, $mapping->actual_model, $mapping->category, 0, 1, null, $duration, $isFallback, $errorMessage, $clientIp, $apiKey?->id, $quotaMultiplier, $keyIndex, null, 'stream_error', null, 1);
            } else {
                // 上游流式未返回 usage 时按文本估算，保证日志 Token 数与配额扣减有值
                if ($usage === null) {
                    $usage = $this->estimateUsage($params, $totalOutputContent . $accumulatedContent);
                }

                // 消费配额
                $tokensUsed = $usage['total_tokens'] ?? 0;
                $quotaService->consumeQuota($channel->id, $mapping->actual_model, 'requests');
                if ($tokensUsed > 0) {
                    $quotaService->consumeQuota($channel->id, $mapping->actual_model, 'tokens', $tokensUsed);
                }

                // 消费密钥额度（应用分组倍率）
                if ($apiKey) {
                    $apiKeyQuotaService = new ApiKeyQuotaService();
                    $apiKeyQuotaService->consumeQuota($apiKey->id, 'requests');
                    if ($tokensUsed > 0) {
                        $billedTokens = (int) ceil($tokensUsed * $quotaMultiplier);
                        $apiKeyQuotaService->consumeQuota($apiKey->id, 'tokens', $billedTokens);
                    }
                }

                // 流式成功：计入渠道熔断成功（重置连续失败计数，与非流式成功同等对待）
                $circuitBreaker->recordAttempt($channel, true);

                // 记录日志（含解析到的usage数据）
                $this->recordLog($requestId, $channel, $model, $mapping->actual_model, $mapping->category, 1, 1, $usage, $duration, $isFallback, null, $clientIp, $apiKey?->id, $quotaMultiplier, $keyIndex, 200, null, null, 1);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * 估算请求与输出的 token 用量（上游未返回 usage 时的兜底）
     *
     * @param array  $params         客户端请求参数（内部规范格式，messages 含 content_parts）
     * @param string $completionText 流式累积的完整输出文本
     */
    protected function estimateUsage(array $params, string $completionText): array
    {
        $promptText = '';
        foreach ($params['messages'] ?? [] as $message) {
            foreach ($message['content_parts'] ?? [] as $part) {
                $promptText .= ($part['text'] ?? '') . "\n";
            }
        }

        $promptTokens = $this->estimateTokens($promptText);
        $completionTokens = $this->estimateTokens($completionText);

        return [
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $promptTokens + $completionTokens,
        ];
    }

    /**
     * 文本 token 数粗略估算
     * CJK/全角字符约 1 token/字，其余按 UTF-8 字节数约 4 字节/token
     */
    protected function estimateTokens(string $text): int
    {
        if ($text === '') {
            return 0;
        }

        preg_match_all('/[\x{2E80}-\x{9FFF}\x{AC00}-\x{D7AF}\x{F900}-\x{FAFF}\x{FF00}-\x{FFEF}]/u', $text, $matches);
        $wideChars = implode('', $matches[0]);
        $otherBytes = strlen($text) - strlen($wideChars);

        return (int) ceil(mb_strlen($wideChars) + $otherBytes / 4);
    }

    /**
     * 根据入站协议选流事件格式化器
     */
    protected function formatStreamEvent(StreamFormatter $formatter, CanonicalStreamEvent $event, string $clientProtocol): \Generator
    {
        return match ($clientProtocol) {
            'gemini.generate_content' => $formatter->toGemini([$event]),
            'anthropic.messages' => $formatter->toAnthropic([$event]),
            default => $formatter->toOpenAI([$event]),
        };
    }

    /**
     * 从异常中解析 HTTP 错误码
     * 支持 Guzzle ClientException（4xx）和 ServerException（5xx）
     */
    protected function resolveErrorCode(\Throwable $e): ?int
    {
        if ($e instanceof \GuzzleHttp\Exception\ClientException) {
            return $e->getResponse()->getStatusCode();
        }
        if ($e instanceof \GuzzleHttp\Exception\ServerException) {
            return $e->getResponse()->getStatusCode();
        }
        return null;
    }

    /**
     * 错误分类禁用决策
     * 根据错误类型决定是否禁用 Key 及禁用时长：
     * - 401/403 鉴权失败 → 永久禁用（until=null，需人工恢复）
     * - 402 Payment Required → 按配额窗口时长禁用（默认 5.5 小时，对齐上游恢复节奏）
     * - 429 rate_limit（速率限制，如 rpm exhausted）→ 短期禁用 60 秒（或遵循 Retry-After）
     * - 429 quota_exceeded（额度耗尽）→ 按配额窗口时长禁用（默认 5.5 小时，对齐上游恢复节奏）
     * - 5xx/超时 → 不禁用（仅本次跳过）
     *
     * @return array{reason: string, until: \Illuminate\Support\Carbon|null}|null
     */
    protected function classifyKeyDisable(?int $code, \Throwable $e): ?array
    {
        // 401/403 鉴权失败：Key 本身失效或权限不足，永久禁用
        if ($code === 401 || $code === 403) {
            return [
                'reason' => "鉴权失败({$code}): " . $e->getMessage(),
                'until' => null,
            ];
        }

        // 402 Payment Required：账户余额不足，按配额窗口时长禁用（上游恢复后自动放出）
        if ($code === 402) {
            $body = $this->extractErrorBody($e);
            $message = $body['error']['message'] ?? $e->getMessage();
            return [
                'reason' => "额度耗尽(402): {$message}",
                'until' => now()->addMinutes($this->getQuotaDisableMinutes()),
            ];
        }

        // 429：区分 rate_limit（短期）vs quota_exceeded（按配额窗口时长）
        if ($code === 429) {
            $body = $this->extractErrorBody($e);
            $message = $body['error']['message'] ?? $e->getMessage();

            if ($this->isQuotaExceededError($body)) {
                return [
                    'reason' => "额度耗尽(429): {$message}",
                    'until' => now()->addMinutes($this->getQuotaDisableMinutes()),
                ];
            }

            // 普通 rate_limit：优先遵循上游 Retry-After 头（上限 1 小时），无头时短期禁用 60 秒
            $retryAfter = $this->extractRetryAfterSeconds($e);
            $until = $retryAfter !== null
                ? now()->addSeconds(min($retryAfter, 3600))
                : now()->addSeconds(60);

            return [
                'reason' => "速率限制(429): {$message}",
                'until' => $until,
            ];
        }

        // 5xx/超时/其他 → 不禁用
        return null;
    }

    /**
     * 从异常中提取错误响应体（JSON解析）
     */
    protected function extractErrorBody(\Throwable $e): array
    {
        if ($e instanceof \GuzzleHttp\Exception\ClientException || $e instanceof \GuzzleHttp\Exception\ServerException) {
            try {
                $response = $e->getResponse();
                if ($response) {
                    // rewind 防止 body 已被消费
                    $response->getBody()->rewind();
                    $body = $response->getBody()->getContents();
                    $decoded = json_decode($body, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
            } catch (\Throwable $parseError) {
                // 忽略解析失败
            }
        }
        return [];
    }

    /**
     * 从 429 异常响应中提取 Retry-After 头（秒数）
     * 仅支持数字秒格式（RFC 7231 delta-seconds），HTTP 日期格式返回 null
     */
    protected function extractRetryAfterSeconds(\Throwable $e): ?int
    {
        if ($e instanceof \GuzzleHttp\Exception\ClientException || $e instanceof \GuzzleHttp\Exception\ServerException) {
            try {
                $response = $e->getResponse();
                if ($response) {
                    $value = trim($response->getHeaderLine('Retry-After'));
                    if ($value !== '' && ctype_digit($value)) {
                        return (int) $value;
                    }
                }
            } catch (\Throwable $parseError) {
                // 忽略解析失败
            }
        }
        return null;
    }

    /**
     * 判断 429 错误体是否为额度耗尽（而非短期速率限制）
     *
     * 判定规则（按优先级）：
     * 1. 结构化字段精确匹配：error.code / error.type 含 insufficient_quota / quota_exceeded 等标识
     * 2. error.message 含明确额度耗尽短语（多词短语级匹配，保留 "quota exceeded" 空格变体
     *    以覆盖 "Workspace allocated quota exceeded" 等真实配额耗尽场景）
     *
     * 禁止对响应体全文做单词级子串匹配：单词 quota/balance/credit 会命中
     * "rpm exhausted" 等普通限流文案中的偶合字段，曾导致分钟级 RPM 限流被
     * 误判为额度耗尽、Key 被误禁 24 小时、组级限流下连环切 Key 团灭整个 Key 池
     */
    protected function isQuotaExceededError(array $body): bool
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $code = strtolower((string) ($error['code'] ?? ''));
        $type = strtolower((string) ($error['type'] ?? ''));
        $message = (string) ($error['message'] ?? '');

        // 结构化标识：OpenAI insufficient_quota / 各供应商 quota_exceeded 变体
        $markers = ['insufficient_quota', 'quota_exceeded', 'insufficient balance', 'billing_hard_limit_reached'];
        foreach ($markers as $marker) {
            if (str_contains($code, $marker) || str_contains($type, $marker)) {
                return true;
            }
        }

        // 消息级明确短语（多词短语，避免单词误命中普通限流文案）
        $phrases = [
            'insufficient_quota', 'quota_exceeded', 'quota exceeded',
            'insufficient user credit', 'billing_hard_limit_reached',
            '余额不足', '额度耗尽', '额度不足', '欠费',
        ];
        foreach ($phrases as $phrase) {
            if (stripos($message, $phrase) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * 是否应该跳过 Key 切换直接降级到下一渠道
     * 404 模型不存在：换同渠道其他 Key 也是同样结果，但换渠道可能该模型存在
     * 400：请求被上游拒绝，与 Key 无关（同渠道 Key 池共享同一上游入口与参数处理），
     *      但换渠道可能成功（不同上游对参数支持不同，或原渠道自身故障）
     */
    protected function shouldFallbackChannelImmediately(?int $code): bool
    {
        return $code === 404 || $code === 400;
    }

    /**
     * 记录调用日志
     *
     * @param int|null $keyIndex 渠道Key索引（多Key渠道记录实际使用的Key序号，单Key渠道为0，未调用上游为null）
     * @param int|null $httpStatus 上游HTTP状态码（连接失败/未发起上游调用为null，成功为200）
     * @param string|null $errorType 错误分类：rate_limit/quota_exceeded/auth_error/connect_error/stream_error/upstream_error
     * @param string|null $fallbackReason 降级去向：rate_limited/quota_exhausted/http_error/switch_key/channel_fallback（不可降级为null）
     * @param int $attemptNo 该次上游尝试在单请求全局预算中的序号（0表示未发起上游调用）
     */
    protected function recordLog(string $requestId, Channel $channel, string $model, string $actualModel, ?Category $category, int $status, int $isStream, ?array $usage, int $durationMs, bool $isFallback, ?string $errorMessage, string $clientIp, ?int $apiKeyId = null, float $quotaMultiplier = 1.0, ?int $keyIndex = null, ?int $httpStatus = null, ?string $errorType = null, ?string $fallbackReason = null, int $attemptNo = 0): void
    {
        if (!$this->getConfig('enable_stats', 1)) {
            return;
        }

        try {
            Log::create([
                'request_id' => $requestId,
                'channel_id' => $channel->id,
                'channel_name' => $channel->name,
                'api_key_id' => $apiKeyId,
                'key_index' => $keyIndex,
                'model' => $model,
                'model_type' => $category?->model_type,
                'actual_model' => $actualModel,
                'is_stream' => $isStream,
                'prompt_tokens' => $usage['prompt_tokens'] ?? null,
                'completion_tokens' => $usage['completion_tokens'] ?? null,
                'total_tokens' => $usage['total_tokens'] ?? null,
                'duration_ms' => $durationMs,
                'status' => $isFallback && $status === 1 ? 2 : $status,
                'error_message' => $errorMessage,
                'client_ip' => $clientIp,
                'http_status' => $httpStatus,
                'error_type' => $errorType,
                'fallback_reason' => $fallbackReason,
                'attempt_no' => $attemptNo,
            ]);
        } catch (\Throwable $e) {
            LaravelLog::error('AI代理日志记录失败', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 错误分类（结构化日志 error_type 字段）
     * rate_limit：429 普通限流；quota_exceeded：429/402 额度耗尽；auth_error：401/403 鉴权失败；
     * connect_error：连接失败/超时（无响应体的网络层异常）；stream_error：流式输出阶段失败；upstream_error：其余上游错误
     */
    protected function classifyErrorType(?int $code, \Throwable $e, array $errorBody = []): string
    {
        if ($code === 429) {
            return $this->isQuotaExceededError($errorBody) ? 'quota_exceeded' : 'rate_limit';
        }
        if ($code === 402) {
            return 'quota_exceeded';
        }
        if ($code === 401 || $code === 403) {
            return 'auth_error';
        }
        if ($e instanceof \GuzzleHttp\Exception\ConnectException) {
            return 'connect_error';
        }
        if ($e instanceof \GuzzleHttp\Exception\RequestException && $e->getResponse() === null) {
            // 请求超时（cURL error 28）等无响应体的网络层失败
            return 'connect_error';
        }
        return 'upstream_error';
    }

    /**
     * 验证API密钥
     */
    public function validateGlobalApiKey(?string $apiKey): bool
    {
        $configKey = $this->getConfig('api_key', '');
        if (empty($configKey)) {
            return true;
        }
        return $configKey === $apiKey;
    }

    /**
     * 生成OpenAI格式错误响应
     */
    protected function errorResponse(string $type, string $message, int $httpCode): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'error' => [
                'message' => $message,
                'type' => $type,
                'code' => $httpCode,
            ],
        ], $httpCode);
    }

    /**
     * 读取配置值
     */
    protected function getConfig(string $name, mixed $default = null): mixed
    {
        try {
            $value = ConfigItem::where('code', 'app_cmspro_aiproxy_' . $name)->value('value');
            return $value ?? $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /**
     * 调试日志开关（默认关闭）：控制代理运行过程日志（INFO/WARNING）写入系统日志文件。
     * 关闭时不影响数据库结构化日志（app_cmspro_aiproxy_logs 表）与 ERROR 级日志，
     * 避免截断/降级等高频过程日志刷屏；需要排查问题时在「代理设置」中开启
     */
    protected function isDebugLogsEnabled(): bool
    {
        if ($this->debugLogsEnabled === null) {
            $this->debugLogsEnabled = (string) $this->getConfig('debug_logs', '0') === '1';
        }

        return $this->debugLogsEnabled;
    }

    /**
     * 代理过程日志统一出口：调试日志开关关闭时静默跳过
     */
    protected function debugLog(string $level, string $message, array $context = []): void
    {
        if (!$this->isDebugLogsEnabled()) {
            return;
        }

        LaravelLog::{$level}($message, $context);
    }

    /**
     * 额度耗尽类错误的 Key 禁用与渠道冷却时长（分钟）
     * 默认 330 分钟（5.5 小时），对齐常见上游 5 小时滚动窗口 + 半小时缓冲，
     * 避免 24 小时禁用导致上游已恢复而系统仍瘫 19 小时的僵尸状态；
     * 可通过配置项 quota_disable_minutes 调整
     */
    protected function getQuotaDisableMinutes(): int
    {
        return max(10, (int) $this->getConfig('quota_disable_minutes', 330));
    }

    /**
     * 单请求最大上游尝试总次数（跨渠道 + 跨 Key 统一计数）
     * 防止 Key 数 × 渠道数的重试风暴（如 20 Key × 4 渠道最坏 80 次），
     * 默认 6 次，可通过配置项 max_total_attempts 调整
     */
    protected function getMaxTotalAttempts(): int
    {
        return max(1, (int) $this->getConfig('max_total_attempts', 6));
    }

    /**
     * 计算 429 降级退避秒数：随连续 429 降级次数线性递增（1s/2s/3s...），封顶 5 秒
     *
     * 背景：sensenova 等上游的 429 常为平台短时过载（秒级~十秒级自愈），零退避降级
     * 会在数秒内打穿全部候选渠道，把上游短抖动放大为"所有渠道均不可用"终态失败。
     * 0 次（无 429 降级）返回 0，对正常请求零影响。
     */
    protected function getRateLimitBackoffSeconds(int $rateLimitFallbacks): int
    {
        if ($rateLimitFallbacks <= 0) {
            return 0;
        }

        return min($rateLimitFallbacks, self::MAX_RATE_LIMIT_BACKOFF_SECONDS);
    }

    /**
     * 判断渠道与 429 来源是否同供应商（同 api_base host）
     *
     * 退避豁免决策：429 来自供应商 A 而当前渠道属于供应商 B 时无需等待
     * （B 未被限流，等待只是白白增加客户端延迟）。
     * 供应商标识缺失时保守返回 true（保持原有退避行为）。
     */
    protected function isSameVendor(\App\Apps\CmsproAiproxy\Models\Channel $channel, ?string $vendorKey): bool
    {
        if ($vendorKey === null) {
            return true;
        }

        $currentKey = app(CircuitBreakerService::class)->vendorKey($channel);
        return $currentKey === null || $currentKey === $vendorKey;
    }

    /**
     * 获取分组配额倍率
     */
    protected function getGroupMultiplier(string $groupName): float
    {
        try {
            $group = Group::where('name', $groupName)->where('status', 1)->first();
            return $group ? $group->quota_multiplier : 1.0;
        } catch (\Throwable $e) {
            return 1.0;
        }
    }

    /**
     * 自动修正 max_tokens 参数（上游 400 校验失败时）
     *
     * 部分渠道（如 Groq）对 max_tokens 的实际限制低于映射配置的 max_output_tokens，
     * 导致上游返回 400 参数校验错误。检测到此类错误时，按上游响应中的安全上限
     * 自动 clamp 并同渠道重试，无需人工调整映射配置。
     *
     * 识别条件（全部满足才触发）：
     * 1. 错误体 message 包含 max_tokens + "must be less than" 或 "maximum value"
     * 2. 当前 params 中的 max_tokens > 16384（仅对"显然过大"的值自动修正，避免误判正常小值）
     *
     * @param array  $errorBody      上游 400 错误响应体
     * @param mixed  $currentMax     当前请求的 max_tokens 值
     * @return int|null 修正后的安全值（16384），不符合条件返回 null
     */
    protected function tryAutoClampMaxTokens(array $errorBody, mixed $currentMax): ?int
    {
        if ($currentMax === null) {
            return null;
        }

        $message = (string) ($errorBody['error']['message'] ?? '');
        if ($message === '') {
            return null;
        }

        $isMaxTokensError = stripos($message, 'max_tokens') !== false
            && (stripos($message, 'must be less than') !== false
                || stripos($message, 'maximum value') !== false);

        if (!$isMaxTokensError) {
            return null;
        }

        $currentMax = (int) $currentMax;
        if ($currentMax <= 16384) {
            return null;
        }

        return 16384;
    }
}

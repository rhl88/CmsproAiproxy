<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\Log;

class MappingService
{
    public function getList(array $params): array
    {
        $query = ModelMapping::with(['category', 'channel']);

        if (isset($params['category_id']) && $params['category_id'] !== '') {
            $query->where('category_id', $params['category_id']);
        }
        if (isset($params['channel_id']) && $params['channel_id'] !== '') {
            $query->where('channel_id', $params['channel_id']);
        }
        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }
        if (isset($params['channel_status']) && $params['channel_status'] !== '') {
            $query->whereHas('channel', function ($q) use ($params) {
                $q->where('status', $params['channel_status']);
            });
        }

        $perPage = $params['per_page'] ?? 20;
        $items = $query->orderBy('priority')->orderBy('id', 'desc')->paginate($perPage);

        $items->through(fn ($item) => $this->formatItem($item));

        return ApiResponse::paginate($items);
    }

    public function find(int $id): array
    {
        $item = ModelMapping::with(['category', 'channel'])->find($id);
        if (!$item) {
            return ApiResponse::error(50002, '映射不存在');
        }
        return ApiResponse::success($this->formatItem($item));
    }

    public function create(array $data): array
    {
        $item = ModelMapping::create($data);
        $item->load(['category', 'channel']);
        return ApiResponse::success($this->formatItem($item));
    }

    public function update(int $id, array $data): array
    {
        $item = ModelMapping::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '映射不存在');
        }

        $item->update($data);
        $item->load(['category', 'channel']);
        return ApiResponse::success($this->formatItem($item));
    }

    public function delete(int $id): array
    {
        $item = ModelMapping::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '映射不存在');
        }

        $item->delete();
        return ApiResponse::success();
    }

    public function updateStatus(int $id, int $status): array
    {
        $item = ModelMapping::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '映射不存在');
        }

        $item->update(['status' => $status]);
        return ApiResponse::success();
    }

    /** 获取某渠道在映射表中实际使用的模型名列表（含分类信息和已配置的上下文能力） */
    public function getUsedModelsByChannel(int $channelId): array
    {
        $items = ModelMapping::where('channel_id', $channelId)
            ->with('category')
            ->select('id', 'actual_model', 'category_id', 'parameter_rules')
            ->orderBy('actual_model')
            ->get()
            ->groupBy('actual_model')
            ->map(function ($group) {
                $first = $group->first();
                return [
                    'name' => $first->actual_model,
                    'category' => $first->category?->name ?: '',
                    'mapping_ids' => $group->pluck('id')->toArray(),
                    // 已配置的上下文能力（从 parameter_rules 提取，未配置时为 null）
                    'context_length' => $first->context_length,
                    'max_output_tokens' => $first->max_output_tokens,
                ];
            })
            ->values()
            ->toArray();

        return ApiResponse::success(['models' => $items]);
    }

    /**
     * 探测上游模型的上下文上限
     *
     * 实现思路：
     * 1. 直接调用上游 /v1/models 端点拉取模型元数据
     *    部分聚合 API（OpenRouter、Together 等）在模型元数据中包含 context_length / max_output_tokens
     *    OpenAI 标准 /v1/models 端点不返回 context_length，但不会报错
     * 2. 发送一个最小测试请求（max_tokens=1，简短 prompt），解析响应中的 usage 字段
     *    部分上游在响应里返回模型能力元数据
     * 3. 若上述均无，返回保守建议值并提示用户手工填写
     *
     * @param int $channelId 渠道ID
     * @param string $actualModel 上游真实模型名
     */
    public function probeContextLimit(int $channelId, string $actualModel): array
    {
        $channel = Channel::find($channelId);
        if (!$channel) {
            return ApiResponse::error(50001, '渠道不存在');
        }

        if (trim($actualModel) === '') {
            return ApiResponse::error(50002, '请填写实际模型名');
        }

        $resolver = app(ProtocolResolverService::class);
        $adapter = $resolver->makeUpstreamProtocol($channel);

        // 1) 直接调用上游 /v1/models 拉取模型元数据
        $contextFromMeta = null;
        $maxOutputFromMeta = null;
        $discoveredCount = 0;
        try {
            $rawModels = $this->fetchUpstreamModels($channel);
            $discoveredCount = count($rawModels);
            foreach ($rawModels as $m) {
                if (($m['id'] ?? $m['name'] ?? '') === $actualModel) {
                    $contextFromMeta = $m['context_length']
                        ?? $m['max_context_tokens']
                        ?? $m['top_provider']['context_length'] ?? null;
                    $maxOutputFromMeta = $m['max_output_tokens']
                        ?? $m['max_completion_tokens']
                        ?? $m['top_provider']['max_output_tokens'] ?? null;
                    break;
                }
            }
        } catch (\Throwable $e) {
            Log::info('MappingService::probeContextLimit 上游模型列表拉取失败（非致命）', [
                'channel' => $channel->name,
                'error' => $e->getMessage(),
            ]);
        }

        // 2) 发送最小请求验证连通性并探测 usage 字段
        $usage = null;
        $responseMeta = null;
        $errorMessage = null;
        try {
            $result = $adapter->chatCompletions([
                'model' => $actualModel,
                'messages' => [['role' => 'user', 'content' => 'hi']],
                'max_tokens' => 1,
                'stream' => false,
            ]);
            $usage = $result['usage'] ?? null;
            // 部分上游在响应根字段或 model_info 中返回能力元数据
            $responseMeta = [
                'context_length' => $result['context_length']
                    ?? $result['model_info']['context_length']
                    ?? null,
                'max_output_tokens' => $result['max_output_tokens']
                    ?? $result['model_info']['max_output_tokens']
                    ?? null,
            ];
        } catch (\GuzzleHttp\Exception\ClientException $e) {
            // 4xx 错误：解析上游返回的 JSON 错误体，给出友好提示
            $resp = $e->getResponse();
            $httpCode = $resp?->getStatusCode() ?? 0;
            $body = (string) $resp?->getBody();
            $upstreamMsg = '';
            if ($body !== '') {
                $json = json_decode($body, true);
                $upstreamMsg = is_array($json)
                    ? ($json['error']['message'] ?? $json['message'] ?? '')
                    : '';
            }
            $errorMessage = $this->friendlyHttpClientError($httpCode, $upstreamMsg, $channel->name);
            Log::info('MappingService::probeContextLimit 上游返回 4xx', [
                'channel' => $channel->name,
                'actual_model' => $actualModel,
                'http_code' => $httpCode,
                'upstream_message' => $upstreamMsg,
            ]);
        } catch (\GuzzleHttp\Exception\ServerException $e) {
            // 5xx 错误：上游服务异常
            $resp = $e->getResponse();
            $httpCode = $resp?->getStatusCode() ?? 500;
            $errorMessage = "上游服务异常（HTTP {$httpCode}），请稍后重试或检查渠道健康状态";
            Log::info('MappingService::probeContextLimit 上游返回 5xx', [
                'channel' => $channel->name,
                'actual_model' => $actualModel,
                'http_code' => $httpCode,
            ]);
        } catch (\Throwable $e) {
            $errorMessage = $e->getMessage();
            Log::info('MappingService::probeContextLimit chatCompletions 失败（非致命）', [
                'channel' => $channel->name,
                'actual_model' => $actualModel,
                'error' => $errorMessage,
            ]);
        }

        // 合并探测结果（响应元数据优先，更可靠）
        $contextLength = $responseMeta['context_length'] ?? $contextFromMeta;
        $maxOutputTokens = $responseMeta['max_output_tokens'] ?? $maxOutputFromMeta;

        return ApiResponse::success([
            'context_length' => $contextLength !== null ? (int) $contextLength : null,
            'max_output_tokens' => $maxOutputTokens !== null ? (int) $maxOutputTokens : 8192,
            'usage' => $usage,
            'source' => $this->resolveProbeSource($contextFromMeta, $responseMeta['context_length'] ?? null),
            'discovered_count' => $discoveredCount,
            'connectivity' => $errorMessage === null ? 'ok' : 'failed',
            'error' => $errorMessage,
            'hint' => $contextLength === null
                ? '上游未在响应中返回上下文元数据，请参考模型官方文档手工填写 context_length'
                : '已自动探测到上下文上限，可点击"应用建议值"按钮填充',
        ]);
    }

    /**
     * 直接调用上游 /v1/models 端点拉取原始模型元数据
     * 复用渠道的 api_base、api_key 配置，不依赖 BaseAdapter::discoverModels（后者只读渠道存储的 models 字段）
     */
    private function fetchUpstreamModels(Channel $channel): array
    {
        $apiBase = rtrim($channel->api_base, '/');
        $url = $apiBase . '/models';

        $headers = ['Content-Type: application/json'];
        $authType = $channel->auth_type ?: 'bearer';
        $apiKey = $channel->api_key;
        if ($apiKey !== '') {
            if ($authType === 'header') {
                $headers[] = 'Authorization: Bearer ' . $apiKey;
            } elseif ($authType === 'x-api-key') {
                $headers[] = 'x-api-key: ' . $apiKey;
            } else {
                $headers[] = 'Authorization: Bearer ' . $apiKey;
            }
        }
        // 合并渠道自定义 headers_config
        foreach (($channel->headers_config ?? []) as $k => $v) {
            $headers[] = $k . ': ' . $v;
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => (bool) (int) (\App\Models\ConfigItem::where('code', 'app_cmspro_aiproxy_verify_ssl')->value('value') ?? 1),
        ]);
        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($body === false || $err !== '') {
            throw new \RuntimeException('拉取上游模型列表失败: ' . $err);
        }
        if ($httpCode >= 400) {
            throw new \RuntimeException("上游返回 {$httpCode}: " . substr((string) $body, 0, 500));
        }

        $data = json_decode((string) $body, true);
        if (!is_array($data)) {
            return [];
        }
        // OpenAI 风格 { data: [...] }，部分聚合 API 直接返回数组
        return $data['data'] ?? $data;
    }

    /**
     * 判断上下文长度探测值的来源
     */
    private function resolveProbeSource(?int $fromMeta, ?int $fromResponse): string
    {
        if ($fromResponse !== null) {
            return 'chat_response';
        }
        if ($fromMeta !== null) {
            return 'models_endpoint';
        }
        return 'none';
    }

    /**
     * 把上游 4xx HTTP 错误转为对运维友好的中文提示
     * 避免把 Guzzle 原始异常（含完整 URL 和长串 HTML）直接展示给前端
     */
    private function friendlyHttpClientError(int $httpCode, string $upstreamMsg, string $channelName): string
    {
        $suffix = $upstreamMsg !== '' ? "（上游：{$upstreamMsg}）" : '';
        return match ($httpCode) {
            401 => "API Key 无效或已过期，请在渠道管理中更新「{$channelName}」的密钥" . $suffix,
            403 => "API Key 权限不足或配额已耗尽" . $suffix,
            404 => "模型不存在或 API 路径错误" . $suffix,
            408 => "请求超时，上游响应过慢" . $suffix,
            413 => "请求体过大，超出上游限制" . $suffix,
            422 => "请求参数不合法（如 messages 格式错误）" . $suffix,
            429 => "触发上游速率限制，请稍后重试" . $suffix,
            default => "上游返回 HTTP {$httpCode}" . $suffix,
        };
    }

    protected function formatItem(ModelMapping $item): array
    {
        return [
            'id' => $item->id,
            'category_id' => $item->category_id,
            'category_name' => $item->category?->name,
            'category_alias' => $item->category?->alias,
            'channel_id' => $item->channel_id,
            'channel_name' => $item->channel?->name,
            'actual_model' => $item->actual_model,
            'client_model' => $item->client_model,
            'capabilities' => $item->capabilities,
            'parameter_rules' => $item->parameter_rules ? json_encode($item->parameter_rules, JSON_UNESCAPED_UNICODE) : null,
            'model_aliases' => $item->model_aliases ? json_encode($item->model_aliases, JSON_UNESCAPED_UNICODE) : null,
            // 上下文能力字段（从 parameter_rules 提取，便于列表/表单直观展示）
            'context_length' => $item->context_length,
            'max_output_tokens' => $item->max_output_tokens,
            'priority' => $item->priority,
            'status' => $item->status,
            'create_time' => $item->create_time,
            'update_time' => $item->update_time,
        ];
    }
}

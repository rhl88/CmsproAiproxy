<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Adapters\AnthropicAdapter;
use App\Apps\CmsproAiproxy\Adapters\BaseAdapter;
use App\Apps\CmsproAiproxy\Adapters\ClineAdapter;
use App\Apps\CmsproAiproxy\Adapters\GeminiAdapter;
use App\Apps\CmsproAiproxy\Adapters\OpenAICompatibleAdapter;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Services\AbilityService;
use App\Apps\CmsproAiproxy\Services\ProtocolResolverService;
use App\Http\Responses\ApiResponse;

class ChannelService
{
    public function getList(array $params): array
    {
        $query = Channel::query();

        if (isset($params['provider']) && $params['provider'] !== '') {
            $query->where('provider', $params['provider']);
        }
        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }
        if (isset($params['name']) && $params['name'] !== '') {
            $query->where('name', 'like', '%' . $params['name'] . '%');
        }

        $perPage = $params['per_page'] ?? 20;
        $items = $query->orderBy('priority')->orderBy('id', 'desc')->paginate($perPage);

        $items->through(fn ($item) => $this->formatItem($item));

        return ApiResponse::paginate($items);
    }

    /**
     * 获取渠道全量列表（不分页，供下拉框使用）
     */
    public function getAll(array $params = []): array
    {
        $query = Channel::query();

        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }

        $items = $query->orderBy('priority')->orderBy('id', 'desc')
            ->get(['id', 'name', 'provider', 'status']);

        return ApiResponse::success($items->map(fn ($item) => [
            'id' => $item->id,
            'name' => $item->name,
            'provider' => $item->provider,
            'status' => $item->status,
        ])->toArray());
    }

    public function find(int $id): array
    {
        $item = Channel::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '渠道不存在');
        }
        return ApiResponse::success($this->formatItem($item));
    }

    /**
     * 渠道必填字段验证
     *
     * create 时三个字段全部必填；update 时仅校验请求中出现的字段（支持局部更新），
     * item 用于 update 场景。返回错误提示文案，通过时返回 null。
     */
    private function validateChannelData(array $data, ?Channel $item = null): ?string
    {
        $required = [
            'name' => '渠道名称',
            'provider' => '供应商',
            'api_base' => 'API地址',
        ];
        foreach ($required as $field => $label) {
            // create 场景 item 为 null，全部必填；update 场景仅校验请求中携带的字段
            if ($item !== null && !array_key_exists($field, $data)) {
                continue;
            }
            // 字段出现在请求中时只看请求值（空字符串已被中间件转为 null，同样视为缺失）
            $value = trim((string) ($data[$field] ?? ''));
            if ($value === '') {
                return "{$label}不能为空";
            }
        }
        return null;
    }

    /**
     * 渠道数据规范化：空值回落，避免 NOT NULL 列被写入 null 触发数据库异常
     *
     * 背景：Laravel ConvertEmptyStringsToNull 中间件会把请求中的空字符串转为 null，
     * 而 upstream_protocol 等列为 NOT NULL（仅设 default），显式写入 null 会绕过默认值直接报错。
     */
    private function normalizeChannelData(array $data, ?Channel $item = null): array
    {
        // 上游协议留空（「跟随供应商」）时按供应商推断，与 ProtocolResolverService 运行时逻辑一致
        $protocol = trim((string) ($data['upstream_protocol'] ?? ''));
        if ($protocol === '') {
            $provider = trim((string) ($data['provider'] ?? ($item !== null ? $item->provider : '')));
            $data['upstream_protocol'] = match ($provider) {
                'gemini' => 'gemini',
                'anthropic' => 'anthropic',
                default => 'openai_compatible',
            };
        }

        // 字符串列 null 回落为空字符串（ConvertEmptyStringsToNull 转换产物）
        foreach (['tag', 'remark'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = '';
            }
        }

        // 有库默认值的字符串列：空值时移除字段，create 走默认值、update 保留原值
        foreach (['provider', 'group_name', 'auth_type', 'multi_key_mode'] as $field) {
            if (array_key_exists($field, $data) && trim((string) $data[$field]) === '') {
                unset($data[$field]);
            }
        }

        // 数值列空值时移除字段，避免 cast 后写入 0 覆盖库默认值
        foreach (['priority', 'timeout', 'max_retries'] as $field) {
            if (array_key_exists($field, $data) && ($data[$field] === null || $data[$field] === '')) {
                unset($data[$field]);
            }
        }

        return $data;
    }

    public function create(array $data): array
    {
        // 必填字段验证，缺失时返回友好错误而非触发数据库异常
        $error = $this->validateChannelData($data);
        if ($error !== null) {
            return ApiResponse::error(40001, $error);
        }
        $data = $this->normalizeChannelData($data);

        // 提取多Key模式的密钥列表（含备注），不写入 channels 表
        $keys = $data['keys'] ?? null;
        unset($data['keys']);

        // 显式指定优先级时同步基线（动态优先级围绕手工配置浮动，人工配置始终是锚点）
        if (isset($data['priority'])) {
            $data['base_priority'] = $data['priority'];
        }

        // 未绑定模型时禁止启用，自动降级为「未配置模型」状态
        $degraded = false;
        if (empty($data['models'] ?? []) && (int)($data['status'] ?? 0) === Channel::STATUS_ENABLED) {
            $data['status'] = Channel::STATUS_NO_MODELS;
            $degraded = true;
        }

        $item = Channel::create($data);

        // 同步能力表
        app(AbilityService::class)->syncChannelAbilities($item);

        // 同步渠道 Key
        app(\App\Apps\CmsproAiproxy\Services\ChannelKeyService::class)->syncChannelKeys($item, $keys);

        // 降级时返回提示信息，前端据此提示用户
        if ($degraded) {
            return ApiResponse::success($this->formatItem($item), '该渠道未绑定模型，已自动降级为「未配置模型」状态');
        }

        return ApiResponse::success($this->formatItem($item));
    }

    public function update(int $id, array $data): array
    {
        $item = Channel::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '渠道不存在');
        }

        // 必填字段验证（允许局部更新：仅校验请求中出现的字段），缺失时返回友好错误
        $error = $this->validateChannelData($data, $item);
        if ($error !== null) {
            return ApiResponse::error(40001, $error);
        }
        $data = $this->normalizeChannelData($data, $item);

        // 提取多Key模式的密钥列表（含备注），不写入 channels 表
        $keys = $data['keys'] ?? null;
        unset($data['keys']);

        // api_key 为空字符串时不更新（前端传空表示不修改）
        if (isset($data['api_key']) && $data['api_key'] === '') {
            unset($data['api_key']);
        }

        // 手工编辑优先级时基线同步更新（局部更新未携带 priority 时不触碰基线）
        if (isset($data['priority'])) {
            $data['base_priority'] = $data['priority'];
        }

        $item->update($data);

        // 更新后若未绑定模型且无映射，已启用渠道降级为「未配置模型」状态，避免启用空渠道
        // 渠道 models 字段无 UI 填充途径，映射是绑定模型的主要方式，有映射即视为已配置
        $degraded = false;
        if (empty($item->models) && $item->mappings()->count() === 0 && (int)$item->status === Channel::STATUS_ENABLED) {
            $item->status = Channel::STATUS_NO_MODELS;
            $item->save();
            $degraded = true;
        }

        // 同步能力表
        app(AbilityService::class)->syncChannelAbilities($item);

        // 同步渠道 Key
        app(\App\Apps\CmsproAiproxy\Services\ChannelKeyService::class)->syncChannelKeys($item, $keys);

        // 降级时返回提示信息，前端据此提示用户
        if ($degraded) {
            return ApiResponse::success($this->formatItem($item), '该渠道未绑定模型，已自动降级为「未配置模型」状态');
        }

        return ApiResponse::success($this->formatItem($item));
    }

    public function delete(int $id): array
    {
        $item = Channel::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '渠道不存在');
        }

        app(AbilityService::class)->deleteChannelAbilities($item);
        \App\Apps\CmsproAiproxy\Models\ChannelKey::where('channel_id', $id)->delete();
        $item->mappings()->delete();
        $item->quotas()->delete();
        $item->delete();
        return ApiResponse::success();
    }

    public function updateStatus(int $id, int $status): array
    {
        $item = Channel::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '渠道不存在');
        }

        // 仅允许显式设置 启用(1)/禁用(0)/停用(3)；「未配置模型(2)」为系统内部降级态
        if (!in_array($status, [Channel::STATUS_DISABLED, Channel::STATUS_ENABLED, Channel::STATUS_STOPPED], true)) {
            return ApiResponse::error(50003, '无效的状态值');
        }

        // 启用渠道时若未绑定模型且无映射，降级为「未配置模型」状态，避免启用空渠道
        // 渠道 models 字段无 UI 填充途径，映射是绑定模型的主要方式，有映射即视为已配置
        $degraded = false;
        if ($status === Channel::STATUS_ENABLED && empty($item->models) && $item->mappings()->count() === 0) {
            $status = Channel::STATUS_NO_MODELS;
            $degraded = true;
        }

        // 禁用来源：后台手动操作（禁用/停用）标记 manual，自动恢复任务不再将其拉起；启用时清除来源标记。
        // 停用(3)与禁用(0)同写 manual，形成双保险：即使渠道落入旧数据恢复路径也不会被自动拉起。
        // 启用同时重置熔断残留（连续失败清零、熔断状态复位）：手动启用视为重新开始，
        // 避免 fail 已达阈值（如熔断后手动启用）时下一次失败立即再次熔断
        $enabling = in_array($status, [Channel::STATUS_ENABLED, Channel::STATUS_NO_MODELS], true);
        $item->update([
            'status' => $status,
            'disabled_source' => $enabling
                ? null
                : \App\Apps\CmsproAiproxy\Services\CircuitBreakerService::SOURCE_MANUAL,
            'consecutive_failures' => $enabling ? 0 : $item->consecutive_failures,
            'circuit_state' => $enabling
                ? \App\Apps\CmsproAiproxy\Services\CircuitBreakerService::STATE_CLOSED
                : $item->circuit_state,
        ]);

        // 同步能力表状态
        app(AbilityService::class)->updateAbilityStatus($id, $status === Channel::STATUS_ENABLED);

        // 降级时返回降级后状态及提示，前端据此回滚开关并提示用户
        if ($degraded) {
            return ApiResponse::success(['status' => $status], '该渠道未绑定模型，已自动降级为「未配置模型」状态');
        }

        return ApiResponse::success();
    }

    public function testConnection(int $id): array
    {
        $item = Channel::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '渠道不存在');
        }

        $resolver = new ProtocolResolverService();
        $protocolCode = $resolver->resolveUpstreamProtocolCode($item);

        $adapter = match ($protocolCode) {
            'gemini' => new GeminiAdapter($item),
            'anthropic' => new AnthropicAdapter($item),
            'cline' => new ClineAdapter($item),
            default => new OpenAICompatibleAdapter($item),
        };

        return ApiResponse::success($adapter->testConnection());
    }

    public function getModels(int $id): array
    {
        $item = Channel::find($id);
        if (!$item) {
            return ApiResponse::error(50002, '渠道不存在');
        }

        $models = [];
        foreach ($item->models as $m) {
            $models[] = ['name' => $m['name'], 'type' => $m['type'] ?? ''];
        }

        return ApiResponse::success(['models' => $models]);
    }

    protected function formatItem(Channel $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'group_name' => $item->group_name,
            'tag' => $item->tag,
            'provider' => $item->provider,
            'upstream_protocol' => $item->upstream_protocol,
            'api_base' => $item->api_base,
            'api_key' => $item->api_key,
            'keys' => $item->is_multi_key
                ? \App\Apps\CmsproAiproxy\Models\ChannelKey::where('channel_id', $item->id)
                    ->orderBy('key_index')
                    ->get(['key_value', 'remark'])
                    ->map(fn ($k) => [
                        'key' => $k->key_value,
                        'remark' => $k->remark,
                    ])
                    ->values()
                    ->toArray()
                : null,
            'auth_type' => $item->auth_type,
            'auth_config' => $item->auth_config ? json_encode($item->auth_config, JSON_UNESCAPED_UNICODE) : null,
            'headers_config' => $item->headers_config ? json_encode($item->headers_config, JSON_UNESCAPED_UNICODE) : null,
            'endpoint_config' => $item->endpoint_config ? json_encode($item->endpoint_config, JSON_UNESCAPED_UNICODE) : null,
            'protocol_config' => $item->protocol_config ? json_encode($item->protocol_config, JSON_UNESCAPED_UNICODE) : null,
            'discover_models_config' => $item->discover_models_config ? json_encode($item->discover_models_config, JSON_UNESCAPED_UNICODE) : null,
            'remark' => $item->remark,
            'mappings_count' => $item->mappings()->count(),
            'quotas_count' => \App\Apps\CmsproAiproxy\Models\Quota::where('channel_id', $item->id)->count(),
            'models' => $item->models,
            'priority' => $item->priority,
            'weight' => $item->weight,
            'status' => $item->status,
            'auto_ban' => $item->auto_ban,
            'response_time' => $item->response_time,
            'is_multi_key' => $item->is_multi_key,
            'circuit_state' => $item->circuit_state,
            'consecutive_failures' => $item->consecutive_failures,
            'last_failure_time' => $item->last_failure_time,
            'last_success_time' => $item->last_success_time,
            'max_retries' => $item->max_retries,
            'key_count' => \App\Apps\CmsproAiproxy\Models\ChannelKey::where('channel_id', $item->id)->count(),
            'disabled_key_count' => \App\Apps\CmsproAiproxy\Models\ChannelKey::where('channel_id', $item->id)->where('status', 0)->count(),
            'timeout' => $item->timeout,
            'create_time' => $item->create_time ? $item->create_time->format('Y-m-d H:i:s') : null,
            'update_time' => $item->update_time ? $item->update_time->format('Y-m-d H:i:s') : null,
        ];
    }
}

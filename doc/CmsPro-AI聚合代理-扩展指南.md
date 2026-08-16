# CmsPro-AI聚合代理-扩展指南

> 版本：1.0.0 | 更新日期：2026-08-13
> 应用版本：3.0.4 | 应用 ID：cmspro.aiproxy

---

## 一、概述

AI 模型聚合代理（CmsproAiproxy）提供多协议 AI API 代理接口，同时兼容 OpenAI、Gemini、Anthropic 三种客户端协议格式，对接多个 AI 供应商。本指南面向需要将 AI 聚合代理能力集成到其他应用/客户端的开发者，说明如何通过代理 API、Service 层等扩展接口进行集成。

本应用提供两类扩展入口：
1. **代理 API**：客户端通过 `/api/v1`、`/api/gemini/v1beta`、`/api/anthropic/v1` 三种协议入口调用。
2. **Service 层**：`App\Apps\CmsproAiproxy\Services\*` 服务类（16 个）。

---

## 二、前置检查

在调用 AI 聚合代理扩展接口前，请确认：

1. 应用已安装并启用。
2. 数据库中存在 `app_cmspro_aiproxy_*` 业务表。
3. 已配置渠道、模型映射、API 密钥。
4. 调用代理 API 时需携带正确的认证密钥。

---

## 三、代理 API 调用

### 3.1 OpenAI Compatible 入口（`/api/v1`）

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/api/v1/models` | 模型列表 |
| POST | `/api/v1/chat/completions` | 对话补全 |
| GET | `/api/v1/dashboard/billing/usage` | 用量查询 |

认证：`Authorization: Bearer {api_key}`。

```bash
curl -X POST http://your-site.com/api/v1/chat/completions \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{"model": "text-v1", "messages": [{"role": "user", "content": "Hello"}]}'
```

### 3.2 Gemini 入口（`/api/gemini/v1beta`）

| 方法 | 路径 | 说明 |
|------|------|------|
| POST | `/api/gemini/v1beta/models/{model}:generateContent` | 生成内容 |
| POST | `/api/gemini/v1beta/models/{model}:streamGenerateContent` | 流式生成内容 |

认证：`x-goog-api-key: {api_key}`。

### 3.3 Anthropic 入口（`/api/anthropic/v1`）

| 方法 | 路径 | 说明 |
|------|------|------|
| POST | `/api/anthropic/v1/messages` | 消息对话 |

认证：`x-api-key: {api_key}` + `anthropic-version: 2023-06-01`。

---

## 四、Service 层调用

### 4.1 服务类清单

| 服务类 | 命名空间 | 职责 |
|--------|----------|------|
| `ProxyService` | `App\Apps\CmsproAiproxy\Services\ProxyService` | 代理核心（对话/模型列表/全局密钥校验） |
| `ChannelService` | `App\Apps\CmsproAiproxy\Services\ChannelService` | 渠道 CRUD、测试连接、模型发现 |
| `CategoryService` | `App\Apps\CmsproAiproxy\Services\CategoryService` | 分类 CRUD |
| `CategoryGroupService` | `App\Apps\CmsproAiproxy\Services\CategoryGroupService` | 分类分组 CRUD |
| `GroupService` | `App\Apps\CmsproAiproxy\Services\GroupService` | 分组 CRUD |
| `MappingService` | `App\Apps\CmsproAiproxy\Services\MappingService` | 模型映射 CRUD、上下文探测 |
| `ApiKeyService` | `App\Apps\CmsproAiproxy\Services\ApiKeyService` | API 密钥 CRUD、Bearer 校验 |
| `ApiKeyQuotaService` | `App\Apps\CmsproAiproxy\Services\ApiKeyQuotaService` | 密钥额度检查/消耗 |
| `QuotaService` | `App\Apps\CmsproAiproxy\Services\QuotaService` | 渠道额度 CRUD/检查/消耗 |
| `ChannelKeyService` | `App\Apps\CmsproAiproxy\Services\ChannelKeyService` | 渠道多 Key 调度/降级/禁用 |
| `CircuitBreakerService` | `App\Apps\CmsproAiproxy\Services\CircuitBreakerService` | 熔断保护（记录/恢复/禁用） |
| `HealthCheckService` | `App\Apps\CmsproAiproxy\Services\HealthCheckService` | 健康检查 |
| `AbilityService` | `App\Apps\CmsproAiproxy\Services\AbilityService` | 渠道能力同步/路由选择 |
| `ModelDiscoveryService` | `App\Apps\CmsproAiproxy\Services\ModelDiscoveryService` | 模型发现/规范化/映射建议 |
| `ProtocolResolverService` | `App\Apps\CmsproAiproxy\Services\ProtocolResolverService` | 上游协议解析 |
| `StatsService` | `App\Apps\CmsproAiproxy\Services\StatsService` | 统计与日志 |

### 4.2 关键公开方法

| 服务类 | 方法 | 说明 |
|--------|------|------|
| `ProxyService` | `chatCompletions(array $params, string $clientIp, ?ApiKey $apiKey = null)` | 对话补全 |
| `ProxyService` | `listModels()` | 模型列表 |
| `ProxyService` | `validateGlobalApiKey(?string $apiKey)` | 校验全局 API 密钥 |
| `ApiKeyService` | `validateBearerToken(?string $bearerToken)` | 校验 Bearer Token，返回 ApiKey |
| `ChannelService` | `testConnection(int $id)` | 测试渠道连接 |
| `ChannelService` | `getModels(int $id)` | 获取渠道模型 |
| `AbilityService` | `getChannel(string $group, string $model, int $retry = 0)` | 按分组/模型选择渠道（模型名忽略大小写匹配） |
| `AbilityService` | `getCandidateChannels(string $group, string $model, int $excludeChannelId)` | 获取同分组+模型的候选降级渠道（按优先级/权重降序，排除指定渠道与禁用渠道） |
| `CircuitBreakerService` | `isAvailable(Channel $channel)` | 渠道是否可用 |
| `QuotaService` | `checkQuota(int $channelId, ?string $model, string $quotaType)` | 检查渠道额度 |
| `QuotaService` | `consumeQuota(int $channelId, ?string $model, string $quotaType, int $amount = 1)` | 消耗渠道额度 |

### 4.3 调用示例

```php
use App\Apps\CmsproAiproxy\Services\ApiKeyService;
use App\Apps\CmsproAiproxy\Services\ProxyService;

// 通过容器解析服务
$apiKeyService = app(ApiKeyService::class);
$proxyService = app(ProxyService::class);

// 校验客户端 Bearer Token
$apiKey = $apiKeyService->validateBearerToken($bearerToken);
if (!$apiKey) {
    // 认证失败
}

// 调用对话补全
$result = $proxyService->chatCompletions($params, $clientIp, $apiKey);
```

---

## 五、钩子扩展点

本应用**未注册自定义钩子**（`manifest.json` 未声明 `hooks` 字段，无 `Hooks.php` 文件）。应用通过 Service 层与代理 API 对外提供扩展能力。

---

## 六、辅助函数

本应用未提供全局辅助函数（无 `helpers.php`）。相关配置通过 `config()` 读取：

```php
// 应用配置（Config/aiproxy.php）
config('apps.cmspro.aiproxy');
```

---

## 七、模型引用

其他应用（同库）可直接引用本应用的 Eloquent 模型：

| 模型 | 命名空间 | 对应表 |
|------|----------|--------|
| `Channel` | `App\Apps\CmsproAiproxy\Models\Channel` | `app_cmspro_aiproxy_channels` |
| `Category` | `App\Apps\CmsproAiproxy\Models\Category` | `app_cmspro_aiproxy_categories` |
| `CategoryGroup` | `App\Apps\CmsproAiproxy\Models\CategoryGroup` | `app_cmspro_aiproxy_category_groups` |
| `Group` | `App\Apps\CmsproAiproxy\Models\Group` | `app_cmspro_aiproxy_groups` |
| `ModelMapping` | `App\Apps\CmsproAiproxy\Models\ModelMapping` | `app_cmspro_aiproxy_model_mappings` |
| `ApiKey` | `App\Apps\CmsproAiproxy\Models\ApiKey` | `app_cmspro_aiproxy_api_keys` |
| `ApiKeyQuota` | `App\Apps\CmsproAiproxy\Models\ApiKeyQuota` | `app_cmspro_aiproxy_api_key_quotas` |
| `Quota` | `App\Apps\CmsproAiproxy\Models\Quota` | `app_cmspro_aiproxy_quotas` |
| `ChannelKey` | `App\Apps\CmsproAiproxy\Models\ChannelKey` | `app_cmspro_aiproxy_channel_keys` |
| `Log` | `App\Apps\CmsproAiproxy\Models\Log` | `app_cmspro_aiproxy_logs` |
| `Ability` | `App\Apps\CmsproAiproxy\Models\Ability` | `app_cmspro_aiproxy_abilities` |

---

## 八、注意事项

1. **认证**：代理 API 需携带正确的认证密钥（OpenAI 用 `Authorization: Bearer`，Gemini 用 `x-goog-api-key`，Anthropic 用 `x-api-key`）。
2. **分类路由**：通过分类别名调用模型（如 `text-v1`），一个分类可映射多个渠道的多个模型。
3. **熔断保护**：渠道连续失败自动禁用（半开/关闭状态机），定时自动恢复与健康检查。
4. **优先级降级**：主渠道额度用尽或故障时自动切换到备用渠道（最大降级渠道数可配置）。Ability 路由模式下，主渠道失败后按 Ability 优先级/权重顺序降级尝试同分组+模型的其他候选渠道。
5. **模型名大小写**：客户端模型别名（如 `GLM-5.2`）与上游模型 ID（如 `glm-5.2`）大小写可能不一致。路由匹配忽略大小写；发往上游的模型名与日志的"实际模型"字段优先取模型映射表配置的 `actual_model`，避免上游返回 404 model not found 或日志记录成分类别名。
6. **日志字段**：Ability 路由构建映射时自动关联模型分类（映射记录关联或按别名查询），保证日志"模型类型"字段有值；上游流式未返回 usage 时，按请求与输出文本（含推理模型的思考文本）估算 token 数，保证日志 Token 数与配额扣减有值。
7. **额度管理**：支持 4 种重置规则（滚动窗口/自然日/自然月/周期滚动），按渠道或具体模型设置额度。
8. **流式归一化**：上游流式输出先转换为统一流事件，再按入站协议格式返回客户端。
9. **渠道级限流冷却**：上游对渠道的 429 rate_limit 是"渠道级共享限流"（同渠道所有 Key 同时被限）。代理检测到普通 429 时不再切换 Key 重试（避免海量无效 429 请求），而是标记渠道限流冷却（默认 60 秒）后直接降级下一渠道，冷却期内跳过该渠道，冷却结束自动恢复。注意：429 额度耗尽（quota/balance）仍按 Key 级长期禁用处理，不受此影响。
10. **无可用 Key 渠道不占降级次数**：渠道所有 Key 被禁用/额度耗尽时无法发起请求，此类渠道跳过且不占用最大降级渠道数（`max_fallback_channels`），确保后续仍有可用 Key 的渠道能被尝试到，避免出现"渠道管理页显示渠道正常、但调用报渠道没有可用的API密钥"的误报。

---

## 九、版本与更新日志

| 版本 | 日期 | 变更内容 |
|------|------|----------|
| 3.0.4 | 2026-08-13 | 当前版本（AI聚合代理） |

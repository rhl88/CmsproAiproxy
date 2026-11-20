# CmsPro AI 模型聚合代理应用文档

> 版本：3.17.0 | 更新日期：2026-11-20
> 适用系统：CmsPro v5.0.0+
> 应用ID：`cmspro.aiproxy`
> 依赖应用：无

***

## 一、应用概述

AI 模型聚合代理应用提供多协议 AI API 代理接口，同时兼容 OpenAI、Gemini、Anthropic 三种客户端协议格式，对接多个 AI 供应商的免费/付费模型。支持分类路由、优先级降级、调用统计和额度管理。

### 核心特性

- **多协议支持**：同时原生兼容 OpenAI Chat Completions、Gemini generateContent、Anthropic Messages 三种入站协议格式
- **多供应商出站**：支持 OpenAI Compatible、Gemini 原生、Anthropic 原生三种上游协议，按渠道配置自动选择
- **统一 API 接口**：直接替换不同客户端的 base_url 即可使用，所有协议共用同一套 API Key 和配额体系
- **用户端自助申请**：支持开启用户端密钥自助申请功能，用户登录后可在用户中心自助创建和管理 API 密钥
- **分类路由**：通过分类别名调用模型（如 `text-v1`），一个分类可映射多个渠道的多个模型
- **分类分组**：模型分类支持按分组（CategoryGroup）组织管理，分类可选择归属分组
- **分组管理**：渠道与 API 密钥均支持分组（Group）归属，便于按团队/项目划分管理
- **密钥额度**：API 密钥可配置独立额度（Token / 请求次数 / RPM），支持 4 种重置规则
- **渠道多 Key**：单个渠道支持配置多个上游 API Key，按轮询或随机模式调度，Key 级自动降级与临时禁用
- **熔断保护**：渠道连续失败自动禁用（半开/关闭状态机），支持定时自动恢复与健康检查
- **优先级降级**：主渠道额度用尽或故障时，自动无缝切换到备用渠道
- **额度管理**：支持 4 种重置规则（滚动窗口/自然日/自然月/周期滚动），按渠道或具体模型设置额度
- **调用统计**：完整的请求日志、Token 消耗、成功率、响应时间等数据统计，支持按 API 密钥维度统计
- **多供应商支持**：通义千问、智谱 GLM、DeepSeek、零一万物、Groq、Together、OpenRouter、Gemini、Anthropic 等
- **流式归一化**：上游流式输出先转换为统一流事件，再按入站协议格式返回客户端
- **协议调试**：后台可视化请求链路（入站原始 → 标准请求 → 上游请求 → 上游响应 → 最终响应）

### 模型分类

| 分类类型 | 标识 | 说明 |
|----------|------|------|
| 文本对话 | text | 通用文本生成、对话 |
| 视觉理解 | vision | 图文理解、图像分析 |
| 视频生成 | video | 文生视频、图生视频 |
| 语音服务 | audio | 语音合成、语音识别 |
| 多模态 | multimodal | 同时处理文本、图像等多种输入 |

### 协议兼容矩阵

| 入站 \ 出站 | OpenAI Compatible | Gemini | Anthropic |
|-------------|:---:|:---:|:---:|
| OpenAI Chat | ✓ | ✓ | ✓ |
| Gemini genContent | ✓ | ✓ | ✓ |
| Anthropic Messages | ✓ | ✓ | ✓ |

***

## 二、安装与配置

### 2.1 安装应用

1. 通过 CmsPro 后台「应用市场」安装 AI 模型聚合代理应用
2. 安装后手动启用
3. 执行数据库迁移以创建新表和扩展字段

### 2.2 代理设置

在 CmsPro 后台「AI代理 → 代理设置」中配置：

| 配置项 | 类型 | 默认值 | 说明 |
|--------|------|--------|------|
| 代理 API 密钥 | password | 空 | 客户端调用代理 API 时的认证密钥（留空则不验证） |
| 全局超时时间 | number | 60 | 请求外部 API 的超时时间（秒，范围 1-300） |
| 最大降级渠道数 | number | 3 | 请求失败时最多尝试的备用渠道数量 |
| 日志保留天数 | number | 30 | 超过保留天数的日志自动清理 |
| Key复用最小间隔 | number | 2 | 多Key渠道同一Key两次调用的最小间隔（秒，0-60，0为不限制），用于适配上游Key级限流 |
| 单请求最大尝试次数 | number | 6 | 单个请求跨渠道+跨Key的上游尝试总预算（1-20），防止Key数×渠道数的重试风暴 |
| 额度耗尽禁用时长 | number | 330 | 429额度耗尽时Key禁用与渠道冷却时长（分钟，10-1440），默认330分钟对齐上游5小时滚动窗口 |
| 启用统计记录 | switch | 开启 | 是否记录请求日志和统计数据 |
| SSL 证书校验 | select | 开启 | 生产环境必须开启；本地开发遇证书问题可临时关闭 |
| 允许用户自助申请密钥 | switch | 关闭 | 开启后用户端登录用户可自助申请和管理 API 密钥（开启后下方才显示「允许申请用户组」「用户最大密钥数」两项） |
| 允许申请用户组 | checkbox | 空 | 勾选后仅所选用户组的用户可申请密钥；不勾选任何组时所有用户均不可申请（密钥列表接口返回 `can_create=false`，用户端隐藏「申请密钥」按钮） |
| 用户最大密钥数 | number | 5 | 每个用户最多可创建的密钥数量（范围 1-100） |
| 转发通道 | switch | PHP | PHP=本地 PHP 进程直转（默认）；Go=本地服务 AI 透传扩展承接 SSE 流（不占 php-cgi worker），需安装「本地服务」应用（cmspro.localservice），详见 2.5 节 |

> **说明**：以上配置项存储于系统 `config_items` 表（code 前缀 `app_cmspro_aiproxy_`）。其中「允许用户自助申请密钥」开关同时控制用户端菜单的显隐；「允许申请用户组」以逗号分隔的用户组 ID 存储（`user_key_groups`），申请密钥时校验用户所属组：未配置任何组或用户不在允许列表内均返回错误 50004；密钥列表接口返回 `can_create` 标志（true/false），用户端据此显隐「申请密钥」按钮。

### 2.3 供应商说明

| 供应商 | 标识 | 说明 | 默认 API 地址 |
|--------|------|------|-------------|
| DashScope（通义千问） | `dashscope` | 阿里云，兼容 OpenAI 格式 | `https://dashscope.aliyuncs.com/compatible-mode/v1` |
| 智谱（GLM） | `zhipu` | 兼容 OpenAI 格式 | `https://open.bigmodel.cn/api/paas/v1` |
| DeepSeek | `deepseek` | 兼容 OpenAI 格式 | `https://api.deepseek.com/v1` |
| 零一万物（Yi） | `yi` | 兼容 OpenAI 格式 | `https://api.lingyiwanwu.com/v1` |
| Groq | `groq` | 免费高速推理 | `https://api.groq.com/openai/v1` |
| Together | `together` | 免费额度 | `https://api.together.xyz/v1` |
| OpenRouter | `openrouter` | 聚合多模型 | `https://openrouter.ai/api/v1` |
| Cline | `cline` | 聚合多模型，含免费模型 | `https://api.cline.bot/api/v1` |
| Gemini | `gemini` | Google | `https://generativelanguage.googleapis.com/v1beta` |
| Anthropic | `anthropic` | Anthropic | `https://api.anthropic.com/v1` |
| 自定义 | `custom` | 任意 OpenAI 兼容端点 | 需手动填写 |

> 渠道的 `provider` 字段用于前端展示和默认 API 地址填充。实际出站协议由 `upstream_protocol` 字段决定，支持 `openai_compatible`、`gemini`、`anthropic` 三种，留空时自动根据 `provider` 判断。
>
> **Cline 特殊说明**：Cline API 基于 OpenAI 兼容协议，但对话与模型列表请求必须携带产品标识头（`X-CLIENT-TYPE: cline-sdk` 等），否则受限模型（如 `deepseek/deepseek-v4-flash`）返回 403「only available via Cline product surfaces」。因此 `provider=cline` 的渠道始终强制分发到 `ClineAdapter`（显式设置 `upstream_protocol` 也不覆盖），自动附加产品标识头。其模型列表端点为 `/ai/cline/recommended-models`（分组结构：recommended/free/clinePass），非流式响应外层包 `{"data": {...}}` 由适配器自动解包。产品标识头版本号可通过渠道「自定义 Header」覆盖（如 `{"X-CLIENT-VERSION":"4.2.0"}`）。

### 2.4 渠道协议配置

每个渠道除基础信息外，支持以下协议相关配置：

| 配置项 | 说明 | 示例 |
|--------|------|------|
| 上游协议 | 出站协议类型 | `openai_compatible` / `gemini` / `anthropic` |
| 鉴权方式 | API 密钥传递方式 | `bearer` / `query_key` / `header_key` |
| 鉴权配置 | 自定义认证参数 | `{"key_name":"x-api-key"}` |
| 自定义 Header | 额外请求头 | `{"X-Org-Id":"org123"}` |
| 端点配置 | 自定义接口路径 | `{"chat":"/chat/completions","models":"/models"}` |
| 协议配置 | 协议特有参数 | `{"api_version":"2023-06-01"}` |
| 模型发现 | 模型列表获取配置 | `{"path":"/models","field":"data[].id"}` |
| 多 Key 模式 | 是否启用多 Key 及调度方式 | `is_multi_key`（开关）+ `multi_key_mode`（`polling` 轮询 / `random` 随机） |
| 自动禁用 | 连续失败自动禁用开关 | `auto_ban`（连续失败达阈值自动禁用） |
| 备注 | 渠道备注信息 | "主渠道，日额度10万token" |

> **多 Key 说明**：开启多 Key 后，渠道的 `api_key` 字段按换行分隔多个上游 Key，系统按轮询或随机模式调度。单个 Key 因 429/401/402 等失败时自动临时禁用（429 限流优先遵循上游 `Retry-After` 响应头、无头时 60 秒，额度耗尽 24 小时，鉴权失败永久禁用），并切换到下一个可用 Key；已到期的 Key 在查询时自动恢复（lazy 恢复）。
>
> **Key 级节流调度**：上游供应商通常按 Key 独立限流（如每 Key 每 2 秒最多 1 次请求）。调度时优先选择"距上次使用已超过「Key复用最小间隔」（默认 2 秒，代理设置中可调）"的 Key；所有 Key 均处于冷却期时，请求会短暂等待最早使用的 Key 冷却完毕（等待上限 = 间隔秒数），避免连续快速切换 Key 触发连环 429 把所有 Key 烧成禁用。N 个 Key × 间隔 S 秒 ≈ 渠道可持续支撑 N/S QPS。

### 2.5 转发通道（Go 透传接入）

长 SSE 流由本地 PHP 进程直转时会独占 php-cgi worker，多个 AI 对话并行时进程池被填满、全站响应变慢。转发通道支持切换到「本地服务」应用（cmspro.localservice）内置的 Go AI 透传扩展（LLM Relay）：SSE 双向转发由 Go goroutine 承接（不占 php-cgi worker），PHP 侧保留全部业务决策（鉴权、渠道/Key 调度、配额、日志落库）——数据面与控制面分离，PHP 通道入口行为完全不变。

**开启条件**：安装并启用「本地服务」应用（cmspro.localservice），启动其本地服务后，在「代理设置 → 转发通道」将开关切到 Go。保存时后端校验本地服务安装状态，未安装返回 400 并引导安装。

**客户端接入**：将客户端（OpenAI 兼容工具）的接口地址手动替换为设置页「Go 通道接入」展示的端点（一键复制）：

```
http://127.0.0.1:9501/open/llm/aiproxy/v1/chat/completions
http://127.0.0.1:9501/open/llm/aiproxy/v1/models
```

访问密钥与 PHP 通道完全相同；`models` 为管理类端点，由 CmsPro 侧本地短路返回分类模型列表（`listModels`），行为与 PHP 通道 `GET /api/v1/models` 一致。

**协议范围**：Go 透传处理器为 OpenAI SSE 格式，因此：

- Go 通道仅承接 OpenAI 兼容入站（chat/completions + models）；Gemini/Anthropic 协议客户端继续走 PHP 通道入口；
- 决策调度仅选择 OpenAI 兼容（含 Cline，产品标识头经 `auth_extra` 下发）的上游渠道，Gemini/Anthropic 上游渠道自动跳过（其请求继续走 PHP 通道，由适配器完成协议转换）。

**无感切换**：Go 侧响应回传客户端前若遇连接失败、空闲超时、429/401/403/402/5xx，自动重新决策更换渠道与 Key 重试（决策请求携带已试 Key 排除），重试轮数不超过「单请求最大尝试次数」；每次失败尝试同步回调日志接口即时归因（429 渠道冷却 / 401 永久禁 Key / 额度耗尽连击止损 / 连接失败渠道冷却 300 秒），与 PHP 通道降级语义对齐。请求体改写（上游模型名回写、`stream_options.include_usage` 兜底注入、按映射 `max_output_tokens` 截断）经决策响应 `body_override` 下发，与 PHP 通道行为一致。

**内部接口契约**（Go → PHP，仅供本机 Go 服务调用，不占请求级限流）：

| 端点 | 方法 | 说明 |
|------|------|------|
| `/api/aiproxy/internal/dispatch` | POST | 决策：鉴权 → 模型映射解析 → 渠道/Key 调度（熔断/限流冷却/配额/闸门/会话粘性）→ 返回上游地址/凭证/body 改写/重试策略 |
| `/api/aiproxy/internal/log-callback` | POST | 回调：租约原子消费 → 落调用日志（字段与 PHP 通道一致）→ 配额消费 → 熔断/限流冷却/Key 禁用维护 |

> 决策租约以 `aiproxy:dispatch:{dispatch_id}` 缓存（TTL 15 分钟），回调时原子 pull 消费，天然防重放与重复落日志；中断（客户端主动断开）与成功同样按正常收尾落日志/记熔断成功/消费配额（对齐 PHP 通道语义）。实现参考 `Services/DispatchService.php`（继承 ProxyService 复用调度逻辑）与 `Controllers/Proxy/InternalController.php`。

***

## 三、使用流程

### 3.1 创建模型分类

1. 访问「AI代理 → 模型分类」
2. 点击"新增分类"
3. 填写分类信息：
   - **名称**：如"文本对话"
   - **别名**：调用时使用的标识，如 `text-v1`（唯一，不可重复）
   - **所属分组**：分类分组（可选，在「分类分组」中维护）
   - **模型类型**：选择 text/vision/video/audio/multimodal
   - **描述**：分类用途说明
   - **排序**：列表排序权重

### 3.2 添加渠道

1. 访问「AI代理 → 渠道管理」
2. 点击"新增渠道"
3. 填写渠道信息：
   - **名称**：如"Anthropic"
   - **分组**：所属分组（下拉选择，可在「分组管理」中维护）
   - **供应商**：选择对应供应商
   - **上游协议**：选择出站协议类型（留空则根据供应商自动判断）
   - **API 地址**：自动填充默认地址，可修改
   - **API 密钥**：填写该供应商的 API Key（开启多 Key 后按换行分隔填写多个 Key）
   - **多 Key 模式**：是否启用多 Key，及调度方式（轮询 / 随机）
   - **自动禁用**：连续失败达阈值时是否自动禁用渠道
   - **鉴权方式**：Bearer Token / Query 参数 / 自定义 Header
   - **鉴权配置**：JSON 格式，自定义 key 名
   - **自定义 Header**：JSON 格式，额外请求头
   - **端点配置**：JSON 格式，自定义接口路径
   - **协议配置**：JSON 格式，协议特有参数
   - **模型发现**：JSON 格式，配置如何从上游获取模型列表
   - **备注**：渠道备注信息
   - **优先级**：数字越小越优先
   - **超时时间**：请求超时秒数，默认 60
   - **最大重试**：失败后重试次数，默认 1
   - **状态**：启用/禁用（启用时若未绑定模型且无任何映射，系统自动降级为「未配置模型」状态，避免空渠道被启用，详见渠道状态说明）

4. 点击"测试"按钮验证连通性

#### 渠道状态说明

渠道 `status` 字段有四种取值，其中「未配置模型」是系统为避免空渠道被启用而引入的自动停用状态：

| 状态值 | 含义 | 说明 |
|--------|------|------|
| 0 | 禁用 | 管理员手动禁用，不参与能力路由 |
| 1 | 启用 | 正常参与能力路由 |
| 2 | 未配置模型 | 启用未绑定模型且无任何映射的渠道时自动降级，不参与能力路由 |
| 3 | 停用 | 用户业务决策的持久退出调度，不参与路由、不被自动恢复任务拉起，需手动启用恢复 |

**绑定模型判定**：渠道满足以下任一条件即视为"已绑定模型"，允许启用：`models` 字段非空；或该渠道存在至少一条模型映射。「未配置模型」= `models` 为空数组且映射数为 0。

**触发场景**：当通过以下入口尝试启用一个未绑定模型（`models` 为空且无映射）的渠道时，系统会自动将状态降级为 2，而非直接启用：

- 新建渠道时勾选启用
- 编辑渠道时勾选启用
- 渠道列表页切换状态开关
- 熔断恢复时尝试恢复渠道

**设计意图**：能力路由（`abilities` 表）依赖渠道-模型绑定关系，空模型渠道即使被启用也无法被路由命中，反而会让管理员误以为渠道已生效。引入状态 2 后，空模型渠道会被显式标记，前端列表页以橙色「未配置模型」徽章区分展示，状态开关保持未勾选。

**前端表现**：

- 列表页状态列：状态 2 的渠道开关不勾选，并显示橙色「未配置模型」徽章
- 详情弹窗：状态 2 的渠道显示橙色「未配置模型」徽章
- 触发降级时：前端弹出提示「该渠道未绑定模型，已自动降级为「未配置模型」状态」，并刷新列表

**恢复方式**：为渠道添加模型映射（或绑定模型）后，重新切换状态开关或编辑保存即可正常启用。新增映射的渠道下拉显示全部状态的渠道（非启用状态会附加标注，如「（未配置模型）」），确保新渠道可先加映射再启用，不会形成循环依赖。

### 3.3 配置模型映射

1. 访问「AI代理 → 模型映射」
2. 点击"新增映射"
3. 填写映射信息：
   - **分类**：选择上一步创建的分类（如"文本对话"）
   - **渠道**：选择渠道（如"DeepSeek"）。下拉显示全部状态的渠道，非启用状态附加标注（如「（未配置模型）」「（已停用）」），新渠道可先添加映射再启用
   - **实际模型名**：该渠道中的实际模型名称（如 `claude-3-opus-20240229`），选择渠道后自动加载
   - **客户端模型名**：对外开放的模型名（留空等于实际模型名）
   - **能力标签**：对话 / 视觉 / 工具调用 / JSON模式 / 流式
   - **参数规则**：JSON 格式，定义参数范围和默认值
   - **模型别名**：JSON 数组，多个客户端名称映射到同一上游模型
   - **优先级**：该映射的优先级
   - **状态**：启用/禁用

4. 点击渠道名称可弹出渠道详情弹窗（含 API 地址、密钥脱敏、鉴权方式、超时等）

> **说明**：同一个分类可以配置多个渠道的映射，实现降级。支持不同协议格式的渠道混合映射到同一分类。

### 3.4 配置额度（可选）

1. 访问「AI代理 → 额度管理」
2. 点击新增额度
3. 选择渠道，系统自动加载该渠道在映射中的模型列表
4. 选择"具体模型"或"渠道级（全部模型）"
5. 选择额度类型和重置规则：
   - **Token 额度**：限制 token 消耗量
   - **请求次数**：限制调用次数
   - **RPM 限制**：每分钟请求数限制

6. 选择重置类型：

| 重置类型 | 适用场景 | 配置项 |
|----------|----------|--------|
| 滚动窗口 | RPM/短时配额 | 窗口时长（分钟），如 300 = 5小时 |
| 自然日重置 | 日额度 | UTC 小时点，如 16 = 北京时间凌晨0点 |
| 自然月重置 | 月度免费次数 | 每月日期 + UTC 小时 |
| 周期滚动 | 订阅付费 | 周期天数，如 7 天 |

### 3.5 调用 API

#### OpenAI 客户端

```bash
# 基础调用
curl https://your-domain/api/v1/chat/completions \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer 你的系统API密钥" \
  -d '{
    "model": "text-v1",
    "messages": [{"role": "user", "content": "你好"}]
  }'
```

```python
from openai import OpenAI

client = OpenAI(
    api_key="你的系统API密钥",
    base_url="https://your-domain/api/v1"
)

response = client.chat.completions.create(
    model="text-v1",
    messages=[{"role": "user", "content": "你好"}]
)
print(response.choices[0].message.content)
```

#### Gemini 客户端

```bash
curl https://your-domain/api/gemini/v1beta/models/gemini-pro:generateContent \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer 你的系统API密钥" \
  -d '{
    "contents": [{"role": "user", "parts": [{"text": "你好"}]}]
  }'
```

#### Anthropic 客户端

```bash
curl https://your-domain/api/anthropic/v1/messages \
  -H "Content-Type: application/json" \
  -H "x-api-key: 你的系统API密钥" \
  -H "anthropic-version: 2023-06-01" \
  -d '{
    "model": "text-v1",
    "max_tokens": 4096,
    "messages": [{"role": "user", "content": "你好"}]
  }'
```

> **说明**：三种协议的入站请求会被统一解析为内部标准格式，然后路由到相应的上游渠道。所有协议共用同一套 API Key 和配额体系。响应格式自动匹配入站协议。

### 3.6 用户端自助申请密钥

用户登录用户中心后，在「AI聚合代理 → 密钥管理」页面可：

- **查看密钥列表**：展示所有已创建的密钥（名称、密文、分组、状态、创建时间）
- **申请新密钥**：填写密钥名称和所属分组，创建 `sk-user-` 前缀的 API 密钥
- **复制密钥**：创建成功后弹窗显示完整密钥，关闭后不再显示
- **启用/禁用**：临时禁用某个密钥而不删除
- **删除密钥**：删除后不可恢复

> **前置条件**：需在后台「代理设置」中开启「允许用户自助申请密钥」开关，用户中心才会显示该菜单。
> 密钥前缀：管理员创建为 `sk-aiproxy-`，用户端创建为 `sk-user-`，代理端验证时不区分来源，均可用于 API 调用。

### 3.7 流式调用

```python
# OpenAI 流式
response = client.chat.completions.create(
    model="text-v1",
    messages=[{"role": "user", "content": "写一首诗"}],
    stream=True
)

for chunk in response:
    print(chunk.choices[0].delta.content or "", end="")
```

> 所有三种入站协议均支持流式输出，系统内部通过统一流事件（CanonicalStreamEvent）归一化，再按各协议格式编码返回。

***

## 四、API 接口

### 4.1 代理 API（客户端使用）

#### OpenAI 格式

```
POST /api/v1/chat/completions
GET  /api/v1/models
```

认证方式：`Authorization: Bearer {系统API密钥}`

请求体（标准 OpenAI Chat Completions 格式）：

```json
{
    "model": "text-v1",
    "messages": [{"role": "user", "content": "你好"}],
    "stream": false,
    "temperature": 0.7,
    "max_tokens": 1000
}
```

#### Gemini 格式

```
POST /api/gemini/v1beta/models/{model}:generateContent
POST /api/gemini/v1beta/models/{model}:streamGenerateContent
```

认证方式：`Authorization: Bearer {系统API密钥}`

```json
{
    "contents": [
        {"role": "user", "parts": [{"text": "你好"}]}
    ],
    "systemInstruction": {
        "parts": [{"text": "你是一个助手"}]
    }
}
```

#### Anthropic 格式

```
POST /api/anthropic/v1/messages
```

认证方式：`x-api-key: {系统API密钥}` 或 `Authorization: Bearer {系统API密钥}`

```json
{
    "model": "text-v1",
    "max_tokens": 4096,
    "messages": [{"role": "user", "content": "你好"}],
    "system": "你是一个助手"
}
```

### 4.2 管理 API（后台使用）

#### 分类管理

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/categories` | 分类列表 |
| GET | `/admin/cmspro/aiproxy/api/categories/all` | 全部分类（下拉用） |
| GET | `/admin/cmspro/aiproxy/api/categories/{id}` | 分类详情 |
| POST | `/admin/cmspro/aiproxy/api/categories` | 创建分类 |
| PUT | `/admin/cmspro/aiproxy/api/categories/{id}` | 更新分类 |
| DELETE | `/admin/cmspro/aiproxy/api/categories/{id}` | 删除分类 |
| PUT | `/admin/cmspro/aiproxy/api/categories/{id}/status` | 切换状态 |

#### 分类分组管理

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/category-groups` | 分类分组列表 |
| GET | `/admin/cmspro/aiproxy/api/category-groups/all` | 全部分组（下拉用） |
| GET | `/admin/cmspro/aiproxy/api/category-groups/{id}` | 分组详情 |
| POST | `/admin/cmspro/aiproxy/api/category-groups` | 创建分组 |
| PUT | `/admin/cmspro/aiproxy/api/category-groups/{id}` | 更新分组 |
| DELETE | `/admin/cmspro/aiproxy/api/category-groups/{id}` | 删除分组 |

#### 渠道管理

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/channels` | 渠道列表 |
| GET | `/admin/cmspro/aiproxy/api/channels/all` | 全部渠道（下拉用） |
| GET | `/admin/cmspro/aiproxy/api/channels/{id}` | 渠道详情 |
| GET | `/admin/cmspro/aiproxy/api/channels/{id}/models` | 获取渠道支持的模型列表 |
| GET | `/admin/cmspro/aiproxy/api/channels/{id}/keys` | 获取渠道的 Key 列表 |
| POST | `/admin/cmspro/aiproxy/api/channels` | 创建渠道 |
| PUT | `/admin/cmspro/aiproxy/api/channels/{id}` | 更新渠道 |
| DELETE | `/admin/cmspro/aiproxy/api/channels/{id}` | 删除渠道 |
| PUT | `/admin/cmspro/aiproxy/api/channels/{id}/status` | 切换状态 |
| POST | `/admin/cmspro/aiproxy/api/channels/{id}/test` | 连通性测试 |
| POST | `/admin/cmspro/aiproxy/api/channels/{id}/disable` | 手动禁用渠道（熔断） |
| POST | `/admin/cmspro/aiproxy/api/channels/{id}/enable` | 手动恢复渠道 |
| POST | `/admin/cmspro/aiproxy/api/channels/fix-abilities` | 修复渠道能力表 |
| PUT | `/admin/cmspro/aiproxy/api/channel-keys/{id}/enable` | 启用渠道 Key |

#### 模型映射管理

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/mappings` | 映射列表 |
| GET | `/admin/cmspro/aiproxy/api/mappings/{id}` | 映射详情 |
| POST | `/admin/cmspro/aiproxy/api/mappings` | 创建映射 |
| POST | `/admin/cmspro/aiproxy/api/mappings/probe` | 探测映射（能力探测） |
| PUT | `/admin/cmspro/aiproxy/api/mappings/{id}` | 更新映射 |
| DELETE | `/admin/cmspro/aiproxy/api/mappings/{id}` | 删除映射 |
| PUT | `/admin/cmspro/aiproxy/api/mappings/{id}/status` | 切换状态 |
| GET | `/admin/cmspro/aiproxy/api/mappings/channels/{channelId}/used-models` | 获取渠道在映射中的实际模型列表 |

#### 密钥管理（后台）

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/apikeys` | 密钥列表 |
| GET | `/admin/cmspro/aiproxy/api/apikeys/{id}` | 密钥详情 |
| POST | `/admin/cmspro/aiproxy/api/apikeys` | 创建密钥（含额度配置） |
| PUT | `/admin/cmspro/aiproxy/api/apikeys/{id}` | 更新密钥 |
| DELETE | `/admin/cmspro/aiproxy/api/apikeys/{id}` | 删除密钥 |
| PUT | `/admin/cmspro/aiproxy/api/apikeys/{id}/status` | 切换状态 |

#### 分组管理

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/groups` | 分组列表 |
| GET | `/admin/cmspro/aiproxy/api/groups/all` | 全部分组（下拉用） |
| GET | `/admin/cmspro/aiproxy/api/groups/{id}` | 分组详情 |
| POST | `/admin/cmspro/aiproxy/api/groups` | 创建分组 |
| PUT | `/admin/cmspro/aiproxy/api/groups/{id}` | 更新分组 |
| DELETE | `/admin/cmspro/aiproxy/api/groups/{id}` | 删除分组 |

#### 额度管理

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/quotas` | 额度列表 |
| GET | `/admin/cmspro/aiproxy/api/quotas/{id}` | 额度详情 |
| GET | `/admin/cmspro/aiproxy/api/quotas/{id}/key-usage` | 额度下各渠道Key使用量明细（多Key渠道按Key维度统计） |
| POST | `/admin/cmspro/aiproxy/api/quotas` | 创建额度 |
| PUT | `/admin/cmspro/aiproxy/api/quotas/{id}` | 更新额度 |
| DELETE | `/admin/cmspro/aiproxy/api/quotas/{id}` | 删除额度 |

#### 调用日志

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/logs` | 日志列表（支持按模型、类型、状态、时间筛选） |

#### 数据统计

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/stats/overview` | 总览统计（总请求数、成功率、Token消耗、平均耗时） |
| GET | `/admin/cmspro/aiproxy/api/stats/by-channel` | 渠道统计 |
| GET | `/admin/cmspro/aiproxy/api/stats/by-model-type` | 模型类型统计 |
| GET | `/admin/cmspro/aiproxy/api/stats/trend` | 日期趋势 |
| GET | `/admin/cmspro/aiproxy/api/stats/by-api-key` | 按 API 密钥维度统计 |

#### 代理设置

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/settings` | 获取配置 |
| PUT | `/admin/cmspro/aiproxy/api/settings` | 更新配置 |
| POST | `/admin/cmspro/aiproxy/api/settings/test-connection` | 测试连接并获取模型列表 |
| POST | `/admin/cmspro/aiproxy/api/settings/test-chat` | 流式对话测试 |
| POST | `/admin/cmspro/aiproxy/api/settings/probe-context` | 二分探测模型真实可用上下文上限（SSE 流式返回进度） |

#### 接口测试

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/test` | 接口测试页面（支持 `channel_id`、`model` 参数自动填充） |

#### 协议调试

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/debug` | 调试页面 |
| POST | `/admin/cmspro/aiproxy/api/debug/test` | 执行调试请求 |

#### 用户端密钥管理（后台管理）

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/admin/cmspro/aiproxy/api/user-keys` | 用户密钥列表（仅含用户端创建的密钥） |
| PUT | `/admin/cmspro/aiproxy/api/user-keys/{id}/status` | 切换密钥状态 |
| DELETE | `/admin/cmspro/aiproxy/api/user-keys/{id}` | 删除密钥 |

### 4.3 用户端 API（用户中心）

用户端 API 需要用户登录（`auth:web`），受后台「允许用户自助申请密钥」开关控制。

认证方式：`X-CSRF-TOKEN`（Laravel Session 认证）

#### 密钥管理

| 方法 | 路径 | 说明 |
|------|------|------|
| GET | `/api/user/cmspro/aiproxy/keys` | 我的密钥列表 |
| GET | `/api/user/cmspro/aiproxy/keys/{id}` | 密钥详情（含完整密钥） |
| POST | `/api/user/cmspro/aiproxy/keys` | 申请新密钥 |
| DELETE | `/api/user/cmspro/aiproxy/keys/{id}` | 删除密钥 |
| PUT | `/api/user/cmspro/aiproxy/keys/{id}/status` | 启用/禁用密钥 |

#### 响应格式

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "items": [
            {
                "id": 1,
                "name": "开发环境",
                "key_masked": "sk-user-abc****1234",
                "group_name": "default",
                "status": 1,
                "create_time": "2026-07-03 14:30:00"
            }
        ],
        "pagination": {
            "total": 1,
            "per_page": 15,
            "current_page": 1,
            "last_page": 1
        }
    }
}
```

> **说明**：申请密钥时，服务端返回 `raw_key` 字段（完整密钥），关闭弹窗后不再显示。建议用户创建后立即复制保存。

---

## 五、架构设计

### 5.1 四层架构

```
客户端请求（OpenAI / Gemini / Anthropic 格式）
    ↓
入站协议层（InboundProtocols/）
    ↓
标准中间层（CanonicalRequest / CanonicalResponse / CanonicalStreamEvent）
    ↓
编排层（鉴权 / 路由 / 降级 / 配额 / 日志）
    ↓
上游协议层（OutboundProtocols/）
    ↓
HTTP 传输层
    ↓
上游供应商
```

### 5.2 协议解析流程

1. **入站识别**：根据请求路由识别客户端协议格式
2. **入站解析**：`InboundProtocols/` 将原始请求转为统一 `CanonicalRequest`
3. **编排处理**：`ProxyService` 执行鉴权、模型映射、渠道路由、配额检查、降级重试
4. **出站构建**：`OutboundProtocols/` 将标准请求转为上游供应商格式
5. **适配发送**：`Adapters/` 通过 `Channel` 配置的鉴权方式发送 HTTP 请求
6. **响应归一化**：上游响应 → 标准响应 → 按入站协议格式化返回

### 5.3 流式事件统一

不同上游的流式输出（OpenAI SSE、Gemini SSE、Anthropic SSE）被统一归一化为五种事件类型：

| 事件类型 | 说明 |
|---------|------|
| `message_start` | 流开始，携带消息 ID 和模型 |
| `delta_text` | 文本增量 |
| `delta_tool_call` | 工具调用增量 |
| `usage` | 用量统计 |
| `message_end` | 流结束，含 finish_reason |
| `error` | 流中错误 |

再由 `StreamFormatter` 按入站协议格式编码（OpenAI SSE / Gemini SSE / Anthropic 事件流）返回客户端。

流式防护机制（v3.14.1 起，对齐宝塔面板"无效返回抛异常"思路，消除客户端 4028 解码错误）：

| 防护 | 位置 | 行为 |
|------|------|------|
| 流内 error 检测 | Adapter 层（三种协议） | 上游返回 200 但流中携带 error 载荷（模型下线、内容审核、余额不足）时立即抛异常——错误为流首事件时在 rewind() 阶段抛出直接触发降级链换渠道，不再静默跳过导致空流透传 |
| 空流检测 | Adapter 层 + ProxyService 层 | 流结束无任何有效内容（text/thinking/tool_call 均无）时抛异常触发降级；工具调用流（tool_calls/functionCall/tool_use）是有效输出不误伤 |
| 续接收尾重构 | ProxyService 层 | finish_reason=length 自动续接时跳过 message_end 输出（不发 finish chunk 和 [DONE]），续接流结束后统一收尾——客户端看到单条连续流，不再收到"已结束+新数据"的矛盾流 |
| 错误 chunk 补全 | StreamFormatter | 错误输出补全 OpenAI 格式结构（id/object/created/model/choices + error），仅含 error 字段的裸 chunk 会让严格按 OpenAI 协议解析的客户端解码失败 |

---

## 六、降级流程

请求到达后的处理流程：

```
1. 客户端发送请求，按入站协议解析为 CanonicalRequest
2. 根据 client_protocol 记录入站协议类型
3. Ability 表路由主渠道 + 候选渠道（未命中时回退 model_mappings 排序），
   单请求跨渠道+跨Key上游尝试总数受「单请求最大尝试次数」预算约束（默认 6 次）
   → 会话亲和（粘性）调度重排候选顺序（v3.14.0 起，见下节）
4. 遍历渠道：
   a. 根据渠道的 upstream_protocol 选择出站适配器
   b. 检查熔断状态、渠道级限流冷却、供应商级限流冷却、可用 Key 数（无 Key 渠道跳过且不占降级次数）
   c. 检查该渠道+模型的配额是否可用
      - 配额足够 → 继续
      - 配额用完 → 记录日志，跳过该渠道，尝试下一个
   d. 将标准请求转为上游格式并发起请求（多Key渠道失败时可切换下一个Key重试）
   e. 请求成功 → 按入站协议格式化响应，消费配额，记录日志
   f. 请求失败 → 按 429 类型分类处理（见下表）后降级
5. 所有渠道失败 → 返回最后一个错误
```

429 处理策略（v3.4.0 起）：

| 429 类型 | 判定 | 处理方式 |
|------|------|----------|
| 普通 rate_limit（含 rpm exhausted） | 错误体未命中额度耗尽标识 | 渠道级限流冷却（60 秒或 Retry-After，上限 1 小时），当前 Key 短期禁用，直接降级渠道，不逐 Key 硬闯 |
| 供应商级（IP级）限流 | 60 秒窗口内同一 api_base host 出现 ≥2 个不同渠道 429（v3.14.0 起） | 该供应商全部渠道统一冷却（60 秒或 Retry-After，上限 1 小时），冷却期内直接降级其他供应商；跨供应商降级时豁免退避等待立即请求 |
| 额度耗尽（quota） | error.code/type 含 insufficient_quota 等，或 message 含明确额度短语 | 当前 Key 按配额窗口禁用（默认 330 分钟）；连续 2 个 Key 命中即判定组级配额耗尽，渠道冷却止损后降级 |

降级场景示例：

| 场景 | 处理方式 |
|------|----------|
| 主渠道 API 返回 429（RPM 超限） | 渠道限流冷却后自动切到备用渠道 |
| 主渠道 API 返回 429（额度耗尽） | Key 按窗口禁用，连续命中即渠道冷却并切到备用渠道 |
| 主渠道 API 返回 401（密钥无效） | 当前 Key 永久禁用，自动切到备用渠道 |
| 主渠道连接失败（连接拒绝/连接超时/DNS） | 故障在渠道网络路径与 Key 无关，直接降级到备用渠道（v3.5.1 起不切 Key 空烧尝试预算）；并标记渠道 300 秒冷却（v3.14.2 起，复用限流冷却字段），避免每个新请求重复撞同一不可达渠道浪费连接等待时间 |
| 配额已用完 | 自动切到备用渠道 |
| 主渠道 API 返回 400/404 | 跳过同渠道 Key 切换，直接降级到备用渠道（400 与 Key 无关；中转渠道自身故障也常返回 400，换渠道可能成功；若真是参数错误，试完候选渠道后仍返回错误） |
| 主渠道 API 返回 5xx（服务端过载/内部故障） | 故障在上游服务本身与 Key 无关，跳过 Key 切换直接降级到备用渠道（v3.14.2 起；此前切 Key 重试必然同样失败，实测 503 连切 4 个 Key 耗尽尝试预算导致请求彻底失败） |
| 流式响应流内携带 error 载荷（v3.14.1 起） | Adapter 抛异常触发降级换渠道（错误为流首事件时在 rewind() 阶段拦截，尚未向客户端输出任何字节）；输出已开始后才失败时按错误 chunk 收尾（补全 OpenAI 格式结构），记录 stream_error 失败日志 |
| 流式响应结束无任何内容（空流，v3.14.1 起） | Adapter 层与 ProxyService 层双重检测抛异常触发降级，不再透传空流导致客户端 200 OK 但解码报错 |
| 所有渠道均不可用 | 返回 503 错误 |

### 会话亲和（粘性）调度（v3.14.0 起）

对**所有渠道通用**的调度机制（非针对特定供应商），背景：上游供应商（如 sensenova 等免费平台）多按 IP 级限流，单用户单会话低频客户端（如宝塔面板一次一问）可正常使用，而代理多渠道高频轮询极易触发 429。机制三点：

| 机制 | 说明 |
|------|------|
| 同一会话粘住同一渠道 | 会话指纹 = 客户端身份（API Key ID，无 Key 时退化为 IP）+ 首条非 system 消息内容（截断 256 字符）。多轮对话历史前缀稳定 → 各轮指纹一致 → 始终路由到同一渠道，对上游等效"单用户单会话低频请求" |
| 新会话无感分散 | 新会话优先分配"当前活跃会话数最少"的候选渠道（平局保持优先级顺序），避免全部流量压在同一渠道放大请求频率 |
| 降级成功后重绑 | 粘住渠道失败降级到其他渠道成功时，会话自动粘到实际成功渠道（下轮请求直接首选可用渠道，不重复撞已失败渠道） |

运行细节：
- 绑定与计数存于 Cache 运行态（无需持久化），会话 TTL 默认 60 分钟、命中即滑动续期；空闲超时后自动释放渠道占用重新分配
- 绑定渠道被禁用/冷却时走降级链不受影响（粘性只决定首选顺序，不跳过健康检查）；绑定渠道彻底移出候选列表时清理旧绑定重新分配
- 设置页「代理设置」提供「会话粘性调度」开关（默认开启）与「会话粘性时长」配置；关闭后回归纯优先级调度

---

## 七、核心服务

### 7.1 ProxyService

代理核心服务，负责请求编排、降级逻辑和配额检查。

```php
use App\Apps\CmsproAiproxy\Services\ProxyService;

$proxyService = app(ProxyService::class);

// 处理 Chat 补全请求（入参为 CanonicalRequest）
$result = $proxyService->chatCompletions($canonicalRequest, $clientIp);

// 获取可用模型列表
$models = $proxyService->listModels();
```

### 7.2 ProtocolResolverService

协议解析服务，负责根据渠道配置确定出站协议类型和创建适配器。

```php
use App\Apps\CmsproAiproxy\Services\ProtocolResolverService;

$resolver = new ProtocolResolverService();

// 解析渠道的上游协议标识
$code = $resolver->resolveUpstreamProtocolCode($channel);
// 返回：'openai_compatible' / 'gemini' / 'anthropic'

// 根据渠道创建上游适配器实例
$adapter = $resolver->makeUpstreamProtocol($channel);
```

### 7.3 QuotaService

额度管理服务，负责配额检查、消费和重置。

```php
$quotaService = app(QuotaService::class);
$result = $quotaService->checkQuota($channelId, $model, 'requests');
$quotaService->consumeQuota($channelId, $model, 'tokens', 150);
```

### 7.4 StatsService

统计服务，负责调用数据的聚合查询。

### 7.5 ModelDiscoveryService

模型发现服务，从上游渠道拉取并标准化模型列表。

```php
$service = new ModelDiscoveryService();
$models = $service->discover($channel);
$suggestions = $service->suggestMappings($models, $categories);
```

### 7.6 适配器

系统提供四种适配器，按 `upstream_protocol` 自动选择（`provider=cline` 强制走 ClineAdapter）：

| 适配器 | 适用协议 | 说明 |
|--------|---------|------|
| OpenAICompatibleAdapter | openai_compatible | 兼容 OpenAI 格式的供应商 |
| GeminiAdapter | gemini | Google Gemini 原生格式 |
| AnthropicAdapter | anthropic | Anthropic Messages 原生格式 |
| ClineAdapter | cline | Cline 供应商专用：自动附加产品标识头、解包非流式 data 外层、解析分组模型列表 |

每种适配器负责：
- API 请求格式转换（`OutboundProtocol`）
- HTTP 请求发送（含对应协议鉴权方式）
- 普通响应解析
- 流式响应解析（转为统一 `CanonicalStreamEvent`）
- 模型列表获取

### 7.7 入站协议解析器

| 解析器 | 文件 | 说明 |
|--------|------|------|
| OpenAIChatInboundProtocol | `InboundProtocols/OpenAIChatInboundProtocol.php` | OpenAI Chat 格式 |
| GeminiGenerateContentInboundProtocol | `InboundProtocols/GeminiGenerateContentInboundProtocol.php` | Gemini 格式 |
| AnthropicMessagesInboundProtocol | `InboundProtocols/AnthropicMessagesInboundProtocol.php` | Anthropic 格式 |

### 7.8 出站协议构建器

| 构建器 | 文件 | 说明 |
|--------|------|------|
| OpenAICompatibleOutboundProtocol | `OutboundProtocols/OpenAICompatibleOutboundProtocol.php` | 标准请求 → OpenAI 格式 |
| GeminiOutboundProtocol | `OutboundProtocols/GeminiOutboundProtocol.php` | 标准请求 → Gemini 格式 |
| AnthropicOutboundProtocol | `OutboundProtocols/AnthropicOutboundProtocol.php` | 标准请求 → Anthropic 格式 |

### 7.9 标准中间模型

| 类 | 说明 |
|------|------|
| CanonicalRequestBuilder | 构建统一请求 |
| CanonicalResponseFactory | 构建统一响应 |
| CanonicalErrorFactory | 构建统一错误 |
| CanonicalStreamEvent | 统一流事件（6 种类型） |
| StreamFormatter | 流事件 → OpenAI/Gemini/Anthropic SSE |

---

## 八、数据表结构

本应用包含以下数据表：

| 表名 | 说明 |
|------|------|
| `app_cmspro_aiproxy_channels` | 渠道表 |
| `app_cmspro_aiproxy_categories` | 模型分类表 |
| `app_cmspro_aiproxy_category_groups` | 分类分组表 |
| `app_cmspro_aiproxy_model_mappings` | 模型映射表 |
| `app_cmspro_aiproxy_logs` | 调用日志表 |
| `app_cmspro_aiproxy_api_keys` | API 密钥表 |
| `app_cmspro_aiproxy_groups` | 分组表 |
| `app_cmspro_aiproxy_api_key_quotas` | 密钥额度消耗明细表 |
| `app_cmspro_aiproxy_quotas` | 额度表 |
| `app_cmspro_aiproxy_protocol_templates` | 协议模板表 |
| `app_cmspro_aiproxy_discovered_models` | 模型发现缓存表 |
| `app_cmspro_aiproxy_abilities` | 渠道能力表 |
| `app_cmspro_aiproxy_channel_keys` | 渠道多 Key 表 |

### 8.1 渠道表 `app_cmspro_aiproxy_channels`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| name | varchar(100) | 渠道名称 |
| group_name | varchar(64) | 所属分组 |
| tag | varchar(64) | 渠道标签 |
| provider | varchar(50) | 供应商标识 |
| upstream_protocol | varchar(50) | 上游协议：openai_compatible/gemini/anthropic |
| api_base | varchar(500) | API 基础地址 |
| api_key | text | API 密钥（加密存储，多 Key 时按换行分隔） |
| auth_type | varchar(50) | 鉴权类型：bearer/query_key/header_key |
| auth_config | json | 鉴权配置 |
| headers_config | json | 额外请求头 |
| endpoint_config | json | 接口路径模板 |
| protocol_config | json | 协议附加配置 |
| discover_models_config | json | 模型发现配置 |
| remark | varchar(500) | 备注信息 |
| models | json | 支持的模型列表 |
| priority | int | 优先级（越小越优先） |
| weight | int | 权重（预留） |
| status | tinyint | 状态：0-禁用 1-启用 2-未配置模型（启用未绑定模型且无映射的渠道时自动降级，不参与能力路由） 3-停用（持久退出调度，需手动启用恢复） |
| auto_ban | tinyint | 连续失败自动禁用开关 |
| response_time | int | 最近响应时间（毫秒） |
| is_multi_key | tinyint | 是否多 Key 模式 |
| multi_key_mode | varchar(20) | 多 Key 调度方式：polling/random |
| multi_key_polling_index | int | 轮询调度索引 |
| circuit_state | tinyint | 熔断状态：0-开启 1-半开 2-正常 |
| consecutive_failures | int | 连续失败次数 |
| last_failure_time | datetime | 最近失败时间 |
| last_success_time | datetime | 最近成功时间 |
| rate_limited_until | datetime | 渠道级限流冷却截止时间（429 后短期跳过该渠道） |
| disabled_source | varchar(20) | 禁用来源：manual-手动禁用（不被自动恢复） circuit-熔断自动禁用（冷却期满可自动恢复），NULL 为历史数据 |
| balance | decimal | 渠道余额（预留） |
| used_quota | int | 已用额度（预留） |
| max_retries | tinyint | 最大重试次数 |
| timeout | int | 超时时间（秒） |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

索引：`provider`、`status`、`priority`

### 8.2 模型分类表 `app_cmspro_aiproxy_categories`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| name | varchar(100) | 分类名称 |
| alias | varchar(100) | 分类别名（唯一，API 调用时使用） |
| model_type | varchar(30) | 模型类型：text/vision/video/audio/multimodal |
| category_group_id | bigint | 所属分类分组ID（可空） |
| description | text | 分类描述 |
| sort | int | 排序权重 |
| status | tinyint | 状态：0-禁用 1-启用 |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

索引：`alias`(unique)、`model_type`、`status`

### 8.3 模型映射表 `app_cmspro_aiproxy_model_mappings`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| category_id | bigint | 关联分类ID |
| channel_id | bigint | 关联渠道ID |
| actual_model | varchar(100) | 实际模型名 |
| client_model | varchar(100) | 客户端可见模型名 |
| capabilities | json | 能力集合：chat/vision/tools/json_mode/stream |
| parameter_rules | json | 参数映射与降级规则 |
| model_aliases | json | 别名集合 |
| priority | int | 映射优先级 |
| status | tinyint | 状态：0-禁用 1-启用 |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

索引：`category_id`、`channel_id`、`status`

### 8.4 调用日志表 `app_cmspro_aiproxy_logs`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| request_id | varchar(36) | 请求唯一ID |
| channel_id | bigint | 实际使用的渠道ID |
| channel_name | varchar(100) | 渠道名称 |
| model | varchar(100) | 请求的模型名（分类别名） |
| model_type | varchar(30) | 模型类型 |
| actual_model | varchar(100) | 实际转发的模型名 |
| is_stream | tinyint | 是否流式：0-否 1-是 |
| prompt_tokens | int | 输入 token 数 |
| completion_tokens | int | 输出 token 数 |
| total_tokens | int | 总 token 数 |
| duration_ms | int | 响应耗时（毫秒） |
| status | tinyint | 0-失败 1-成功 2-降级成功 |
| error_message | text | 错误信息 |
| client_ip | varchar(45) | 客户端IP |
| http_status | smallint | 上游HTTP状态码（连接失败为NULL，成功为200） |
| error_type | varchar(50) | 错误分类：rate_limit/quota_exceeded/auth_error/connect_error/stream_error/upstream_error |
| fallback_reason | varchar(50) | 降级去向：rate_limited/quota_exhausted/http_error/switch_key/channel_fallback（不可降级为NULL） |
| attempt_no | int | 该次上游尝试在单请求全局预算中的序号（从1开始，0表示未发起上游调用） |
| create_time | datetime | 创建时间 |

索引：`channel_id`、`model`、`status`、`create_time`

### 8.5 API 密钥表 `app_cmspro_aiproxy_api_keys`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| user_id | bigint | 用户ID（用户端创建的密钥关联的用户，管理员创建的为 NULL） |
| name | varchar(100) | 密钥名称 |
| key | varchar(64) | 原始密钥（加密后存储） |
| secret_hash | varchar(128) | 密钥哈希（用于验证） |
| allowed_categories | json | 允许调用的分类ID 数组（NULL 表示全部） |
| group_name | varchar(64) | 所属分组 |
| status | tinyint | 状态：0-禁用 1-启用 |
| expires_at | datetime | 过期时间（NULL 表示永不过期） |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

索引：`user_id`、`status`

> 密钥前缀规则：管理员创建为 `sk-aiproxy-`，用户端创建为 `sk-user-`。

### 8.6 分组表 `app_cmspro_aiproxy_groups`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| name | varchar(64) | 分组名称（唯一） |
| description | varchar(255) | 分组描述 |
| sort | int | 排序权重 |
| status | tinyint | 状态：0-禁用 1-启用 |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

索引：`name`(unique)

### 8.7 额度消耗明细表 `app_cmspro_aiproxy_api_key_quotas`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| api_key_id | bigint | 关联 API 密钥 ID |
| request_date | date | 请求日期 |
| prompt_tokens | bigint | 输入 token 数 |
| completion_tokens | bigint | 输出 token 数 |
| total_tokens | bigint | 总 token 数 |
| request_count | int | 请求次数 |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

索引：`api_key_id`、`request_date`

### 8.8 额度表 `app_cmspro_aiproxy_quotas`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| channel_id | bigint | 关联渠道ID |
| model | varchar(100) | 具体模型名（空字符串表示渠道级） |
| quota_type | varchar(30) | 额度类型：tokens/requests/rpm |
| quota_limit | bigint | 额度上限 |
| quota_used | bigint | 已使用量 |
| quota_remaining | bigint | 剩余额度 |
| status | tinyint | 状态：0-禁用 1-启用 |
| reset_type | varchar(30) | 重置类型：rolling_window/daily/monthly/periodic |
| window_minutes | int | 滚动窗口分钟数 |
| reset_hour | int | 日/月重置的小时(UTC) |
| reset_day | int | 月重置的日期(1-31) |
| period_days | int | 周期滚动天数 |
| reset_at | datetime | 上次重置时间 |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

索引：`channel_id`、`model`、`quota_type`、`status`

### 8.9 协议模板表 `app_cmspro_aiproxy_protocol_templates`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| name | varchar(100) | 模板名称 |
| code | varchar(50) | 模板标识（唯一） |
| direction | varchar(20) | 方向：inbound / outbound |
| config_schema | json | 配置结构定义 |
| default_config | json | 默认配置 |
| status | tinyint | 0禁用 1启用 |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

### 8.10 模型发现缓存表 `app_cmspro_aiproxy_discovered_models`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| channel_id | bigint | 渠道ID |
| raw_payload | json | 原始响应 |
| normalized_models | json | 标准化模型列表 |
| synced_at | datetime | 同步时间 |
| create_time | datetime | 创建时间 |

### 8.11 分类分组表 `app_cmspro_aiproxy_category_groups`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| name | varchar(100) | 分组名称 |
| description | varchar(255) | 分组描述 |
| sort | int | 排序权重 |
| status | tinyint | 状态：0-禁用 1-启用 |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

### 8.12 渠道能力表 `app_cmspro_aiproxy_abilities`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| channel_id | bigint | 渠道ID |
| category_id | bigint | 分类ID |
| model | varchar(100) | 模型名 |
| capabilities | json | 能力集合：chat/vision/tools/json_mode/stream |
| status | tinyint | 能力状态（随渠道启用/禁用同步） |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

### 8.13 渠道多 Key 表 `app_cmspro_aiproxy_channel_keys`

| 字段 | 类型 | 说明 |
|------|------|------|
| id | bigint PK | 主键ID |
| channel_id | bigint | 渠道ID |
| key_index | int | Key 索引（0 开始） |
| key_value | varchar(500) | Key 值（明文存储，供上游调用） |
| remark | varchar(255) | 密钥备注（多Key模式下便于识别用途） |
| status | tinyint | 状态：0-禁用 1-启用 |
| disabled_reason | varchar(255) | 禁用原因 |
| disabled_time | datetime | 禁用时间 |
| disabled_until | datetime | 自动恢复时间点（NULL=永久禁用） |
| last_used_at | datetime | 最后调度使用时间（用于Key级最小复用间隔节流） |
| create_time | datetime | 创建时间 |
| update_time | datetime | 更新时间 |

---

## 九、权限说明

| 权限代码 | 权限名称 | 说明 |
|----------|----------|------|
| `cmspro.aiproxy.manage` | AI聚合管理 | 基础管理权限 |
| `cmspro.aiproxy.category.create` | 创建分类 | 创建模型分类 |
| `cmspro.aiproxy.category.edit` | 编辑分类 | 编辑模型分类 |
| `cmspro.aiproxy.category.delete` | 删除分类 | 删除模型分类 |
| `cmspro.aiproxy.channel.create` | 创建渠道 | 创建渠道 |
| `cmspro.aiproxy.channel.edit` | 编辑渠道 | 编辑渠道 |
| `cmspro.aiproxy.channel.delete` | 删除渠道 | 删除渠道 |
| `cmspro.aiproxy.mapping.manage` | 管理模型映射 | 模型映射增删改 |
| `cmspro.aiproxy.apikey.manage` | 管理密钥 | API 密钥管理 |
| `cmspro.aiproxy.group.manage` | 管理分组 | 分组管理 |
| `cmspro.aiproxy.log.view` | 查看调用日志 | 调用日志查看 |
| `cmspro.aiproxy.stats.view` | 查看数据统计 | 数据统计查看 |
| `cmspro.aiproxy.quota.manage` | 管理额度 | 额度管理 |
| `cmspro.aiproxy.settings.manage` | 管理代理设置 | 代理设置管理 |

> **说明**：以上权限代码声明于 `manifest.json`，通过系统权限机制分配给后台角色。

---

## 十、后台页面

### 10.1 模型分类

路径：`/admin/cmspro/aiproxy/categories`

功能：分类列表、新增/编辑（含所属分组）、状态切换、删除

### 10.2 分类分组

路径：`/admin/cmspro/aiproxy/category-groups`

功能：分类分组列表、新增/编辑、删除，用于对模型分类进行分组管理

### 10.3 渠道管理

路径：`/admin/cmspro/aiproxy/channels`

功能：
- 渠道列表（名称、供应商、上游协议、备注、API地址、密钥、优先级、状态、熔断状态；支持按名称搜索）
- 新增/编辑渠道（含协议配置区：上游协议、鉴权方式、鉴权配置、自定义Header、端点配置、协议配置、模型发现、多 Key 模式、自动禁用、备注）
- 供应商选择时自动填充默认 API 地址和上游协议
- 连通性测试
- 复制渠道（可选是否一并复制额度配置，已使用量归零仅复制配置）
- 状态切换、删除

### 10.4 模型映射

路径：`/admin/cmspro/aiproxy/mappings`

功能：
- 映射列表（分类、渠道、实际模型名、客户端模型名、优先级、状态）
- 新增/编辑映射（含能力标签、参数规则、模型别名）
- 按分类、渠道筛选
- 选择渠道后自动加载该渠道的模型列表
- 点击渠道名称弹出渠道详细信息（名称、供应商、协议、地址、密钥脱敏、鉴权方式、超时、优先级、状态、备注）
- 状态切换、删除

### 10.5 密钥管理（后台）

路径：`/admin/cmspro/aiproxy/apikeys`

功能：
- 密钥列表（名称、密钥密文、分组、允许分类、状态、过期时间）
- 新增/编辑密钥（含允许分类、过期时间、独立额度配置）
- 状态切换、删除

### 10.6 分组管理

路径：`/admin/cmspro/aiproxy/groups`

功能：分组列表、新增/编辑、删除，用于对渠道和 API 密钥进行分组管理

### 10.7 额度管理

路径：`/admin/cmspro/aiproxy/quotas`

功能：额度列表、新增/编辑、4 种重置类型、渠道级或模型级、状态切换、删除

> **多 Key 渠道说明**：额度按「渠道+模型」维度统计，渠道下多个 Key 的消耗合计记入同一条额度记录；额度用尽后自动降级到下一渠道。多 Key 渠道在列表中的上限/已用/剩余/百分比四列渲染为「N 个 Key」徽章，点击弹层展示各 Key 独立用量明细（已用、剩余、使用百分比）；在列表中**双击行**同样可查看各 Key 的使用量明细（请求次数、Token 总量、用量占比），统计口径与额度消费一致（仅成功调用，起点为上次重置时间），单 Key 渠道显示为「默认Key」。

### 10.8 调用日志

路径：`/admin/cmspro/aiproxy/logs`

功能：日志列表、筛选、导出；失败记录状态列附加最终结局徽章——「已降级恢复」（中间失败，同一请求后续渠道已成功，用户无感知）与「最终失败」（所有渠道均不可用），详情弹窗同步展示结局说明

### 10.9 数据统计

路径：`/admin/cmspro/aiproxy/stats`

功能：总览卡片、渠道统计、模型类型统计、日期趋势、按 API 密钥统计、日期范围筛选

### 10.10 代理设置

路径：`/admin/cmspro/aiproxy/settings`

功能：
- 代理 API 密钥配置
- 全局超时时间
- 最大降级渠道数
- 是否启用统计记录
- 日志保留天数
- SSL 证书校验
- 用户端功能开关（允许用户自助申请密钥 + 用户最大密钥数）

**多协议支持信息**：页面展示三种协议的端点路径和鉴权 Header

### 10.11 接口测试

路径：`/admin/cmspro/aiproxy/test`

功能：独立的接口测试菜单页，用于直接对话测试上游接口。

- 左侧「接口配置」：选择协议类型（OpenAI / Gemini / Anthropic，自动切换请求 URL、请求体和鉴权头）、填写接口地址、API 密钥
- 「测试连接」：拉取对应协议的模型列表并填充到「模型 ID」
- 「推理强度」（位于「模型 ID」右侧）：可选「关闭（默认）/低/中/高」，选中后在对话请求中下发 `reasoning_effort`（`low`/`medium`/`high`）——适用于上游支持推理强度的 OpenAI 协议与 Cline 协议渠道，用于请求上游思考摘要便于验证思考过程输出；选「关闭」时不携带该字段，请求行为与此前完全一致
- 右侧「对话测试」：输入测试内容发起流式对话，实时渲染回复与思考内容
- 「探测上下文上限」：以二分法实测模型真实可用上下文（详见下方说明）

**上下文上限探测**：

背景：OpenAI 兼容标准没有接口返回真实可用上下文窗口；`/v1/models` 中的标称值（如 128K）不等于服务商平台实际限制，也不等于模型长文本有效召回窗口。配置过小会返回上下文超限错误，配置过大则可能被上游网关静默截断 messages（不报错但丢失历史，是最难发现的一类故障）。

探测流程（后端 `SettingsController::probeContext`，逻辑实现于 `Services/ContextProbeService`）：

1. **元信息优先**：请求上游 `/models`，读取 `context_length` / `max_input_tokens` / `context_window` 等扩展字段（Gemini 读取 `inputTokenLimit`），作为二分上界初值；未返回时按 128K 保守上界。
2. **二分 + 干草堆校验**：构造长文本并在中部埋入唯一随机编码（needle），按当前目标规模发起非流式对话：
   - 返回 4xx 且命中上下文超限关键词（硬超限）→ 下调上界；
   - 返回 200 但回复中找不到编码（静默截断）→ 下调上界；
   - 返回 200 且原样返回编码 → 该规模确认可用，上调下界。
3. **token 校准**：读取上游 `usage.prompt_tokens` 校准本地估算系数（中文按 1 字 ≈ 1 token，其他按 4 字符 ≈ 1 token），修正后续干草堆规模。
4. **输出结果**：区间收敛到 1K 以内或达到 14 次探测后结束，结果卡片顶部给出「上下文窗口（可直接填入 Agent 工具）」：输入上下文取实测安全输入上限，最大输出取上游 `/models` 元信息中的 `max_output_tokens` / `max_completion_tokens`（Gemini 为 `outputTokenLimit`），均按 `K/M = 原始数值` 双写（如 `1M = 1,048,576`、`128K = 131,072`）；元信息未返回输出上限时明确提示按服务商文档填写。同时输出首个不可用点，并按 `guard_limit = 安全输入上限 - 预留输出（4096） - 安全余量（≥128K 模型 8192，其余 2048）` 给出网关建议值。

5. **判定与诊断**：单次探测输出上限取 512 token（推理模型的思考 token 也计入输出上限，过小会导致回复为空被误判为截断）；编码匹配做归一化（忽略大小写与短横线/空格），推理模型仅返回 `reasoning_content` 时回退读取思考内容；若模型以 200 文本形式提示上下文超限，同样按硬超限处理。每次失败在日志中展示模型回复片段（最长 120 字），全部失败时错误信息附带最后一次回复，用于区分「真静默截断」与「模型未按指令回显」。

实现约束：探测仅由后台手动触发，不进入线上请求链路；单次探测通常发起 5~10 次长文本请求，消耗较多 token；鉴权/路径/限流等非上下文错误会立即中止并展示上游原始错误。

**入口与自动填充**：
- 后台菜单「AI代理 → 接口测试」手动进入
- 「渠道管理 → 模型映射弹窗」操作列的「测试对话」按钮，点击后弹出接口测试页，并通过 URL 参数（`channel_id`、`model`）自动填充对应渠道的 API 地址、API 密钥、上游协议及目标模型，无需手动填写即可直接测试对话

### 10.12 用户密钥管理（后台）

路径：`/admin/cmspro/aiproxy/user-keys`

功能：
- 查看所有用户端创建的密钥（ID、用户ID、名称、密钥密文、分组、状态、创建时间）
- 启用/禁用密钥
- 删除密钥

> **说明**：此页面仅显示 `user_id` 不为空的密钥（即用户端创建的密钥），管理员创建的密钥在「密钥管理」页面管理。

### 10.13 协议调试

路径：`/admin/cmspro/aiproxy/debug`

功能：选择渠道 + 协议 + 模型，一键展示完整请求链路：
- 入站原始请求
- 标准请求（CanonicalRequest）
- 上游请求
- 上游响应
- 标准响应
- 最终响应

---

## 十一、常见问题

### Q: 调用时返回 "模型没有可用的渠道映射"？

1. 确认已创建模型分类并设置别名
2. 确认已创建渠道并启用
3. 确认已创建分类与渠道的映射并启用
4. `model` 参数必须使用分类别名，不是具体模型名

### Q: 如何实现降级？

降级通过模型映射的优先级自动实现：
1. 同一分类下配置多个渠道的映射（可混合不同协议的渠道）
2. 设置不同优先级（数字小的优先）
3. 优先级高的渠道额度用尽或故障时，自动尝试优先级低的渠道
4. 最多尝试数量由「最大降级渠道数」配置控制

### Q: 额度重置不生效？

1. 确认额度记录的 `reset_at` 不为空（首次创建时会自动设为当前时间）
2. 确认 `reset_type` 和相关参数配置正确
3. 检查服务器时区设置是否正确

### Q: 流式调用失败？

1. 确认 PHP 配置中 `output_buffering` 关闭或设为较小值
2. 确认 Nginx 配置中 `proxy_buffering off;`
3. 部分供应商可能不支持流式

### Q: 如何添加新的供应商？

1. 在渠道表单中输入 API 地址和密钥
2. 选择对应的 `上游协议`（`openai_compatible` / `gemini` / `anthropic`）
3. 如需新协议适配，添加对应的 `OutboundProtocol` 和 `Adapter` 类即可
4. 大部分兼容 OpenAI 格式的供应商只需配置 `upstream_protocol=openai_compatible`

### Q: 如何使用 Gemini 或 Anthropic 客户端调用？

1. 使用对应协议的端点路径（见 4.1 节）
2. 鉴权方式：Gemini 使用 `Authorization: Bearer`，Anthropic 使用 `x-api-key` 或 `Authorization: Bearer`
3. 请求体格式与原生 API 一致，`model` 参数填写分类别名
4. 响应格式自动匹配入站协议

### Q: 日志数据太多怎么办？

在代理设置中配置「日志保留天数」，超过保留天数的日志自动清理。

### Q: 协议调试页如何使用？

1. 访问 `/admin/cmspro/aiproxy/debug`
2. 选择渠道、入站协议、模型，输入测试消息
3. 点击发送，查看完整的 6 步请求链路
4. 各步骤可独立查看 JSON，便于定位格式转换问题

### Q: 渠道被自动禁用了怎么办？

渠道连续失败达到阈值（默认 3 次）且开启「自动禁用」时会被自动禁用（熔断开启）。系统每 5 分钟执行熔断恢复检查、每 10 分钟执行健康检查，冷却期（5 分钟）后自动尝试恢复。也可在渠道管理中手动「启用」恢复。

### Q: 如何配置渠道多 Key？

1. 在渠道表单中开启「多 Key 模式」
2. 在「API 密钥」输入框中按换行填写多个上游 Key
3. 选择调度方式：轮询（默认）或随机
4. 单个 Key 失败时自动切换到下一个可用 Key，无需人工干预

---

## 十二、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 3.0.0 | 2026-07-03 | 初始版本，包含多协议代理、分类路由、优先级降级、额度管理、调用统计、用户端自助申请密钥、协议调试等完整功能说明 |
| 3.1.0 | 2026-08-12 | 文档审查更新：补充分类分组（CategoryGroup）、分组管理（Group）、密钥管理（apikeys）及密钥独立额度、渠道多 Key（ChannelKey）与 Key 级降级、熔断保护（CircuitBreaker）与健康检查、按 API 密钥统计等新功能；更新代理设置配置项（新增 SSL 证书校验、用户端开关）；更新管理 API 接口清单、数据表结构（新增 3 张表）、权限清单与后台页面章节 |
| 3.2.0 | 2026-08-15 | 渠道多 Key 模式支持密钥备注：`channel_keys` 表新增 `remark` 字段；后台渠道编辑页多 Key 模式由文本域改为动态行表单（每行含密钥+备注，支持增删）；兼容旧的多 Key 密钥读写（换行分割与纯字符串数组） |
| 3.2.1 | 2026-08-15 | 额度管理新增 Key 使用明细：新增 `GET /quotas/{id}/key-usage` 接口，按 Key 维度统计成功调用量（请求次数/Token 总量/占比）；额度列表页双击行弹窗展示各 Key 用量，统计口径与额度消费一致（仅成功调用、自上次重置起），单 Key 渠道合成「默认Key」 |
| 3.3.0 | 2026-08-15 | 代理设置「用户端密钥管理」新增「允许申请用户组」配置（`user_key_groups`，逗号分隔用户组ID，空=不限制）：申请密钥时校验用户所属组，不在列表内返回错误 50004；「允许申请用户组」「用户最大密钥数」随「允许用户自助申请密钥」开关联动显隐；设置接口返回 `user_group_options` 用户组选项 |
| 3.3.1 | 2026-08-15 | 修复多轮工具对话 400：消息标准化/重建链路保留 assistant 的 `tool_calls` 及 tool 消息的 `tool_call_id`/`name`（此前被丢弃导致严格校验的上游报 `missing field tool_call_id`） |
| 3.4.0 | 2026-08-16 | 修复「所有渠道均不可用」系统性故障（详见 `docs/分析报告/CmsproAiproxy-所有渠道均不可用-根因分析报告_20260816.md`）：① 429 额度耗尽判定收窄为结构化字段+明确短语匹配，`rpm exhausted` 等分钟级限流不再误判（曾致 60 Key 被禁 24h）；② 额度耗尽 Key 禁用时长由 24 小时改为 330 分钟（可配置 `quota_disable_minutes`），对齐上游 5 小时滚动窗口；③ 普通 429 触发渠道级限流冷却（60 秒或 Retry-After）后直接降级渠道，不再逐 Key 硬闯；④ 额度耗尽 429 连续 2 个 Key 命中即渠道冷却止损，防止单请求连环禁光 Key 池；⑤ 多 Key 全失败计入渠道熔断计数（消除僵尸渠道）；⑥ 新增单请求全局重试预算（默认 6 次，可配置 `max_total_attempts`），跨渠道+跨Key统一计数；⑦ 并发抢 Key 原子化（Cache::add 租约锁），消除并发突破最小复用间隔的竞态；⑧ 修复额度回退查询 orWhereNull 无分组与 builder 条件叠加问题，渠道级配额（model 空/NULL）可正确命中且不跨渠道污染 |
| 3.5.0 | 2026-08-16 | 根因分析报告验收后的全面修复收尾：① 调用日志新增结构化字段（`http_status`/`error_type`/`fallback_reason`/`attempt_no`），失败可按字段过滤统计而非文本猜测；② Gemini 密钥改经 `x-goog-api-key` 请求头传递（不再拼 URL 查询参数，防 Guzzle 异常消息/访问日志带出密钥），单次请求 Key 调度一次（BaseAdapter 请求级缓存）；③ 配额消费条件原子更新（`quota_used + n <= quota_limit` 才递增），消除并发超卖；④ 手动禁用与熔断自动禁用分离（`channels.disabled_source`：manual 不被自动恢复任务/成功请求复活）；⑤ Key 差量同步保留运行状态（禁用/冷却/last_used_at），编辑渠道不再放出被限流 Key；⑥ 新增渠道级最小请求间隔闸门（`channel_min_interval`，组级 RPM 节流）；⑦ 主渠道选择叠加健康因子（可用 Key 存量 × 配额剩余比例，60 秒缓存），僵尸/濒死渠道优先级自动降低；⑧ 流式请求成功/失败计入渠道熔断；⑨ 代理路由接入请求级限流（`request_rate_limit`，按密钥/IP 每分钟上限，超限 429）；⑩ 随机模式切换 Key 排除本请求已尝试集合，兜底路由优先级方向与 Ability 路由统一（数值大优先）；⑪ 渠道恢复+健康检查合并为单一防重入定时任务，新增每日日志清理任务（按保留天数分批删除）；⑫ 修复统计成功数 orWhere 无分组（时间范围外降级日志被计入）与日志 end_time 重复拼接，日志列表 per_page 收敛 1~100 |
| 3.5.1 | 2026-08-16 | 全天可用性核查修复：① 连接层失败（连接拒绝/超时/DNS）不再切 Key 空烧全局尝试预算——此类故障在渠道网络路径而非 Key，同渠道换 Key 必然同样失败，改为单次尝试后直接降级渠道（凌晨 Connection refused 场景此前会连烧 6 次预算）；② 后台手动启用渠道时重置熔断残留（连续失败清零、熔断状态复位），消除"熔断后手动启用、fail 已达阈值、下一次失败立即再熔断"的错乱（实库渠道 34/35/36/37 存在 fail=3~4 残留，已随升级修正）；③ 实库数据修正：9 渠道熔断残留字段重置，全部恢复健康（可用 Key 189/189、禁用 0） |
| 3.5.2 | 2026-08-16 | 900QPS 突发高压压测暴露问题修复（压测工具 `Tests/stress/stress.php`，mock 上游剧本 rpm/quota/ok）：① 请求级限流超限响应被全局异常兜底渲染成 500 调试页——代理路由改用应用级限流中间件 `Middleware/RequestRateLimit`（直接返回 OpenAI 兼容 429 JSON + Retry-After/X-RateLimit 头，不再依赖 throttle 异常路径），限流维度与配置不变（Bearer>x-api-key>x-goog-api-key>IP，默认 200/分钟）；② 渠道级共享限流（429 rate_limit）不再冗余禁用当前 Key（限流针对整渠道，禁 Key 制造告警噪音且无意义）；③ quota 连击止损计数改为渠道级共享原子计数（Cache 120 秒窗口）——请求局部计数在高并发下失效，N 个并发各自连击 2 次会禁掉 2N 个 Key（压测复现单渠道 16 Key 团灭），共享计数后单渠道最多禁 1 Key 即触发 330 分钟渠道冷却降级；④ 渠道内有 Key 成功时清零连击计数（Key 级与组级配额问题正确区分）；⑤ 限流中间件响应头写入改用 headers Bag（流式 SSE 的 StreamedResponse 无 withHeaders 方法，导致流式请求 500） |
| 3.6.0 | 2026-08-16 | 新增「调试日志」开关（代理设置页，默认关闭）：控制代理运行过程日志（截断max_tokens、降级、限流冷却、禁用Key、切换Key重试、流式自动续接等 INFO/WARNING）写入系统日志文件，关闭可避免高频过程日志刷屏。数据库结构化日志（app_cmspro_aiproxy_logs 表）与 ERROR 级日志不受影响，排查问题时临时开启；开关读取带请求级缓存，多条过程日志不重复查库 |
| 3.7.0 | 2026-08-16 | 渠道管理新增「停用」状态（STATUS_STOPPED=3，区别于「禁用」）：停用为用户业务决策的持久退出调度——不参与任何请求路由（ability 关闭）、不被自动恢复任务拉起、isAvailable 永远 false，需手动启用恢复。操作入口：渠道列表行操作「停用」按钮；状态列显示「已停用」灰色徽章。背景修复：ID23 渠道在 3.5.1 修复前被禁用（disabled_source=NULL 历史数据），落入自动恢复任务的 NULL 分支被探活成功后直接拉起（该渠道无模型映射，探活仅测连通性故必然成功）。本次：① 停用状态与禁用同写 disabled_source=manual 形成双保险；② updateStatus 状态值白名单收紧（仅允许 0/1/3，2 为系统内部降级态）；③ isAvailable 对停用与手动禁用渠道直接返回 false（修复冷却期过后被半开逻辑误判可用的问题，熔断自动禁用渠道的半开试探行为保留） |
| 3.7.1 | 2026-08-16 | 修复模型列表友好名称解析：渠道配置「测试连接并获取模型列表」的 openai 协议分支此前写死 name=id，忽略上游返回的非标准 name 字段——将本代理（/api/v1/models 返回 id=别名、name=分类名称）作为上游添加时，拉取列表的「名称」列显示别名而非分类名称。现优先取 name / display_name（兼容 vLLM、OpenRouter 等友好名称），缺失时回退 id，标准 OpenAI 响应行为不变 |
| 3.7.2 | 2026-08-16 | 对外模型列表（/api/v1/models）的 type 字段调整为分类所属分组名称（分类管理页「所属分组」，如 GLM、DeepSeek），此前输出模型类型（text/vision 等）；分类未配置分组时回退模型类型。同步修复「测试连接并获取模型列表」解析：openai 协议分支 type 此前取 owned_by（本代理作为上游时显示"aiproxy"），现优先取上游 type 字段，缺失时回退 owned_by，标准 OpenAI 响应行为不变 |
| 3.7.3 | 2026-08-16 | 修复数据统计页「平均耗时」恒显示 0ms：概览接口（GET /admin/cmspro/aiproxy/api/stats/overview）返回字段名 `avg_duration_ms`，前端读取 `avg_duration` 导致取值恒为 undefined。现统一为 `avg_duration`，与渠道/模型类型/密钥统计接口命名一致 |
| 3.8.0 | 2026-08-16 | 新增「统计大屏」页面（菜单：统计大屏，路由 /admin/cmspro/aiproxy/dashboard）：以模型分类卡片展示实时健康状态——平均延迟、吞吐量（tokens/s）、成功率（含降级计数）、调用量、Token 消耗（输入/输出）、错误分布（429限流/超时/连接失败/上游5xx/额度耗尽）与综合健康评级（信号格图标：健康绿/注意黄/异常红/无流量灰，评级规则=成功率与延迟双阈值）；点击卡片展开该模型全部启用渠道映射明细（渠道状态徽章、独立信号格、实际模型、配额已用/剩余、延迟、吞吐、调用量、Key 存活数）。数据接口 GET /admin/cmspro/aiproxy/api/stats/dashboard?window=1h|24h|7d|today（默认 24h，非法值回退），渠道行评级硬件状态优先（停用→灰、熔断/禁用→红、限流冷却→黄）；页面支持 30 秒自动轮询刷新（可关）与手动刷新，刷新保留展开状态。渠道健康评级复用信号格体系，停用渠道显示 idle 灰格不参与流量评级 |
| 3.8.1 | 2026-08-16 | 修复渠道启用与模型映射的循环依赖死锁：渠道启用校验要求 `models` 非空，但该字段无后台填充途径（渠道表单不提交），而映射表单/搜索栏仅加载 `status=1` 的启用渠道——新渠道无法加映射、也无法启用，形成死锁。现「未配置模型」判定放宽为 `models` 为空**且**映射数为 0：① 渠道存在任意映射即视为已绑定模型，允许启用（运行时 Ability 路由未命中自动走映射路由）；② 新增映射的渠道下拉显示全部状态渠道并附加状态标注（如「（未配置模型）」「（已停用）」）；③ 映射列表搜索栏渠道下拉同步取消启用状态过滤 |
| 3.8.2 | 2026-08-16 | 渠道「可用模型」弹窗上下文能力改为可编辑小文本框：已映射模型的上下文/最大输出渲染为小文本框 + 保存按钮，初始值取自映射 parameter_rules，可手工设置；点击「测试上限」后探测值填入文本框（未探测到的项保留已填值），用户可调整后点「保存」写入映射 parameter_rules（先读取既有规则合并回写，清空文本框视为移除对应配置项，取代原探测后自动保存）；未映射模型探测后点击「映射」创建映射时自动带入文本框当前值 |
| 3.8.3 | 2026-08-16 | 请求级限流响应头对齐 OpenAI 标准：原自造头 `X-RateLimit-Limit`/`X-RateLimit-Remaining`（IETF 草案风格）改为官方头 `x-ratelimit-limit-requests`/`x-ratelimit-remaining-requests`，并新增 `x-ratelimit-reset-requests`（窗口重置剩余秒数，如 `59s`）；429 响应保留 `Retry-After` 且 reset 与其一致。官方 SDK（openai-python/openai-node）依赖这些头做 429 自动退避重试。系统仅做请求级（RPM）限流，Token 级（TPM）头不返回，避免虚假配额信息 |
| 3.8.4 | 2026-08-16 | 修复渠道创建/更新接口空字段触发 500（SQLSTATE[23000] upstream_protocol cannot be null）：根因为 Laravel ConvertEmptyStringsToNull 中间件把空字符串转为 null 后，Eloquent 显式向 NOT NULL 列（仅设 default）写入 null 绕过默认值。渠道服务层（create/update）新增必填验证与空值规范化：① 名称/供应商/API地址缺失返回 40001 友好提示（如「供应商不能为空」），不再触发数据库异常；② 上游协议留空（「跟随供应商」）按供应商自动推断写入（gemini→gemini、anthropic→anthropic、其余→openai_compatible），与运行时 ProtocolResolver 逻辑一致；③ tag/remark null 回落空字符串，数值/枚举空值回落库默认。测试基类表结构同步补齐协议扩展列 |
| 3.8.5 | 2026-08-16 | 新增 429 降级链递增退避：sensenova 等上游短时过载（429 + 过载响应体，秒级~十秒级自愈）时，原降级链零退避（渠道间仅约 0.8s）会在 5 秒内打穿全部候选渠道，把上游短抖动放大为「所有渠道均不可用」终态失败（实测 24h 成功量 151 次远未触达组配额、Key 全存活，8 分钟后上游自愈）。现 429 rate_limit 降级采用挂起递增退避：确定要向下一可用渠道发请求前按连续 429 次数线性递增等待（1s/2s/3s...封顶 5s），后续渠道全部冷却/无 Key 时不空等；无 429 降级时零等待，正常请求不受影响 |
| 3.8.6 | 2026-08-16 | 修复多 Key 渠道密钥被意外清空（实测渠道 117）：任意一次不携带 keys 字段的渠道更新（或 keys=null）会触发 syncChannelKeys 按「主表 api_key 换行分割」同步，而多 Key 渠道主表 api_key 恒为空 → 得到空列表 → 差量删除全部现有 Key。现多 Key 渠道更新未携带 keys 且主表 api_key 为空时跳过同步（保留现有 Key）；显式 keys=[] 仍为合法清空；主表 api_key 非空时保留原分割逻辑（兼容单Key→多Key 切换与 channel_keys 空表兜底）。同版本修复测试对话页密钥填充 [object Object]：渠道详情返回的 keys 为 {key, remark} 对象数组，测试页直接取 ch.keys[0] 填充导致，现取 keys[0].key（兼容旧字符串数据） |
| 3.8.7 | 2026-08-16 | 新增免 Key 渠道支持（实测渠道 116 Kilo）：部分上游（如 Kilo 免费 gateway）按 IP 认证无需 API Key，此前 ProxyService 预检 getEnabledKeyCount 把「单 Key 模式 api_key 为空」判为 0 可用 Key 直接跳过渠道，最终报「所有渠道均不可用: 渠道没有可用的API密钥」——而 BaseAdapter 层本就支持空 Key（不附加 Authorization 头）。现单 Key 模式 api_key 为空视为免 Key 渠道（1 个匿名槽位）：预检放行、getNextEnabledKey 返回空 Key 无错误、请求不带鉴权头正常发出，健康因子也不再因此判 0（僵尸渠道）。多 Key 渠道 keys 全空/全禁用仍判 0 可用（配置错误语义不变） |
| 3.9.0 | 2026-08-16 | 新增渠道动态优先级（设置页「动态优先级」开关，默认关闭）：每小时按近 1 小时使用情况自动调整渠道 priority——成功率 <90% 或均耗时 >15s 视为表现差降 2（下限 base-30），成功率 ≥98% 且均耗时 ≤8s 视为表现好升 1（回升至基线为止，降快升慢让故障渠道尽快让位）；新增 base_priority 基线字段锚定手工配置（渠道创建/手工编辑优先级时同步更新，存量渠道迁移回填），保证慢渠道恢复后能逐轮升回原位、人工配置始终是调整锚点；窗口内样本 <5 不调整，窗口外日志不统计；调整后自动同步 Ability 路由表。统计口径：logs 表 status IN (1,2) 计成功（2=降级成功） |
| 3.10.0 | 2026-08-16 | 新增 Cline 供应商支持（provider=cline，默认地址 https://api.cline.bot/api/v1）：Cline API 基于 OpenAI 兼容协议但存在三点差异——① 对话与模型列表请求必须携带产品标识头（X-CLIENT-TYPE: cline-sdk 等），否则受限模型（如 deepseek/deepseek-v4-flash）返回 403「only available via Cline product surfaces」（实测复现：裸调 403、带头 200）；② 无标准 /models 端点（404），模型列表在 /ai/cline/recommended-models（recommended/free/clinePass 分组结构）；③ 非流式响应外层包 {"data":{...}}。新增 ClineAdapter（继承 OpenAICompatibleAdapter）：自动附加产品标识头（版本号可经渠道自定义 Header 覆盖）、解包非流式 data 外层、解析分组模型列表（分组名写入 type 字段区分免费/付费）；provider=cline 强制分发 ClineAdapter（显式 upstream_protocol 不覆盖）。同时修复通用缺陷：BaseAdapter::createClient 此前未应用渠道 headers_config（表单字段存在但实际请求不生效），现请求头合并顺序为基础头 < extraHeaders() < 渠道自定义 Header（所有适配器生效）。流式响应为标准 OpenAI 格式无需适配（含 delta.reasoning 思考流与末尾 usage）。测试：ClineAdapterTest 11 用例（分发优先级、标识头、Header 覆盖、data 解包、分组解析、脏数据、端到端分发），全量 125 测试/417 断言通过；真实渠道 118 端到端验证 deepseek/deepseek-v4-flash 对话成功 |
| 3.11.0 | 2026-08-16 | ① 接口测试页支持 Cline 协议：测试页（testChat/testConnection）为独立调试链路，此前协议枚举仅 openai/gemini/anthropic 且手工构造请求不走 Adapter 体系，选 Cline 渠道对话仍 403、获取模型仍 404。现协议下拉新增 Cline 选项，三处支持：对话请求附加产品标识头（复用 ClineAdapter::PRODUCT_HEADERS 公共常量，与主链路同源不漂移）、模型列表改走 /ai/cline/recommended-models 端点、响应解析支持 recommended/free/clinePass/clineCloud 分组结构。② 渠道列表新增「额度」列（策略列右侧）：显示该渠道已配置的额度条数（quotas_count），点击数量弹层展示额度明细（具体模型、额度类型徽章、上限/已用/剩余、使用率进度条、重置规则说明），复用额度列表接口按 channel_id 过滤。测试：ClineAdapterTest 增 3 用例（测试页标识头/端点/分组解析）、新增 ChannelQuotaCountTest 2 用例（额度数量统计、按渠道过滤），全量 130 测试/434 断言通过 |
| 3.12.0 | 2026-08-16 | 400 错误纳入降级链（无障碍转移）：此前 shouldFallback 把 400 硬编码为"客户端参数错误不降级、直接返回错误"，对话即中断（实测 tokenrhythm.studio 等中转渠道自身故障即返回 400 Bad Request，参数本身无误；且不同渠道对同一模型参数支持不同，A 渠道 400 的请求 B 渠道可能成功）。对齐 CmsproClineproxy 多账号"尽量切换不中断"策略：删除 shouldFallback 不可降级分支（所有上游错误均可降级），400 与 404 同等处理——跳过同渠道 Key 切换直接降级下一渠道（400 与 Key 无关，同渠道 Key 池共享同一上游入口），不禁用 Key、不熔断渠道（渠道熔断仍由连续失败计数决定）。全局尝试预算（max_total_attempts）与降级渠道上限（max_fallback_channels）兜底：若真是客户端参数错误，试完候选渠道后仍返回错误，浪费可控。测试：新增 BadRequestFallbackTest 2 用例，全量 132 测试/439 断言通过 |
| 3.12.1 | 2026-08-16 | 修复新建渠道 Key 被禁用落库导致映射测试 401：syncChannelKeys 此前让新增 Key 继承渠道生命周期状态（$channel->status == 1 ? 1 : 0），而新建渠道初始 status=2（未配置模型），按「新建渠道→配置Key→添加映射→启用」流程操作时 Key 全部以 status=0 禁用落库；渠道启用前点「映射」测试，getNextEnabledKey 取不到可用 Key，getApiKey 返回空串，以空 Bearer 请求上游报 401 Invalid token（实测渠道 120：两个 Key reason/disabled_time/last_used 全空但 status=0，测试页手填同 Key 却成功）。修复：新增 Key（单 Key 与多 Key 两处）默认 status=1——Key 的 status 表达 Key 自身健康度（运行期由限流/quota 机制禁用/恢复），不继承渠道生命周期状态，渠道级调度控制由渠道状态与熔断器负责；已存在 Key 的运行状态差量保留不受影响。数据修复：恢复全库 status=0 且 disabled_reason 为空的受害 Key（自动禁用必写 reason，reason 为空即本 bug 受害者），共渠道 120 两个 Key。端到端验证：渠道 120 映射测试连接成功并获取 3 个模型（gpt-5.5/gpt-5.6-sol/gpt-5.6-terra）。测试：新增 NewKeyDefaultStatusTest 3 用例（未启用渠道多Key/单Key默认启用、已存在Key保留运行状态），全量 135 测试/447 断言通过 |
| 3.12.2 | 2026-08-16 | 用户密钥申请权限语义收紧：「允许申请用户组」未勾选任何组时由"不限制（全员可申请）"改为"全员不可申请"，未配置组或用户组不在允许列表内的申请均返回 50004（提示文案区分两种场景）；密钥列表接口（GET /api/user/cmspro/aiproxy/keys）data 附加 can_create 标志（true/false），用户端密钥页据此显隐「申请密钥」按钮——无权限时按钮隐藏、空列表提示"你所在的用户组暂无申请权限"（已有密钥的查看/启停/删除不受影响，仅创建受限）；设置页与文档同步更新文案。测试：UserKeyGroupTest 新增 3 用例（未配置组拒绝、can_create 三态），全量 138 测试/456 断言通过 |
| 3.12.3 | 2026-08-16 | 修复无 Key 兜底路径同优先级渠道死顺序导致流量集中（实测 glm-5.2：日志流量全在渠道 117/122，34-42 九个渠道零流量）：无 API Key 请求（管理后台接口测试页发起）group=default 在 Ability 表无记录，getChannel 返回 null 后走 resolveMappings 兜底，而分类下 11 个渠道映射 priority 全部为 0，ORDER BY priority DESC 同值时按固定顺序返回（ID 反序），降级链始终从 122/117 开始且它们成功率高，后排渠道永远不被触达（max_fallback_channels=20 预算充足非截断问题）。修复：resolveMappings 两个分支（分类映射/渠道模型匹配）查询后新增 shuffleSamePriority——按 priority 分组、层级间保持降序、组内随机打散，同级渠道均匀分摊流量（带 Key 的 Ability 路由本就健康加权随机不受影响）。测试：新增 ResolveMappingsShuffleTest 3 用例（分类同级首渠道打散、优先级层级顺序保持、渠道模型分支打散），全量 141 测试/599 断言通过 |
| 3.13.0 | 2026-08-16 | 额度规则完整性修复（无感切换，已有配置无需变更自动生效）：核查发现额度页三类规则仅部分接入执行链路——requests 完整（预检+消费）、tokens 半应用（仅成功后消费扣减、无预检拦截，额度耗尽后请求仍放行仅静默不扣）、rpm 完全未应用（整条代理链路对 quota 表零次 rpm 检查/消费调用，实际限速依赖全局 channel_min_interval 手工折算，与额度页配置脱节）。修复三处：① ProxyService 渠道预检由仅 requests 扩展为 requests+tokens 双类型循环，tokens 超限同样跳过渠道降级下一渠道（语义与 requests 一致）；② ChannelKeyService::acquireChannelSlot 新增 resolveChannelGate——优先读额度页 rpm 记录按 60/rpm 折算最小请求间隔（模型级记录优先、闸门为渠道+模型维度独立 key，渠道级记录次之），与全局 channel_min_interval 取更严格者（间隔更大），quota_limit<=0 视为不限速，查询/缓存异常降级为不限速，调用点传入 actual_model；③ 密钥级额度对称补齐：ApiKeyQuotaService 新增 acquireRpmSlot（密钥级 rpm 记录同样按 60/rpm 互斥窗口限频），ProxyService 入口处单次抢占（避免渠道降级重试重复计数）超频返回 429 rate_limited，密钥预检由仅 requests 扩展为 requests+tokens。上线影响评估：生产库 tokens 记录 9 条全部未耗尽（预检零误伤）、rpm 记录 9 条为渠道 34-42 的 rpm=5（修复后按 12 秒闸门真正生效，正是配置本意）、密钥级额度表无记录（零影响）。测试：新增 QuotaEnforcementTest 10 用例（渠道 tokens 耗尽跳过/未耗尽放行/全耗尽 503、渠道级 rpm 折算闸门、模型级 rpm 优先、无记录不限速、limit=0 不限速、密钥 tokens 429、密钥 rpm 限频、密钥无记录不受影响），全量 151 测试/622 断言通过 |
| 3.13.1 | 2026-08-18 | 修复额度页 tokens/rpm 记录「已使用/剩余额度」恒不更新（用户实测报告）。根因有二：① QuotaService::consumeQuota 的条件原子更新 quota_used+amount<=quota_limit 意在防超卖，但 tokens 语义下生产实测（渠道 34-42 配置 limit=2000 的 1 分钟滚动窗口，单次 glm-5.2 请求实际用量 2.6万~29.7万 tokens）条件永不满足，记账被吞、used 恒 0（update_time 因 maybeResetQuota 窗口归零仍在跳动，极具迷惑性）；② rpm 类型此前无任何消费调用，闸门放行不计次，rpm 记录 used 恒 0。修复：① consumeQuota 改为无条件原子递增如实记账（成功调用的用量是既成事实，超限也累计；是否放行的拦截职责在 checkQuota 预检，记账与拦截职责分离），remaining 二次同步 max(0,...) 防负数；② ChannelKeyService::acquireChannelSlot 过闸后对命中的 rpm 记录（模型级命中记模型级、渠道级命中记渠道级）consumeQuota('rpm') 计数，ApiKeyQuotaService::acquireRpmSlot 过闸后同样计数，窗口归零由 maybeResetQuota 按记录的重置规则处理；③ 确认并固化并行语义：同渠道同作用域 tokens 与 rpm 两条记录并行生效、独立记账（tokens 走预检+消费、rpm 走闸门+过闸计数，互不干扰）。测试：QuotaEnforcementTest 新增 5 用例（单次超上限如实记账、渠道 rpm 过闸递增、模型级计数不污染渠道级、密钥 rpm 过闸递增、同作用域并行独立执行），全量 156 测试/638 断言通过 |
| 3.13.2 | 2026-08-16 | GeminiAdapter 新增 SSE keep-alive 心跳（每 15 秒）：此前 OpenAICompatibleAdapter 与 AnthropicAdapter 已有该机制，Gemini 流式通道缺失，上游长时间思考（如深度推理）时 Nginx fastcgi_read_timeout（默认 300s）到期断开连接，客户端收到截断的 SSE 流报 Transport error: error decoding response body。补齐后三个适配器行为一致，长思考场景连接保持活跃 |
| 3.14.0 | 2026-08-19 | ① 新增供应商级（IP级）限流协同冷却（实测 sensenova token.sensenova.cn 免费平台：9 个日日新渠道共 272 次 429、单渠道失败率 30-50%，且降级链中不同账号渠道在数秒内连环 429——上游按出口 IP 限流，账号无关）。根因：渠道级冷却（rate_limited_until）只冷却单个渠道，降级链会继续撞同 api_base 的其他渠道，每个渠道独立 60 秒冷却但 9 渠道轮换持续打上游。修复：CircuitBreakerService 新增供应商级方法（recordVendor429/markVendorRateLimited/isVendorRateLimited，Cache 按 api_base host 维度存储）——60 秒窗口内同供应商 ≥2 个不同渠道 429 即判定供应商级限流，该供应商全部渠道统一冷却（同渠道重复 429 渠道去重只计一次；仅 1 个渠道 429 视为账号级限流不误伤多 org 供应商）；ProxyService 降级循环新增供应商级冷却检查（跳过不占尝试预算）；429 冷却时长补齐遵循上游 Retry-After 头；跨供应商退避豁免：429 来源与下一渠道不同供应商时跳过退避等待立即请求，同供应商保持递增退避。② 新增会话亲和（粘性）调度（对全部渠道通用）：同一会话（指纹=客户端身份 API Key ID/IP + 首条非 system 消息，多轮对话历史前缀稳定）始终路由到同一渠道，对上游等效"单用户单会话低频请求"从源头避免触发 IP 级限流（宝塔面板等单会话低频客户端可顺利使用的原因）；新会话自动分配当前活跃会话最少的渠道分散流量；粘住渠道失败降级成功后无感切换到实际成功渠道。绑定与计数存 Cache 运行态（TTL 默认 60 分钟滑动续期，设置页「会话粘性调度」开关与「会话粘性时长」可配置）。测试：新增 VendorRateLimitTest 8 用例与 SessionAffinityTest 9 用例（指纹多轮稳定、最少会话分配、粘住提位、绑定失效重分配、rebind 迁移/幂等、集成粘住与分散、关闭开关回归优先级），全量 178 测试/700 断言通过 |
| 3.14.1 | 2026-08-19 | 修复客户端频繁报 `Stream error: SSE stream error: Transport error: error decoding response body (4028)`（对比宝塔面板内置 AI 代码定位的三层防护缺失）：① 流内 error 抛异常——三个 Adapter（OpenAI/Gemini/Anthropic）识别流中携带的 error 载荷（模型下线、内容审核、余额不足等 200 状态错误流）改为抛异常走降级链换渠道，错误为流首事件时在 rewind() 阶段拦截（此前静默跳过导致空流透传，魔搭社区空流率 88% 的主因）；Anthropic 协议 error 事件检测前置到 messageStart 输出之前；② 空流检测（对齐宝塔"API 无任何返回抛异常"）——流结束无任何有效内容（text/thinking/tool_call 均无）时 Adapter 层与 ProxyService 层双重抛异常触发降级，工具调用流（tool_calls/functionCall/tool_use）是有效输出不误伤，此前空流被记录为成功日志（status=1）；③ 续接收尾重构——finish_reason=length 自动续接时跳过 message_end 输出（不发 finish chunk 和 [DONE]），续接流结束后统一收尾，客户端收到单条连续流（此前续接在 [DONE] 后追加数据形成矛盾流）；同版本修复续接内容累积 data key bug（deltaText 事件 key 为 content 而非 text，恒空导致续接永不触发）；④ 错误 chunk 补全 OpenAI 格式——StreamFormatter 错误输出补全 id/object/created/model/choices 结构（缺失 choices 是严格解析客户端 4028 解码错误主因），无前置 messageStart 时 id/model 空串兜底。测试：新增 StreamErrorHandlingTest 14 用例（流内 error 首事件/中途/消息缺失、Anthropic 协议、完全空流/非 SSE 格式/有 start 无 delta、正常流与工具调用流回归、流内 error/空流触发渠道降级、续接参数、错误 chunk 结构与兜底），应用全量 192 测试/751 断言通过 |
| 3.14.2 | 2026-08-19 | 渠道失败策略与后台体验优化（日志实测诊断：新版本后 18 个失败请求 17 个降级成功用户已拿到回复，但存在三类浪费/误显问题）。核心三项：① connect_error 连接失败标记渠道 300 秒冷却（复用限流冷却字段）——连接拒绝/超时短期无法自愈，不冷却导致每个新请求都重复撞同一渠道浪费尝试预算与连接等待时间（实测 AMD 渠道 6 连 Connection refused 每次都被重新选中）；② 5xx 服务端错误跳过 Key 切换直接降级渠道——故障在上游服务本身与 Key 无关，切 Key 重试必然同样失败、快速烧光尝试预算（实测基元律动 503 连切 4 个 Key 耗尽预算导致唯一彻底失败）；③ 调用日志失败记录附加最终结局 final_outcome（同一 request_id 存在 status∈{1,2} 记录即 recovered 中间失败已降级恢复，否则 final_fail 最终失败），批量查询避免 N+1，日志页状态列与详情弹窗展示「已降级恢复/最终失败」徽章，区分中间失败与最终失败。同批后台优化：④ 额度列表多 Key 渠道的上限/已用/剩余/百分比四列渲染为「N 个 Key」徽章，点击弹层展示各 Key 独立用量明细（列表接口返回 keys_usage，统计口径与 Key 使用明细一致：仅成功调用、自上次重置起），Key 使用明细占比基准由 quota_used 修正为 quota_limit 并补充 used/remaining/quota_limit 字段；⑤ 渠道管理体验——列表新增渠道名称搜索，复制渠道时可选是否一并复制额度配置（已使用量归零仅复制配置），上下文探测失败时恢复行内原内容并以摘要气泡提示，测试对话弹窗开启最大化按钮；⑥ 统计大屏由卡片布局重构为表格布局（信息密度提升，行展开查看渠道明细），新增模型分组过滤下拉（dashboard 接口支持 group_id 参数）；⑦ 接口测试页默认填充系统配置中的 API 密钥。测试：新增 ChannelFailurePolicyTest 3 用例（连接失败冷却与后续跳过、5xx 不切 Key 直接降级、失败日志最终结局），QuotaKeyUsageTest/QuotaEnforcementTest/SessionAffinityTest 适配调整，全量 196 测试/769 断言通过 |
| 3.15.0 | 2026-10-19 | 接口测试页新增「推理强度」下拉（关闭（默认）/低/中/高），选中后随对话请求下发 `reasoning_effort`（`low`/`medium`/`high`，OpenAI 与 Cline 协议生效，Gemini/Anthropic 不适用），用于请求上游思考摘要、验证思考过程输出；选「关闭」时不携带该字段，请求行为不变。后端 `SettingsController::testChat` 校验参数并仅在非空时下发；测试增至 232 用例、907 断言 |
| 3.17.0 | 2026-11-20 | 接口测试页新增「探测上下文上限」按钮（POST `/api/settings/probe-context`，SSE 实时进度）：① 优先读取上游 `/models` 元信息（`context_length`/`max_input_tokens`/`context_window`/Gemini `inputTokenLimit` 等）作为二分上界初值，缺失时按 128K；② 二分构造干草堆长文本并在中部埋入唯一随机编码（needle），同时识别硬超限（4xx 命中上下文错误关键词）与静默截断（2xx 但回复丢失编码），收敛精度 1K、最多 14 次请求；③ 用上游 `usage.prompt_tokens` 校准本地 token 估算系数，降低中英文分词差异导致的规模偏差；④ 输出实测安全输入上限、首个不可用点与网关建议值 `guard_limit = 安全输入上限 - 预留输出(4096) - 安全余量(≥128K 模型 8192，其余 2048)`；⑤ 鉴权/路径/限流等非上下文错误立即中止并展示上游原始错误，探测仅后台手动触发、不进入线上链路。探测逻辑封装于 `Services/ContextProbeService`，测试：新增 `ContextProbeServiceTest` 16 用例（token 估算、干草堆规模与 needle 居中、needle 格式、ok/truncated/overflow/error 判定、编码改写与 `reasoning_content` 兜底、OpenAI 与 Gemini 元信息解析、guard_limit、三协议请求构造）；⑥ 结果卡片按「K/M = 原始数值」双写输入上下文与最大输出（最大输出取自元信息，缺失时提示人工填写）；⑦ 判定鲁棒性：单次输出上限 512 token（避免思考 token 占满导致空回复）、失败日志展示模型回复片段，便于区分静默截断与模型未按指令回显 |

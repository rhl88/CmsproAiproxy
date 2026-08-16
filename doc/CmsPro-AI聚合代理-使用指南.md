# CmsPro-AI聚合代理-使用指南

> 版本：1.0.0 | 更新日期：2026-08-13
> 应用版本：3.0.4 | 应用 ID：cmspro.aiproxy

---

## 一、环境要求

| 项目 | 要求 |
|------|------|
| 系统 | CmsPro v5.0.0+ |
| PHP | >= 8.3 |
| 数据库 | MySQL（`app_cmspro_aiproxy_*` 业务表） |
| 依赖应用 | 无 |

---

## 二、安装

### 2.1 安装步骤

1. 通过 CmsPro 后台「应用市场」安装 AI 模型聚合代理应用。
2. 安装后手动启用。
3. 安装过程自动执行全部数据库迁移。

### 2.2 代理设置

在 CmsPro 后台「AI代理 → 代理设置」中配置：

| 配置项 | 类型 | 默认值 | 说明 |
|--------|------|--------|------|
| 代理 API 密钥 | password | 空 | 客户端调用代理 API 时的认证密钥（留空则不验证） |
| 全局超时时间 | number | 60 | 请求外部 API 的超时时间（秒，范围 1-300） |
| 最大降级渠道数 | number | 3 | 请求失败时最多尝试的备用渠道数量 |
| 日志保留天数 | number | 30 | 超过保留天数的日志自动清理 |
| 启用统计记录 | switch | 开启 | 是否记录请求日志和统计数据 |
| SSL 证书校验 | select | 开启 | 生产环境必须开启；本地开发遇证书问题可临时关闭 |
| 允许用户自助申请密钥 | switch | 关闭 | 开启后用户端登录用户可自助申请和管理 API 密钥（开启后下方才显示「允许申请用户组」「用户最大密钥数」两项） |
| 允许申请用户组 | checkbox | 空 | 勾选后仅所选用户组的用户可申请密钥；不勾选任何组时所有用户均不可申请 |
| 用户最大密钥数 | number | 5 | 每个用户最多可创建的密钥数量（范围 1-100） |

### 2.3 安装后检查

- 后台出现「AI聚合代理」菜单（含分类管理/渠道管理/模型映射/密钥管理/分组管理/调用日志/数据统计/额度管理/代理设置/用户密钥/接口测试 11 个子菜单）。
- 用户中心出现「AI聚合代理」菜单（密钥管理）。

---

## 三、功能验证

### 3.1 后台验证

| 验证项 | 操作 | 预期结果 |
|--------|------|----------|
| 分类管理 | AI聚合代理 → 分类管理 | 分类增删改查（text/vision/video/audio/multimodal），支持勾选后批量删除（级联删除关联映射） |
| 渠道管理 | AI聚合代理 → 渠道管理 | 渠道增删改查、测试连接、模型发现 |
| 模型映射 | AI聚合代理 → 模型映射 | 模型映射管理（分类别名 → 渠道模型） |
| 密钥管理 | AI聚合代理 → 密钥管理 | API 密钥增删改查、额度配置 |
| 分组管理 | AI聚合代理 → 分组管理 | 渠道/密钥分组管理 |
| 调用日志 | AI聚合代理 → 调用日志 | 查看请求日志 |
| 数据统计 | AI聚合代理 → 数据统计 | 按渠道/模型/密钥维度统计 |
| 额度管理 | AI聚合代理 → 额度管理 | 渠道额度配置（4 种重置规则） |
| 用户密钥 | AI聚合代理 → 用户密钥 | 管理用户自助申请的密钥 |
| 接口测试 | AI聚合代理 → 接口测试 | 可视化测试代理接口 |

### 3.2 代理 API 验证

代理 API 支持三种入站协议：

**OpenAI Compatible 入口（`/api/v1`）：**

```bash
curl -X POST http://your-site.com/api/v1/chat/completions \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -d '{
    "model": "text-v1",
    "messages": [{"role": "user", "content": "Hello"}]
  }'
```

**Gemini 入口（`/api/gemini/v1beta`）：**

```bash
curl -X POST "http://your-site.com/api/gemini/v1beta/models/gemini-pro:generateContent" \
  -H "Content-Type: application/json" \
  -H "x-goog-api-key: YOUR_API_KEY" \
  -d '{"contents": [{"parts": [{"text": "Hello"}]}]}'
```

**Anthropic 入口（`/api/anthropic/v1`）：**

```bash
curl -X POST http://your-site.com/api/anthropic/v1/messages \
  -H "Content-Type: application/json" \
  -H "x-api-key: YOUR_API_KEY" \
  -H "anthropic-version: 2023-06-01" \
  -d '{"model": "claude-3", "max_tokens": 100, "messages": [{"role": "user", "content": "Hello"}]}'
```

### 3.3 用户端验证

| 验证项 | 操作 | 预期结果 |
|--------|------|----------|
| 密钥管理 | 用户中心 → AI聚合代理 → 密钥管理 | 用户自助创建/管理 API 密钥 |

---

## 四、卸载验证

1. 在 CmsPro 后台「应用管理」卸载本应用。
2. 卸载过程自动回滚全部 `app_cmspro_aiproxy_*` 业务表并清空缓存。
3. 卸载后检查：
   - 后台「AI聚合代理」菜单消失。
   - 代理 API 不可访问。

> **注意**：卸载会删除全部渠道、密钥、日志、统计等数据，请提前备份。

---

## 五、目录结构

```
app/Apps/CmsproAiproxy/
├── Adapters/                  # 上游协议适配器（Anthropic/Gemini/OpenAICompatible）
├── Config/aiproxy.php         # 应用配置
├── Contracts/                 # 协议接口定义
├── Controllers/
│   ├── Admin/                 # 后台管理控制器
│   ├── Proxy/                 # 代理 API 控制器
│   └── User/                  # 用户端控制器
├── InboundProtocols/          # 入站协议解析
├── Migrations/                # 数据库迁移文件
├── Models/                    # Eloquent 模型
├── OutboundProtocols/         # 出站协议
├── Routes/                    # admin/admin_api/proxy/user/user_api
├── Services/                  # 业务服务层（16 个服务类）
├── Support/Canonical/         # 标准请求/响应/流事件
├── Views/                     # Admin/ 与 User/ 模板
├── Install.php                # 安装/卸载/升级
├── ServiceProvider.php        # 服务提供者
└── manifest.json              # 应用清单
```

---

## 六、常见问题

### 6.1 调用代理 API 返回 401？

确认已配置代理 API 密钥，并在请求头携带正确的 `Authorization: Bearer {key}`（OpenAI 入口）或对应协议的认证头。

### 6.2 模型调用失败？

1. 确认渠道已配置并启用。
2. 确认模型映射已配置（分类别名 → 渠道模型）。
3. 在「渠道管理」中测试连接验证渠道可用性。
4. 检查渠道是否被熔断禁用（连续失败自动禁用）。

### 6.3 提示「额度不足」？

渠道或 API 密钥配置了额度（Token/请求次数/RPM），额度用尽后自动降级到备用渠道或返回错误。可在「额度管理」中调整。

### 6.4 如何实现优先级降级？

配置多个渠道并设置优先级，主渠道额度用尽或故障时自动切换到备用渠道（最大降级渠道数可配置）。

### 6.5 用户无法自助申请密钥？

需在「代理设置」中开启「允许用户自助申请密钥」开关，该开关同时控制用户端菜单显隐。

### 6.6 多 Key 渠道一轮对话就把所有 Key 触发 429 限流？

上游供应商通常按 Key 独立限流（如每 Key 每 2 秒最多 1 次请求，瞬时突发上限约 5 QPS）。若客户端（如 AI Agent 连续对话）请求频率过高，轮询会把每个 Key 的复用间隔压到限流窗口内，导致连环 429。处理方式：

1. 在「代理设置」中将「Key复用最小间隔」调整为上游的单 Key 限流周期（如 2 秒），调度器会优先选择已冷却的 Key，全部冷却时短暂等待而非盲打。
2. Key 数量越多可持续吞吐越高（N 个 Key × 间隔 S 秒 ≈ N/S QPS），必要时为渠道补充更多 Key。
3. 仍出现 429 时系统会按上游 `Retry-After` 响应头（无头时 60 秒）临时禁用对应 Key 并切换下一个可用 Key。

---

## 七、版本历史

| 版本 | 日期 | 变更内容 |
|------|------|----------|
| 3.12.3 | 2026-08-16 | 修复无 Key 兜底路径（resolveMappings）同优先级映射死顺序导致流量集中：同级渠道（如 glm-5.2 分类下 11 个 priority=0 渠道）随机打散分摊流量，优先级层级间顺序保持不变 |
| 3.12.2 | 2026-08-16 | 「允许申请用户组」语义收紧：未勾选任何组时全员不可申请（原为不限制）；用户组不在允许列表内的用户申请返回 50004；密钥列表接口返回 can_create 标志，用户端密钥页无权限时隐藏「申请密钥」按钮 |
| 3.3.0 | 2026-08-15 | 代理设置「用户端密钥管理」新增「允许申请用户组」，勾选后仅所选用户组的用户可申请密钥；「允许申请用户组」「用户最大密钥数」随「允许用户自助申请密钥」开关联动显隐 |
| 3.2.0 | 2026-08-15 | 新增 Key 级最小复用间隔节流调度（channel_keys.last_used_at），429 禁用遵循上游 Retry-After 头，代理设置新增「Key复用最小间隔」配置项 |
| 3.0.4 | 2026-08-13 | AI聚合代理（基础版本） |

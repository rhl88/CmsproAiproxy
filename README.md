# AI聚合代理 应用文档

> 应用ID：`cmspro.aiproxy` | 文档版本：1.0.0 | 应用版本：3.8.2 | 依赖：PHP ≥ 8.3, CmsPro ≥ 5.0.0

- 官方地址：https://www.cmspro.cn/apps/cmspro.aiproxy
- 本应用是 CMSPRO AI 网关类应用，基于 CMSPRO 运行，请先安装 [CMSPRO](https://www.cmspro.cn/help/2)

## 1. 应用概述

AI 模型聚合代理，对接多家上游供应商，对外提供统一网关：

- **多协议接入**：入站支持 OpenAI Chat Completions、Anthropic Messages、Gemini GenerateContent，出站支持 OpenAI 兼容、Anthropic、Gemini 协议，任意组合互转
- **渠道路由**：分类（模型别名）→ 分组 → 渠道三级路由，支持优先级/权重调度与候选渠道降级
- **多 Key 池**：渠道级密钥池轮询，单渠道最多禁 1 Key 即触发冷却降级，避免 Key 团灭
- **稳定性保障**：熔断器、渠道停用（业务性退出调度）、健康检查自动恢复、请求级限流（429 + Retry-After）
- **配额与统计**：API Key 配额（按日/月/总量重置）、调用日志结构化字段、成功率与渠道级统计
- **用户密钥中心**：前台用户自助创建/管理个人密钥，绑定分组

## 2. 目录结构

```
CmsproAiproxy/
├── Adapters/                 # 协议适配器（OpenAI兼容/Anthropic/Gemini）
├── Config/aiproxy.php        # 应用配置（调度、熔断、限流、调试日志等）
├── Contracts/                # 接口约定（入站/出站协议、传输层）
├── Controllers/
│   ├── Admin/                # 后台管理（分类/渠道/映射/密钥/分组/日志/统计/设置等）
│   ├── Proxy/                # 代理入口（OpenAI/Anthropic/Gemini 三协议）
│   └── User/                 # 前台用户密钥中心
├── InboundProtocols/         # 入站协议解析器
├── OutboundProtocols/        # 出站协议构造器
├── Middleware/               # 请求限流中间件
├── Migrations/               # 数据库迁移（表前缀 app_cmspro_aiproxy_）
├── Models/                   # Eloquent 模型
├── Services/                 # 业务服务（代理/路由/熔断/健康检查/配额/统计等）
├── Support/Canonical/        # 跨协议规范化层（请求/响应/SSE 流事件）
├── Tests/                    # 测试（Feature 功能测试 + stress 压测脚本）
├── Views/                    # 视图（Admin 后台 + User 前台，Layui）
├── doc/                      # 应用文档
├── Routes/                   # 路由（admin/admin_api/user/user_api/proxy）
├── Install.php               # 安装器
├── ServiceProvider.php       # 服务提供者
└── manifest.json             # 应用清单
```

## 3. 应用文档

| 文档 | 说明 |
|------|------|
| [doc/CmsPro-AI模型聚合代理应用文档.md](doc/CmsPro-AI模型聚合代理应用文档.md) | 架构设计、数据模型、路由与调度机制 |
| [doc/CmsPro-AI聚合代理-使用指南.md](doc/CmsPro-AI聚合代理-使用指南.md) | 安装配置、后台操作、接入方法 |
| [doc/CmsPro-AI聚合代理-扩展指南.md](doc/CmsPro-AI聚合代理-扩展指南.md) | 二次开发扩展点（新协议、新调度策略） |
| [doc/CmsPro-AI聚合代理-技术分析报告.md](doc/CmsPro-AI聚合代理-技术分析报告.md) | 全面技术分析与评估 |

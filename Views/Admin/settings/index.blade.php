<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>代理设置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { margin: 0; background: #f5f5f5; }
        body { padding-bottom: 70px; }
        .layui-card { border-radius: 6px; }
        .layui-card-body { padding: 20px 24px 10px; }
        .layui-form-label { white-space: nowrap; }
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        /* 保存设置：固定页面底部，每个 Tab 滚动时都可见 */
        .bottom-bar { position: fixed; left: 0; right: 0; bottom: 0; height: 52px; background: #fff; border-top: 1px solid #e6e6e6; z-index: 999; text-align: right; }
        .bottom-bar .button-container { display: inline-block; line-height: 52px; padding-right: 24px; }
        /* 后端动态状态（不属于字段描述，可常显） */
        .field-status { color: #5f5f5f; font-size: 12px; line-height: 20px; margin-top: 6px; }
        .field-status.danger { color: #ff5722; }
        /* 接口文档区 */
        .api-fieldset { border: 1px solid #e6e6e6; border-radius: 4px; padding: 15px 20px; margin-bottom: 20px; }
        .api-fieldset legend { font-weight: 600; color: #1e9fff; padding: 0 10px; }
        .api-fieldset p { margin: 8px 0; color: #666; line-height: 1.8; }
        .api-fieldset code { background: #f5f5f5; padding: 2px 6px; border-radius: 3px; color: #c7254e; font-size: 13px; }
        .api-code { background: #1e1e1e; color: #d4d4d4; padding: 15px; border-radius: 4px; overflow-x: auto; font-size: 13px; line-height: 1.6; margin: 10px 0; white-space: pre; font-family: 'Consolas', 'Courier New', monospace; }
        .api-table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px; }
        .api-table th { background: #f5f5f5; padding: 8px 12px; text-align: left; font-weight: 600; border: 1px solid #e6e6e6; }
        .api-table td { padding: 8px 12px; border: 1px solid #e6e6e6; }
    </style>
</head>
<body>
<div class="pear-container" style="padding: 15px;">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="settingsForm">
                <div class="layui-tab layui-tab-brief" lay-filter="settingsTab">
                    <ul class="layui-tab-title">
                        <li class="layui-this">基础设置</li>
                        <li>转发通道</li>
                        <li>用户端</li>
                        <li>接口文档</li>
                    </ul>
                    <div class="layui-tab-content">

                        {{-- 基础设置 --}}
                        <div class="layui-tab-item layui-show">
                            <div class="layui-form-item">
                                <label class="layui-form-label">API密钥<i class="layui-icon layui-icon-tips field-tips" data-tips="客户端调用代理接口时校验的密钥；留空则不校验，任何人可直接调用"></i></label>
                                <div class="layui-input-block">
                                    <input type="text" name="api_key" class="layui-input" placeholder="留空则不验证" autocomplete="off" style="width:400px;">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">全局超时<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：秒。单次上游请求的超时时间，流式请求按首字节与空闲超时计算"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="global_timeout" class="layui-input" min="1" max="600" placeholder="默认60" value="60" style="width:150px;">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">降级渠道数<i class="layui-icon layui-icon-tips field-tips" data-tips="请求失败时最多尝试降级的渠道数量，超出后返回失败"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="max_fallback_channels" class="layui-input" min="1" max="10" placeholder="默认3" value="3" style="width:150px;">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">日志保留<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：天。超过保留天数的调用日志会被自动清理，0 或留空按默认 30 天处理"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="log_retention_days" class="layui-input" min="1" max="365" placeholder="默认30" value="30" style="width:150px;">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">Key间隔<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：秒。多 Key 渠道同一 Key 两次调用的最小间隔；上游限流为每 Key 每 2 秒 1 次时填 2，0 表示不限制"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="key_min_interval" class="layui-input" min="0" max="60" placeholder="默认2" value="2" style="width:150px;">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">最大尝试数<i class="layui-icon layui-icon-tips field-tips" data-tips="单个请求跨渠道 + 跨 Key 的上游尝试总预算，防止 Key 数 × 渠道数造成重试风暴（如 20Key×4渠道最坏 80 次）"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="max_total_attempts" class="layui-input" min="1" max="20" placeholder="默认6" value="6" style="width:150px;">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">耗尽禁用<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：分钟。429 额度耗尽时 Key 停用与渠道冷却的时长，默认 330 分钟（5.5 小时）对齐上游 5 小时滚动窗口"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="quota_disable_minutes" class="layui-input" min="10" max="1440" placeholder="默认330" value="330" style="width:150px;">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">渠道间隔<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：秒。上游按组限流（渠道内全部 Key 共享 RPM）时填写，如组上限 30 RPM 填 2（60/30）；间隔未到时跳过该渠道降级下一渠道，0 表示不限制"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="channel_min_interval" class="layui-input" min="0" max="60" placeholder="默认0" value="0" style="width:150px;">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">请求限流<i class="layui-icon layui-icon-tips field-tips" data-tips="代理接口请求级限流：按客户端密钥（无密钥时按 IP）限制每分钟请求数，超限返回 429，0 表示不限制"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="request_rate_limit" class="layui-input" min="0" max="100000" placeholder="默认200" value="200" style="width:150px;">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">统计记录<i class="layui-icon layui-icon-tips field-tips" data-tips="开启后按请求记录调用统计数据，供看板与统计页展示"></i></label>
                                <div class="layui-input-block">
                                    <input type="checkbox" name="enable_stats" lay-skin="switch" lay-text="启用|关闭" lay-filter="enable_stats">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">SSL校验<i class="layui-icon layui-icon-tips field-tips" data-tips="生产环境必须开启；本地开发遇到 cURL error 60（自签名证书）时可临时关闭"></i></label>
                                <div class="layui-input-block">
                                    <input type="checkbox" name="verify_ssl" lay-skin="switch" lay-text="开启|关闭" lay-filter="verify_ssl">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">调试日志<i class="layui-icon layui-icon-tips field-tips" data-tips="开启后把代理过程日志（截断 max_tokens、降级、限流冷却等 INFO/WARNING）写入系统日志文件；关闭可避免高频日志刷屏。数据库结构化日志与 ERROR 不受影响，排查问题时建议临时开启"></i></label>
                                <div class="layui-input-block">
                                    <input type="checkbox" name="debug_logs" lay-skin="switch" lay-text="开启|关闭" lay-filter="debug_logs">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">动态优先级<i class="layui-icon layui-icon-tips field-tips" data-tips="每小时按近 1 小时成功率与平均耗时自动调整渠道优先级：成功率 &lt; 90% 或均耗时 &gt; 15s 降 2，恢复后逐步升回；调整围绕手工配置的基线（不高于基线、不低于基线 30），手工修改渠道优先级即重置基线"></i></label>
                                <div class="layui-input-block">
                                    <input type="checkbox" name="auto_priority_enabled" lay-skin="switch" lay-text="开启|关闭" lay-filter="auto_priority_enabled">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">会话粘性<i class="layui-icon layui-icon-tips field-tips" data-tips="同一会话（按客户端身份 + 首条消息识别）始终路由到同一渠道，避免上游按 IP 限流；新会话分配到负载最少的渠道，粘住渠道失败时无感降级并切换。适合免费额度平台等按 IP/平台限流的场景"></i></label>
                                <div class="layui-input-block">
                                    <input type="checkbox" name="sticky_session_enabled" lay-skin="switch" lay-text="开启|关闭" lay-filter="sticky_session_enabled">
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">粘性时长<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：分钟。会话空闲超过该时长后释放渠道占用并重新分配，期间每次请求自动续期"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="sticky_session_ttl" class="layui-input" min="1" max="1440" placeholder="默认60" value="60" style="width:150px;">
                                </div>
                            </div>
                        </div>

                        {{-- 转发通道 --}}
                        <div class="layui-tab-item">
                            <div class="layui-form-item">
                                <label class="layui-form-label">转发通道<i class="layui-icon layui-icon-tips field-tips" data-tips="PHP＝本地 PHP 进程直转（默认）；Go＝本地服务 AI 透传扩展承接 SSE 流，不占 php-cgi worker，访问密钥与 PHP 通道相同。需安装并启用「本地服务」应用（cmspro.localservice），切换后把下方 Go 地址发给客户端替换。切换仅改转发路径，渠道调度、配额与调用日志逻辑一致；Gemini/Anthropic 协议上游渠道仍走 PHP 通道入口"></i></label>
                                <div class="layui-input-block">
                                    <input type="checkbox" name="forward_channel" lay-skin="switch" lay-text="Go|PHP" lay-filter="forward_channel">
                                    <div class="field-status danger" id="goChannelLocalserviceTips" style="display:none;">本地服务应用（cmspro.localservice）未安装或未启用，无法开启 Go 通道；请先在「应用」中安装并启用后再操作</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">运行状态<i class="layui-icon layui-icon-tips field-tips" data-tips="SSE 流由 Go 服务承接（goroutine 不占 php-cgi worker），访问密钥与 PHP 通道相同"></i></label>
                                <div class="layui-input-block">
                                    <span id="goServiceStatus" style="font-weight:600;line-height:36px;">--</span>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">接入地址<i class="layui-icon layui-icon-tips field-tips" data-tips="把客户端（OpenAI 兼容工具）的接口地址替换为该端点即可走 Go 通道；Models 端点：把地址尾部 chat/completions 换成 models"></i></label>
                                <div class="layui-input-block">
                                    <div style="display:flex;align-items:center;max-width:640px;">
                                        <input type="text" id="go-relay-url" class="layui-input" readonly value="" style="background:#f2f2f2;flex:1;min-width:0;">
                                        <button type="button" id="copyGoUrlBtn" class="layui-btn layui-btn-normal layui-btn-sm" style="margin-left:8px;white-space:nowrap;flex-shrink:0;">
                                            <i class="fa fa-clipboard"></i> 一键复制
                                        </button>
                                    </div>
                                    <div class="field-status">Go 通道支持无感切换：响应回传客户端前若遇连接失败、空闲超时、429/401/403/5xx，自动更换渠道与 Key 重试，重试轮数不超过「最大尝试数」，已失败 Key 不再重复调度</div>
                                </div>
                            </div>
                        </div>

                        {{-- 用户端 --}}
                        <div class="layui-tab-item">
                            <div class="layui-form-item">
                                <label class="layui-form-label">自助申请<i class="layui-icon layui-icon-tips field-tips" data-tips="开启后用户端（用户中心）可自助申请和管理 API 密钥"></i></label>
                                <div class="layui-input-block">
                                    <input type="checkbox" name="user_key_enabled" lay-skin="switch" lay-text="开启|关闭" lay-filter="user_key_enabled">
                                </div>
                            </div>
                            <div class="layui-form-item user-key-extra" style="display:none;">
                                <label class="layui-form-label">申请用户组<i class="layui-icon layui-icon-tips field-tips" data-tips="勾选后仅所选用户组的用户可以申请密钥；一个都不勾选时所有用户均不可申请"></i></label>
                                <div class="layui-input-block">
                                    <div id="userKeyGroupBox" style="line-height:2.2;padding-top:6px;"></div>
                                </div>
                            </div>
                            <div class="layui-form-item user-key-extra" style="display:none;">
                                <label class="layui-form-label">密钥上限<i class="layui-icon layui-icon-tips field-tips" data-tips="单个用户最多可创建的 API 密钥数量"></i></label>
                                <div class="layui-input-block">
                                    <input type="number" name="user_key_max_count" class="layui-input" min="1" max="100" placeholder="默认5" value="5" style="width:150px;">
                                </div>
                            </div>
                        </div>

                        {{-- 接口文档 --}}
                        <div class="layui-tab-item">
                            <div class="api-guide">
                                <fieldset class="api-fieldset">
                                    <legend>基础调用</legend>
                                    <p>将以下地址中的域名替换为你的实际域名：</p>
                                    <pre class="api-code">base_url: {{ request()->getScheme() }}://{{ request()->getHost() }}/api/v1
api_key: （代理设置中配置的系统密钥）</pre>
                                    <p>Python 示例（使用 OpenAI SDK）：</p>
                                    <pre class="api-code">from openai import OpenAI

client = OpenAI(
    api_key="你的系统API密钥",
    base_url="{{ request()->getScheme() }}://{{ request()->getHost() }}/api/v1"
)

response = client.chat.completions.create(
    model="text-v1",
    messages=[{"role": "user", "content": "你好"}]
)
print(response.choices[0].message.content)</pre>
                                </fieldset>

                                <fieldset class="api-fieldset">
                                    <legend>模型分类别名</legend>
                                    <p>调用时使用分类别名作为 model 参数，系统自动路由到优先级最高的可用渠道：</p>
                                    <table class="api-table">
                                        <tr><th>别名</th><th>类型</th><th>说明</th></tr>
                                        <tr><td>text-v1</td><td>文本对话</td><td>通用文本生成、对话</td></tr>
                                        <tr><td>vision-v1</td><td>视觉理解</td><td>图文理解、图像分析</td></tr>
                                        <tr><td>video-v1</td><td>视频生成</td><td>文生视频、图生视频</td></tr>
                                        <tr><td>audio-v1</td><td>语音服务</td><td>语音合成、语音识别</td></tr>
                                        <tr><td>multimodal-v1</td><td>多模态</td><td>同时处理文本、图像等多种输入</td></tr>
                                    </table>
                                    <p style="margin-top:10px;">别名可在「模型分类」页面自定义</p>
                                </fieldset>

                                <fieldset class="api-fieldset">
                                    <legend>流式调用</legend>
                                    <p>在请求中添加 <code>"stream": true</code> 即可启用流式输出：</p>
                                    <pre class="api-code">response = client.chat.completions.create(
    model="text-v1",
    messages=[{"role": "user", "content": "写一首诗"}],
    stream=True
)

for chunk in response:
    print(chunk.choices[0].delta.content or "", end="")</pre>
                                </fieldset>

                                <fieldset class="api-fieldset">
                                    <legend>cURL 示例</legend>
                                    <pre class="api-code">curl {{ request()->getScheme() }}://{{ request()->getHost() }}/api/v1/chat/completions \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer 你的系统API密钥" \
  -d '{
    "model": "text-v1",
    "messages": [{"role": "user", "content": "你好"}],
    "stream": false
  }'</pre>
                                </fieldset>

                                <fieldset class="api-fieldset">
                                    <legend>降级机制</legend>
                                    <p>当主渠道额度用尽或故障时，系统自动按优先级切换到备用渠道：</p>
                                    <ol style="margin-left:20px;line-height:2">
                                        <li>收到请求，按分类别名查找映射</li>
                                        <li>按优先级从高到低遍历渠道</li>
                                        <li>检查配额 → 配额够则发起请求</li>
                                        <li>请求成功 → 返回结果</li>
                                        <li>请求失败或配额不足 → 记录日志，尝试下一个渠道</li>
                                        <li>所有渠道失败 → 返回 503 错误</li>
                                    </ol>
                                </fieldset>

                                <fieldset class="api-fieldset">
                                    <legend>多协议支持</legend>
                                    <p>除 OpenAI 格式外，系统同时原生支持 Gemini 和 Anthropic 协议格式的入站请求：</p>
                                    <table class="api-table">
                                        <tr><th>协议</th><th>端点</th><th>鉴权 Header</th></tr>
                                        <tr><td>OpenAI Chat</td><td><code>POST /api/v1/chat/completions</code></td><td><code>Authorization: Bearer KEY</code></td></tr>
                                        <tr><td>Gemini</td><td><code>POST /api/gemini/v1beta/models/{model}:generateContent</code></td><td><code>Authorization: Bearer KEY</code></td></tr>
                                        <tr><td>Anthropic</td><td><code>POST /api/anthropic/v1/messages</code></td><td><code>x-api-key: KEY</code> 或 <code>Authorization: Bearer KEY</code></td></tr>
                                    </table>
                                    <p style="margin-top:8px;">所有协议共用同一套 API Key 和配额体系，支持流式输出。</p>
                                </fieldset>
                            </div>
                        </div>

                    </div>
                </div>

                {{-- 保存栏：固定在页面底部，任何 Tab 滚动时都可见 --}}
                <div class="bottom-bar">
                    <div class="button-container">
                        <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="saveSettings">
                            <i class="layui-icon layui-icon-ok"></i> 保存设置
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'jquery', 'layer', 'element'], function() {
    var form = layui.form;
    var $ = layui.jquery;
    var layer = layui.layer;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    // 字段说明：表单名称右侧问号图标悬停展示 tips
    $(document).on('mouseenter', '.field-tips', function() {
        var $icon = $(this);
        if (!$icon.attr('data-tips')) { return; }
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 360 });
    }).on('mouseleave', '.field-tips', function() {
        layer.closeAll('tips');
    });

    // 加载当前配置
    function loadSettings() {
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/settings',
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                if (res.code === 0 && res.data) {
                    var d = res.data;
                    if (d.api_key !== undefined && d.api_key) {
                        $('input[name="api_key"]').val(d.api_key);
                    } else if (d.api_key_masked !== undefined) {
                        $('input[name="api_key"]').attr('placeholder', d.api_key_masked || '留空则不验证');
                    }
                    if (d.global_timeout !== undefined) {
                        $('input[name="global_timeout"]').val(d.global_timeout);
                    }
                    if (d.max_fallback_channels !== undefined) {
                        $('input[name="max_fallback_channels"]').val(d.max_fallback_channels);
                    }
                    if (d.log_retention_days !== undefined) {
                        $('input[name="log_retention_days"]').val(d.log_retention_days);
                    }
                    if (d.key_min_interval !== undefined && d.key_min_interval !== '') {
                        $('input[name="key_min_interval"]').val(d.key_min_interval);
                    }
                    if (d.max_total_attempts !== undefined && d.max_total_attempts !== '') {
                        $('input[name="max_total_attempts"]').val(d.max_total_attempts);
                    }
                    if (d.quota_disable_minutes !== undefined && d.quota_disable_minutes !== '') {
                        $('input[name="quota_disable_minutes"]').val(d.quota_disable_minutes);
                    }
                    if (d.channel_min_interval !== undefined && d.channel_min_interval !== '') {
                        $('input[name="channel_min_interval"]').val(d.channel_min_interval);
                    } else {
                        $('input[name="channel_min_interval"]').val('0');
                    }
                    if (d.request_rate_limit !== undefined && d.request_rate_limit !== '') {
                        $('input[name="request_rate_limit"]').val(d.request_rate_limit);
                    } else {
                        $('input[name="request_rate_limit"]').val('200');
                    }
                    if (d.enable_stats !== undefined) {
                        $('input[name="enable_stats"]').prop('checked', d.enable_stats == '1' || d.enable_stats === true);
                    }
                    if (d.verify_ssl !== undefined) {
                        $('input[name="verify_ssl"]').prop('checked', d.verify_ssl == '1' || d.verify_ssl === true || d.verify_ssl === '');
                    }
                    if (d.debug_logs !== undefined) {
                        $('input[name="debug_logs"]').prop('checked', d.debug_logs == '1' || d.debug_logs === true);
                    }
                    if (d.auto_priority_enabled !== undefined) {
                        $('input[name="auto_priority_enabled"]').prop('checked', d.auto_priority_enabled == '1' || d.auto_priority_enabled === true);
                    }
                    if (d.sticky_session_enabled !== undefined) {
                        $('input[name="sticky_session_enabled"]').prop('checked', d.sticky_session_enabled == '1' || d.sticky_session_enabled === '' || d.sticky_session_enabled === true);
                    }
                    if (d.sticky_session_ttl !== undefined) {
                        $('input[name="sticky_session_ttl"]').val(d.sticky_session_ttl || 60);
                    }
                    if (d.user_key_enabled !== undefined) {
                        var keyEnabled = d.user_key_enabled == '1' || d.user_key_enabled === true;
                        $('input[name="user_key_enabled"]').prop('checked', keyEnabled);
                        $('.user-key-extra').toggle(keyEnabled);
                    }
                    if (d.user_key_max_count !== undefined) {
                        $('input[name="user_key_max_count"]').val(d.user_key_max_count);
                    }
                    // 转发通道：开关状态 + 本地服务依赖状态 + Go 接入地址
                    if (d.forward_channel !== undefined) {
                        $('input[name="forward_channel"]').prop('checked', d.forward_channel === 'go');
                    }
                    if (d.localservice_installed !== undefined) {
                        window.aiproxyLocalserviceInstalled = d.localservice_installed == '1' || d.localservice_installed === true;
                        $('#goChannelLocalserviceTips').toggle(!window.aiproxyLocalserviceInstalled);
                    }
                    if (d.localservice_running !== undefined) {
                        var running = d.localservice_running == '1' || d.localservice_running === true;
                        $('#goServiceStatus').text(running ? '在线' : '离线（请到「本地服务」应用内启动服务）');
                        $('#goServiceStatus').css('color', running ? '#16b777' : '#ff5722');
                    }
                    $('#go-relay-url').val(d.go_relay_url || '');
                    if (Array.isArray(d.user_group_options)) {
                        var allowedIds = (d.user_key_groups || '').split(',').filter(function(v) { return v !== ''; });
                        var html = '';
                        $.each(d.user_group_options, function(i, g) {
                            var checked = allowedIds.indexOf(String(g.id)) !== -1 ? ' checked' : '';
                            html += '<input type="checkbox" name="user_key_groups[]" value="' + g.id + '" title="' + g.name + '" lay-skin="primary"' + checked + '> ';
                        });
                        $('#userKeyGroupBox').html(html || '<span style="color:#5f5f5f;">暂无用户组</span>');
                    }
                    form.render();
                }
            }
        });
    }

    loadSettings();

    // 用户自助申请密钥开关联动：开启时才显示「申请用户组」「密钥上限」
    form.on('switch(user_key_enabled)', function(data) {
        $('.user-key-extra').toggle(data.elem.checked);
    });

    // 转发通道开关：本地服务未安装时拦截开启并提示
    form.on('switch(forward_channel)', function(data) {
        if (data.elem.checked && !window.aiproxyLocalserviceInstalled) {
            $(data.elem).prop('checked', false);
            form.render('checkbox');
            layer.msg('本地服务应用（cmspro.localservice）未安装或未启用，无法开启 Go 通道', { icon: 2, time: 2500 });
        }
    });

    // 一键复制 Go 接入地址
    $('#copyGoUrlBtn').on('click', function() {
        var url = $('#go-relay-url').val();
        if (!url) return;
        var textarea = document.createElement('textarea');
        textarea.value = url;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        layer.msg('已复制到剪贴板', { icon: 1, time: 1500 });
    });

    // 保存设置
    form.on('submit(saveSettings)', function(data) {
        var field = data.field;
        if (!field.enable_stats) field.enable_stats = '0';
        else field.enable_stats = '1';
        if (!field.verify_ssl) field.verify_ssl = '0';
        else field.verify_ssl = '1';
        if (!field.debug_logs) field.debug_logs = '0';
        else field.debug_logs = '1';
        if (!field.auto_priority_enabled) field.auto_priority_enabled = '0';
        else field.auto_priority_enabled = '1';
        if (!field.sticky_session_enabled) field.sticky_session_enabled = '0';
        else field.sticky_session_enabled = '1';
        if (!field.sticky_session_ttl) field.sticky_session_ttl = '60';
        if (!field.user_key_enabled) field.user_key_enabled = '0';
        else field.user_key_enabled = '1';
        if (!field.user_key_max_count) field.user_key_max_count = '5';
        if (!field.api_key) delete field.api_key;
        // 转发通道：switch 勾选为 Go 通道，未勾选为 PHP 直转（后端归一化为 go/php）
        field.forward_channel = $('input[name="forward_channel"]').prop('checked') ? 'go' : 'php';
        // 允许申请用户组：手动收集勾选的组ID数组（Layui 对同名checkbox收集不可靠）
        delete field['user_key_groups[]'];
        field.user_key_groups = $('input[name="user_key_groups[]"]:checked').map(function() {
            return $(this).val();
        }).get();

        var loading = layer.load();
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/settings',
            type: 'PUT',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify(field),
            success: function(res) {
                layer.close(loading);
                if (res.code === 0) {
                    layer.msg('保存成功', { icon: 1, time: 1500 });
                    loadSettings();
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2, time: 1500 });
                }
            },
            error: function() {
                layer.close(loading);
                layer.msg('请求失败', { icon: 2, time: 1500 });
            }
        });
        return false;
    });
});
</script>
</body>
</html>

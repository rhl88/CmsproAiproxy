<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>代理设置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<style>
    .settings-section { margin-bottom: 20px; }
    .settings-section .section-title { font-size: 16px; font-weight: 600; padding: 10px 0; border-bottom: 2px solid #1e9fff; margin-bottom: 15px; }
    .settings-item { margin-bottom: 15px; }
    .settings-item .item-label { display: inline-block; width: 180px; text-align: right; padding-right: 10px; color: #333; font-weight: 500; }
    .settings-item .item-tips { color: #999; font-size: 12px; margin-top: 4px; padding-left: 190px; }
    .settings-item .layui-input { width: 400px; }
    .settings-item .layui-form-switch { margin-top: 6px; }
    .btn-area { padding: 20px 0 20px 190px; }

    .tab-nav { display: flex; gap: 0; border-bottom: 1px solid #e6e6e6; margin-bottom: 20px; }
    .tab-nav-item { padding: 10px 25px; cursor: pointer; font-size: 14px; color: #666; border-bottom: 2px solid transparent; margin-bottom: -1px; transition: all 0.2s; }
    .tab-nav-item:hover { color: #1e9fff; }
    .tab-nav-item.active { color: #1e9fff; border-bottom-color: #1e9fff; font-weight: 600; }
    .tab-panel { display: none; }
    .tab-panel.active { display: block; }

    .api-fieldset { border: 1px solid #e6e6e6; border-radius: 4px; padding: 15px 20px; margin-bottom: 20px; }
    .api-fieldset legend { font-weight: 600; color: #1e9fff; padding: 0 10px; }
    .api-fieldset p { margin: 8px 0; color: #666; line-height: 1.8; }
    .api-fieldset code { background: #f5f5f5; padding: 2px 6px; border-radius: 3px; color: #c7254e; font-size: 13px; }
    .api-code { background: #1e1e1e; color: #d4d4d4; padding: 15px; border-radius: 4px; overflow-x: auto; font-size: 13px; line-height: 1.6; margin: 10px 0; white-space: pre; font-family: 'Consolas', 'Courier New', monospace; }
    .api-table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px; }
    .api-table th { background: #f5f5f5; padding: 8px 12px; text-align: left; font-weight: 600; border: 1px solid #e6e6e6; }
    .api-table td { padding: 8px 12px; border: 1px solid #e6e6e6; }
</style>
<body>
<div class="pear-container" style="padding: 15px;">
    <div class="layui-card">
        <div class="layui-card-body" style="padding: 20px;">

            <!-- Tab 导航 -->
            <div class="tab-nav">
                <div class="tab-nav-item active" data-tab="basic">基础设置</div>
                <div class="tab-nav-item" data-tab="api">API 使用</div>
            </div>

            <!-- 基础设置面板 -->
            <div class="tab-panel active" id="panel-basic">
                <form class="layui-form" lay-filter="settingsForm">
                    <div class="settings-section">
                        <div class="settings-item">
                            <label class="item-label">代理API密钥</label>
                            <input type="text" name="api_key" class="layui-input" style="display:inline-block;" placeholder="留空则不验证">
                            <div class="item-tips">用于验证代理请求的密钥，留空则不进行验证</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">全局超时时间</label>
                            <input type="number" name="global_timeout" class="layui-input" style="display:inline-block;" min="1" max="600" placeholder="默认60" value="60">
                            <div class="item-tips">单位：秒，请求超时时间</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">最大降级渠道数</label>
                            <input type="number" name="max_fallback_channels" class="layui-input" style="display:inline-block;" min="1" max="10" placeholder="默认3" value="3">
                            <div class="item-tips">请求失败时最多尝试降级的渠道数量</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">日志保留天数</label>
                            <input type="number" name="log_retention_days" class="layui-input" style="display:inline-block;" min="1" max="365" placeholder="默认30" value="30">
                            <div class="item-tips">超过保留天数的日志将自动清理</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">Key复用最小间隔</label>
                            <input type="number" name="key_min_interval" class="layui-input" style="display:inline-block;" min="0" max="60" placeholder="默认2" value="2">
                            <div class="item-tips">单位：秒。多Key渠道同一Key两次调用的最小间隔（如上游限流为每Key每2秒1次则填2），0表示不限制</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">单请求最大尝试次数</label>
                            <input type="number" name="max_total_attempts" class="layui-input" style="display:inline-block;" min="1" max="20" placeholder="默认6" value="6">
                            <div class="item-tips">单个请求跨渠道+跨Key的上游尝试总预算，防止Key数×渠道数的重试风暴（如20Key×4渠道最坏80次）</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">额度耗尽禁用时长</label>
                            <input type="number" name="quota_disable_minutes" class="layui-input" style="display:inline-block;" min="10" max="1440" placeholder="默认330" value="330">
                            <div class="item-tips">单位：分钟。429额度耗尽时Key禁用与渠道冷却时长，默认330分钟（5.5小时）对齐上游5小时滚动窗口</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">渠道级最小请求间隔</label>
                            <input type="number" name="channel_min_interval" class="layui-input" style="display:inline-block;" min="0" max="60" placeholder="默认0" value="0">
                            <div class="item-tips">单位：秒。上游按组（渠道内全部Key共享RPM）限流时填写，如组上限30 RPM则填2（60/30），间隔未到时跳过该渠道降级下一渠道，0表示不限制</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">每分钟请求上限</label>
                            <input type="number" name="request_rate_limit" class="layui-input" style="display:inline-block;" min="0" max="100000" placeholder="默认200" value="200">
                            <div class="item-tips">代理接口请求级限流：按客户端密钥（无密钥时按IP）限制每分钟请求数，超限返回429，0表示不限制</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">启用统计记录</label>
                            <input type="checkbox" name="enable_stats" lay-skin="switch" lay-text="启用|关闭" lay-filter="enable_stats">
                            <div class="item-tips">开启后将记录请求统计数据</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">SSL证书校验</label>
                            <input type="checkbox" name="verify_ssl" lay-skin="switch" lay-text="开启|关闭" lay-filter="verify_ssl">
                            <div class="item-tips">生产环境必须开启；本地开发遇到 cURL error 60（自签名证书）可临时关闭</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">调试日志</label>
                            <input type="checkbox" name="debug_logs" lay-skin="switch" lay-text="开启|关闭" lay-filter="debug_logs">
                            <div class="item-tips">开启后代理运行过程日志（截断max_tokens、降级、限流冷却等 INFO/WARNING）写入系统日志文件；关闭可避免高频过程日志刷屏。数据库结构化日志与 ERROR 不受影响，排查问题时建议临时开启</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">动态优先级</label>
                            <input type="checkbox" name="auto_priority_enabled" lay-skin="switch" lay-text="开启|关闭" lay-filter="auto_priority_enabled">
                            <div class="item-tips">每小时按近1小时成功率与平均耗时自动调整渠道优先级：表现差（成功率&lt;90%或均耗时&gt;15s）降2，恢复后逐步升回；调整始终围绕手工配置的基线（最低低于基线30，回升不超过基线），手工修改渠道优先级即重置基线</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">会话粘性调度</label>
                            <input type="checkbox" name="sticky_session_enabled" lay-skin="switch" lay-text="开启|关闭" lay-filter="sticky_session_enabled">
                            <div class="item-tips">同一会话（按客户端身份+首条消息识别）始终路由到同一渠道，对上游等效"单用户单会话低频请求"，避免触发IP级限流；新会话自动分配当前负载最少的渠道分散流量；粘住渠道失败时无感降级并切换。适合上游按IP/平台限流的场景（如免费额度平台）</div>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">会话粘性时长</label>
                            <input type="number" name="sticky_session_ttl" class="layui-input" style="display:inline-block;" min="1" max="1440" placeholder="默认60" value="60">
                            <div class="item-tips">单位：分钟。会话空闲超过该时长后自动释放渠道占用，重新分配负载最少的渠道（期间每次请求自动续期）</div>
                        </div>
                    </div>

                    <div class="settings-section" style="margin-top:25px;">
                        <div class="section-title" style="font-size:15px;">转发通道</div>

                        <div class="settings-item">
                            <label class="item-label">转发通道</label>
                            <input type="checkbox" name="forward_channel" lay-skin="switch" lay-text="Go|PHP" lay-filter="forward_channel">
                            <div class="item-tips">PHP=本地 PHP 进程直转（默认）；Go=本地服务 AI 透传扩展承接 SSE 流（不占 php-cgi worker，访问密钥与 PHP 通道相同），需安装「本地服务」应用（cmspro.localservice），并在下方「Go 通道接入」复制新地址给客户端手动替换。切换仅改转发路径，渠道调度、配额与调用日志逻辑一致；Gemini/Anthropic 协议上游渠道不参与 Go 通道调度（其请求继续走 PHP 通道入口）</div>
                            <div class="item-tips" id="goChannelLocalserviceTips" style="color:#ff5722;display:none;">本地服务应用（cmspro.localservice）未安装或未启用，无法开启 Go 通道；请先在「应用」中安装并启用后再操作</div>
                        </div>
                    </div>

                    <div class="settings-section" style="margin-top:25px;" id="goChannelSection">
                        <div class="section-title" style="font-size:15px;">Go 通道接入（本地服务 AI 透传扩展）</div>

                        <div class="settings-item">
                            <label class="item-label">服务运行状态</label>
                            <span id="goServiceStatus" style="font-weight:600;">--</span>
                            &nbsp;&nbsp;<span style="color:#999;font-size:12px;">SSE 流由 Go 服务承接（goroutine 不占 php-cgi worker），访问密钥与 PHP 通道相同</span>
                        </div>

                        <div class="settings-item">
                            <label class="item-label">Go 接入地址</label>
                            <div style="display:inline-block;vertical-align:middle;">
                                <div style="display:flex;align-items:center;">
                                    <input type="text" id="go-relay-url" class="layui-input" readonly value="" style="width:480px;background:#f2f2f2;">
                                    <button type="button" id="copyGoUrlBtn" class="layui-btn layui-btn-normal layui-btn-sm" style="margin-left:8px;white-space:nowrap;flex-shrink:0;">
                                        <i class="fa fa-clipboard"></i> 一键复制
                                    </button>
                                </div>
                            </div>
                            <div class="item-tips">将客户端（OpenAI 兼容工具）的接口地址手动替换为该端点即可走 Go 通道；Models 端点：将地址尾部 chat/completions 替换为 models</div>
                            <div class="item-tips">Go 通道支持无感切换：响应回传客户端前若遇连接失败、空闲超时、429/401/403/5xx，自动更换渠道与 Key 重试，重试轮数不超过「单请求最大尝试次数」，已失败 Key 不再重复调度</div>
                        </div>
                    </div>

                    <div class="settings-section" style="margin-top:25px;">
                        <div class="section-title" style="font-size:15px;">用户端密钥管理</div>

                        <div class="settings-item">
                            <label class="item-label">允许用户自助申请密钥</label>
                            <input type="checkbox" name="user_key_enabled" lay-skin="switch" lay-text="开启|关闭" lay-filter="user_key_enabled">
                            <div class="item-tips">开启后，用户端（用户中心）可自助申请和管理 API 密钥</div>
                        </div>

                        <div class="settings-item user-key-extra" style="display:none;">
                            <label class="item-label">允许申请用户组</label>
                            <div id="userKeyGroupBox" style="display:inline-block;vertical-align:top;max-width:600px;line-height:2.2;"></div>
                            <div class="item-tips">勾选后仅所选用户组的用户可申请密钥；不勾选任何组时，所有用户均不可申请</div>
                        </div>

                        <div class="settings-item user-key-extra" style="display:none;">
                            <label class="item-label">用户最大密钥数</label>
                            <input type="number" name="user_key_max_count" class="layui-input" style="display:inline-block;" min="1" max="100" placeholder="默认5" value="5">
                            <div class="item-tips">单个用户最多可创建的密钥数量</div>
                        </div>
                    </div>

                    <div class="btn-area">
                        <button class="layui-btn" lay-submit lay-filter="saveSettings"><i class="layui-icon layui-icon-ok"></i> 保存设置</button>
                    </div>
                </form>
            </div>

            <!-- API 使用面板 -->
            <div class="tab-panel" id="panel-api">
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
                        <p style="margin-top:10px;color:#999;">别名可在「模型分类」页面自定义</p>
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
                        <p style="margin-top:8px;color:#666;">所有协议共用同一套 API Key 和配额体系，支持流式输出。</p>
                    </fieldset>
                </div>
            </div>

        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'jquery', 'layer'], function() {
    var form = layui.form;
    var $ = layui.jquery;
    var layer = layui.layer;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    // Tab 切换
    $('.tab-nav-item').on('click', function() {
        var tab = $(this).data('tab');
        $('.tab-nav-item').removeClass('active');
        $(this).addClass('active');
        $('.tab-panel').removeClass('active');
        $('#panel-' + tab).addClass('active');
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
                        $('#userKeyGroupBox').html(html || '<span style="color:#999;">暂无用户组</span>');
                    }
                    form.render();
                }
            }
        });
    }

    loadSettings();

    // 用户自助申请密钥开关联动：开启时才显示「允许申请用户组」「用户最大密钥数」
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
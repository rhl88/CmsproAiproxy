<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>接口测试</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<style>
    .test-layout { display: flex; gap: 20px; }
    .test-config { flex: 0 0 380px; }
    .test-chat { flex: 1; min-width: 0; }
    .test-card { border: 1px solid #e6e6e6; border-radius: 6px; padding: 18px; background: #fafbfc; }
    .test-card-title { font-size: 14px; font-weight: 600; color: #333; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid #e6e6e6; }
    .test-field { margin-bottom: 14px; }
    .test-field label { display: block; font-size: 13px; color: #555; margin-bottom: 5px; font-weight: 500; }
    .test-field .layui-input { width: 100%; border-radius: 4px; border-color: #d9d9d9; }
    .test-field .layui-input:focus { border-color: #1e9fff; }
    .test-tips { font-size: 12px; color: #aaa; margin-top: 4px; }
    .chat-container { border: 1px solid #e8e8e8; border-radius: 6px; background: #fff; display: flex; flex-direction: column; height: 576px; }
    .chat-messages { flex: 1; overflow-y: auto; padding: 15px; }
    .chat-empty { color: #bbb; text-align: center; margin-top: 170px; font-size: 14px; }
    .chat-msg { margin-bottom: 12px; animation: fadeIn 0.3s; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: translateY(0); } }
    .chat-user-role { font-weight: 600; color: #333; font-size: 13px; margin-bottom: 4px; }
    .chat-user-bubble { background: #f5f5f5; padding: 8px 12px; border-radius: 4px; display: inline-block; max-width: 85%; word-break: break-word; font-size: 13px; }
    .chat-assistant-role { font-weight: 600; color: #1e9fff; font-size: 13px; margin-bottom: 4px; }
    .chat-assistant-bubble { background: linear-gradient(135deg, #e8f4ff 0%, #f0f7ff 100%); padding: 8px 12px; border-radius: 4px; display: inline-block; max-width: 85%; word-break: break-word; font-size: 13px; border-left: 3px solid #1e9fff; }
    .chat-thinking-wrap { margin: 0 0 6px 0; padding: 6px 8px; background: #f7f9fc; border-left: 2px solid #c5cdd9; border-radius: 3px; font-size: 12px; color: #8a94a6; font-style: italic; white-space: pre-wrap; word-break: break-word; max-height: 180px; overflow-y: auto; line-height: 1.5; }
    .chat-thinking-label { display: inline-block; font-style: normal; font-weight: 600; color: #9aa3b2; font-size: 11px; margin-right: 4px; letter-spacing: 0.5px; }
    .chat-assistant-bubble .md-content h1,
    .chat-assistant-bubble .md-content h2,
    .chat-assistant-bubble .md-content h3,
    .chat-assistant-bubble .md-content h4 { margin: 8px 0 4px; font-weight: 600; color: #333; }
    .chat-assistant-bubble .md-content p { margin: 4px 0; line-height: 1.6; }
    .chat-assistant-bubble .md-content ul,
    .chat-assistant-bubble .md-content ol { margin: 4px 0; padding-left: 20px; }
    .chat-assistant-bubble .md-content li { margin: 2px 0; }
    .chat-assistant-bubble .md-content pre { background: #1e1e1e; color: #d4d4d4; padding: 10px 12px; border-radius: 4px; overflow-x: auto; margin: 6px 0; font-size: 12px; line-height: 1.5; }
    .chat-assistant-bubble .md-content code { font-family: Consolas, 'Courier New', monospace; }
    .chat-assistant-bubble .md-content p > code,
    .chat-assistant-bubble .md-content li > code { background: #f0f0f0; padding: 1px 4px; border-radius: 3px; font-size: 12px; color: #d63384; }
    .chat-assistant-bubble .md-content pre code { background: none; padding: 0; color: inherit; font-size: 12px; }
    .chat-assistant-bubble .md-content table { border-collapse: collapse; margin: 6px 0; width: 100%; font-size: 12px; }
    .chat-assistant-bubble .md-content th,
    .chat-assistant-bubble .md-content td { border: 1px solid #ddd; padding: 4px 8px; text-align: left; }
    .chat-assistant-bubble .md-content th { background: #f5f5f5; font-weight: 600; }
    .chat-assistant-bubble .md-content blockquote { margin: 6px 0; padding: 4px 12px; border-left: 3px solid #1e9fff; color: #666; background: #f8f9fa; }
    .chat-assistant-bubble .md-content hr { border: none; border-top: 1px solid #e0e0e0; margin: 10px 0; }
    .quick-phrases { padding: 8px 15px 0; display: flex; flex-wrap: wrap; gap: 8px; }
    .quick-phrase-tag { display: inline-block; padding: 3px 12px; background: #f0f7ff; border: 1px solid #d6e8ff; border-radius: 14px; color: #1e9fff; font-size: 12px; cursor: pointer; transition: all 0.2s; white-space: nowrap; user-select: none; }
    .quick-phrase-tag:hover { background: #e6f3ff; border-color: #1e9fff; }
    .chat-input-area { padding: 12px 15px; border-top: 1px solid #e8e8e8; background: #fafbfc; border-radius: 0 0 6px 6px; }
    .chat-input-row { display: flex; gap: 10px; align-items: flex-end; }
    .chat-textarea { flex: 1; border-radius: 4px; border-color: #d9d9d9; font-size: 13px; }
    .chat-textarea:focus { border-color: #1e9fff; }
    .chat-actions { display: flex; gap: 8px; }
    .stream-indicator { display: inline-block; width: 6px; height: 6px; background: #1e9fff; border-radius: 50%; margin-right: 6px; animation: pulse 1s infinite; vertical-align: middle; }
    @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.3; } }
    .error-text { color: #ff4d4f; }
    .btn-open-new-window { position: absolute; top: 15px; right: 15px; z-index: 10; display: inline-flex; align-items: center; gap: 4px; padding: 5px 12px; font-size: 13px; color: #1e9fff; background: #fff; border: 1px solid #d9d9d9; border-radius: 4px; text-decoration: none; transition: all 0.2s; }
    .btn-open-new-window:hover { color: #fff; background: #1e9fff; border-color: #1e9fff; }
    .probe-panel { padding: 15px; }
    .probe-summary { font-size: 13px; color: #1e9fff; margin-bottom: 10px; }
    .probe-log { height: 280px; overflow: auto; padding: 10px; background: #1e1e1e; color: #d4d4d4; border-radius: 4px; font-family: Consolas, Monaco, monospace; font-size: 12px; line-height: 1.8; }
    .probe-log .probe-ok { color: #6bd66b; }
    .probe-log .probe-overflow, .probe-log .probe-error { color: #ff7875; }
    .probe-log .probe-truncated { color: #ffc53d; }
    .probe-result-card { margin-top: 12px; padding: 12px; background: #f6ffed; border: 1px solid #b7eb8f; border-radius: 4px; }
    .probe-result-title { font-weight: 600; color: #333; margin-bottom: 8px; }
    .probe-window { margin-bottom: 10px; padding: 10px 12px; background: #f0f7ff; border: 1px solid #d6e8ff; border-radius: 4px; }
    .probe-window-title { font-size: 12px; color: #1e9fff; margin-bottom: 6px; }
    .probe-window-row { display: flex; justify-content: space-between; align-items: baseline; font-size: 13px; color: #555; padding: 2px 0; }
    .probe-window-row b { color: #1f2d3d; font-size: 14px; }
    .probe-kv { display: flex; justify-content: space-between; font-size: 13px; color: #666; padding: 2px 0; }
    .probe-kv b { color: #1f2d3d; }
    .probe-result-formula { margin-top: 8px; font-size: 12px; color: #888; }
    .probe-result-tips { margin-top: 6px; font-size: 12px; color: #999; line-height: 1.6; }
</style>
<body>
<div class="pear-container" style="padding: 15px; position: relative;">
    <a href="{{ url()->current() }}" target="_blank" class="btn-open-new-window" title="新窗口打开">
        <i class="fa fa-external-link"></i> 新窗口打开
    </a>
    <div class="layui-card">
        <div class="layui-card-body" style="padding: 20px;">
            <div class="test-layout">
                <!-- 左侧：接口配置 -->
                <div class="test-config">
                    <div class="test-card">
                        <div class="test-card-title">接口配置</div>
                        <form class="layui-form" lay-filter="testForm">
                            <div class="test-field">
                                <label>协议类型</label>
                                <select name="test_protocol" lay-filter="testProtocol">
                                    <option value="openai">OpenAI Chat</option>
                                    <option value="cline">Cline</option>
                                    <option value="gemini">Gemini</option>
                                    <option value="anthropic">Anthropic</option>
                                </select>
                                <div class="test-tips">选择请求的协议格式</div>
                            </div>
                            <div class="test-field">
                                <label>接口地址</label>
                                <input type="text" name="test_base_url" class="layui-input" placeholder="https://api.example.com/v1" value="{{ request()->getScheme() }}://{{ request()->getHost() }}/api/v1">
                                <div class="test-tips">上游 API 基础地址，或本地代理地址 /api/v1（由后端 PHP 代理请求，不受浏览器 CORS 限制）</div>
                            </div>
                            <div class="test-field">
                                <label>API 密钥</label>
                                <input type="text" name="test_api_key" class="layui-input" placeholder="输入 API 密钥">
                                <div class="test-tips">用于验证请求的密钥</div>
                            </div>
                            <div class="test-field">
                                <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="test-connection-btn">
                                    <i class="layui-icon layui-icon-template-1"></i> 测试连接获取模型
                                </button>
                                <div class="test-tips">点击向上游请求模型列表并选择</div>
                            </div>
                            <div class="test-field">
                                <label>模型 ID</label>
                                <input type="text" name="test_model" class="layui-input" placeholder="text-v1" value="text-v1">
                                <div class="test-tips">模型 ID 或分类别名</div>
                            </div>
                            <div class="test-field">
                                <button type="button" class="layui-btn layui-btn-sm layui-btn-warm" id="probe-context-btn">
                                    <i class="layui-icon layui-icon-chart"></i> 探测上下文上限
                                </button>
                                <div class="test-tips">通过二分法实测模型真实可用上下文（会消耗较多 token）</div>
                            </div>
                            <div class="test-field">
                                <label>推理强度</label>
                                <select name="test_reasoning_effort">
                                    <option value="">关闭（默认）</option>
                                    <option value="low">低</option>
                                    <option value="medium">中</option>
                                    <option value="high">高</option>
                                </select>
                                <div class="test-tips">仅 OpenAI/Cline 协议生效：开启后请求思考摘要，思考过程随回复显示</div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- 右侧：对话测试 -->
                <div class="test-chat">
                    <div class="chat-container">
                        <div class="chat-messages" id="chat-box">
                            <div class="chat-empty">请输入消息开始测试</div>
                        </div>
                        <div class="quick-phrases">
                            <span class="quick-phrase-tag" data-text="你是什么模型，什么版本？上下文， 最大输出是多少？例如：上下文窗口：1048576，最大输出：8192（单位：token）给我实际数值，而不是多少K，多少M"> 询问模型</span>
                            <span class="quick-phrase-tag" data-text="请用三点总结一下人工智能的发展趋势">总结趋势</span>
                            <span class="quick-phrase-tag" data-text="请写一首关于春天的古诗">写首古诗</span>
                            <span class="quick-phrase-tag" data-text="用通俗易懂的语言解释一下什么是机器学习">解释概念</span>
                            <span class="quick-phrase-tag" data-text="请把'Hello, how are you?'翻译成中文">英译中</span>
                            <span class="quick-phrase-tag" data-text="给我讲一个简短的笑话">讲个笑话</span>
                        </div>
                        <div class="chat-input-area">
                            <div class="chat-input-row">
                                <textarea id="chat-message" class="layui-textarea chat-textarea" placeholder="输入测试消息..." rows="2"></textarea>
                                <div class="chat-actions">
                                    <button id="send-chat" class="layui-btn"><i class="layui-icon layui-icon-send"></i> 发送</button>
                                    <button id="clear-chat" class="layui-btn layui-btn-primary">清空</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script src="{{ asset('CmsProUi/component/marked/marked.min.js') }}"></script>
<script>
layui.use(['form', 'jquery', 'layer'], function() {
    var form = layui.form;
    var $ = layui.jquery;
    var layer = layui.layer;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    // 读取 URL 携带的预填参数（渠道测试对话使用）
    function getQueryParam(name) {
        var match = new RegExp('[?&]' + name + '=([^&]*)').exec(location.search);
        return match ? decodeURIComponent(match[1].replace(/\+/g, ' ')) : '';
    }
    var channelId = getQueryParam('channel_id');
    var presetModel = getQueryParam('model');

    // 将渠道的上游协议标识映射为测试页协议类型
    function mapProtocol(upstreamProtocol) {
        var p = (upstreamProtocol || '').toLowerCase();
        if (p === 'gemini') return 'gemini';
        if (p === 'anthropic') return 'anthropic';
        return 'openai'; // openai_compatible / 其他均按 openai
    }

    // 协议切换联动 base_url：不同协议对应不同的本地代理端点
    form.on('select(testProtocol)', function(data) {
        var protocol = data.value;
        var host = '{{ request()->getScheme() }}://{{ request()->getHost() }}';
        var defaultPaths = {
            openai: '/api/v1',
            gemini: '/api/gemini/v1beta',
            anthropic: '/api/anthropic/v1'
        };
        var defaultUrls = {
            openai: host + defaultPaths.openai,
            gemini: host + defaultPaths.gemini,
            anthropic: host + defaultPaths.anthropic
        };
        var currentUrl = $('input[name="test_base_url"]').val();

        // 提取当前 base_url 的路径部分（兼容完整 URL 和相对路径）
        var currentPath = '';
        if (currentUrl) {
            var match = currentUrl.match(/^https?:\/\/[^\/]+(\/.*)?$/);
            currentPath = match ? (match[1] || '') : currentUrl;
        }

        // 为空或路径属于某个协议的默认路径时，自动切换到新协议
        var isDefault = !currentUrl || Object.values(defaultPaths).indexOf(currentPath) >= 0;
        if (isDefault) {
            $('input[name="test_base_url"]').val(defaultUrls[protocol]);
        }
    });

    // 接口测试对话
    var chatMessages = [];

    function appendChat(role, content) {
        var box = $('#chat-box');
        if (box.find('.chat-empty').length) box.empty();
        var div = $('<div class="chat-msg"></div>');
        if (role === 'user') {
            div.html('<div class="chat-user-role">用户</div><div class="chat-user-bubble">' + $('<div>').text(content).html() + '</div>');
        } else {
            var html = typeof marked !== 'undefined' ? marked.parse(content) : $('<div>').text(content).html();
            div.html('<div class="chat-assistant-role">助手</div><div class="chat-assistant-bubble"><div class="md-content">' + html + '</div></div>');
        }
        box.append(div);
        box.scrollTop(box[0].scrollHeight);
    }

    function appendStreamChat() {
        var box = $('#chat-box');
        if (box.find('.chat-empty').length) box.empty();
        var div = $('<div class="chat-msg"><div class="chat-assistant-role">助手</div><div class="chat-assistant-bubble"><div class="chat-thinking-wrap" style="display:none;"><span class="chat-thinking-label">思考中</span><span class="thinking-text"></span></div><div class="md-content"><span class="stream-text"></span></div></div></div>');
        box.append(div);
        box.scrollTop(box[0].scrollHeight);
        return { thinking: div.find('.thinking-text'), thinkingWrap: div.find('.chat-thinking-wrap'), content: div.find('.stream-text'), mdContent: div.find('.md-content') };
    }

    // 测试连接获取模型列表
    $('#test-connection-btn').on('click', function() {
        var baseUrl = $('input[name="test_base_url"]').val().replace(/\/+$/, '');
        var apiKey = $('input[name="test_api_key"]').val();
        var protocol = $('select[name="test_protocol"]').val();

        if (!baseUrl) {
            layer.msg('请先填写接口地址', { icon: 2, time: 1500 });
            return;
        }

        var loadIdx = layer.load(1, { content: '正在连接上游获取模型...', shade: [0.3, '#000'] });
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/settings/test-connection',
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json',
            data: JSON.stringify({
                protocol: protocol,
                base_url: baseUrl,
                api_key: apiKey,
            }),
            success: function(res) {
                layer.close(loadIdx);
                if (res.code === 0 && res.data && res.data.models && res.data.models.length) {
                    openModelPicker(res.data.models, res.data.count);
                } else {
                    layer.msg(res.message || '未能获取到模型列表', { icon: 2, time: 3000 });
                }
            },
            error: function() {
                layer.close(loadIdx);
                layer.msg('请求失败', { icon: 2, time: 1500 });
            }
        });
    });

    // 探测模型真实可用上下文上限（二分 + 关键编码校验，SSE 实时进度）
    $('#probe-context-btn').on('click', function() {
        var baseUrl = $('input[name="test_base_url"]').val().replace(/\/+$/, '');
        var apiKey = $('input[name="test_api_key"]').val();
        var model = $('input[name="test_model"]').val();
        var protocol = $('select[name="test_protocol"]').val();

        if (!baseUrl || !model) {
            layer.msg('请先填写接口地址和模型 ID', { icon: 2, time: 1500 });
            return;
        }

        layer.confirm(
            '探测会向上游发送 5~10 次长文本请求，消耗较多 token；结果仅用于评估真实可用上下文，不会修改任何配置。是否继续？',
            { icon: 3, title: '探测上下文上限', btn: ['开始探测', '取消'] },
            function(confirmIdx) {
                layer.close(confirmIdx);
                openProbePanel({ protocol: protocol, baseUrl: baseUrl, apiKey: apiKey, model: model });
            }
        );
    });

    var PROBE_RESULT_TEXT = { ok: '完整可见', overflow: '硬超限（报错）', truncated: '静默截断（丢失编码）', error: '请求失败' };

    function formatTokens(value) {
        return value === null || value === undefined || value === '' ? '-' : Number(value).toLocaleString('en-US');
    }

    // token 数值转「简短单位 = 原始数值」，如 1048576 → 1M = 1,048,576；131072 → 128K = 131,072
    function formatWindow(value) {
        if (value === null || value === undefined || value === '' || Number(value) <= 0) {
            return '-';
        }
        var num = Number(value);
        var short = String(num);
        if (num >= 1048576) {
            short = parseFloat((num / 1048576).toFixed(2)) + 'M';
        } else if (num >= 1024) {
            short = parseFloat((num / 1024).toFixed(2)) + 'K';
        }
        return short + ' = ' + formatTokens(num);
    }

    // 打开探测进度弹层
    function openProbePanel(params) {
        var html = '<div class="probe-panel">'
            + '<div class="probe-summary" id="probe-summary">正在读取模型元信息…</div>'
            + '<div class="probe-log" id="probe-log"></div>'
            + '<div id="probe-result"></div>'
            + '</div>';

        layer.open({
            type: 1,
            title: '探测上下文上限 · ' + escapeHtml(params.model),
            area: ['760px', '560px'],
            shade: 0.3,
            content: html,
            success: function() {
                runProbe(params);
            }
        });
    }

    // 执行探测并消费 SSE 事件
    function runProbe(params) {
        var summaryEl = $('#probe-summary');
        var logEl = $('#probe-log');
        var resultEl = $('#probe-result');

        function appendLog(text, cls) {
            logEl.append($('<div></div>').addClass(cls || '').text(text));
            logEl.scrollTop(logEl[0].scrollHeight);
        }

        function kv(label, value) {
            return '<div class="probe-kv"><span>' + label + '</span><b>' + value + '</b></div>';
        }

        function renderProbeResult(data) {
            // 输入窗口取实测安全上限；输出窗口取上游 /models 元信息，缺失时明确提示需人工填写
            var outputWindow = data.nominal_max_output
                ? formatWindow(data.nominal_max_output) + ' token'
                : '未获取（上游未返回，请按服务商文档填写）';
            var windows = '<div class="probe-window">'
                + '<div class="probe-window-title">上下文窗口（可直接填入 Agent 工具）</div>'
                + '<div class="probe-window-row"><span>输入上下文</span><b>' + formatWindow(data.safe_max_input) + ' token</b></div>'
                + '<div class="probe-window-row"><span>最大输出</span><b>' + outputWindow + '</b></div>'
                + '</div>';

            var rows = kv('建议网关 guard_limit', formatWindow(data.guard_limit) + ' token')
                + kv('二分上界（首个不可用点）', formatTokens(data.upper_bound) + ' token');
            if (data.nominal_context) {
                rows += kv('上游标称上下文（总窗口）', formatWindow(data.nominal_context) + ' token');
            }
            rows += kv('探测次数 / 耗时', data.attempts + ' 次 / ' + Math.round((data.duration_ms || 0) / 1000) + 's');

            resultEl.html('<div class="probe-result-card">'
                + '<div class="probe-result-title">探测结果</div>' + windows + rows
                + '<div class="probe-result-formula">guard_limit = 安全输入上限 - 预留输出 ' + formatTokens(data.reserve_output)
                + ' - 安全余量 ' + formatTokens(data.safety_gap) + '（总窗口 = 输入 messages + 输出 max_tokens）</div>'
                + '<div class="probe-result-tips">输入上下文为实测值：更大规模已出现硬超限或被静默截断，可直接填入 Agent 工具的上下文窗口；若同时限制输入与输出，请填 guard_limit。最大输出取自上游 /models 元信息，未返回时需按服务商文档填写。</div>'
                + '</div>');
        }

        function handleProbeEvent(evt) {
            switch (evt.type) {
                case 'stage':
                    summaryEl.text(evt.message || '');
                    appendLog('· ' + (evt.message || ''));
                    break;
                case 'nominal':
                    if (evt.context) {
                        appendLog('· 上游元信息：标称上下文 ' + formatTokens(evt.context) + ' token，最大输出 '
                            + formatTokens(evt.max_output) + ' token（仅作初值，仍需实测）');
                    } else {
                        appendLog('· 上游未返回上下文元信息，按默认 128K 作为探测上界');
                    }
                    break;
                case 'probe_start':
                    summaryEl.text('正在探测 ' + formatTokens(evt.target) + ' token…');
                    appendLog('第 ' + evt.attempt + ' 次：目标 ' + formatTokens(evt.target)
                        + ' token（本地估算 ' + formatTokens(evt.estimated) + '）');
                    break;
                case 'probe_result':
                    var detail = '    → ' + (PROBE_RESULT_TEXT[evt.result] || evt.result);
                    if (evt.prompt_tokens) {
                        detail += '，上游计费输入 ' + formatTokens(evt.prompt_tokens) + ' token';
                    }
                    detail += '，耗时 ' + Math.round((evt.duration_ms || 0) / 1000) + 's';
                    appendLog(detail, 'probe-' + evt.result);
                    // 非成功结果展示模型回复片段，便于区分「真截断」与「未按指令回显」
                    if (evt.result !== 'ok' && evt.reply) {
                        var reply = String(evt.reply);
                        if (reply.length > 120) {
                            reply = reply.slice(0, 120) + '…';
                        }
                        appendLog('      回复：' + reply, 'probe-' + evt.result);
                    }
                    break;
                case 'done':
                    summaryEl.text('探测完成');
                    appendLog('· 探测完成：输入上下文 ' + formatWindow(evt.safe_max_input) + ' token，最大输出 '
                        + (evt.nominal_max_output ? formatWindow(evt.nominal_max_output) + ' token' : '未获取'));
                    renderProbeResult(evt);
                    break;
                case 'error':
                    summaryEl.html('<span class="error-text">探测中止</span>');
                    appendLog('错误：' + (evt.message || '未知错误'), 'probe-error');
                    break;
            }
        }

        fetch('/admin/cmspro/aiproxy/api/settings/probe-context', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                protocol: params.protocol,
                base_url: params.baseUrl,
                api_key: params.apiKey,
                model: params.model,
            })
        }).then(function(response) {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            var reader = response.body.getReader();
            var decoder = new TextDecoder();
            var buffer = '';

            function readStream() {
                return reader.read().then(function(result) {
                    if (result.done) {
                        return;
                    }
                    buffer += decoder.decode(result.value, { stream: true });
                    var lines = buffer.split('\n');
                    buffer = lines.pop();
                    for (var i = 0; i < lines.length; i++) {
                        var line = lines[i].trim();
                        if (!line.startsWith('data: ')) {
                            continue;
                        }
                        var data = line.slice(6);
                        if (data === '[DONE]') {
                            continue;
                        }
                        try {
                            handleProbeEvent(JSON.parse(data));
                        } catch (e) {
                            // 忽略单行解析错误，继续处理后续事件
                        }
                    }
                    return readStream();
                });
            }

            return readStream();
        }).catch(function(err) {
            summaryEl.html('<span class="error-text">探测失败</span>');
            appendLog('请求失败：' + err.message, 'probe-error');
        });
    }

    // 弹出模型选择层
    function openModelPicker(models, count) {
        var rows = models.map(function(m) {
            return '<tr>'
                + '<td style="word-break:break-all;">' + escapeHtml(m.id) + '</td>'
                + '<td>' + escapeHtml(m.name) + '</td>'
                + '<td>' + escapeHtml(m.type || '') + '</td>'
                + '<td><button type="button" class="layui-btn layui-btn-xs layui-btn-normal btn-pick-model" data-id="' + escapeHtml(m.id) + '">选择</button></td>'
                + '</tr>';
        }).join('');

        var html = '<div style="padding:15px;">'
            + '<div style="margin-bottom:10px;color:#666;">共 ' + count + ' 个模型，点击「选择」填充到模型 ID</div>'
            + '<div style="max-height:380px;overflow:auto;">'
            + '<table class="layui-table" style="margin:0;">'
            + '<colgroup><col width="35%"><col width="30%"><col width="20%"><col></colgroup>'
            + '<thead><tr><th>模型 ID</th><th>名称</th><th>类型</th><th>操作</th></tr></thead>'
            + '<tbody>' + rows + '</tbody>'
            + '</table></div></div>';

        layer.open({
            type: 1,
            title: '选择模型',
            area: ['600px', '500px'],
            shade: 0.3,
            content: html,
            success: function(layero) {
                layero.find('.btn-pick-model').on('click', function() {
                    var modelId = $(this).data('id');
                    $('input[name="test_model"]').val(modelId);
                    layer.closeAll();
                    layer.msg('已选择模型：' + modelId, { icon: 1, time: 1500 });
                });
            }
        });
    }

    function escapeHtml(text) {
        return String(text == null ? '' : text).replace(/[&<>"']/g, function(s) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s];
        });
    }

    $('#send-chat').on('click', function() {
        var baseUrl = $('input[name="test_base_url"]').val().replace(/\/+$/, '');
        var apiKey = $('input[name="test_api_key"]').val();
        var model = $('input[name="test_model"]').val();
        var message = $('#chat-message').val().trim();
        var protocol = $('select[name="test_protocol"]').val();

        if (!baseUrl || !model || !message) {
            layer.msg('请填写完整的接口地址、模型 ID 和消息内容', { icon: 2, time: 1500 });
            return;
        }

        appendChat('user', message);
        chatMessages.push({ role: 'user', content: message });
        $('#chat-message').val('');

        var loading = layer.load();
        var streamEls = appendStreamChat('assistant');

        // 通过后端 PHP 代理请求上游接口，避免浏览器直接请求上游时因 CORS / Mixed Content 被拦截
        fetch('/admin/cmspro/aiproxy/api/settings/test-chat', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                protocol: protocol,
                base_url: baseUrl,
                api_key: apiKey,
                model: model,
                messages: chatMessages,
                // 推理强度：选「关闭」时不下发，保持上游默认行为
                reasoning_effort: $('select[name="test_reasoning_effort"]').val() || undefined,
            })
        }).then(function(response) {
            layer.close(loading);
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            var reader = response.body.getReader();
            var decoder = new TextDecoder();
            var fullContent = '';
            var fullThinking = '';
            var buffer = '';
            var currentEvent = null;

            // 按协议从 SSE 数据块中提取增量文本
            function extractDeltaText(json) {
                switch (protocol) {
                    case 'gemini':
                        // 跳过 thought===true 的 part（思考内容），避免思考被当作正式回复
                        if (json.candidates && json.candidates[0] && json.candidates[0].content && json.candidates[0].content.parts) {
                            var text = '';
                            json.candidates[0].content.parts.forEach(function(p) {
                                if (p && p.text && p.thought !== true) text += p.text;
                            });
                            return text;
                        }
                        return '';
                    case 'anthropic':
                        if (json.type === 'content_block_delta' && json.delta && json.delta.type === 'text_delta' && json.delta.text) {
                            return json.delta.text;
                        }
                        if (currentEvent === 'content_block_delta' && json.delta && json.delta.text) {
                            return json.delta.text;
                        }
                        return '';
                    default: // openai
                        var delta = json.choices && json.choices[0] && json.choices[0].delta;
                        return (delta && delta.content) || '';
                }
            }

            // 从 SSE 数据块中提取思考过程增量文本（响应慢时作为进度反馈）
            function extractDeltaThinking(json) {
                switch (protocol) {
                    case 'gemini':
                        if (json.candidates && json.candidates[0] && json.candidates[0].content && json.candidates[0].content.parts) {
                            var thinking = '';
                            json.candidates[0].content.parts.forEach(function(p) {
                                if (p && p.text && p.thought === true) thinking += p.text;
                            });
                            return thinking;
                        }
                        return '';
                    case 'anthropic':
                        if (json.type === 'content_block_delta' && json.delta && json.delta.type === 'thinking_delta' && json.delta.thinking) {
                            return json.delta.thinking;
                        }
                        if (currentEvent === 'content_block_delta' && json.delta && json.delta.type === 'thinking_delta' && json.delta.thinking) {
                            return json.delta.thinking;
                        }
                        return '';
                    default: // openai
                        var delta = json.choices && json.choices[0] && json.choices[0].delta;
                        if (!delta) return '';
                        return delta.reasoning_content || delta.reasoning || '';
                }
            }

            function readStream() {
                return reader.read().then(function(result) {
                    if (result.done) {
                        if (fullContent) {
                            chatMessages.push({ role: 'assistant', content: fullContent });
                            if (typeof marked !== 'undefined') {
                                streamEls.mdContent.html(marked.parse(fullContent));
                            }
                        }
                        return;
                    }
                    buffer += decoder.decode(result.value, { stream: true });
                    var lines = buffer.split('\n');
                    buffer = lines.pop(); // 最后一行可能不完整，保留到下次处理
                    for (var i = 0; i < lines.length; i++) {
                        var line = lines[i].trim();
                        if (!line) {
                            currentEvent = null;
                            continue;
                        }
                        if (line.startsWith('event: ')) {
                            currentEvent = line.slice(7);
                            continue;
                        }
                        if (!line.startsWith('data: ')) continue;
                        var data = line.slice(6);
                        if (data === '[DONE]') {
                            if (fullContent) {
                                chatMessages.push({ role: 'assistant', content: fullContent });
                                if (typeof marked !== 'undefined') {
                                    streamEls.mdContent.html(marked.parse(fullContent));
                                }
                            }
                            return;
                        }
                        try {
                            var json = JSON.parse(data);
                            if (json.error) {
                                var errMsg = json.error.message || JSON.stringify(json.error);
                                if (json.error.detail) {
                                    errMsg += '<br><span style="font-size:12px;color:#999;">详情：' + $('<div>').text(json.error.detail).html().substring(0, 500) + '</span>';
                                }
                                streamEls.content.html('<span class="error-text">上游错误：' + errMsg + '</span>');
                                return;
                            }
                            var thinking = extractDeltaThinking(json);
                            if (thinking) {
                                fullThinking += thinking;
                                streamEls.thinkingWrap.show();
                                streamEls.thinking.text(fullThinking);
                                streamEls.thinkingWrap.scrollTop(streamEls.thinkingWrap[0].scrollHeight);
                                $('#chat-box').scrollTop($('#chat-box')[0].scrollHeight);
                            }
                            var text = extractDeltaText(json);
                            if (text) {
                                fullContent += text;
                                streamEls.content.text(fullContent);
                                $('#chat-box').scrollTop($('#chat-box')[0].scrollHeight);
                            }
                        } catch (e) {
                            // 忽略单行解析错误，继续处理后续数据
                        }
                    }
                    return readStream();
                });
            }
            return readStream();
        }).catch(function(err) {
            layer.close(loading);
            streamEls.content.html('<span class="error-text">请求失败：' + err.message + '</span>');
        });
    });

    // 快捷测试语
    $('.quick-phrase-tag').on('click', function() {
        $('#chat-message').val($(this).data('text')).focus();
    });

    $('#clear-chat').on('click', function() {
        chatMessages = [];
        $('#chat-box').html('<div class="chat-empty">请输入消息开始测试</div>');
    });

    // 默认加载系统配置中的 API 密钥
    function initFromSettings() {
        if (channelId) return; // 有渠道参数时由 initFromChannel 填充
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/settings',
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                if (res.code === 0 && res.data && res.data.api_key) {
                    $('input[name="test_api_key"]').val(res.data.api_key);
                }
            }
        });
    }

    // 来自渠道「测试对话」入口：自动填充接口地址、密钥、协议、模型
    function initFromChannel() {
        if (!channelId) return;
        if (presetModel) {
            $('input[name="test_model"]').val(presetModel);
        }
        var loadIdx = layer.load(1, { shade: [0.3, '#000'] });
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/channels/' + channelId,
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                layer.close(loadIdx);
                if (res.code !== 0 || !res.data) {
                    layer.msg(res.message || '加载渠道信息失败', { icon: 2, time: 2000 });
                    return;
                }
                var ch = res.data;
                if (ch.api_base) {
                    $('input[name="test_base_url"]').val(ch.api_base.replace(/\/+$/, ''));
                }
                // 多Key模式仅使用第一个Key，单Key模式直接使用 api_key
                // keys 元素为 {key, remark} 对象（兼容旧数据字符串），直接取对象会填充 [object Object]
                var firstKey = ch.keys && ch.keys.length
                    ? (typeof ch.keys[0] === 'string' ? ch.keys[0] : (ch.keys[0].key || ''))
                    : '';
                var testKey = ch.is_multi_key ? firstKey : (ch.api_key || '');
                if (testKey) {
                    $('input[name="test_api_key"]').val(testKey);
                }
                $('select[name="test_protocol"]').val(mapProtocol(ch.upstream_protocol));
                form.render('select', 'testForm');
                layer.msg('已根据渠道自动填充配置', { icon: 1, time: 1500 });
            },
            error: function() {
                layer.close(loadIdx);
                layer.msg('请求失败', { icon: 2, time: 1500 });
            }
        });
    }

    initFromSettings();
    initFromChannel();
});
</script>
</body>
</html>
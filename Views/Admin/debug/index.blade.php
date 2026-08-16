<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <title>协议调试</title>
    <link rel="stylesheet" href="/static/layui/css/layui.css">
</head>
<body>
<div class="layui-container" style="padding: 20px;">
    <fieldset class="layui-elem-field">
        <legend>协议调试 —— 请求链路可视化</legend>
        <div class="layui-field-box">
            <div class="layui-row" style="margin-bottom: 15px;">
                <div class="layui-col-md3">
                    <select name="channel_id" lay-verify="required" lay-search>
                        <option value="">选择渠道</option>
                        @foreach($channels as $ch)
                            <option value="{{ $ch['id'] }}">{{ $ch['name'] }} ({{ $ch['upstream_protocol'] ?: $ch['provider'] }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="layui-col-md2" style="padding-left: 10px;">
                    <select name="protocol" lay-verify="required">
                        <option value="openai.chat_completions">OpenAI Chat</option>
                        <option value="gemini.generate_content">Gemini genContent</option>
                        <option value="anthropic.messages">Anthropic Messages</option>
                    </select>
                </div>
                <div class="layui-col-md2" style="padding-left: 10px;">
                    <input type="text" name="model" placeholder="模型名" value="gpt-4o" class="layui-input">
                </div>
                <div class="layui-col-md2" style="padding-left: 10px;">
                    <input type="text" name="message" placeholder="测试消息" value="Hello, 你好！" class="layui-input">
                </div>
                <div class="layui-col-md2" style="padding-left: 10px;">
                    <button class="layui-btn" id="debugBtn">发送调试请求</button>
                </div>
            </div>

            <div id="debugResult" style="display:none; margin-top: 15px;">
                <div class="layui-tab" lay-filter="debugTab">
                    <ul class="layui-tab-title">
                        <li class="layui-this">入站原始</li>
                        <li>标准请求</li>
                        <li>上游请求</li>
                        <li>上游响应</li>
                        <li>标准响应</li>
                        <li>最终响应</li>
                    </ul>
                    <div class="layui-tab-content" style="max-height: 500px; overflow-y: auto;">
                        <div class="layui-tab-item layui-show" id="pane-inbound"></div>
                        <div class="layui-tab-item" id="pane-canonical-req"></div>
                        <div class="layui-tab-item" id="pane-upstream-req"></div>
                        <div class="layui-tab-item" id="pane-upstream-resp"></div>
                        <div class="layui-tab-item" id="pane-canonical-resp"></div>
                        <div class="layui-tab-item" id="pane-final"></div>
                    </div>
                </div>
                <div id="debugError" style="display:none; color: red; margin-top: 10px;"></div>
            </div>
        </div>
    </fieldset>
</div>

<script src="/static/layui/layui.js"></script>
<script>
layui.use(['jquery', 'element', 'form'], function() {
    var $ = layui.$;
    var element = layui.element;
    var form = layui.form;
    form.render();

    function showJSON(data) {
        return '<pre style="background:#f5f5f5;padding:10px;border-radius:4px;overflow-x:auto;">'
            + JSON.stringify(data, null, 2)
            + '</pre>';
    }

    $('#debugBtn').click(function() {
        var channelId = $('select[name="channel_id"]').val();
        var protocol = $('select[name="protocol"]').val();
        var model = $('input[name="model"]').val();
        var message = $('input[name="message"]').val();

        if (!channelId || !model) {
            layer.msg('请选择渠道并填写模型名', {icon: 2});
            return;
        }

        var btn = $(this);
        btn.addClass('layui-btn-disabled').text('请求中...');

        $.post('/admin/cmspro/aiproxy/api/debug/test', {
            channel_id: channelId,
            protocol: protocol,
            model: model,
            message: message
        }, function(r) {
            btn.removeClass('layui-btn-disabled').text('发送调试请求');
            $('#debugResult').show();

            if (r.code === 0 && r.data) {
                var d = r.data;

                $('#pane-inbound').html(showJSON(d.step1_inbound_raw || {}));
                $('#pane-canonical-req').html(showJSON(d.step2_canonical_request || {}));
                $('#pane-upstream-req').html(showJSON(d.step3_upstream_request || {}));
                $('#pane-upstream-resp').html(showJSON(d.step4_upstream_response || {}));
                $('#pane-canonical-resp').html(showJSON(d.step5_canonical_response || {}));
                $('#pane-final').html(showJSON(d.step6_final_response || {}));

                if (d.error) {
                    $('#debugError').show().html('<b>错误：</b>' + d.error.message + '<br><small>' + d.error.file + '</small>');
                } else {
                    $('#debugError').hide();
                }
            } else {
                $('#debugError').show().html('<b>错误：</b>' + (r.message || '未知错误'));
            }
        }, 'json').fail(function() {
            btn.removeClass('layui-btn-disabled').text('发送调试请求');
            $('#debugError').show().html('<b>错误：</b>网络请求失败');
        });
    });
});
</script>
</body>
</html>

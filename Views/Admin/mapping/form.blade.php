<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>映射编辑</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; overflow: hidden; background: #fff; }
        *, *::before, *::after { box-sizing: border-box; }
        .layui-form { height: 100%; background: #fff; }
        .layui-form > .layui-row { height: calc(100vh - 52px); overflow-y: auto; padding: 15px; margin: 0; background: #fff; }
        .bottom { height: 52px; background: #fff; border-top: 1px solid #e6e6e6; text-align: right; }
        .bottom .button-container { display: inline-block; line-height: 52px; padding-right: 15px; }
        .bottom .button-container button { margin-left: 10px; }
        .layui-form-label { white-space: nowrap; }
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .required-mark { color: #ff5722; margin-right: 2px; }
        /* 后端探测结果等动态状态文案（非字段描述，允许灰字常显） */
        .field-status { color: #5f5f5f; font-size: 12px; line-height: 20px; margin-top: 8px; }
    </style>
</head>
<body>
<form class="layui-form" lay-filter="mappingForm">
    <input type="hidden" name="id" id="mappingId">
    <div class="layui-row">
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>分类<i class="layui-icon layui-icon-tips field-tips" data-tips="客户端按分类别名调用，系统在该分类下按优先级挑选渠道"></i></label>
            <div class="layui-input-block">
                <select name="category_id" id="categorySelect" lay-verify="required" lay-search>
                    <option value="">请选择分类</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>渠道<i class="layui-icon layui-icon-tips field-tips" data-tips="该映射实际转发的上游渠道，列表包含已禁用与未配置模型的渠道，便于先建映射再启用"></i></label>
            <div class="layui-input-block">
                <select name="channel_id" id="channelSelect" lay-verify="required" lay-search>
                    <option value="">请选择渠道</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>实际模型<i class="layui-icon layui-icon-tips field-tips" data-tips="上游渠道真实接受的模型名，如 qwen-plus、gpt-4o-mini"></i></label>
            <div class="layui-input-block">
                <input type="text" name="actual_model" lay-verify="required" placeholder="请输入实际模型名，如 qwen-plus" class="layui-input" autocomplete="off" style="width:400px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">客户端名<i class="layui-icon layui-icon-tips field-tips" data-tips="客户端可见的模型名，留空则等同于实际模型名；同名会被优先匹配"></i></label>
            <div class="layui-input-block">
                <input type="text" name="client_model" placeholder="客户端可见的模型名，留空等于实际模型名" class="layui-input" autocomplete="off" style="width:400px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">能力标签<i class="layui-icon layui-icon-tips field-tips" data-tips="声明该模型支持的能力，供调度时按请求特征筛选渠道；不确定时保持「对话」「流式」"></i></label>
            <div class="layui-input-block" id="capabilitiesBlock">
                <input type="checkbox" name="cap_chat" lay-skin="primary" title="对话" checked>
                <input type="checkbox" name="cap_vision" lay-skin="primary" title="视觉">
                <input type="checkbox" name="cap_tools" lay-skin="primary" title="工具调用">
                <input type="checkbox" name="cap_json_mode" lay-skin="primary" title="JSON模式">
                <input type="checkbox" name="cap_stream" lay-skin="primary" title="流式" checked>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">上下文上限<i class="layui-icon layui-icon-tips field-tips" data-tips="上游模型的总 token 上限；填写后代理会自动截断超出范围的 max_tokens，避免输出被上游截断"></i></label>
            <div class="layui-input-block">
                <div class="layui-input-inline" style="width:200px;">
                    <input type="number" name="context_length" id="contextLengthInput" placeholder="总 token 上限，如 128000" class="layui-input">
                </div>
                <div class="layui-input-inline" style="width:200px;">
                    <input type="number" name="max_output_tokens" id="maxOutputTokensInput" placeholder="最大输出，如 8192" class="layui-input">
                </div>
                <div class="layui-input-inline">
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="probeBtn"><i class="fa fa-magic"></i> 测试上限</button>
                </div>
                <div class="field-status" id="probeHint">填写后调用将自动截断 max_tokens 防止输出被截断</div>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">参数规则<i class="layui-icon layui-icon-tips field-tips" data-tips="定义参数取值范围与默认值，客户端传参超出范围时按规则处理。JSON 示例：{&quot;temperature&quot;:{&quot;max&quot;:2}}"></i></label>
            <div class="layui-input-block">
                <textarea name="parameter_rules" placeholder='JSON配置，如 {"temperature":{"max":2},"max_tokens":{"default":4096}}' class="layui-textarea" rows="3" style="max-width:560px;"></textarea>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">模型别名<i class="layui-icon layui-icon-tips field-tips" data-tips="JSON 数组，多个客户端模型名可映射到同一个上游模型，如 [&quot;gpt-4o&quot;,&quot;gpt-4o-2024-05-13&quot;]"></i></label>
            <div class="layui-input-block">
                <textarea name="model_aliases" placeholder='JSON数组，如 ["gpt-4o","gpt-4o-2024-05-13"]' class="layui-textarea" rows="2" style="max-width:560px;"></textarea>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">优先级<i class="layui-icon layui-icon-tips field-tips" data-tips="同一分类下数值越大越优先被调度；动态优先级开启后会在该值基线上下浮动"></i></label>
            <div class="layui-input-block">
                <input type="number" name="priority" value="0" class="layui-input" style="width:150px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">状态<i class="layui-icon layui-icon-tips field-tips" data-tips="禁用后该映射不参与调度，渠道与配额配置保留"></i></label>
            <div class="layui-input-block">
                <input type="checkbox" name="status" lay-skin="switch" lay-text="启用|禁用" value="1" checked>
            </div>
        </div>
    </div>
    <div class="bottom">
        <div class="button-container">
            <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="submitForm">
                <i class="layui-icon layui-icon-ok"></i> 提交保存
            </button>
            <button type="reset" class="layui-btn layui-btn-primary layui-btn-sm">
                <i class="layui-icon layui-icon-refresh"></i> 重置
            </button>
        </div>
    </div>
</form>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function() {
    var form = layui.form,
        layer = layui.layer,
        $ = layui.jquery;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    // 字段说明：表单名称右侧问号图标悬停展示 tips
    $(document).on('mouseenter', '.field-tips', function() {
        var $icon = $(this);
        if (!$icon.attr('data-tips')) { return; }
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    }).on('mouseleave', '.field-tips', function() {
        layer.closeAll('tips');
    });

    var editId = new URLSearchParams(window.location.search).get('id');
    var copyId = new URLSearchParams(window.location.search).get('copy_id');
    var isCopy = !!copyId;

    // 加载分类下拉选项
    $.get('/admin/cmspro/aiproxy/api/categories/all', function(r) {
        if (r.code === 0 && r.data) {
            var html = '<option value="">请选择分类</option>';
            for (var i = 0; i < r.data.length; i++) {
                html += '<option value="' + r.data[i].id + '">' + r.data[i].name + '</option>';
            }
            $('#categorySelect').html(html);
            if (editId || copyId) { loadMappingData(); } else { form.render('select'); }
        }
    });

    // 加载渠道下拉选项（全量，不分页）
    // 显示全部状态的渠道：新渠道需先添加映射才能启用，若只显示启用渠道会形成"无法加映射→无法启用"死锁
    $.get('/admin/cmspro/aiproxy/api/channels/all', function(r) {
        if (r.code === 0 && r.data) {
            var statusLabels = {0: '已禁用', 2: '未配置模型', 3: '已停用'};
            var html = '<option value="">请选择渠道</option>';
            for (var i = 0; i < r.data.length; i++) {
                var ch = r.data[i];
                var suffix = statusLabels[ch.status] ? '（' + statusLabels[ch.status] + '）' : '';
                html += '<option value="' + ch.id + '">' + ch.name + suffix + '</option>';
            }
            $('#channelSelect').html(html);
            if (editId || copyId) { loadMappingData(); } else { form.render('select'); }
        }
    });

    // 编辑/复制模式：加载映射数据
    var dataLoaded = false;
    function loadMappingData() {
        if (dataLoaded) return;
        // 确保分类和渠道下拉都已加载
        if ($('#categorySelect option').length <= 1 || $('#channelSelect option').length <= 1) return;
        dataLoaded = true;

        var loadId = copyId || editId;
        $.get('/admin/cmspro/aiproxy/api/mappings/' + loadId, function(r) {
            if (r.code === 0 && r.data) {
                var d = r.data;
                form.val('mappingForm', d);

                // 回显能力复选框
                var caps = d.capabilities || [];
                if (caps.length > 0) {
                    $('#capabilitiesBlock input[type=checkbox]').each(function() {
                        var capName = $(this).attr('name').replace('cap_', '');
                        $(this).prop('checked', caps.indexOf(capName) >= 0);
                    });
                }

                // 回显上下文能力字段（从 parameter_rules 提取或直接用接口返回的便捷字段）
                var rulesObj = d.parameter_rules ? (typeof d.parameter_rules === 'string' ? JSON.parse(d.parameter_rules) : d.parameter_rules) : {};
                var ctxLen = d.context_length !== null && d.context_length !== undefined ? d.context_length : (rulesObj.context_length || '');
                var maxOut = d.max_output_tokens !== null && d.max_output_tokens !== undefined ? d.max_output_tokens : (rulesObj.max_output_tokens || '');
                $('#contextLengthInput').val(ctxLen !== '' ? ctxLen : '');
                $('#maxOutputTokensInput').val(maxOut !== '' ? maxOut : '');

                // 回显JSON字段为字符串（剥离已提取的 context_length/max_output_tokens，避免重复）
                if (d.parameter_rules) {
                    var cleanRules = $.extend({}, rulesObj);
                    delete cleanRules.context_length;
                    delete cleanRules.max_output_tokens;
                    $('textarea[name="parameter_rules"]').val(Object.keys(cleanRules).length > 0 ? JSON.stringify(cleanRules) : '');
                }
                if (d.model_aliases) {
                    $('textarea[name="model_aliases"]').val(typeof d.model_aliases === 'string' ? d.model_aliases : JSON.stringify(d.model_aliases));
                }

                // 复制模式：清除id，作为新建记录
                if (isCopy) {
                    $('#mappingId').val('');
                }
                form.render('select');
                form.render('checkbox');
            } else {
                layer.msg(r.message || '加载数据失败', {icon:2});
            }
        });
    }

    form.on('submit(submitForm)', function(d) {
        var url = editId ? '/admin/cmspro/aiproxy/api/mappings/' + editId : '/admin/cmspro/aiproxy/api/mappings';
        var method = editId ? 'PUT' : 'POST';

        // 构建 capabilities 数组
        var caps = [];
        if (d.field.cap_chat === '1' || d.field.cap_chat === 'on') caps.push('chat');
        if (d.field.cap_vision === '1' || d.field.cap_vision === 'on') caps.push('vision');
        if (d.field.cap_tools === '1' || d.field.cap_tools === 'on') caps.push('tools');
        if (d.field.cap_json_mode === '1' || d.field.cap_json_mode === 'on') caps.push('json_mode');
        if (d.field.cap_stream === '1' || d.field.cap_stream === 'on') caps.push('stream');

        // 合并 parameter_rules：原始 JSON + 上下文能力字段
        var baseRules = {};
        if (d.field.parameter_rules && d.field.parameter_rules.trim() !== '') {
            try {
                baseRules = JSON.parse(d.field.parameter_rules);
                if (typeof baseRules !== 'object' || baseRules === null) baseRules = {};
            } catch(e) {
                layer.msg('参数规则 JSON 格式错误', {icon:2});
                return false;
            }
        }
        var ctxLen = parseInt($('#contextLengthInput').val()) || null;
        var maxOut = parseInt($('#maxOutputTokensInput').val()) || null;
        if (ctxLen !== null) baseRules.context_length = ctxLen;
        if (maxOut !== null) baseRules.max_output_tokens = maxOut;

        var payload = {
            category_id: d.field.category_id,
            channel_id: d.field.channel_id,
            actual_model: d.field.actual_model,
            client_model: d.field.client_model || '',
            capabilities: caps,
            parameter_rules: Object.keys(baseRules).length > 0 ? baseRules : null,
            model_aliases: d.field.model_aliases ? JSON.parse(d.field.model_aliases) : null,
            priority: d.field.priority,
            status: d.field.status ? 1 : 0
        };

        $.ajax({
            url: url,
            type: method,
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function(r) {
                if (r.code === 0) {
                    layer.msg('保存成功', {icon:1}, function() {
                        var parentIndex = parent.layer.getFrameIndex(window.name);
                        parent.layer.close(parentIndex);
                        parent.layui.table.reload('mapping-table');
                    });
                } else {
                    layer.msg(r.message || '保存失败', {icon:2});
                }
            },
            error: function() { layer.msg('请求失败', {icon:2}); }
        });
        return false;
    });

    // 测试上限按钮：调用探测接口获取上游模型的上下文能力
    $(document).on('click', '#probeBtn', function() {
        var channelId = $('#channelSelect').val();
        var actualModel = $('input[name="actual_model"]').val();

        if (!channelId) {
            layer.msg('请先选择渠道', {icon:2});
            return;
        }
        if (!actualModel) {
            layer.msg('请先填写实际模型名', {icon:2});
            return;
        }

        var loadIdx = layer.load(1, {shade:[0.3, '#000'], content:'探测中...'});
        $('#probeHint').text('正在向上游发送测试请求...');

        $.ajax({
            url: '/admin/cmspro/aiproxy/api/mappings/probe',
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({ channel_id: parseInt(channelId), actual_model: actualModel }),
            success: function(r) {
                layer.close(loadIdx);
                if (r.code === 0 && r.data) {
                    var d = r.data;
                    var ctxLen = d.context_length;
                    var maxOut = d.max_output_tokens;

                    if (ctxLen !== null && ctxLen !== undefined) {
                        $('#contextLengthInput').val(ctxLen);
                    }
                    if (maxOut !== null && maxOut !== undefined) {
                        $('#maxOutputTokensInput').val(maxOut);
                    }

                    var sourceText = {chat_response:'响应字段', models_endpoint:'/models元数据', none:'未探测到'}[d.source] || d.source;
                    var hint = '探测完成（来源：' + sourceText + '，发现模型 ' + (d.discovered_count || 0) + ' 个）';
                    if (d.error) {
                        hint += '；连通性异常：' + d.error.substring(0, 100);
                    }
                    if (ctxLen === null) {
                        hint += '；建议参考模型官方文档手工填写 context_length';
                    }
                    $('#probeHint').text(hint);
                    layer.msg('探测完成', {icon:1});
                } else {
                    $('#probeHint').text('探测失败：' + (r.message || '未知错误'));
                    layer.msg(r.message || '探测失败', {icon:2});
                }
            },
            error: function(xhr) {
                layer.close(loadIdx);
                var msg = '请求失败';
                try { var r = JSON.parse(xhr.responseText); if (r.message) msg = r.message; } catch(e) {}
                $('#probeHint').text('探测失败：' + msg);
                layer.msg(msg, {icon:2});
            }
        });
    });
});
</script>
</body>
</html>

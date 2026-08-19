<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>渠道管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="channelFilter">
                <div class="layui-form-item layui-inline-group">
                    <div class="layui-inline">
                        <label class="layui-form-label">供应商</label>
                        <div class="layui-input-inline" style="width:150px;">
                            <select name="provider">
                                <option value="">全部供应商</option>
                                <option value="dashscope">DashScope</option>
                                <option value="zhipu">智谱</option>
                                <option value="deepseek">DeepSeek</option>
                                <option value="yi">零一万物</option>
                                <option value="groq">Groq</option>
                                <option value="together">Together</option>
                                <option value="openrouter">OpenRouter</option>
                                <option value="gemini">Gemini</option>
                                <option value="custom">自定义</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">渠道名称</label>
                        <div class="layui-input-inline" style="width:180px;">
                            <input type="text" name="name" placeholder="输入渠道名称搜索" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">状态</label>
                        <div class="layui-input-inline" style="width:120px;">
                            <select name="status">
                                <option value="">全部状态</option>
                                <option value="1">启用</option>
                                <option value="0">禁用</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="btnSearch"><i class="fa fa-search"></i> 查询</button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary"><i class="fa fa-refresh"></i> 重置</button>
                    </div>
                </div>
            </form>
            <table id="channel-table" lay-filter="channel-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="channel-toolbar">
    <button class="layui-btn layui-btn-sm" lay-event="add"><i class="fa fa-plus"></i> 新增渠道</button>
    <button class="layui-btn layui-btn-sm layui-btn-danger" lay-event="batchDel"><i class="fa fa-trash"></i> 批量删除</button>
</script>

<script type="text/html" id="channel-status-tpl">
@verbatim
    <input type="checkbox" name="status" value="{{ d.id }}" lay-skin="switch" lay-text="启用|禁用" lay-filter="channel-status" {{ d.status == 1 ? 'checked' : '' }} />
@endverbatim
</script>

<script type="text/html" id="channel-api-key-tpl">
@verbatim
    {{# if(d.api_key){ }}<span title="{{ d.api_key }}">{{ d.api_key }}</span>
    {{# } else { }}<span style="color:#999;">未配置</span>
    {{# } }}
@endverbatim
</script>

<script type="text/html" id="channel-bar">
@verbatim
    <a class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
    <a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="test">映射</a>
    {{# if(d.status !== 3){ }}
    <a class="layui-btn layui-btn-xs" style="background:#888;border-color:#888;" lay-event="stop">停用</a>
    {{# } }}
    <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'layer'], function(){
    var table = layui.table,
        form = layui.form,
        $ = layui.jquery,
        layer = layui.layer;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    function escapeHtml(text) {
        return String(text || '').replace(/[&<>"']/g, function(s) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[s];
        });
    }

    /**
     * 打开渠道详情弹窗（只读）
     */
    function openChannelDetailLayer(channelId, channelName) {
        var loadIdx = layer.load(1, {shade:[0.3, '#000']});
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/channels/' + channelId,
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                layer.close(loadIdx);
                if (res.code !== 0 || !res.data) {
                    layer.msg(res.message || '加载渠道详情失败', {icon:2});
                    return;
                }
                renderChannelDetailLayer(channelId, channelName, res.data);
            },
            error: function() {
                layer.close(loadIdx);
                layer.msg('请求失败', {icon:2});
            }
        });
    }

    function renderChannelDetailLayer(channelId, channelName, d) {
        function fmt(val, placeholder) {
            if (val === null || val === undefined || val === '') return '<span style="color:#999;">' + (placeholder || '-') + '</span>';
            return escapeHtml(val);
        }
        function fmtJson(val) {
            if (val === null || val === undefined || val === '') return '<span style="color:#999;">-</span>';
            var str = typeof val === 'string' ? val : JSON.stringify(val, null, 2);
            return '<pre style="margin:0;background:#f8f8f8;padding:6px;border-radius:2px;max-height:120px;overflow:auto;font-size:12px;">' + escapeHtml(str) + '</pre>';
        }

        var providerLabels = {
            dashscope:'DashScope (通义千问)', zhipu:'智谱 (GLM)', deepseek:'DeepSeek', yi:'零一万物 (Yi)',
            groq:'Groq', together:'Together', openrouter:'OpenRouter', gemini:'Gemini', anthropic:'Anthropic', custom:'自定义'
        };
        var authTypeLabels = { bearer:'Bearer Token', query_key:'Query参数', header_key:'自定义Header' };
        var protocolLabels = { openai_compatible:'OpenAI Compatible', gemini:'Gemini', anthropic:'Anthropic' };

        var statusBadge = d.status == 1
            ? '<span class="layui-badge layui-bg-green">启用</span>'
            : (d.status == 2
                ? '<span class="layui-badge" style="background:#FFB800;">未配置模型</span>'
                : (d.status == 3
                    ? '<span class="layui-badge" style="background:#888;">已停用</span>'
                    : '<span class="layui-badge">禁用</span>'));

        var html = '';
        html += '<div style="padding:15px;max-height:560px;overflow:auto;">';

        // 基础信息
        html += '<div style="font-weight:bold;border-left:3px solid #1E9FFF;padding-left:8px;margin-bottom:10px;">基础信息</div>';
        html += '<table class="layui-table" style="margin-bottom:18px;">';
        html += '<colgroup><col width="120"><col></colgroup>';
        html += '<tbody>';
        html += '<tr><td style="background:#fafafa;">渠道ID</td><td>' + d.id + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">名称</td><td>' + fmt(d.name) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">供应商</td><td>' + (providerLabels[d.provider] || fmt(d.provider)) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">上游协议</td><td>' + (protocolLabels[d.upstream_protocol] || fmt(d.upstream_protocol)) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">分组</td><td>' + fmt(d.group_name) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">标签</td><td>' + fmt(d.tag) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">API地址</td><td style="word-break:break-all;">' + fmt(d.api_base) + '</td></tr>';
        // Key 显示：单Key明文展示，多Key显示查看按钮
        if (d.is_multi_key) {
            var keyCount = d.key_count || 0;
            var disabledKeyCount = d.disabled_key_count || 0;
            var keySummary = '多Key模式，共 ' + keyCount + ' 个';
            if (disabledKeyCount > 0) {
                keySummary += '（<span style="color:#FF5722;">' + disabledKeyCount + ' 个已禁用</span>）';
            }
            html += '<tr><td style="background:#fafafa;">Key</td><td>' + keySummary + ' <button class="layui-btn layui-btn-xs layui-btn-normal" id="btn-detail-view-keys-inline" style="margin-left:8px;"><i class="fa fa-eye"></i> 查看</button></td></tr>';
        } else {
            html += '<tr><td style="background:#fafafa;">Key</td><td><pre style="margin:0;background:#f8f8f8;padding:6px;border-radius:2px;word-break:break-all;white-space:pre-wrap;">' + fmt(d.api_key) + '</pre></td></tr>';
        }
        html += '<tr><td style="background:#fafafa;">状态</td><td>' + statusBadge + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">优先级</td><td>' + (d.priority || 0) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">超时(秒)</td><td>' + (d.timeout || 60) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">最大重试</td><td>' + (d.max_retries || 1) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">备注</td><td style="word-break:break-all;white-space:pre-wrap;">' + fmt(d.remark) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">创建时间</td><td>' + fmt(d.create_time) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">更新时间</td><td>' + fmt(d.update_time) + '</td></tr>';
        html += '</tbody></table>';

        // 鉴权与高级配置
        html += '<div style="font-weight:bold;border-left:3px solid #FFB800;padding-left:8px;margin-bottom:10px;">鉴权与高级配置</div>';
        html += '<table class="layui-table" style="margin-bottom:18px;">';
        html += '<colgroup><col width="120"><col></colgroup>';
        html += '<tbody>';
        html += '<tr><td style="background:#fafafa;">鉴权方式</td><td>' + (authTypeLabels[d.auth_type] || fmt(d.auth_type)) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">鉴权配置</td><td>' + fmtJson(d.auth_config) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">自定义Header</td><td>' + fmtJson(d.headers_config) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">端点配置</td><td>' + fmtJson(d.endpoint_config) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">协议配置</td><td>' + fmtJson(d.protocol_config) + '</td></tr>';
        html += '<tr><td style="background:#fafafa;">模型发现配置</td><td>' + fmtJson(d.discover_models_config) + '</td></tr>';
        html += '</tbody></table>';

        // 熔断状态
        if (d.circuit_state || d.consecutive_failures !== undefined) {
            html += '<div style="font-weight:bold;border-left:3px solid #FF5722;padding-left:8px;margin-bottom:10px;">熔断状态</div>';
            html += '<table class="layui-table" style="margin-bottom:18px;">';
            html += '<colgroup><col width="120"><col></colgroup>';
            html += '<tbody>';
            var circuitState = d.circuit_state || 'closed';
            var circuitBadge;
            if (circuitState === 'closed') {
                circuitBadge = '<span class="layui-badge layui-bg-green">关闭（正常）</span>';
            } else if (circuitState === 'open') {
                circuitBadge = '<span class="layui-badge">开启（熔断中）</span>';
            } else {
                circuitBadge = '<span class="layui-badge layui-bg-orange">半开（试探中）</span>';
            }
            html += '<tr><td style="background:#fafafa;">熔断状态</td><td>' + circuitBadge + '</td></tr>';
            html += '<tr><td style="background:#fafafa;">连续失败次数</td><td>' + (d.consecutive_failures || 0) + '</td></tr>';
            if (d.disabled_reason) {
                html += '<tr><td style="background:#fafafa;">熔断原因</td><td>' + escapeHtml(d.disabled_reason) + '</td></tr>';
            }
            if (d.disabled_until) {
                html += '<tr><td style="background:#fafafa;">自动恢复时间</td><td>' + escapeHtml(d.disabled_until) + '</td></tr>';
            }
            html += '</tbody></table>';
        }

        // 底部操作按钮
        html += '<div style="text-align:center;margin-top:10px;">';
        html += '<button class="layui-btn layui-btn-normal" id="btn-detail-view-keys"><i class="fa fa-key"></i> 查看Key详情</button>';
        html += '<button class="layui-btn" id="btn-detail-edit" style="margin-left:8px;"><i class="fa fa-edit"></i> 编辑</button>';
        html += '<button class="layui-btn layui-btn-primary" id="btn-detail-close" style="margin-left:8px;">关闭</button>';
        html += '</div>';

        html += '</div>';

        layer.open({
            type: 1,
            title: '渠道详情 - ' + escapeHtml(channelName),
            area: ['720px', '640px'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: html,
            success: function(layero) {
                var btnInline = layero[0].querySelector('#btn-detail-view-keys-inline');
                if (btnInline) {
                    btnInline.addEventListener('click', function() {
                        openChannelKeysLayer(channelId, channelName);
                    });
                }
                layero[0].querySelector('#btn-detail-view-keys').addEventListener('click', function() {
                    openChannelKeysLayer(channelId, channelName);
                });
                layero[0].querySelector('#btn-detail-edit').addEventListener('click', function() {
                    layer.closeAll();
                    layer.open({
                        type: 2,
                        title: '编辑渠道 - ' + channelName,
                        shade: 0.1,
                        area: ['680px', '90%'],
                        content: '/admin/cmspro/aiproxy/channels/form?id=' + channelId
                    });
                });
                layero[0].querySelector('#btn-detail-close').addEventListener('click', function() {
                    layer.closeAll();
                });
            }
        });
    }

    /**
     * 打开渠道Key详情弹窗
     * 显示每个 Key 的状态、禁用原因、禁用时间、自动恢复时间，并支持手动启用
     */
    function openChannelKeysLayer(channelId, channelName) {
        var loadIdx = layer.load(1, {shade:[0.3, '#000']});
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/channels/' + channelId + '/keys',
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                layer.close(loadIdx);
                if (res.code !== 0 || !res.data) {
                    layer.msg(res.message || '加载Key列表失败', {icon:2});
                    return;
                }
                renderChannelKeysLayer(channelId, channelName, res.data);
            },
            error: function() {
                layer.close(loadIdx);
                layer.msg('请求失败', {icon:2});
            }
        });
    }

    function renderChannelKeysLayer(channelId, channelName, data) {
        var items = data.items || [];
        var isMultiKey = data.is_multi_key;
        var title = '渠道Key详情 - ' + escapeHtml(channelName);
        if (isMultiKey) {
            var disabledCount = items.filter(function(k){ return k.status === 0; }).length;
            title += '（共' + items.length + '个' + (disabledCount > 0 ? '，' + disabledCount + '个禁用' : '') + '）';
        } else {
            title += '（单Key模式）';
        }

        var html = '<div style="padding:15px;max-height:520px;overflow:auto;">';
        if (!items.length) {
            html += '<div style="color:#999;text-align:center;padding:30px;">暂无Key记录</div>';
        } else {
            html += '<table class="layui-table" style="margin:0;">';
            html += '<colgroup><col width="60"><col width="180"><col width="120"><col width="120"><col><col width="120"></colgroup>';
            html += '<thead><tr><th>索引</th><th>Key</th><th>备注</th><th>状态</th><th>禁用时间</th><th>禁用原因 / 自动恢复</th><th>操作</th></tr></thead><tbody>';
            items.forEach(function(k) {
                html += '<tr data-key-id="' + k.id + '">';
                html += '<td>Key#' + k.key_index + '</td>';
                html += '<td style="word-break:break-all;font-family:monospace;">' + escapeHtml(k.key_value) + '</td>';
                html += '<td>' + (k.remark ? escapeHtml(k.remark) : '-') + '</td>';

                // 状态徽章
                var statusBadge;
                if (k.status === 1) {
                    statusBadge = '<span class="layui-badge layui-bg-green">启用</span>';
                } else if (k.is_permanent_disabled) {
                    statusBadge = '<span class="layui-badge layui-bg-red">永久禁用</span>';
                } else {
                    statusBadge = '<span class="layui-badge layui-bg-orange">临时禁用</span>';
                }
                html += '<td>' + statusBadge + '</td>';

                // 禁用时间
                html += '<td>' + (k.disabled_time || '-') + '</td>';

                // 禁用原因 + 自动恢复时间
                var reasonHtml = '-';
                if (k.status === 0) {
                    reasonHtml = '<div style="word-break:break-all;">' + escapeHtml(k.disabled_reason || '未知原因') + '</div>';
                    if (!k.is_permanent_disabled && k.disabled_until) {
                        reasonHtml += '<div style="color:#FFB800;margin-top:4px;"><i class="fa fa-clock-o"></i> 自动恢复于 ' + k.disabled_until + '</div>';
                    } else if (k.is_permanent_disabled) {
                        reasonHtml += '<div style="color:#FF5722;margin-top:4px;"><i class="fa fa-lock"></i> 需手动启用</div>';
                    }
                }
                html += '<td>' + reasonHtml + '</td>';

                // 操作按钮
                if (k.status === 0) {
                    html += '<td><button class="layui-btn layui-btn-xs layui-btn-normal btn-enable-key" data-id="' + k.id + '"><i class="fa fa-unlock"></i> 启用此Key</button></td>';
                } else {
                    html += '<td><span style="color:#999;">-</span></td>';
                }
                html += '</tr>';
            });
            html += '</tbody></table>';
            html += '<div style="margin-top:10px;color:#999;font-size:12px;line-height:1.8;">';
            html += '<div><b>禁用策略说明：</b></div>';
            html += '<div>• 401/403 鉴权失败 → 永久禁用，需手动启用</div>';
            html += '<div>• 429 速率限制 → 短期禁用 60 秒后自动恢复</div>';
            html += '<div>• 429 额度耗尽 / 402 → 长期禁用 24 小时后自动恢复</div>';
            html += '<div>• 5xx/超时 → 不禁用，仅本次跳过</div>';
            html += '</div>';
        }
        html += '</div>';

        layer.open({
            type: 1,
            title: title,
            area: ['860px', '600px'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: html,
            success: function(layero) {
                layero[0].querySelectorAll('.btn-enable-key').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        var keyId = this.getAttribute('data-id');
                        var btnEl = this;
                        layer.confirm('确定启用此Key？', {icon:3}, function(idx) {
                            layer.close(idx);
                            $.ajax({
                                url: '/admin/cmspro/aiproxy/api/channel-keys/' + keyId + '/enable',
                                type: 'PUT',
                                dataType: 'json',
                                success: function(r) {
                                    if (r.code === 0) {
                                        layer.msg('Key已启用', {icon:1});
                                        // 重新加载弹窗数据
                                        openChannelKeysLayer(channelId, channelName);
                                        // 同时刷新渠道列表（更新禁用数徽章）
                                        table.reload('channel-table');
                                    } else {
                                        layer.msg(r.message || '启用失败', {icon:2});
                                    }
                                },
                                error: function() { layer.msg('请求失败', {icon:2}); }
                            });
                        });
                    });
                });
            }
        });
    }

    function openModelsLayer(channelId, channelName, models) {
        var items = Array.isArray(models) ? models : [];
        // 并行加载分类列表和已映射模型
        var categories = [];
        var usedModels = {};  // modelName → { category, mappingIds, context_length, max_output_tokens }
        var pending = 2;

        // 构建上下文能力编辑器 HTML（小文本框，可设置并保存）
        // withSave=true（已映射模型）附带保存按钮；未映射模型仅展示文本框，映射后可保存
        function buildContextEditor(modelName, ctxLen, maxOut, withSave) {
            var ctxVal = (ctxLen !== null && ctxLen !== undefined) ? ctxLen : '';
            var maxVal = (maxOut !== null && maxOut !== undefined) ? maxOut : '';
            var inputStyle = 'width:76px;display:inline-block;height:26px;padding:0 6px;font-size:12px;';
            var html = '<div style="margin-top:4px;font-size:12px;white-space:nowrap;">';
            html += '上下文: <input type="number" min="0" class="layui-input ctx-len-input" data-model="' + escapeHtml(modelName) + '" style="' + inputStyle + '" value="' + ctxVal + '" placeholder="未设置"> ';
            html += '最大输出: <input type="number" min="0" class="layui-input ctx-max-input" data-model="' + escapeHtml(modelName) + '" style="' + inputStyle + '" value="' + maxVal + '" placeholder="未设置">';
            if (withSave) {
                html += ' <button type="button" class="layui-btn layui-btn-xs layui-btn-normal btn-save-ctx" data-model="' + escapeHtml(modelName) + '">保存</button>';
            }
            html += '</div>';
            return html;
        }

        function buildContent() {
            var html = '<div class="layui-form" lay-filter="modelMapForm" style="padding:15px;height:520px;overflow:auto;">';
            if (!items.length) {
                html += '<div style="color:#999;">未获取到可用模型</div>';
            } else {
                html += '<table class="layui-table" style="margin:0;" id="modelsListTable">';
                html += '<colgroup><col width="40%"><col width="30%"><col></colgroup>';
                html += '<thead><tr>';
                html += '<th class="model-sort-th" data-col="name" style="cursor:pointer;">模型名称 <i class="layui-icon layui-icon-sort" style="font-size:14px;"></i></th>';
                html += '<th class="model-sort-th" data-col="category" style="cursor:pointer;">映射分类 <i class="layui-icon layui-icon-sort" style="font-size:14px;"></i></th>';
                html += '<th>操作</th>';
                html += '</tr></thead><tbody>';
                items.forEach(function(item) {
                    var modelName = item.name || '';
                    var mapped = usedModels[modelName];
                    html += '<tr data-model="' + escapeHtml(modelName) + '">';
                    html += '<td style="word-break:break-all;" data-sort-name="' + escapeHtml(modelName.toLowerCase()) + '">' + escapeHtml(modelName) + '</td>';
                    if (mapped) {
                        html += '<td data-sort-cat="' + escapeHtml(mapped.category.toLowerCase()) + '"><span class="layui-badge layui-bg-green">' + escapeHtml(mapped.category) + '</span></td>';
                        html += '<td style="white-space:nowrap;">';
                        html += '<button class="layui-btn layui-btn-xs layui-btn-warm btn-probe-limit" data-model="' + escapeHtml(modelName) + '">测试上限</button> ';
                        html += '<button class="layui-btn layui-btn-xs layui-btn-danger btn-quick-unmap" data-model="' + escapeHtml(modelName) + '">删除</button>';
                        html += ' <button class="layui-btn layui-btn-xs layui-btn-primary btn-chat-test" data-model="' + escapeHtml(modelName) + '">测试对话</button>';
                        html += '<div class="probe-result" style="color:#666;">' + buildContextEditor(modelName, mapped.context_length, mapped.max_output_tokens, true) + '</div>';
                        html += '</td>';
                    } else {
                        html += '<td data-sort-cat=""><select name="cat_' + escapeHtml(modelName) + '" lay-search data-model="' + escapeHtml(modelName) + '">';
                        html += '<option value="">选择分类</option>';
                        categories.forEach(function(cat) {
                            html += '<option value="' + cat.id + '">' + escapeHtml(cat.name) + ' (' + escapeHtml(cat.alias) + ')</option>';
                        });
                        html += '</select></td>';
                        html += '<td style="white-space:nowrap;">';
                        html += '<button class="layui-btn layui-btn-xs layui-btn-warm btn-probe-limit" data-model="' + escapeHtml(modelName) + '">测试上限</button> ';
                        html += '<button class="layui-btn layui-btn-xs layui-btn-normal btn-quick-map" data-model="' + escapeHtml(modelName) + '">映射</button>';
                        html += ' <button class="layui-btn layui-btn-xs layui-btn-primary btn-chat-test" data-model="' + escapeHtml(modelName) + '">测试对话</button>';
                        html += '<div class="probe-result" style="margin-top:4px;font-size:12px;color:#666;"></div>';
                        html += '</td>';
                    }
                    html += '</tr>';
                });
                html += '</tbody></table>';
            }
            html += '</div>';
            return html;
        }

        function renderLayer() {
            layer.open({
                type: 1,
                title: '可用模型 - ' + escapeHtml(channelName) + '（共' + items.length + '个，已映射' + Object.keys(usedModels).length + '个）',
                area: ['820px', '600px'],
                shadeClose: true,
                content: buildContent(),
                success: function(layero) {
                    form.render('select', 'modelMapForm');
                    var $layer = layero[0];

                    // 列头排序
                    var sortCol = '', sortDir = '';
                    $layer.querySelectorAll('.model-sort-th').forEach(function(th) {
                        th.addEventListener('click', function() {
                            var col = this.getAttribute('data-col');
                            if (sortCol === col) {
                                sortDir = sortDir === 'asc' ? 'desc' : 'asc';
                            } else {
                                sortCol = col;
                                sortDir = 'asc';
                            }
                            var tbody = $layer.querySelector('#modelsListTable tbody');
                            var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
                            rows.sort(function(a, b) {
                                var va, vb;
                                if (col === 'name') {
                                    va = a.querySelector('td[data-sort-name]').getAttribute('data-sort-name');
                                    vb = b.querySelector('td[data-sort-name]').getAttribute('data-sort-name');
                                } else {
                                    va = a.querySelector('td[data-sort-cat]').getAttribute('data-sort-cat');
                                    vb = b.querySelector('td[data-sort-cat]').getAttribute('data-sort-cat');
                                }
                                if (va < vb) return sortDir === 'asc' ? -1 : 1;
                                if (va > vb) return sortDir === 'asc' ? 1 : -1;
                                return 0;
                            });
                            rows.forEach(function(row) { tbody.appendChild(row); });
                            // 更新排序图标
                            $layer.querySelectorAll('.model-sort-th i').forEach(function(icon) {
                                icon.className = 'layui-icon layui-icon-sort';
                                icon.style.fontSize = '14px';
                            });
                            var icon = this.querySelector('i');
                            icon.className = sortDir === 'asc' ? 'layui-icon layui-icon-sort-asc' : 'layui-icon layui-icon-sort-desc';
                            icon.style.fontSize = '14px';
                        });
                    });

                    // 绑定映射按钮
                    function bindMap(btn) {
                        btn.addEventListener('click', function() {
                            var modelName = this.getAttribute('data-model');
                            var selectEl = $layer.querySelector('select[name="cat_' + modelName + '"]');
                            var categoryId = selectEl ? selectEl.value : '';
                            if (!categoryId) {
                                layer.msg('请先选择分类', {icon:0});
                                return;
                            }
                            var btnEl = this;
                            btnEl.disabled = true;
                            btnEl.innerText = '映射中...';
                            // 读取探测/手工填写的上下文能力值，创建映射时一并写入 parameter_rules
                            var rowEl = btnEl.closest('tr');
                            var ctxInput = rowEl ? rowEl.querySelector('.ctx-len-input') : null;
                            var maxInput = rowEl ? rowEl.querySelector('.ctx-max-input') : null;
                            var ctxLenVal = ctxInput && ctxInput.value !== '' ? parseInt(ctxInput.value) : null;
                            var maxOutVal = maxInput && maxInput.value !== '' ? parseInt(maxInput.value) : null;
                            var createPayload = {
                                category_id: parseInt(categoryId),
                                channel_id: channelId,
                                actual_model: modelName,
                                status: 1
                            };
                            if (ctxLenVal !== null || maxOutVal !== null) {
                                var probeRules = {};
                                if (ctxLenVal !== null) probeRules.context_length = ctxLenVal;
                                if (maxOutVal !== null) probeRules.max_output_tokens = maxOutVal;
                                createPayload.parameter_rules = probeRules;
                            }
                            $.ajax({
                                url: '/admin/cmspro/aiproxy/api/mappings',
                                type: 'POST',
                                contentType: 'application/json',
                                data: JSON.stringify(createPayload),
                                success: function(r) {
                                    if (r.code === 0) {
                                        var catName = selectEl.options[selectEl.selectedIndex].text;
                                        var newId = r.data && r.data.id ? r.data.id : 0;
                                        var row = btnEl.closest('tr');
                                        row.children[1].innerHTML = '<span class="layui-badge layui-bg-green">' + escapeHtml(catName) + '</span>';
                                        usedModels[modelName] = { category: catName, mappingIds: [newId], context_length: ctxLenVal, max_output_tokens: maxOutVal };
                                        row.children[2].innerHTML = '<button class="layui-btn layui-btn-xs layui-btn-warm btn-probe-limit" data-model="' + escapeHtml(modelName) + '">测试上限</button> <button class="layui-btn layui-btn-xs layui-btn-danger btn-quick-unmap" data-model="' + escapeHtml(modelName) + '">删除</button> <button class="layui-btn layui-btn-xs layui-btn-primary btn-chat-test" data-model="' + escapeHtml(modelName) + '">测试对话</button><div class="probe-result" style="color:#666;">' + buildContextEditor(modelName, ctxLenVal, maxOutVal, true) + '</div>';
                                        bindUnmap(row.querySelector('.btn-quick-unmap'));
                                        bindProbe(row.querySelector('.btn-probe-limit'));
                                        bindTest(row.querySelector('.btn-chat-test'));
                                        bindContextSave(row.querySelector('.btn-save-ctx'));
                                        layer.msg('映射成功', {icon:1});
                                    } else {
                                        layer.msg(r.message || '映射失败', {icon:2});
                                        btnEl.disabled = false;
                                        btnEl.innerText = '映射';
                                    }
                                },
                                error: function() {
                                    layer.msg('请求失败', {icon:2});
                                    btnEl.disabled = false;
                                    btnEl.innerText = '映射';
                                }
                            });
                        });
                    }
                    // 绑定删除映射按钮
                    function bindUnmap(btn) {
                        btn.addEventListener('click', function() {
                            var modelName = this.getAttribute('data-model');
                            var info = usedModels[modelName];
                            if (!info || !info.mappingIds.length) return;
                            var btnEl = this;
                            btnEl.disabled = true;
                            btnEl.innerText = '删除中...';
                            var ids = info.mappingIds;
                            var done = 0;
                            ids.forEach(function(mid) {
                                $.ajax({
                                    url: '/admin/cmspro/aiproxy/api/mappings/' + mid,
                                    type: 'DELETE',
                                    dataType: 'json',
                                    success: function(r) {
                                        done++;
                                        if (done === ids.length) {
                                            if (r.code === 0) {
                                                delete usedModels[modelName];
                                                var row = btnEl.closest('tr');
                                                var selHtml = '<select name="cat_' + escapeHtml(modelName) + '" lay-search data-model="' + escapeHtml(modelName) + '"><option value="">选择分类</option>';
                                                categories.forEach(function(cat) {
                                                    selHtml += '<option value="' + cat.id + '">' + escapeHtml(cat.name) + ' (' + escapeHtml(cat.alias) + ')</option>';
                                                });
                                                selHtml += '</select>';
                                                row.children[1].innerHTML = selHtml;
                                                row.children[2].innerHTML = '<button class="layui-btn layui-btn-xs layui-btn-warm btn-probe-limit" data-model="' + escapeHtml(modelName) + '">测试上限</button> <button class="layui-btn layui-btn-xs layui-btn-normal btn-quick-map" data-model="' + escapeHtml(modelName) + '">映射</button> <button class="layui-btn layui-btn-xs layui-btn-primary btn-chat-test" data-model="' + escapeHtml(modelName) + '">测试对话</button><div class="probe-result" style="margin-top:4px;font-size:12px;color:#666;"></div>';
                                                form.render('select', 'modelMapForm');
                                                bindMap(row.querySelector('.btn-quick-map'));
                                                bindProbe(row.querySelector('.btn-probe-limit'));
                                                bindTest(row.querySelector('.btn-chat-test'));
                                                layer.msg('已删除映射', {icon:1});
                                            } else {
                                                btnEl.disabled = false;
                                                btnEl.innerText = '删除';
                                                layer.msg(r.message || '删除失败', {icon:2});
                                            }
                                        }
                                    },
                                    error: function() {
                                        done++;
                                        if (done === ids.length) {
                                            btnEl.disabled = false;
                                            btnEl.innerText = '删除';
                                            layer.msg('请求失败', {icon:2});
                                        }
                                    }
                                });
                            });
                        });
                    }

                    // 绑定测试上限按钮：调用 probe 接口探测上下文能力
                    function bindProbe(btn) {
                        btn.addEventListener('click', function() {
                            var modelName = this.getAttribute('data-model');
                            var btnEl = this;
                            var row = btnEl.closest('tr');
                            var resultBox = row.querySelector('.probe-result');
                            var originalText = btnEl.innerText;
                            var prevResultHtml = resultBox ? resultBox.innerHTML : '';
                            btnEl.disabled = true;
                            btnEl.innerText = '探测中...';
                            if (resultBox) resultBox.innerHTML = '<span style="color:#999;">正在向上游发送测试请求...</span>';

                            $.ajax({
                                url: '/admin/cmspro/aiproxy/api/mappings/probe',
                                type: 'POST',
                                contentType: 'application/json',
                                data: JSON.stringify({ channel_id: parseInt(channelId), actual_model: modelName }),
                                success: function(r) {
                                    btnEl.disabled = false;
                                    btnEl.innerText = originalText;
                                    if (r.code === 0 && r.data) {
                                        var d = r.data;
                                        var ctxLen = d.context_length;
                                        var maxOut = d.max_output_tokens;
                                        var sourceText = {chat_response:'响应字段', models_endpoint:'/models元数据', none:'未探测到'}[d.source] || d.source;
                                        var mapped = usedModels[modelName];
                                        var isMapped = !!(mapped && mapped.mappingIds && mapped.mappingIds.length > 0);

                                        // 探测到值则填入文本框；未探测到时保留用户已填写的值（不清空）
                                        var prevCtxInput = row ? row.querySelector('.ctx-len-input') : null;
                                        var prevMaxInput = row ? row.querySelector('.ctx-max-input') : null;
                                        var displayCtx = (ctxLen !== null && ctxLen !== undefined)
                                            ? ctxLen
                                            : (prevCtxInput && prevCtxInput.value !== '' ? prevCtxInput.value : '');
                                        var displayMax = (maxOut !== null && maxOut !== undefined)
                                            ? maxOut
                                            : (prevMaxInput && prevMaxInput.value !== '' ? prevMaxInput.value : '');

                                        var html = buildContextEditor(modelName, displayCtx, displayMax, isMapped);
                                        if (resultBox) resultBox.innerHTML = html;

                                        // 拼接探测结果摘要，用 layer.msg 展示
                                        var msgParts = [];
                                        msgParts.push('来源: ' + sourceText + '，发现模型 ' + (d.discovered_count || 0) + ' 个');
                                        if (ctxLen === null || ctxLen === undefined) {
                                            msgParts.push('未探测到上下文，可参考模型官方文档手工填写');
                                        }
                                        if (d.error) {
                                            msgParts.push('连通性: ' + d.error.substring(0, 80));
                                        }
                                        if (msgParts.length) {
                                            layer.msg(msgParts.join(' | '), {icon: d.error ? 0 : 1, time: 4000, shade: 0});
                                        }

                                        if (isMapped) {
                                            // 重新绑定保存按钮（HTML 已重建）
                                            var saveBtn = row ? row.querySelector('.btn-save-ctx') : null;
                                            if (saveBtn) bindContextSave(saveBtn);
                                        }
                                    } else {
                                        // 失败时恢复探测前的行内内容（编辑器或空占位）
                                        if (resultBox) resultBox.innerHTML = prevResultHtml;
                                        layer.msg(r.message || '探测失败', {icon:2});
                                    }
                                },
                                error: function(xhr) {
                                    btnEl.disabled = false;
                                    btnEl.innerText = originalText;
                                    var msg = '请求失败';
                                    try { var er = JSON.parse(xhr.responseText); if (er.message) msg = er.message; } catch(e) {}
                                    // 失败时恢复探测前的行内内容，避免报错信息撑开单元格
                                    if (resultBox) resultBox.innerHTML = prevResultHtml;
                                    layer.msg(msg, {icon:2});
                                }
                            });
                        });
                    }

                    // 绑定测试对话按钮：打开接口测试页，自动填充渠道 API 密钥并定位到对应模型
                    function bindTest(btn) {
                        btn.addEventListener('click', function() {
                            var modelName = this.getAttribute('data-model');
                            layer.open({
                                type: 2,
                                maxmin: true, // 开启最大化+最小化（缩小）按钮
                                title: '测试对话 - ' + modelName,
                                shade: 0.1,
                                area: ['90%', '740px'],
                                content: '/admin/cmspro/aiproxy/test?channel_id=' + channelId + '&model=' + encodeURIComponent(modelName)
                            });
                        });
                    }

                    // 绑定上下文能力保存按钮：读取文本框值，合并 parameter_rules 后写入映射
                    function bindContextSave(btn) {
                        btn.addEventListener('click', function() {
                            var modelName = this.getAttribute('data-model');
                            var info = usedModels[modelName];
                            if (!info || !info.mappingIds || !info.mappingIds.length) {
                                layer.msg('请先映射后再保存', {icon:0});
                                return;
                            }
                            var btnEl = this;
                            var saveRow = btnEl.closest('tr');
                            var ctxInput = saveRow ? saveRow.querySelector('.ctx-len-input') : null;
                            var maxInput = saveRow ? saveRow.querySelector('.ctx-max-input') : null;
                            var ctxVal = ctxInput && ctxInput.value !== '' ? parseInt(ctxInput.value) : null;
                            var maxVal = maxInput && maxInput.value !== '' ? parseInt(maxInput.value) : null;
                            if (ctxVal !== null && (isNaN(ctxVal) || ctxVal < 0)) { layer.msg('上下文长度需为非负整数', {icon:2}); return; }
                            if (maxVal !== null && (isNaN(maxVal) || maxVal < 0)) { layer.msg('最大输出需为非负整数', {icon:2}); return; }
                            if (ctxVal === null && maxVal === null) { layer.msg('请至少填写一项', {icon:0}); return; }

                            var mappingId = info.mappingIds[0];
                            btnEl.disabled = true;
                            btnEl.innerText = '保存中...';
                            // 先读取现有 mapping 数据（含 parameter_rules），合并后回写，避免覆盖其他参数规则
                            $.get('/admin/cmspro/aiproxy/api/mappings/' + mappingId, function(detail) {
                                var existingRules = {};
                                if (detail.code === 0 && detail.data && detail.data.parameter_rules) {
                                    try {
                                        existingRules = typeof detail.data.parameter_rules === 'string'
                                            ? JSON.parse(detail.data.parameter_rules)
                                            : detail.data.parameter_rules;
                                        if (typeof existingRules !== 'object' || existingRules === null) existingRules = {};
                                    } catch (e) { existingRules = {}; }
                                }
                                // 清空文本框视为移除对应配置项
                                if (ctxVal !== null) { existingRules.context_length = ctxVal; } else { delete existingRules.context_length; }
                                if (maxVal !== null) { existingRules.max_output_tokens = maxVal; } else { delete existingRules.max_output_tokens; }
                                $.ajax({
                                    url: '/admin/cmspro/aiproxy/api/mappings/' + mappingId,
                                    type: 'PUT',
                                    contentType: 'application/json',
                                    data: JSON.stringify({ parameter_rules: existingRules }),
                                    success: function(updateR) {
                                        btnEl.disabled = false;
                                        btnEl.innerText = '保存';
                                        if (updateR.code === 0) {
                                            if (ctxVal !== null) info.context_length = ctxVal;
                                            if (maxVal !== null) info.max_output_tokens = maxVal;
                                            layer.msg('保存成功', {icon:1});
                                        } else {
                                            layer.msg(updateR.message || '保存失败', {icon:2});
                                        }
                                    },
                                    error: function() {
                                        btnEl.disabled = false;
                                        btnEl.innerText = '保存';
                                        layer.msg('请求失败', {icon:2});
                                    }
                                });
                            }, 'json').fail(function() {
                                btnEl.disabled = false;
                                btnEl.innerText = '保存';
                                layer.msg('请求失败', {icon:2});
                            });
                        });
                    }

                    $layer.querySelectorAll('.btn-quick-map').forEach(bindMap);
                    $layer.querySelectorAll('.btn-quick-unmap').forEach(bindUnmap);
                    $layer.querySelectorAll('.btn-probe-limit').forEach(bindProbe);
                    $layer.querySelectorAll('.btn-chat-test').forEach(bindTest);
                    $layer.querySelectorAll('.btn-save-ctx').forEach(bindContextSave);
                }
            });
        }

        $.get('/admin/cmspro/aiproxy/api/categories/all', function(r) {
            if (r.code === 0 && r.data) { categories = r.data; }
            if (--pending === 0) renderLayer();
        });
        $.get('/admin/cmspro/aiproxy/api/mappings/channels/' + channelId + '/used-models', function(r) {
            if (r.code === 0 && r.data && r.data.models) {
                r.data.models.forEach(function(m) {
                    usedModels[m.name] = {
                        category: m.category,
                        mappingIds: m.mapping_ids || [],
                        context_length: m.context_length,
                        max_output_tokens: m.max_output_tokens
                    };
                });
            }
            if (--pending === 0) renderLayer();
        });
    }

    var cols = [[
        { type: 'checkbox', fixed: 'left' },
        { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
        { title: '渠道名称', field: 'name', minWidth: 150, templet: function(d) {
            return escapeHtml(d.name) + ' <a href="#" lay-event="copy" style="margin-left:4px;"><i class="fa fa-copy"></i></a>';
        } },
        { title: '分组', field: 'group_name', width: 90, align: 'center' },
        { title: '备注', field: 'remark', minWidth: 120, templet: function(d) { return d.remark || '-'; } },
        { title: '映射数', field: 'mappings_count', align: 'center', width: 90, sort: true, event: 'viewMappings', templet: function(d) { return '<span style="cursor:pointer;color:#1E9FFF;">' + (d.mappings_count || 0) + '</span>'; } },
        { title: 'Keys', field: 'key_count', align: 'center', width: 70, event: 'viewKeys', templet: function(d) {
            if (!d.is_multi_key) return '<span style="color:#999;">1</span>';
            var count = d.key_count || 0;
            var disabled = d.disabled_key_count || 0;
            if (disabled > 0) {
                return '<span style="cursor:pointer;color:#FF5722;" title="共' + count + '个Key，' + disabled + '个已禁用">' + count + '(' + disabled + '禁)</span>';
            }
            return '<span style="cursor:pointer;color:#1E9FFF;" title="点击查看详情">' + count + '</span>';
        } },
        { title: '策略', field: 'multi_key_mode', width: 80, align: 'center', templet: function(d) { return d.is_multi_key ? (d.multi_key_mode === 'random' ? '随机' : '轮询') : '-'; } },
        { title: '额度', field: 'quotas_count', align: 'center', width: 80, event: 'viewQuotas', templet: function(d) {
            var n = d.quotas_count || 0;
            return n > 0 ? '<span style="cursor:pointer;color:#1E9FFF;">' + n + '</span>' : '<span style="color:#999;">0</span>';
        } },
        { title: '优先级', field: 'priority', align: 'center', width: 84, sort: true },
        { title: '超时(秒)', field: 'timeout', align: 'center', width: 90 },
        { title: '状态', field: 'status', align: 'center', width: 150, templet: function(d) {
            var html = '<input type="checkbox" name="status" value="' + d.id + '" lay-skin="switch" lay-text="启用|禁用" lay-filter="channel-status" ' + (d.status == 1 ? 'checked' : '') + ' />';
            if (d.status == 3) {
                html += '<br><span class="layui-badge" style="background:#888;">已停用</span>';
            } else if (d.status == 2) {
                html += '<br><span class="layui-badge" style="background:#FFB800;">未配置模型</span>';
            } else if (d.circuit_state === 0) {
                html += '<br><span class="layui-badge layui-bg-red">熔断</span>';
            } else if (d.circuit_state === 1) {
                html += '<br><span class="layui-badge layui-bg-orange" style="background:#FFB800;">半开</span>';
            }
            return html;
        } },
        { title: '失败次数', field: 'consecutive_failures', align: 'center', width: 90, templet: function(d) { return d.consecutive_failures > 0 ? '<span style="color:#FF5722;">' + d.consecutive_failures + '</span>' : 0; } },
        { title: '操作', toolbar: '#channel-bar', align: 'center', width: 240, fixed: 'right' }
    ]];

    table.render({
        elem: '#channel-table',
        url: '/admin/cmspro/aiproxy/api/channels',
        page: { layout: ['count','prev','page','next','limit'], groups: 5, limit: 15, limits: [10,15,30,50] },
        cols: cols,
        skin: false,
        toolbar: '#channel-toolbar',
        defaultToolbar: [{ title:'刷新', layEvent:'refresh', icon:'layui-icon-refresh' }, 'filter', 'print', 'exports'],
        parseData: function(res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: res.data && res.data.pagination ? res.data.pagination.total : 0,
                data: res.data ? res.data.items : []
            };
        }
    });

    form.on('switch(channel-status)', function(obj) {
        var id = this.value;
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/channels/' + id + '/status',
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify({ status: obj.elem.checked ? 1 : 0 }),
            success: function(res) {
                if (res.code === 0) {
                    // 后端降级：用户尝试启用未绑定模型的渠道时被自动降级为「未配置模型」状态，需回滚开关并刷新列表
                    if (res.data && res.data.status == 2) {
                        $(obj.elem).prop('checked', false);
                        form.render();
                        table.reload('channel-table');
                        layer.msg(res.message || '该渠道未绑定模型，已自动降级为「未配置模型」状态', {icon:2});
                    } else {
                        layer.msg('状态更新成功', {icon:1});
                    }
                } else {
                    layer.msg(res.message, {icon:2}); $(obj.elem).prop('checked', !obj.elem.checked); form.render();
                }
            },
            error: function() { layer.msg('请求失败', {icon:2}); $(obj.elem).prop('checked', !obj.elem.checked); form.render(); }
        });
    });

    form.on('submit(btnSearch)', function(data) {
        table.reload('channel-table', { where: data.field, page: {curr:1} });
        return false;
    });

    table.on('toolbar(channel-table)', function(obj) {
        if (obj.event === 'add') {
            layer.open({ type:2, title:'新增渠道', shade:0.1, area:['680px','90%'], content:'/admin/cmspro/aiproxy/channels/form' });
        } else if (obj.event === 'refresh') {
            table.reload('channel-table');
        } else if (obj.event === 'batchDel') {
            var checkStatus = table.checkStatus('channel-table');
            var checkData = checkStatus.data;
            if (!checkData.length) {
                layer.msg('请先选择要删除的渠道', {icon:0});
                return;
            }
            var ids = checkData.map(function(d) { return d.id; });
            var names = checkData.map(function(d) { return d.name; }).join('、');
            layer.confirm('确定删除以下 ' + checkData.length + ' 个渠道？<br>' + escapeHtml(names), {icon:3, title:'批量删除'}, function(idx) {
                layer.close(idx);
                var loadIdx = layer.load();
                var done = 0, success = 0, failMsgs = [];
                ids.forEach(function(id) {
                    $.ajax({
                        url: '/admin/cmspro/aiproxy/api/channels/' + id,
                        type: 'DELETE',
                        dataType: 'json',
                        success: function(res) {
                            done++;
                            if (res.code === 0) { success++; }
                            else { failMsgs.push('渠道' + id + ': ' + (res.message || '删除失败')); }
                            if (done === ids.length) {
                                layer.close(loadIdx);
                                if (failMsgs.length) {
                                    layer.msg('删除完成：成功 ' + success + ' 个，失败 ' + failMsgs.length + ' 个', {icon: 2, time: 5000});
                                } else {
                                    layer.msg('批量删除成功 ' + success + ' 个', {icon:1});
                                }
                                table.reload('channel-table');
                            }
                        },
                        error: function() {
                            done++;
                            failMsgs.push('渠道' + id + ': 请求失败');
                            if (done === ids.length) {
                                layer.close(loadIdx);
                                layer.msg('删除完成：成功 ' + success + ' 个，失败 ' + failMsgs.length + ' 个', {icon: 2, time: 5000});
                                table.reload('channel-table');
                            }
                        }
                    });
                });
            });
        }
    });

    // 双击行查看渠道详情
    table.on('rowDouble(channel-table)', function(obj) {
        openChannelDetailLayer(obj.data.id, obj.data.name);
    });

    table.on('tool(channel-table)', function(obj) {
        if (obj.event === 'viewMappings') {
            // 直接显示原始数值，不进行 K/M 转换
            function formatTokenCountInline(n) {
                return parseInt(n) || 0;
            }
            var loadIdx = layer.load(1, {shade:[0.3, '#000']});
            $.get('/admin/cmspro/aiproxy/api/mappings', { channel_id: obj.data.id, limit: 200 }, function(r) {
                layer.close(loadIdx);
                if (r.code === 0 && r.data && r.data.items) {
                    var list = r.data.items;
                    var html = '<div style="padding:15px;max-height:420px;overflow:auto;">';
                    if (!list.length) {
                        html += '<div style="color:#999;">暂无映射</div>';
                    } else {
                        html += '<table class="layui-table" style="margin:0;">';
                        html += '<colgroup><col width="32%"><col width="30%"><col width="20%"><col width="10%"><col></colgroup>';
                        html += '<thead><tr><th>实际模型</th><th>分类</th><th>上下文</th><th>优先级</th><th>操作</th></tr></thead><tbody>';
                        list.forEach(function(item) {
                            var ctxLen = item.context_length;
                            var maxOut = item.max_output_tokens;
                            var ctxHtml = '';
                            if (ctxLen !== null && ctxLen !== undefined) {
                                ctxHtml += '<span style="color:#16b777;">' + formatTokenCountInline(ctxLen) + '</span>';
                            } else {
                                ctxHtml += '<span style="color:#999;">-</span>';
                            }
                            ctxHtml += ' / ';
                            if (maxOut !== null && maxOut !== undefined) {
                                ctxHtml += '<span style="color:#16b777;">' + formatTokenCountInline(maxOut) + '</span>';
                            } else {
                                ctxHtml += '<span style="color:#999;">-</span>';
                            }
                            html += '<tr data-mapping-id="' + item.id + '">';
                            html += '<td style="word-break:break-all;">' + (item.actual_model || '-') + '</td>';
                            html += '<td>' + (item.category_name || '-') + '</td>';
                            html += '<td style="font-size:12px;">' + ctxHtml + '</td>';
                            html += '<td>' + (item.priority || 0) + '</td>';
                            html += '<td><a class="layui-btn layui-btn-xs layui-btn-danger btn-del-mapping" data-id="' + item.id + '">删除</a></td>';
                            html += '</tr>';
                        });
                        html += '</tbody></table>';
                    }
                    html += '</div>';
                    layer.open({
                        type: 1,
                        title: '映射列表 - ' + obj.data.name + '（共' + list.length + '条）',
                        area: ['800px', '480px'],
                        shadeClose: true,
                        content: html,
                        success: function(layero) {
                            layero[0].querySelectorAll('.btn-del-mapping').forEach(function(btn) {
                                btn.addEventListener('click', function() {
                                    var mid = this.getAttribute('data-id');
                                    var btnEl = this;
                                    layer.confirm('确定删除此映射？', {icon:3}, function(idx) {
                                        layer.close(idx);
                                        $.ajax({
                                            url: '/admin/cmspro/aiproxy/api/mappings/' + mid,
                                            type: 'DELETE',
                                            dataType: 'json',
                                            success: function(r) {
                                                if (r.code === 0) {
                                                    layer.msg('删除成功', {icon:1});
                                                    btnEl.closest('tr').remove();
                                                } else {
                                                    layer.msg(r.message || '删除失败', {icon:2});
                                                }
                                            },
                                            error: function() { layer.msg('请求失败', {icon:2}); }
                                        });
                                    });
                                });
                            });
                        }
                    });
                } else {
                    layer.msg('加载映射数据失败', {icon:2});
                }
            });
        } else if (obj.event === 'viewKeys') {
            openChannelKeysLayer(obj.data.id, obj.data.name);
        } else if (obj.event === 'viewQuotas') {
            var quotaLoadIdx = layer.load(1, {shade:[0.3, '#000']});
            $.get('/admin/cmspro/aiproxy/api/quotas', { channel_id: obj.data.id, per_page: 200 }, function(r) {
                layer.close(quotaLoadIdx);
                if (r.code === 0 && r.data && r.data.items) {
                    var list = r.data.items;
                    var typeLabels = { tokens: 'Token额度', requests: '请求次数', rpm: 'RPM限制' };
                    var typeColors = { tokens: 'layui-bg-blue', requests: 'layui-bg-green', rpm: 'layui-bg-orange' };
                    var html = '<div style="padding:15px;max-height:420px;overflow:auto;">';
                    if (!list.length) {
                        html += '<div style="color:#999;">该渠道暂未配置额度</div>';
                    } else {
                        html += '<table class="layui-table" style="margin:0;">';
                        html += '<thead><tr><th>具体模型</th><th>额度类型</th><th>额度上限</th><th>已使用</th><th>剩余</th><th>使用率</th><th>重置规则</th></tr></thead><tbody>';
                        list.forEach(function(item) {
                            var percent = item.usage_percent || 0;
                            var barColor = percent >= 90 ? '#ff5722' : (percent >= 70 ? '#ffb800' : '#16b777');
                            html += '<tr>';
                            html += '<td style="word-break:break-all;">' + escapeHtml(item.model_label || '-') + '</td>';
                            html += '<td style="text-align:center;"><span class="layui-badge ' + (typeColors[item.quota_type] || 'layui-bg-gray') + '">' + (typeLabels[item.quota_type] || item.quota_type) + '</span></td>';
                            html += '<td style="text-align:center;">' + (item.quota_limit || 0) + '</td>';
                            html += '<td style="text-align:center;">' + (item.quota_used || 0) + '</td>';
                            html += '<td style="text-align:center;">' + (item.quota_remaining || 0) + '</td>';
                            html += '<td><div style="display:flex;align-items:center;gap:8px;">'
                                + '<div style="flex:1;background:#f0f0f0;border-radius:4px;height:14px;overflow:hidden;min-width:70px;">'
                                + '<div style="width:' + percent + '%;background:' + barColor + ';height:100%;border-radius:4px;"></div></div>'
                                + '<span style="font-size:12px;color:#666;white-space:nowrap;">' + percent + '%</span></div></td>';
                            html += '<td style="font-size:12px;">' + escapeHtml(item.reset_type_label || '-') + '</td>';
                            html += '</tr>';
                        });
                        html += '</tbody></table>';
                    }
                    html += '</div>';
                    layer.open({
                        type: 1,
                        title: '额度信息 - ' + escapeHtml(obj.data.name) + '（共' + list.length + '条）',
                        area: ['820px', '480px'],
                        shadeClose: true,
                        content: html
                    });
                } else {
                    layer.msg('加载额度数据失败', {icon:2});
                }
            });
        } else if (obj.event === 'edit') {
            layer.open({ type:2, title:'编辑渠道：'+obj.data.name, shade:0.1, area:['680px','90%'], content:'/admin/cmspro/aiproxy/channels/form?id='+obj.data.id });
        } else if (obj.event === 'test') {
            var loadIdx = layer.load(1, {content:'测试中...', shade:[0.3, '#000']});
            $.ajax({
                url: '/admin/cmspro/aiproxy/api/channels/' + obj.data.id + '/test',
                type: 'POST',
                dataType: 'json',
                success: function(res) {
                    layer.close(loadIdx);
                    if (res.code === 0) {
                        if (res.data && res.data.success === false) {
                            layer.msg(res.data.message || '连通性测试失败', {icon:2, time:3000});
                        } else {
                            openModelsLayer(obj.data.id, obj.data.name, res.data && res.data.models ? res.data.models : []);
                        }
                    } else {
                        layer.msg(res.message || '连通性测试失败', {icon:2, time:3000});
                    }
                },
                error: function() { layer.close(loadIdx); layer.msg('请求失败', {icon:2}); }
            });
        } else if (obj.event === 'disable') {
            layer.confirm('确定禁用渠道「' + obj.data.name + '」？', {icon:3}, function(idx) {
                layer.close(idx);
                $.ajax({
                    url: '/admin/cmspro/aiproxy/api/channels/' + obj.data.id + '/disable',
                    type: 'POST',
                    success: function(res) {
                        if (res.code === 0) { layer.msg('已禁用', {icon:1}, function() { table.reload('channel-table'); }); }
                        else { layer.msg(res.message || '操作失败', {icon:2}); }
                    },
                    error: function() { layer.msg('请求失败', {icon:2}); }
                });
            });
        } else if (obj.event === 'stop') {
            layer.confirm('确定停用渠道「' + obj.data.name + '」？<br><span style="color:#999;font-size:12px;">停用后该渠道不再参与任何请求路由，也不会被自动恢复任务拉起，需手动启用。</span>', {icon:3, title:'停用渠道'}, function(idx) {
                layer.close(idx);
                $.ajax({
                    url: '/admin/cmspro/aiproxy/api/channels/' + obj.data.id + '/status',
                    type: 'PUT',
                    contentType: 'application/json',
                    data: JSON.stringify({ status: 3 }),
                    success: function(res) {
                        if (res.code === 0) { layer.msg('已停用', {icon:1}, function() { table.reload('channel-table'); }); }
                        else { layer.msg(res.message || '操作失败', {icon:2}); }
                    },
                    error: function() { layer.msg('请求失败', {icon:2}); }
                });
            });
        } else if (obj.event === 'enable') {
            $.ajax({
                url: '/admin/cmspro/aiproxy/api/channels/' + obj.data.id + '/enable',
                type: 'POST',
                success: function(res) {
                    if (res.code === 0) { layer.msg('已启用', {icon:1}, function() { table.reload('channel-table'); }); }
                    else { layer.msg(res.message || '操作失败', {icon:2}); }
                },
                error: function() { layer.msg('请求失败', {icon:2}); }
            });
        } else if (obj.event === 'copy') {
            // 复制渠道前询问是否一并复制额度配置
            layer.confirm('是否同时复制该渠道的额度配置？', {
                icon: 3,
                title: '复制渠道 - ' + obj.data.name,
                btn: ['是', '仅复制渠道', '取消']
            }, function(idx) {
                // 用户选择复制额度
                layer.close(idx);
                layer.open({
                    type: 2,
                    title: '复制渠道 - ' + obj.data.name,
                    shade: 0.1,
                    area: ['680px', '90%'],
                    content: '/admin/cmspro/aiproxy/channels/form?copy_from=' + obj.data.id + '&copy_quotas=1'
                });
            }, function(idx) {
                // 用户选择仅复制渠道
                layer.close(idx);
                layer.open({
                    type: 2,
                    title: '复制渠道 - ' + obj.data.name,
                    shade: 0.1,
                    area: ['680px', '90%'],
                    content: '/admin/cmspro/aiproxy/channels/form?copy_from=' + obj.data.id
                });
            });
        } else if (obj.event === 'del') {
            layer.confirm('确定删除此渠道？', {icon:3}, function(idx) {
                layer.close(idx);
                var loadIdx = layer.load();
                $.ajax({ url:'/admin/cmspro/aiproxy/api/channels/'+obj.data.id, type:'DELETE', dataType:'json',
                    success: function(res) {
                        layer.close(loadIdx);
                        if (res.code === 0) { layer.msg('删除成功', {icon:1}, function(){ table.reload('channel-table'); }); }
                        else { layer.msg(res.message, {icon:2}); }
                    },
                    error: function() { layer.close(loadIdx); layer.msg('请求失败', {icon:2}); }
                });
            });
        }
    });
});
</script>
</body>
</html>

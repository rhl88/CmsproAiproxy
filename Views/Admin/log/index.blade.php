<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>调用日志</title>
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
            <form class="layui-form" lay-filter="logFilter">
                <div class="layui-form-item layui-inline-group">
                    <div class="layui-inline">
                        <label class="layui-form-label" style=" width: unset; padding: 9px 6px; ">模型名</label>
                        <div class="layui-input-inline" style="width:160px;">
                            <input type="text" name="model" placeholder="请求模型名称" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label" style=" width: unset; padding: 9px 6px; ">模型类型</label>
                        <div class="layui-input-inline" style="width:130px;">
                            <select name="model_type">
                                <option value="">全部</option>
                                <option value="text">文本</option>
                                <option value="vision">视觉</option>
                                <option value="video">视频</option>
                                <option value="audio">音频</option>
                                <option value="multimodal">多模态</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label" style=" width: unset; padding: 9px 6px; ">状态</label>
                        <div class="layui-input-inline" style="width:120px;">
                            <select name="status">
                                <option value="">全部</option>
                                <option value="1">成功</option>
                                <option value="0">失败</option>
                                <option value="2">降级</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label" style=" width: unset; padding: 9px 6px; ">密钥</label>
                        <div class="layui-input-inline" style="width:130px;">
                            <input type="text" name="api_key_name" placeholder="密钥名称" class="layui-input" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label"style=" width: unset; padding: 9px 6px; ">时间范围</label>
                        <div class="layui-input-inline" style="width:160px;">
                            <input type="text" name="start_time" id="start_time" placeholder="开始时间" class="layui-input" autocomplete="off">
                        </div>
                        <div class="layui-form-mid">-</div>
                        <div class="layui-input-inline" style="width:160px;">
                            <input type="text" name="end_time" id="end_time" placeholder="结束时间" class="layui-input" autocomplete="off">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="btnSearch"><i class="fa fa-search"></i> 查询</button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary"><i class="fa fa-refresh"></i> 重置</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" id="btnClearLog"><i class="fa fa-trash"></i> 清理日志</button>
                    </div>
                </div>
            </form>
            <table id="log-table" lay-filter="log-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="status-tpl">
@verbatim
{{# if(d.status === 1){ }}<span class="layui-badge layui-bg-green">成功</span>{{# } }}
{{# if(d.status === 0){ }}<span class="layui-badge">失败</span>{{# if(d.final_outcome === 'recovered'){ }} <span class="layui-badge layui-bg-blue">已降级恢复</span>{{# } else { }} <span class="layui-badge layui-bg-gray">最终失败</span>{{# } }}{{# } }}
{{# if(d.status === 2){ }}<span class="layui-badge layui-bg-orange">降级</span>{{# } }}
@endverbatim
</script>

<script type="text/html" id="stream-tpl">
@verbatim
{{# if(d.is_stream === 1){ }}<span class="layui-badge layui-bg-blue">是</span>{{# } else { }}<span class="layui-badge layui-bg-gray">否</span>{{# } }}
@endverbatim
</script>

<script type="text/html" id="keyindex-tpl">
@verbatim
{{# if(d.key_index === null || d.key_index === undefined){ }}<span class="layui-badge layui-bg-gray">-</span>{{# } else { }}<span class="layui-badge layui-bg-green">Key#{{ d.key_index }}</span>{{# } }}
@endverbatim
</script>

<script type="text/html" id="token-tpl">
@verbatim
{{# if(d.total_tokens > 0){ }}<span title="输入: {{ d.prompt_tokens || 0 }} / 输出: {{ d.completion_tokens || 0 }}">{{ d.total_tokens }}</span>{{# } else { }}<span>-</span>{{# } }}
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'laydate', 'layer'], function() {
    var table = layui.table;
    var form = layui.form;
    var $ = layui.jquery;
    var laydate = layui.laydate;
    var layer = layui.layer;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    laydate.render({ elem: '#start_time', type: 'datetime' });
    laydate.render({ elem: '#end_time', type: 'datetime' });

    // HTML 转义，防止错误信息中的特殊字符破坏页面
    function escapeHtml(str) {
        if (str == null) return '';
        return String(str).replace(/[&<>"']/g, function(m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[m];
        });
    }

    table.render({
        elem: '#log-table',
        url: '/admin/cmspro/aiproxy/api/logs',
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: [[
            { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
            { title: '请求ID', field: 'request_id'},
            { title: '渠道名称', field: 'channel_name' },
            { title: '密钥', field: 'api_key_name', width: 100 },
            { title: '渠道Key', field: 'key_index', align: 'center', width: 80, templet: '#keyindex-tpl' },
            { title: '请求模型', field: 'model'},
            { title: '模型类型', field: 'model_type', align: 'center', width: 90 },
            { title: '实际模型', field: 'actual_model', width: 140 },
            { title: '流式', field: 'is_stream', align: 'center', width: 70, templet: '#stream-tpl' },
            { title: 'Token数', field: 'total_tokens', align: 'center', width: 98, sort: true, templet: '#token-tpl' },
            { title: '耗时(ms)', field: 'duration_ms', align: 'center', width: 100, sort: true },
            { title: '状态', field: 'status', align: 'center', width: 130, templet: '#status-tpl' },
            { title: '客户端IP', field: 'client_ip', width: 130 },
            { title: '创建时间', field: 'create_time', align: 'center', width: 170, sort: true }
        ]],
        skin: false,
        defaultToolbar: [{ title: '刷新', layEvent: 'refresh', icon: 'layui-icon-refresh' }, 'filter', 'print', 'exports'],
        parseData: function(res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: (res.data && res.data.pagination) ? res.data.pagination.total : 0,
                data: (res.data && res.data.items) ? res.data.items : []
            };
        }
    });

    // 双击行查看日志详情（含错误信息）
    table.on('rowDouble(log-table)', function(obj) {
        var d = obj.data;
        var statusBadge = d.status === 1
            ? '<span class="layui-badge layui-bg-green">成功</span>'
            : (d.status === 2 ? '<span class="layui-badge layui-bg-orange">降级</span>' : '<span class="layui-badge">失败</span>');
        var outcomeInfo = d.status === 0
            ? (d.final_outcome === 'recovered'
                ? '<span class="layui-badge layui-bg-blue">已降级恢复</span><span style="color:#999;"> 同请求后续渠道已成功，用户无感知</span>'
                : '<span class="layui-badge layui-bg-gray">最终失败</span><span style="color:#999;"> 所有渠道均不可用</span>')
            : '-';
        var errorHtml = d.error_message
            ? '<pre style="background:#f2f2f2;padding:10px;border-radius:4px;white-space:pre-wrap;word-break:break-all;max-height:260px;overflow:auto;margin:0;font-size:13px;">' + escapeHtml(d.error_message) + '</pre>'
            : '<span class="layui-badge layui-bg-gray">无</span>';
        var tokenInfo = d.total_tokens > 0
            ? (d.total_tokens + ' <span style="color:#999;">（输入 ' + (d.prompt_tokens || 0) + ' / 输出 ' + (d.completion_tokens || 0) + '）</span>')
            : '-';

        var html = '<div style="padding:15px;">' +
            '<table class="layui-table" lay-size="sm" style="margin:0;">' +
            '<colgroup><col width="110"><col></colgroup>' +
            '<tbody>' +
            '<tr><td>日志ID</td><td>' + d.id + '</td></tr>' +
            '<tr><td>请求ID</td><td style="word-break:break-all;">' + escapeHtml(d.request_id) + '</td></tr>' +
            '<tr><td>渠道名称</td><td>' + escapeHtml(d.channel_name || '-') + '</td></tr>' +
            '<tr><td>密钥</td><td>' + escapeHtml(d.api_key_name || '-') + '</td></tr>' +
            '<tr><td>渠道Key索引</td><td>' + (d.key_index === null || d.key_index === undefined ? '未使用（未调用上游）' : 'Key#' + d.key_index) + '</td></tr>' +
            '<tr><td>请求模型</td><td>' + escapeHtml(d.model || '-') + '</td></tr>' +
            '<tr><td>模型类型</td><td>' + escapeHtml(d.model_type || '-') + '</td></tr>' +
            '<tr><td>实际模型</td><td>' + escapeHtml(d.actual_model || '-') + '</td></tr>' +
            '<tr><td>流式</td><td>' + (d.is_stream === 1 ? '是' : '否') + '</td></tr>' +
            '<tr><td>Token数</td><td>' + tokenInfo + '</td></tr>' +
            '<tr><td>耗时</td><td>' + (d.duration_ms || 0) + ' ms</td></tr>' +
            '<tr><td>状态</td><td>' + statusBadge + '</td></tr>' +
            '<tr><td>最终结局</td><td>' + outcomeInfo + '</td></tr>' +
            '<tr><td>客户端IP</td><td>' + escapeHtml(d.client_ip || '-') + '</td></tr>' +
            '<tr><td>创建时间</td><td>' + escapeHtml(d.create_time || '-') + '</td></tr>' +
            '<tr><td>错误信息</td><td>' + errorHtml + '</td></tr>' +
            '</tbody></table></div>';

        layer.open({
            type: 1,
            title: '日志详情 #' + d.id,
            area: ['600px', '500px'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: html,
            scrollbar: true
        });
    });

    form.on('submit(btnSearch)', function(data) {
        table.reload('log-table', { where: data.field, page: { curr: 1 } });
        return false;
    });

    // 清理日志
    $('#btnClearLog').on('click', function() {
        layer.confirm('确定要清空所有调用日志吗？此操作不可恢复。', {
            title: '确认清理',
            btn: ['确认清理', '取消'],
            icon: 3
        }, function(index) {
            $.ajax({
                url: '/admin/cmspro/aiproxy/api/logs/clear',
                type: 'POST',
                success: function(res) {
                    if (res.code === 0) {
                        layer.msg('日志已清空', { icon: 1 });
                        table.reload('log-table');
                    } else {
                        layer.msg(res.message || '清理失败', { icon: 2 });
                    }
                },
                error: function() {
                    layer.msg('请求失败，请重试', { icon: 2 });
                },
                complete: function() {
                    layer.close(index);
                }
            });
        });
    });
});
</script>
</body>
</html>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>额度管理</title>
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
            <form class="layui-form" lay-filter="quotaFilter">
                <div class="layui-form-item layui-inline-group">
                    <div class="layui-inline">
                        <label class="layui-form-label">额度类型</label>
                        <div class="layui-input-inline" style="width:130px;">
                            <select name="quota_type">
                                <option value="">全部</option>
                                <option value="tokens">Token额度</option>
                                <option value="requests">请求次数</option>
                                <option value="rpm">RPM限制</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="btnSearch"><i class="fa fa-search"></i> 查询</button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary"><i class="fa fa-refresh"></i> 重置</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnAdd"><i class="fa fa-plus"></i> 新增</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" id="btnBatchDelete"><i class="fa fa-trash"></i> 批量删除</button>
                    </div>
                </div>
            </form>
            <table id="quota-table" lay-filter="quota-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="reset-type-tpl">
@verbatim
{{# if(d.reset_type === 'rolling_window'){ }}<span class="layui-badge layui-bg-blue">滚动</span>{{# } }}
{{# if(d.reset_type === 'daily'){ }}<span class="layui-badge layui-bg-green">日重置</span>{{# } }}
{{# if(d.reset_type === 'monthly'){ }}<span class="layui-badge layui-bg-orange">月重置</span>{{# } }}
{{# if(d.reset_type === 'periodic'){ }}<span class="layui-badge layui-bg-purple">周期</span>{{# } }}
@endverbatim
</script>

<script type="text/html" id="quota-type-tpl">
@verbatim
{{# if(d.quota_type === 'tokens'){ }}<span class="layui-badge layui-bg-blue">Token额度</span>{{# } }}
{{# if(d.quota_type === 'requests'){ }}<span class="layui-badge layui-bg-green">请求次数</span>{{# } }}
{{# if(d.quota_type === 'rpm'){ }}<span class="layui-badge layui-bg-orange">RPM限制</span>{{# } }}
@endverbatim
</script>

<script type="text/html" id="quota-bar">
@verbatim
    <a class="layui-btn layui-btn-xs" lay-event="more">操作 <i class="layui-icon layui-icon-down"></i></a>
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'layer', 'dropdown'], function() {
    var table = layui.table;
    var form = layui.form;
    var $ = layui.jquery;
    var layer = layui.layer;
    var dropdown = layui.dropdown;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    // 多Key渠道额度上限渲染
    function renderLimit(d) {
        var keys = d.keys_usage || [];
        if (keys.length > 1) {
            return renderKeyCountBadge(d);
        }
        return '<div>' + d.quota_limit + '</div>';
    }

    // 多Key渠道已使用量渲染
    function renderUsed(d) {
        var keys = d.keys_usage || [];
        if (keys.length > 1) {
            return renderKeyCountBadge(d);
        }
        return '<div>' + d.quota_used + '</div>';
    }

    // 多Key渠道剩余额度渲染
    function renderRemaining(d) {
        var keys = d.keys_usage || [];
        if (keys.length > 1) {
            return renderKeyCountBadge(d);
        }
        return '<div>' + d.quota_remaining + '</div>';
    }

    // 多Key渠道使用百分比渲染（单Key保持原进度条）
    function renderUsage(d) {
        var keys = d.keys_usage || [];
        if (keys.length > 1) {
            return renderKeyCountBadge(d);
        }
        var percent = d.quota_limit > 0 ? Math.round(d.quota_used / d.quota_limit * 100) : 0;
        var color = percent >= 90 ? '#ff5722' : (percent >= 70 ? '#ffb800' : '#16b777');
        return '<div style="display:flex;align-items:center;gap:8px;">'
            + '<div style="flex:1;background:#f0f0f0;border-radius:4px;height:16px;overflow:hidden;">'
            + '<div style="width:' + percent + '%;background:' + color + ';height:100%;border-radius:4px;transition:width .3s;"></div>'
            + '</div>'
            + '<span style="font-size:12px;color:#666;white-space:nowrap;">' + percent + '%</span>'
            + '</div>';
    }

    // 多Key徽章：显示Key数量，点击弹出Key使用明细层
    function renderKeyCountBadge(d) {
        var count = (d.keys_usage || []).length;
        return '<a class="key-count-badge" data-id="' + d.id + '" title="点击查看各Key使用明细" '
            + 'style="display:inline-block;padding:2px 10px;border-radius:12px;background:#e8f4ff;color:#1e9fff;font-size:12px;cursor:pointer;white-space:nowrap;">'
            + count + ' 个 Key</a>';
    }

    table.render({
        elem: '#quota-table',
        url: '/admin/cmspro/aiproxy/api/quotas',
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: [[
            { type: 'checkbox', fixed: 'left' },
            { title: '渠道名称', field: 'channel_name' },
            { title: '具体模型', field: 'model_label', align: 'center' },
            { title: '额度类型', field: 'quota_type', align: 'center', templet: '#quota-type-tpl' },
            { title: '重置规则', field: 'reset_type', align: 'center', templet: '#reset-type-tpl' },
            { title: '重置说明', field: 'reset_type_label' },
            { title: '额度上限', field: 'quota_limit', align: 'center', sort: true, templet: renderLimit },
            { title: '已使用', field: 'quota_used', align: 'center', sort: true, templet: renderUsed },
            { title: '剩余额度', field: 'quota_remaining', align: 'center', templet: renderRemaining },
            { title: '使用百分比', field: 'usage_percent', align: 'center', templet: renderUsage },
            { title: '操作', toolbar: '#quota-bar', align: 'center', fixed: 'right' }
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

    // 多Key徽章点击弹出明细层（全局委托，不依赖done回调）
    $(document).off('click', '.key-count-badge').on('click', '.key-count-badge', function(e) {
        e.stopPropagation();
        showKeyUsagePopupById($(this).data('id'));
    });

    // 通过额度ID弹出Key使用明细层（不依赖表格缓存数据）
    function showKeyUsagePopupById(id) {
        var layerIdx = layer.load(1);
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/quotas/' + id + '/key-usage',
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                layer.close(layerIdx);
                if (res.code === 0) {
                    var quota = res.data.quota;
                    var modelText = quota.model ? quota.model : '渠道级（全部模型）';
                    layer.open({
                        type: 1,
                        title: 'Key使用明细：' + quota.channel_name + ' / ' + modelText,
                        area: ['90%', '500px'],
                        shade: [0.5, '#000'],
                        shadeClose: 0,
                        closeBtn: 1,
                        content: '<div style="padding:15px 20px;">' + renderKeyUsageHtml(res.data) + '</div>'
                    });
                } else {
                    layer.msg(res.message || '加载失败', { icon: 2 });
                }
            },
            error: function() {
                layer.close(layerIdx);
                layer.msg('请求失败，请稍后重试', { icon: 2 });
            }
        });
    }

    // 弹出Key使用明细层（复用双击逻辑，已有行数据）
    function showKeyUsagePopup(d) {
        var modelText = d.model ? d.model : '渠道级（全部模型）';
        layer.open({
            type: 1,
            title: 'Key使用明细：' + d.channel_name + ' / ' + modelText,
            area: ['90%', '500px'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: '<div id="key-usage-box" style="padding:15px 20px;color:#666;"><i class="layui-icon layui-icon-loading layui-anim layui-anim-rotate layui-anim-loop"></i> 加载中...</div>',
            success: function() {
                $.ajax({
                    url: '/admin/cmspro/aiproxy/api/quotas/' + d.id + '/key-usage',
                    type: 'GET',
                    dataType: 'json',
                    success: function(res) {
                        if (res.code === 0) {
                            $('#key-usage-box').html(renderKeyUsageHtml(res.data));
                        } else {
                            $('#key-usage-box').html('<span style="color:#FF5722;">' + (res.message || '加载失败') + '</span>');
                        }
                    },
                    error: function() {
                        $('#key-usage-box').html('<span style="color:#FF5722;">请求失败，请稍后重试</span>');
                    }
                });
            }
        });
    }

    form.on('submit(btnSearch)', function(data) {
        table.reload('quota-table', { where: data.field, page: { curr: 1 } });
        return false;
    });

    // 双击行查看该额度下各Key的使用量明细
    table.on('rowDouble(quota-table)', function(obj) {
        showKeyUsagePopup(obj.data);
    });

    // 渲染Key使用量明细表格（多Key渠道按Key维度展示，各Key合计与列表已使用量对齐）
    function renderKeyUsageHtml(data) {
        var quota = data.quota;
        var items = data.items || [];
        if (!items.length) {
            return '<div style="color:#999;">该渠道暂无Key记录</div>';
        }

        var typeLabels = { tokens: 'Token额度', requests: '请求次数', rpm: 'RPM限制' };
        var typeLabel = typeLabels[quota.quota_type] || quota.quota_type;
        var summary = typeLabel + '，总额已用 ' + quota.quota_used + '（统计自上次重置后的成功调用，各Key合计与列表已使用量对齐）';

        var rows = '';
        $.each(items, function(i, it) {
            var percent = it.usage_percent || 0;
            var color = percent >= 90 ? '#ff5722' : (percent >= 70 ? '#ffb800' : '#16b777');
            var statusBadge = it.status === 1
                ? '<span class="layui-badge layui-bg-green">启用</span>'
                : '<span class="layui-badge layui-bg-gray">禁用</span>';
            var keyLabel = 'Key #' + it.key_index + (it.remark ? '（' + it.remark + '）' : '');
            rows += '<tr>'
                + '<td>' + keyLabel + '</td>'
                + '<td style="text-align:center;">' + statusBadge + '</td>'
                + '<td style="text-align:center;">' + it.quota_limit + '</td>'
                + '<td style="text-align:center;">' + it.used + '</td>'
                + '<td style="text-align:center;">' + it.remaining + '</td>'
                + '<td style="text-align:center;">' + it.request_count + '</td>'
                + '<td style="text-align:center;">' + it.token_count + '</td>'
                + '<td><div style="display:flex;align-items:center;gap:8px;">'
                + '<div style="flex:1;background:#f0f0f0;border-radius:4px;height:14px;overflow:hidden;">'
                + '<div style="width:' + percent + '%;background:' + color + ';height:100%;border-radius:4px;"></div></div>'
                + '<span style="font-size:12px;color:#666;white-space:nowrap;">' + percent + '%</span>'
                + '</div></td></tr>';
        });

        return '<div style="margin-bottom:10px;font-size:12px;color:#666;">' + summary + '</div>'
            + '<table class="layui-table" style="margin:0;"><thead><tr>'
            + '<th>Key</th><th style="text-align:center;">状态</th>'
            + '<th style="text-align:center;">额度上限</th><th style="text-align:center;">已使用</th><th style="text-align:center;">剩余额度</th>'
            + '<th style="text-align:center;">请求次数</th><th style="text-align:center;">Token总量</th><th>用量占比</th>'
            + '</tr></thead><tbody>' + rows + '</tbody></table>';
    }

    // 新增
    $('#btnAdd').on('click', function() {
        layer.open({
            type: 2,
            title: '新增额度',
            area: ['550px', '500px'],
            content: '/admin/cmspro/aiproxy/quotas/form',
            end: function() { table.reload('quota-table'); }
        });
    });

    // 批量删除
    $('#btnBatchDelete').on('click', function() {
        var checkStatus = table.checkStatus('quota-table');
        var selectedData = checkStatus.data;
        if (selectedData.length === 0) {
            layer.msg('请至少选择一条要删除的记录', { icon: 2 });
            return;
        }
        var ids = selectedData.map(function(item) { return item.id; });
        layer.confirm('确定要删除选中的 ' + ids.length + ' 条额度配置吗？', { icon: 3, title: '批量删除确认' }, function(index) {
            layer.close(index);
            var loadIdx = layer.load(1);
            $.ajax({
                url: '/admin/cmspro/aiproxy/api/quotas/batch-delete',
                type: 'POST',
                data: { ids: ids },
                dataType: 'json',
                success: function(res) {
                    layer.close(loadIdx);
                    if (res.code === 0) {
                        layer.msg('删除成功，共删除 ' + (res.data && res.data.deleted_count ? res.data.deleted_count : ids.length) + ' 条记录', { icon: 1 }, function() {
                            table.reload('quota-table');
                        });
                    } else {
                        layer.msg(res.message || '删除失败', { icon: 2 });
                    }
                },
                error: function() {
                    layer.close(loadIdx);
                    layer.msg('请求失败，请稍后重试', { icon: 2 });
                }
            });
        });
    });

    // 行操作
    table.on('tool(quota-table)', function(obj) {
        if (obj.event === 'more') {
            dropdown.render({
                elem: this,
                show: true,
                data: [
                    { id: 'edit', icon: 'fa fa-edit', text: '编辑' },
                    { id: 'copy', icon: 'fa fa-copy', text: '复制' },
                    { id: 'del', icon: 'fa fa-trash-o', text: '删除', style: 'color:#FF5722;' }
                ],
                templet: function(item) {
                    if (item.type === '-') return '<li><hr/></li>';
                    return '<i class="' + item.icon + '" style="' + (item.style || '') + '"></i> ' + item.text;
                },
                click: function(menuData) {
                    if (menuData.id === 'edit') {
                        layer.open({
                            type: 2,
                            title: '编辑额度',
                            area: ['550px', '500px'],
                            content: '/admin/cmspro/aiproxy/quotas/form?id=' + obj.data.id,
                            end: function() { table.reload('quota-table'); }
                        });
                    } else if (menuData.id === 'copy') {
                        layer.open({
                            type: 2,
                            title: '复制额度',
                            area: ['550px', '500px'],
                            content: '/admin/cmspro/aiproxy/quotas/form?copy_id=' + obj.data.id,
                            end: function() { table.reload('quota-table'); }
                        });
                    } else if (menuData.id === 'del') {
                        layer.confirm('确定删除该额度配置？', { icon: 3 }, function(idx) {
                            layer.close(idx);
                            $.ajax({
                                url: '/admin/cmspro/aiproxy/api/quotas/' + obj.data.id,
                                type: 'DELETE',
                                dataType: 'json',
                                success: function(res) {
                                    if (res.code === 0) {
                                        layer.msg('删除成功', { icon: 1 }, function() { table.reload('quota-table'); });
                                    } else {
                                        layer.msg(res.message || '删除失败', { icon: 2 });
                                    }
                                }
                            });
                        });
                    }
                },
                align: 'right'
            });
        }
    });
});
</script>
</body>
</html>

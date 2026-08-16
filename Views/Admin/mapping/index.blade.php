<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>模型映射管理</title>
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
            <form class="layui-form" lay-filter="mappingFilter">
                <div class="layui-form-item layui-inline-group">
                    <div class="layui-inline">
                        <label class="layui-form-label">分类</label>
                        <div class="layui-input-inline" style="width:180px;">
                            <select name="category_id" id="searchCategory" lay-search>
                                <option value="">全部分类</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">渠道</label>
                        <div class="layui-input-inline" style="width:180px;">
                            <select name="channel_id" id="searchChannel" lay-search>
                                <option value="">全部渠道</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="btnSearch"><i class="fa fa-search"></i> 查询</button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary"><i class="fa fa-refresh"></i> 重置</button>
                    </div>
                </div>
            </form>
            <table id="mapping-table" lay-filter="mapping-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="mapping-toolbar">
    <button class="layui-btn layui-btn-sm" lay-event="add"><i class="fa fa-plus"></i> 新增映射</button>
</script>

<script type="text/html" id="mapping-status-tpl">
@verbatim
    <input type="checkbox" name="status" value="{{ d.id }}" lay-skin="switch" lay-text="启用|禁用" lay-filter="mapping-status" {{ d.status == 1 ? 'checked' : '' }} />
@endverbatim
</script>

<script type="text/html" id="mapping-bar">
@verbatim
    <a class="layui-btn layui-btn-xs" lay-event="more">操作 <i class="layui-icon layui-icon-down"></i></a>
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'layer', 'dropdown'], function(){
    var table = layui.table,
        form = layui.form,
        $ = layui.jquery,
        layer = layui.layer,
        dropdown = layui.dropdown;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

     // 点击渠道名称，弹出渠道详情
     $(document).on('click', '.channel-detail-link', function() {
        var channelId = $(this).data('id');
        if (!channelId) return;

        var loadIdx = layer.load(1, {shade:[0.3, '#000']});

        $.get('/admin/cmspro/aiproxy/api/channels/' + channelId, function(r) {
            layer.close(loadIdx);
            if (r.code === 0 && r.data) {
                var d = r.data;
                var html = '<table class="layui-table" style="margin:0;">' +
                    '<tr><td style="width:100px;font-weight:bold;">渠道名称</td><td>' + (d.name || '-') + '</td></tr>' +
                    '<tr><td style="font-weight:bold;">供应商</td><td>' + (d.provider || '-') + '</td></tr>' +
                    '<tr><td style="font-weight:bold;">上游协议</td><td>' + (d.upstream_protocol || '跟随供应商') + '</td></tr>' +
                    '<tr><td style="font-weight:bold;">API地址</td><td>' + (d.api_base || '-') + '</td></tr>' +
                    '<tr><td style="font-weight:bold;">API密钥</td><td style="word-break:break-all;">' + (d.api_key || '-') + '</td></tr>' +
                    '<tr><td style="font-weight:bold;">鉴权方式</td><td>' + (d.auth_type || 'bearer') + '</td></tr>' +
                    '<tr><td style="font-weight:bold;">超时(秒)</td><td>' + (d.timeout || '-') + '</td></tr>' +
                    '<tr><td style="font-weight:bold;">优先级</td><td>' + (d.priority || '0') + '</td></tr>' +
                    '<tr><td style="font-weight:bold;">状态</td><td>' + (d.status == 1 ? '<span style="color:green;">启用</span>' : '<span style="color:red;">禁用</span>') + '</td></tr>' +
                    '<tr><td style="font-weight:bold;">备注</td><td>' + (d.remark || '-') + '</td></tr>' +
                '</table>';
                layer.open({
                    type: 1,
                    title: '渠道详情 - ' + d.name,
                    shade: 0.3,
                    area: ['500px', '460px'],
                    content: '<div style="padding:15px;">' + html + '</div>'
                });
            } else {
                layer.msg('加载渠道详情失败', {icon: 2});
            }
        }).fail(function() {
            layer.close(loadIdx);
            layer.msg('网络请求失败', {icon: 2});
        });
    });

    // 加载搜索栏分类下拉选项
    $.get('/admin/cmspro/aiproxy/api/categories/all', function(r) {
        if (r.code === 0 && r.data) {
            var html = '<option value="">全部分类</option>';
            for (var i = 0; i < r.data.length; i++) {
                html += '<option value="' + r.data[i].id + '">' + r.data[i].name + '</option>';
            }
            $('#searchCategory').html(html);
            form.render('select');
        }
    });

    // 加载搜索栏渠道下拉选项（不限状态：停用/未配置模型的渠道也可能存在历史映射，需可筛选）
    $.get('/admin/cmspro/aiproxy/api/channels', { page: 1, limit: 200 }, function(r) {
        if (r.code === 0 && r.data && r.data.items) {
            var html = '<option value="">全部渠道</option>';
            for (var i = 0; i < r.data.items.length; i++) {
                html += '<option value="' + r.data.items[i].id + '">' + r.data.items[i].name + '</option>';
            }
            $('#searchChannel').html(html);
            form.render('select');
        }
    });

    var cols = [[
        { type: 'checkbox', fixed: 'left' },
        { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
        { title: '分类名称', field: 'category_name', minWidth: 120 },
        { title: '渠道', field: 'channel_name', minWidth: 100, templet: function(d) {
            return '<a href="javascript:;" class="channel-detail-link" data-id="' + d.channel_id + '" style="color:#1E9FFF;">' + (d.channel_name || '-') + '</a>';
        } },
        { title: '实际模型名', field: 'actual_model', minWidth: 140 },
        { title: '上下文', field: 'context_length', align: 'center', minWidth: 140, templet: function(d) {
            var ctx = d.context_length;
            var maxOut = d.max_output_tokens;
            if (!ctx && !maxOut) return '<span style="color:#999;">未配置</span>';
            var ctxText = ctx ? formatTokenCount(ctx) : '-';
            var maxText = maxOut ? formatTokenCount(maxOut) : '-';
            return '<span title="上下文长度 / 最大输出">' + ctxText + ' / ' + maxText + '</span>';
        } },
        { title: '优先级', field: 'priority', align: 'center', width: 84, sort: true },
        { title: '状态', field: 'status', align: 'center', width: 110, templet: '#mapping-status-tpl' },
        { title: '操作', toolbar: '#mapping-bar', align: 'center', width: 130, fixed: 'right' }
    ]];

    // 格式化 token 数量为 K/M 简写
    function formatTokenCount(n) {
        n = parseInt(n) || 0;
        if (n >= 1000000) return (n / 1000000).toFixed(n % 1000000 === 0 ? 0 : 1) + 'M';
        if (n >= 1000) return (n / 1000).toFixed(n % 1000 === 0 ? 0 : 1) + 'K';
        return String(n);
    }

    table.render({
        elem: '#mapping-table',
        url: '/admin/cmspro/aiproxy/api/mappings',
        page: { layout: ['count','prev','page','next','limit'], groups: 5, limit: 15, limits: [10,15,30,50] },
        cols: cols,
        skin: false,
        toolbar: '#mapping-toolbar',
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

    form.on('switch(mapping-status)', function(obj) {
        var id = this.value;
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/mappings/' + id + '/status',
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify({ status: obj.elem.checked ? 1 : 0 }),
            success: function(res) {
                if (res.code === 0) { layer.msg('状态更新成功', {icon:1}); }
                else { layer.msg(res.message, {icon:2}); $(obj.elem).prop('checked', !obj.elem.checked); form.render(); }
            },
            error: function() { layer.msg('请求失败', {icon:2}); $(obj.elem).prop('checked', !obj.elem.checked); form.render(); }
        });
    });

    form.on('submit(btnSearch)', function(data) {
        table.reload('mapping-table', { where: data.field, page: {curr:1} });
        return false;
    });

    table.on('toolbar(mapping-table)', function(obj) {
        if (obj.event === 'add') {
            layer.open({ type:2, title:'新增映射', shade:0.1, area:['600px','500px'], content:'/admin/cmspro/aiproxy/mappings/form' });
        } else if (obj.event === 'refresh') {
            table.reload('mapping-table');
        }
    });

    table.on('tool(mapping-table)', function(obj) {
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
                        layer.open({ type:2, title:'编辑映射', shade:0.1, area:['600px','500px'], content:'/admin/cmspro/aiproxy/mappings/form?id='+obj.data.id });
                    } else if (menuData.id === 'copy') {
                        layer.open({ type:2, title:'复制映射', shade:0.1, area:['600px','500px'], content:'/admin/cmspro/aiproxy/mappings/form?copy_id='+obj.data.id });
                    } else if (menuData.id === 'del') {
                        layer.confirm('确定删除此映射？', {icon:3}, function(idx) {
                            layer.close(idx);
                            var loadIdx = layer.load();
                            $.ajax({ url:'/admin/cmspro/aiproxy/api/mappings/'+obj.data.id, type:'DELETE', dataType:'json',
                                success: function(res) {
                                    layer.close(loadIdx);
                                    if (res.code === 0) { layer.msg('删除成功', {icon:1}, function(){ table.reload('mapping-table'); }); }
                                    else { layer.msg(res.message, {icon:2}); }
                                },
                                error: function() { layer.close(loadIdx); layer.msg('请求失败', {icon:2}); }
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

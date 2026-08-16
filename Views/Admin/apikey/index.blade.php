<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>密钥管理</title>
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
            <form class="layui-form" lay-filter="apiKeyFilter">
                <div class="layui-form-item layui-inline-group">
                    <div class="layui-inline">
                        <label class="layui-form-label">密钥名称</label>
                        <div class="layui-input-inline" style="width:160px;">
                            <input type="text" name="name" placeholder="密钥名称" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">状态</label>
                        <div class="layui-input-inline" style="width:120px;">
                            <select name="status">
                                <option value="">全部</option>
                                <option value="1">启用</option>
                                <option value="0">禁用</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="btnSearch"><i class="fa fa-search"></i> 查询</button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary"><i class="fa fa-refresh"></i> 重置</button>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnAdd"><i class="fa fa-plus"></i> 新增密钥</button>
                    </div>
                </div>
            </form>
            <table id="apikey-table" lay-filter="apikey-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="status-tpl">
@verbatim
{{# if(d.status === 1){ }}<span class="layui-badge layui-bg-green">启用</span>{{# } }}
{{# if(d.status === 0){ }}<span class="layui-badge">禁用</span>{{# } }}
@endverbatim
</script>

<script type="text/html" id="categories-tpl">
@verbatim
{{# if(!d.allowed_category_names || d.allowed_category_names.length === 0){ }}
<span class="layui-badge layui-bg-blue">全部</span>
{{# } else { }}
{{# for(var i=0; i<d.allowed_category_names.length; i++){ }}
<span class="layui-badge layui-bg-gray">{{ d.allowed_category_names[i] }}</span>
{{# } }}
{{# } }}
@endverbatim
</script>

<script type="text/html" id="expires-tpl">
@verbatim
{{# if(d.expires_at){ }}{{ d.expires_at }}{{# } else { }}<span class="layui-badge layui-bg-gray">永不过期</span>{{# } }}
@endverbatim
</script>

<script type="text/html" id="apikey-bar">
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

    table.render({
        elem: '#apikey-table',
        url: '/admin/cmspro/aiproxy/api/apikeys',
        page: { layout: ['count', 'prev', 'page', 'next', 'limit'], groups: 5, limit: 15, limits: [10, 15, 30, 50] },
        cols: [[
            { type: 'checkbox', fixed: 'left' },
            { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
            { title: '名称', field: 'name', width: 140 },
            { title: '密钥', field: 'key', width: 220 },
            { title: '分组', field: 'group_name', width: 90 },
            { title: '允许分类', field: 'allowed_categories', templet: '#categories-tpl', minWidth: 120 },
            { title: '状态', field: 'status', align: 'center', width: 80, templet: '#status-tpl' },
            { title: '过期时间', field: 'expires_at', align: 'center', width: 170, templet: '#expires-tpl' },
            { title: '创建时间', field: 'create_time', align: 'center', width: 170, sort: true },
            { title: '操作', toolbar: '#apikey-bar', align: 'center', width: 100,fixed: 'right' }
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

    form.on('submit(btnSearch)', function(data) {
        table.reload('apikey-table', { where: data.field, page: { curr: 1 } });
        return false;
    });

    // 新增
    $('#btnAdd').on('click', function() {
        layer.open({
            type: 2,
            title: '新增密钥',
            area: ['600px', '650px'],
            content: '/admin/cmspro/aiproxy/apikeys/form',
            end: function() { table.reload('apikey-table'); }
        });
    });

    // 行操作
    table.on('tool(apikey-table)', function(obj) {
        if (obj.event === 'more') {
            dropdown.render({
                elem: this,
                show: true,
                data: [
                    { id: 'view', icon: 'fa fa-eye', text: '查看密钥' },
                    { id: 'edit', icon: 'fa fa-edit', text: '编辑' },
                    { id: 'copy', icon: 'fa fa-copy', text: '复制' },
                    { id: 'del', icon: 'fa fa-trash-o', text: '删除', style: 'color:#FF5722;' }
                ],
                templet: function(item) {
                    return '<i class="' + item.icon + '" style="' + (item.style || '') + '"></i> ' + item.text;
                },
                click: function(menuData) {
                    if (menuData.id === 'view') {
                        var loadIdx = layer.load();
                        $.ajax({
                            url: '/admin/cmspro/aiproxy/api/apikeys/' + obj.data.id,
                            type: 'GET',
                            dataType: 'json',
                            success: function(res) {
                                layer.close(loadIdx);
                                if (res.code === 0 && res.data && res.data.key) {
                                    layer.alert('<div style="word-break:break-all;font-family:monospace;font-size:14px;padding:10px;background:#f8f8f8;border-radius:4px;">' + res.data.key + '</div>', {
                                        title: '密钥详情 - ' + (res.data.name || ''),
                                        area: ['500px', 'auto'],
                                        btn: ['复制']
                                    }, function(idx) {
                                        var textarea = document.createElement('textarea');
                                        textarea.value = res.data.key;
                                        document.body.appendChild(textarea);
                                        textarea.select();
                                        document.execCommand('copy');
                                        document.body.removeChild(textarea);
                                        layer.msg('已复制到剪贴板', { icon: 1 });
                                        layer.close(idx);
                                    });
                                } else {
                                    layer.msg('获取密钥失败', { icon: 2 });
                                }
                            },
                            error: function() {
                                layer.close(loadIdx);
                                layer.msg('请求失败', { icon: 2 });
                            }
                        });
                    } else if (menuData.id === 'edit') {
                        layer.open({
                            type: 2,
                            title: '编辑密钥',
                            area: ['600px', '650px'],
                            content: '/admin/cmspro/aiproxy/apikeys/form?id=' + obj.data.id,
                            end: function() { table.reload('apikey-table'); }
                        });
                    } else if (menuData.id === 'copy') {
                        layer.open({
                            type: 2,
                            title: '复制密钥',
                            area: ['600px', '650px'],
                            content: '/admin/cmspro/aiproxy/apikeys/form?copy_id=' + obj.data.id,
                            end: function() { table.reload('apikey-table'); }
                        });
                    } else if (menuData.id === 'del') {
                        layer.confirm('确定删除该密钥？删除后使用该密钥的客户端将无法访问。', { icon: 3 }, function(idx) {
                            layer.close(idx);
                            $.ajax({
                                url: '/admin/cmspro/aiproxy/api/apikeys/' + obj.data.id,
                                type: 'DELETE',
                                dataType: 'json',
                                success: function(res) {
                                    if (res.code === 0) {
                                        layer.msg('删除成功', { icon: 1 }, function() { table.reload('apikey-table'); });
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

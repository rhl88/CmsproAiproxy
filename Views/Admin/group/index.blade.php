<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>分组管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <table id="group-table" lay-filter="group-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="group-toolbar">
    <button class="layui-btn layui-btn-sm" lay-event="add"><i class="fa fa-plus"></i> 新增分组</button>
</script>

<script type="text/html" id="group-bar">
@verbatim
    <a class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
    <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'jquery', 'layer'], function() {
    var table = layui.table, $ = layui.jquery, layer = layui.layer;
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    table.render({
        elem: '#group-table',
        url: '/admin/cmspro/aiproxy/api/groups',
        page: true,
        cols: [[
            { type: 'checkbox', fixed: 'left' },
            { title: 'ID', field: 'id', align: 'center', width: 70 },
            { title: '分组名', field: 'name', align: 'center', width: 140 },
            { title: '描述', field: 'description', minWidth: 200 },
            { title: '配额倍率', field: 'quota_multiplier', align: 'center', width: 100 },
            { title: '操作', toolbar: '#group-bar', align: 'center', width: 150, fixed: 'right' }
        ]],
        toolbar: '#group-toolbar',
        parseData: function(res) {
            return { code: res.code === 0 ? 0 : 1, msg: res.message || '', count: res.data && res.data.pagination ? res.data.pagination.total : 0, data: res.data ? res.data.items : [] };
        }
    });

    table.on('toolbar(group-table)', function(obj) {
        if (obj.event === 'add') {
            layer.open({ type:2, title:'新增分组', shade:0.1, area:['520px','420px'], content:'/admin/cmspro/aiproxy/groups/form' });
        }
    });

    table.on('tool(group-table)', function(obj) {
        if (obj.event === 'edit') {
            layer.open({ type:2, title:'编辑分组', shade:0.1, area:['520px','420px'], content:'/admin/cmspro/aiproxy/groups/form?id='+obj.data.id });
        } else if (obj.event === 'del') {
            layer.confirm('确定删除分组「' + obj.data.name + '」？', {icon:3}, function(idx) {
                layer.close(idx);
                $.ajax({ url:'/admin/cmspro/aiproxy/api/groups/'+obj.data.id, type:'DELETE',
                    success: function(res) { if (res.code===0) { layer.msg('删除成功', {icon:1}, function(){ table.reload('group-table'); }); } else { layer.msg(res.message, {icon:2}); } },
                    error: function() { layer.msg('请求失败', {icon:2}); }
                });
            });
        }
    });
});
</script>
</body>
</html>

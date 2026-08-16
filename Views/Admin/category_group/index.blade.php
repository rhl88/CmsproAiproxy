<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>分类分组管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
</head>
<body>
<div>
    <div class="layui-card">
        <div class="layui-card-body">
            <table id="category-group-table" lay-filter="category-group-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="category-group-toolbar">
    <button class="layui-btn layui-btn-sm" lay-event="add"><i class="fa fa-plus"></i> 新增分组</button>
</script>

<script type="text/html" id="category-group-bar">
@verbatim
    <a class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
    <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
@endverbatim
</script>

<script type="text/html" id="category-group-status-tpl">
@verbatim
    <input type="checkbox" name="status" value="{{ d.id }}" lay-skin="switch" lay-text="启用|禁用" lay-filter="category-group-status" {{ d.status == 1 ? 'checked' : '' }} />
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'layer'], function(){
    var table = layui.table, form = layui.form, $ = layui.jquery, layer = layui.layer;
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    table.render({
        elem: '#category-group-table',
        url: '/admin/cmspro/aiproxy/api/category-groups',
        page: true,
        cols: [[
            { type: 'checkbox', fixed: 'left' },
            { title: 'ID', field: 'id', align: 'center', width: 70 },
            { title: '分组名称', field: 'name', align: 'center', minWidth: 140 },
            { title: '描述', field: 'description', minWidth: 200 },
            { title: '排序', field: 'sort', align: 'center', width: 80, sort: true },
            { title: '分类数', field: 'categories_count', align: 'center', width: 80 },
            { title: '状态', field: 'status', align: 'center', width: 100, templet: '#category-group-status-tpl' },
            { title: '操作', toolbar: '#category-group-bar', align: 'center', width: 150, fixed: 'right' }
        ]],
        toolbar: '#category-group-toolbar',
        parseData: function(res) {
            return { code: res.code === 0 ? 0 : 1, msg: res.message || '', count: res.data && res.data.pagination ? res.data.pagination.total : 0, data: res.data ? res.data.items : [] };
        }
    });

    form.on('switch(category-group-status)', function(obj) {
        var id = this.value;
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/category-groups/' + id,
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

    table.on('toolbar(category-group-table)', function(obj) {
        if (obj.event === 'add') {
            layer.open({ type:2, title:'新增分类分组', shade:0.1, area:['520px','400px'], content:'/admin/cmspro/aiproxy/category-groups/form' });
        }
    });

    table.on('tool(category-group-table)', function(obj) {
        if (obj.event === 'edit') {
            layer.open({ type:2, title:'编辑分类分组', shade:0.1, area:['520px','400px'], content:'/admin/cmspro/aiproxy/category-groups/form?id='+obj.data.id });
        } else if (obj.event === 'del') {
            layer.confirm('确定删除分类分组「' + obj.data.name + '」？该分组下的分类将变为未分组状态。', {icon:3}, function(idx) {
                layer.close(idx);
                $.ajax({ url:'/admin/cmspro/aiproxy/api/category-groups/'+obj.data.id, type:'DELETE',
                    success: function(res) { if (res.code===0) { layer.msg('删除成功', {icon:1}, function(){ table.reload('category-group-table'); }); } else { layer.msg(res.message, {icon:2}); } },
                    error: function() { layer.msg('请求失败', {icon:2}); }
                });
            });
        }
    });
});
</script>
</body>
</html>

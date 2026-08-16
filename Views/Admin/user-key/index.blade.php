<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>用户密钥管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<body>
<div class="pear-container" style="padding: 15px;">
    <div class="layui-card">
        <div class="layui-card-header">
            <h3><i class="fa fa-users"></i> 用户密钥管理</h3>
        </div>
        <div class="layui-card-body">
            <table id="userKey-table" lay-filter="userKey-table"></table>
        </div>
    </div>
</div>

@verbatim
<script type="text/html" id="statusTpl">
{{# if(d.status === 1){ }}
<span class="layui-badge layui-bg-blue">启用</span>
{{# } else { }}
<span class="layui-badge layui-bg-gray">禁用</span>
{{# } }}
</script>

<script type="text/html" id="keyTpl">
<span style="font-family:Consolas,monospace;">{{ d.key }}</span>
</script>

<script type="text/html" id="toolbarTpl">
<div class="layui-btn-container">
    <button class="layui-btn layui-btn-sm layui-btn-primary" lay-event="refresh"><i class="layui-icon layui-icon-refresh"></i> 刷新</button>
</div>
</script>

<script type="text/html" id="actionTpl">
{{# if(d.status === 1){ }}
<button class="layui-btn layui-btn-xs layui-btn-warm" lay-event="disable">禁用</button>
{{# } else { }}
<button class="layui-btn layui-btn-xs layui-btn-normal" lay-event="enable">启用</button>
{{# } }}
<button class="layui-btn layui-btn-xs layui-btn-danger" lay-event="delete">删除</button>
</script>
@endverbatim

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'jquery', 'layer'], function() {
    var table = layui.table;
    var $ = layui.jquery;
    var layer = layui.layer;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    table.render({
        elem: '#userKey-table',
        url: '/admin/cmspro/aiproxy/api/user-keys',
        page: {
            layout: ['count', 'prev', 'page', 'next', 'limit'],
            groups: 5,
            limit: 15,
            limits: [10, 15, 30, 50]
        },
        toolbar: '#toolbarTpl',
        defaultToolbar: [],
        skin: false,
        cols: [[
            { type: 'numbers', title: '#', width: 60, align: 'center' },
            { field: 'id', title: 'ID', width: 70, align: 'center', sort: true },
            { field: 'user_id', title: '用户ID', width: 90, align: 'center' },
            { field: 'name', title: '名称', minWidth: 120 },
            { field: 'key_masked', title: '密钥', minWidth: 220, templet: '#keyTpl' },
            { field: 'group_name', title: '分组', width: 100, align: 'center' },
            { field: 'status', title: '状态', width: 90, align: 'center', templet: '#statusTpl' },
            { field: 'create_time', title: '创建时间', width: 170, sort: true },
            { title: '操作', width: 160, align: 'center', toolbar: '#actionTpl' }
        ]],
        parseData: function(res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: res.data && res.data.pagination ? res.data.pagination.total : 0,
                data: res.data ? res.data.items : []
            };
        }
    });

    // 工具栏事件
    table.on('toolbar(userKey-table)', function(obj) {
        if (obj.event === 'refresh') {
            table.reload('userKey-table');
        }
    });

    // 行操作事件
    table.on('tool(userKey-table)', function(obj) {
        var data = obj.data;
        if (obj.event === 'enable' || obj.event === 'disable') {
            var status = obj.event === 'enable' ? 1 : 0;
            var label = obj.event === 'enable' ? '启用' : '禁用';
            layer.confirm('确定' + label + '该密钥？', {
                icon: 3, title: '提示'
            }, function(index) {
                $.ajax({
                    url: '/admin/cmspro/aiproxy/api/user-keys/' + data.id + '/status',
                    type: 'PUT',
                    dataType: 'json',
                    contentType: 'application/json',
                    data: JSON.stringify({ status: status }),
                    success: function(res) {
                        layer.close(index);
                        if (res.code === 0) {
                            layer.msg(label + '成功', { icon: 1, time: 1000 });
                            table.reload('userKey-table');
                        } else {
                            layer.msg(res.message || '操作失败', { icon: 2, time: 1500 });
                        }
                    },
                    error: function() {
                        layer.close(index);
                        layer.msg('请求失败', { icon: 2, time: 1500 });
                    }
                });
            });
        } else if (obj.event === 'delete') {
            layer.confirm('确定删除该密钥？删除后不可恢复', {
                icon: 3, title: '警告', btn: ['确定删除', '取消']
            }, function(index) {
                $.ajax({
                    url: '/admin/cmspro/aiproxy/api/user-keys/' + data.id,
                    type: 'DELETE',
                    dataType: 'json',
                    success: function(res) {
                        layer.close(index);
                        if (res.code === 0) {
                            layer.msg('删除成功', { icon: 1, time: 1000 });
                            table.reload('userKey-table');
                        } else {
                            layer.msg(res.message || '删除失败', { icon: 2, time: 1500 });
                        }
                    },
                    error: function() {
                        layer.close(index);
                        layer.msg('请求失败', { icon: 2, time: 1500 });
                    }
                });
            });
        }
    });
});
</script>
</body>
</html>

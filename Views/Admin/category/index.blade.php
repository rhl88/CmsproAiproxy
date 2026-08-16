<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>模型分类管理</title>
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
            <form class="layui-form" lay-filter="categoryFilter">
                <div class="layui-form-item layui-inline-group">
                    <div class="layui-inline">
                        <label class="layui-form-label">模型类型</label>
                        <div class="layui-input-inline" style="width:150px;">
                            <select name="model_type">
                                <option value="">全部类型</option>
                                <option value="text">文本</option>
                                <option value="vision">视觉</option>
                                <option value="video">视频</option>
                                <option value="audio">音频</option>
                                <option value="multimodal">多模态</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">所属分组</label>
                        <div class="layui-input-inline" style="width:150px;">
                            <select name="category_group_id" id="categoryGroupSelect">
                                <option value="">全部分组</option>
                            </select>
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
                    <div class="layui-inline" style="float:right">
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnGroupManage"><i class="fa fa-tags"></i> 分组管理</button>
                    </div>
                </div>
            </form>
            <table id="category-table" lay-filter="category-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="category-toolbar">
    <button class="layui-btn layui-btn-sm" lay-event="add"><i class="fa fa-plus"></i> 新增分类</button>
    <button class="layui-btn layui-btn-sm layui-btn-danger" lay-event="batchDel"><i class="fa fa-trash"></i> 批量删除</button>
</script>

<script type="text/html" id="category-status-tpl">
@verbatim
    <input type="checkbox" name="status" value="{{ d.id }}" lay-skin="switch" lay-text="启用|禁用" lay-filter="category-status" {{ d.status == 1 ? 'checked' : '' }} />
@endverbatim
</script>

<script type="text/html" id="category-model-type-tpl">
@verbatim
{{# if(d.model_type === 'text'){ }}<span class="layui-badge layui-bg-blue">文本</span>
{{# } else if(d.model_type === 'vision'){ }}<span class="layui-badge layui-bg-green">视觉</span>
{{# } else if(d.model_type === 'video'){ }}<span class="layui-badge layui-bg-orange">视频</span>
{{# } else if(d.model_type === 'audio'){ }}<span class="layui-badge layui-bg-cyan">音频</span>
{{# } else if(d.model_type === 'multimodal'){ }}<span class="layui-badge">多模态</span>
{{# } else { }}<span class="layui-badge layui-bg-gray">{{ d.model_type }}</span>
{{# } }}
@endverbatim
</script>

<script type="text/html" id="category-bar">
@verbatim
    <a class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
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

    // HTML 转义，防止分类名称中的特殊字符破坏页面
    function escapeHtml(str) {
        if (str == null) return '';
        return String(str).replace(/[&<>"']/g, function(m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[m];
        });
    }

    // 加载分类分组下拉选项
    $.get('/admin/cmspro/aiproxy/api/category-groups/all', function(r) {
        if (r.code === 0 && r.data) {
            var html = '<option value="">全部分组</option>';
            r.data.forEach(function(g) {
                html += '<option value="' + g.id + '">' + g.name + '</option>';
            });
            $('#categoryGroupSelect').html(html);
            form.render('select');
        }
    });

    // 分组管理按钮
    $('#btnGroupManage').on('click', function() {
        layer.open({ type:2, title:'分类分组管理', shade:0.1, area:['900px','520px'], content:'/admin/cmspro/aiproxy/category-groups' });
    });

    // 映射详情弹窗中的操作（需挂载到全局供 onclick 调用）
    window.editMapping = function(id) {
        layer.open({ type:2, title:'编辑映射', shade:0.1, area:['600px','500px'], content:'/admin/cmspro/aiproxy/mappings/form?id='+id });
    };
    window.delMapping = function(id, el) {
        layer.confirm('确定删除此映射？', {icon:3}, function(idx) {
            layer.close(idx);
            $.ajax({ url:'/admin/cmspro/aiproxy/api/mappings/'+id, type:'DELETE', dataType:'json',
                success: function(r) {
                    if (r.code === 0) { layer.msg('删除成功', {icon:1}); $(el).closest('tr').remove(); }
                    else { layer.msg(r.message, {icon:2}); }
                },
                error: function() { layer.msg('请求失败', {icon:2}); }
            });
        });
    };

    var cols = [[
        { type: 'checkbox', fixed: 'left' },
        { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
        { title: '分类名称', field: 'name', minWidth: 120 },
        { title: '别名', field: 'alias', width: 200 },
        { title: '模型类型', field: 'model_type', align: 'center', width: 100, templet: '#category-model-type-tpl' },
        { title: '所属分组', field: 'category_group_name', align: 'center', width: 100 },
        { title: '描述', field: 'description', minWidth: 160 },
        { title: '映射数', field: 'mappings_count', align: 'center', width: 90, sort: true, event: 'viewMappings', templet: function(d) { return '<span style="cursor:pointer;color:#1E9FFF;">' + (d.mappings_count || 0) + '</span>'; } },
        { title: '排序', field: 'sort', align: 'center', width: 80, sort: true, event: 'editSort', templet: function(d) { return '<span class="layui-table-sort-edit" style="cursor:pointer;color:#1E9FFF;">' + (d.sort || 0) + '</span>'; } },
        { title: '状态', field: 'status', align: 'center', width: 110, templet: '#category-status-tpl' },
        { title: '操作', toolbar: '#category-bar', align: 'center', width: 130, fixed: 'right' }
    ]];

    table.render({
        elem: '#category-table',
        url: '/admin/cmspro/aiproxy/api/categories',
        page: { layout: ['count','prev','page','next','limit'], groups: 5, limit: 15, limits: [10,15,30,50] },
        cols: cols,
        skin: false,
        toolbar: '#category-toolbar',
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

    form.on('switch(category-status)', function(obj) {
        var id = this.value;
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/categories/' + id + '/status',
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
        table.reload('category-table', { where: data.field, page: {curr:1} });
        return false;
    });

    table.on('toolbar(category-table)', function(obj) {
        if (obj.event === 'add') {
            layer.open({ type:2, title:'新增分类', shade:0.1, area:['600px','550px'], content:'/admin/cmspro/aiproxy/categories/form' });
        } else if (obj.event === 'refresh') {
            table.reload('category-table');
        } else if (obj.event === 'batchDel') {
            var checkStatus = table.checkStatus('category-table');
            var checkData = checkStatus.data;
            if (!checkData.length) {
                layer.msg('请先选择要删除的分类', {icon:0});
                return;
            }
            var ids = checkData.map(function(d) { return d.id; });
            var names = checkData.map(function(d) { return d.name; }).join('、');
            layer.confirm('确定删除以下 ' + checkData.length + ' 个分类？<br>' + escapeHtml(names), {icon:3, title:'批量删除'}, function(idx) {
                layer.close(idx);
                var loadIdx = layer.load();
                var done = 0, success = 0, failMsgs = [];
                ids.forEach(function(id) {
                    $.ajax({
                        url: '/admin/cmspro/aiproxy/api/categories/' + id,
                        type: 'DELETE',
                        dataType: 'json',
                        success: function(res) {
                            done++;
                            if (res.code === 0) { success++; }
                            else { failMsgs.push('分类' + id + ': ' + (res.message || '删除失败')); }
                            if (done === ids.length) {
                                layer.close(loadIdx);
                                if (failMsgs.length) {
                                    layer.msg('删除完成：成功 ' + success + ' 个，失败 ' + failMsgs.length + ' 个', {icon: 2, time: 5000});
                                } else {
                                    layer.msg('批量删除成功 ' + success + ' 个', {icon:1});
                                }
                                table.reload('category-table');
                            }
                        },
                        error: function() {
                            done++;
                            failMsgs.push('分类' + id + ': 请求失败');
                            if (done === ids.length) {
                                layer.close(loadIdx);
                                layer.msg('删除完成：成功 ' + success + ' 个，失败 ' + failMsgs.length + ' 个', {icon: 2, time: 5000});
                                table.reload('category-table');
                            }
                        }
                    });
                });
            });
        }
    });

    table.on('tool(category-table)', function(obj) {
        if (obj.event === 'viewMappings') {
            var loadIdx = layer.load(1, {shade:[0.3, '#000']});
            $.get('/admin/cmspro/aiproxy/api/mappings', { category_id: obj.data.id, channel_status: 1, limit: 200 }, function(r) {
                layer.close(loadIdx);
                if (r.code === 0 && r.data && r.data.items) {
                    var list = r.data.items;
                    var html = '<div style="padding:15px;max-height:420px;overflow:auto;">';
                    if (!list.length) {
                        html += '<div style="color:#999;">暂无映射</div>';
                    } else {
                        html += '<table class="layui-table" style="margin:0;">';
                        html += '<colgroup><col width="35%"><col width="24%"><col width="12%"><col width="10%"><col></colgroup>';
                        html += '<thead><tr><th>实际模型</th><th>渠道</th><th>优先级</th><th>状态</th><th>操作</th></tr></thead><tbody>';
                        list.forEach(function(item) {
                            html += '<tr>';
                            html += '<td style="word-break:break-all;">' + (item.actual_model || '-') + '</td>';
                            html += '<td>' + (item.channel_name || '-') + '</td>';
                            html += '<td>' + (item.priority || 0) + '</td>';
                            html += '<td>' + (item.status === 1 ? '<span style="color:green;">启用</span>' : '<span style="color:red;">禁用</span>') + '</td>';
                            html += '<td><a class="layui-btn layui-btn-xs" onclick="editMapping(' + item.id + ')">编辑</a> <a class="layui-btn layui-btn-xs layui-btn-danger" onclick="delMapping(' + item.id + ', this)">删除</a></td>';
                            html += '</tr>';
                        });
                        html += '</tbody></table>';
                    }
                    html += '</div>';
                    layer.open({
                        type: 1,
                        title: '映射详情 - ' + obj.data.name + '（共' + list.length + '条）',
                        area: ['680px', '500px'],
                        shadeClose: true,
                        content: html
                    });
                } else {
                    layer.msg('加载映射数据失败', {icon:2});
                }
            });
        } else if (obj.event === 'editSort') {
            var cell = $(obj.tr[0]).find('.layui-table-sort-edit');
            var oldVal = obj.data.sort || 0;
            cell.html('<input type="number" class="layui-input layui-input-sm" style="width:60px;height:28px;text-align:center;" value="' + oldVal + '">');
            var input = cell.find('input');
            input.focus().select();
            var saved = false;
            function save() {
                if (saved) return;
                saved = true;
                var newVal = parseInt(input.val());
                if (isNaN(newVal)) { cell.text(oldVal); return; }
                if (newVal === oldVal) { cell.text(oldVal); return; }
                $.ajax({
                    url: '/admin/cmspro/aiproxy/api/categories/' + obj.data.id,
                    type: 'PUT',
                    contentType: 'application/json',
                    data: JSON.stringify({ sort: newVal }),
                    success: function(r) {
                        if (r.code === 0) { cell.text(newVal); obj.update({ sort: newVal }); layer.msg('排序已更新', {icon:1}); }
                        else { cell.text(oldVal); layer.msg(r.message || '更新失败', {icon:2}); }
                    },
                    error: function() { cell.text(oldVal); layer.msg('请求失败', {icon:2}); }
                });
            }
            input.on('blur', save);
            input.on('keydown', function(e) { if (e.keyCode === 13) { e.preventDefault(); save(); } });
        } else if (obj.event === 'edit') {
            layer.open({ type:2, title:'编辑分类：'+obj.data.name, shade:0.1, area:['600px','550px'], content:'/admin/cmspro/aiproxy/categories/form?id='+obj.data.id });
        } else if (obj.event === 'del') {
            layer.confirm('确定删除此分类？', {icon:3}, function(idx) {
                layer.close(idx);
                var loadIdx = layer.load();
                $.ajax({ url:'/admin/cmspro/aiproxy/api/categories/'+obj.data.id, type:'DELETE', dataType:'json',
                    success: function(res) {
                        layer.close(loadIdx);
                        if (res.code === 0) { layer.msg('删除成功', {icon:1}, function(){ table.reload('category-table'); }); }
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

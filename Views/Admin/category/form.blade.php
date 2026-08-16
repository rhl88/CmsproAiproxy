<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>分类编辑</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<body>
<div>
    <div class="layui-card">
        <div class="layui-card-body" style="padding:20px">
            <form class="layui-form" lay-filter="categoryForm">
                <input type="hidden" name="id" id="categoryId">
                <div class="layui-form-item">
                    <label class="layui-form-label">名称</label>
                    <div class="layui-input-block">
                        <input type="text" name="name" lay-verify="required" placeholder="请输入分类名称" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">别名</label>
                    <div class="layui-input-block">
                        <input type="text" name="alias" id="aliasInput" lay-verify="required" placeholder="请输入分类别名，如 gpt-4" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">模型类型</label>
                    <div class="layui-input-block">
                        <select name="model_type" lay-verify="required">
                            <option value="">请选择模型类型</option>
                            <option value="text">文本 (text)</option>
                            <option value="vision">视觉 (vision)</option>
                            <option value="video">视频 (video)</option>
                            <option value="audio">音频 (audio)</option>
                            <option value="multimodal">多模态 (multimodal)</option>
                        </select>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">所属分组</label>
                    <div class="layui-input-block">
                        <select name="category_group_id" id="categoryGroupSelect">
                            <option value="">请选择分组</option>
                        </select>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">描述</label>
                    <div class="layui-input-block">
                        <input type="text" name="description" placeholder="请输入分类描述" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">排序</label>
                    <div class="layui-input-block">
                        <input type="number" name="sort" value="0" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">状态</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="status" lay-skin="switch" lay-text="启用|禁用" value="1" checked>
                    </div>
                </div>
                <div class="layui-form-item" style="text-align:center;margin-top:30px">
                    <button class="layui-btn" lay-submit lay-filter="submitForm">保存</button>
                    <button type="reset" class="layui-btn layui-btn-primary">重置</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function() {
    var form = layui.form,
        layer = layui.layer,
        $ = layui.jquery;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    var editId = new URLSearchParams(window.location.search).get('id');

    // 加载分类分组下拉选项
    $.get('/admin/cmspro/aiproxy/api/category-groups/all', function(r) {
        if (r.code === 0 && r.data) {
            var html = '<option value="">请选择分组</option>';
            r.data.forEach(function(g) {
                html += '<option value="' + g.id + '">' + g.name + '</option>';
            });
            $('#categoryGroupSelect').html(html);
            form.render('select');
            // 编辑模式：加载数据后选中已有分组
            if (editId) {
                loadFormData(editId);
            }
        }
    });

    function loadFormData(id) {
        $.get('/admin/cmspro/aiproxy/api/categories/' + id, function(r) {
            if (r.code === 0 && r.data) {
                form.val('categoryForm', r.data);
                form.render();
            } else {
                layer.msg(r.message || '加载数据失败', {icon:2});
            }
        });
    }

    form.on('submit(submitForm)', function(d) {
        var url = editId ? '/admin/cmspro/aiproxy/api/categories/' + editId : '/admin/cmspro/aiproxy/api/categories';
        var method = editId ? 'PUT' : 'POST';
        $.ajax({
            url: url,
            type: method,
            contentType: 'application/json',
            data: JSON.stringify(d.field),
            success: function(r) {
                if (r.code === 0) {
                    layer.msg('保存成功', {icon:1}, function() {
                        var parentIndex = parent.layer.getFrameIndex(window.name);
                        parent.layer.close(parentIndex);
                        parent.layui.table.reload('category-table');
                    });
                } else {
                    layer.msg(r.message || '保存失败', {icon:2});
                }
            },
            error: function() { layer.msg('请求失败', {icon:2}); }
        });
        return false;
    });
});
</script>
</body>
</html>

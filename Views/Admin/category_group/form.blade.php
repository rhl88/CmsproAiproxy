<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>分类分组编辑</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; overflow: hidden; background: #fff; }
        *, *::before, *::after { box-sizing: border-box; }
        .layui-form { height: 100%; background: #fff; }
        .layui-form > .layui-row { height: calc(100vh - 52px); overflow-y: auto; padding: 15px; margin: 0; background: #fff; }
        .bottom { height: 52px; background: #fff; border-top: 1px solid #e6e6e6; text-align: right; }
        .bottom .button-container { display: inline-block; line-height: 52px; padding-right: 15px; }
        .bottom .button-container button { margin-left: 10px; }
        .layui-form-label { white-space: nowrap; }
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .required-mark { color: #ff5722; margin-right: 2px; }
    </style>
</head>
<body>
<form class="layui-form" lay-filter="categoryGroupForm">
    <input type="hidden" name="id" id="categoryGroupId">
    <div class="layui-row">
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>分组名称<i class="layui-icon layui-icon-tips field-tips" data-tips="分类分组的展示名称，用于后台归类与用户端分组展示"></i></label>
            <div class="layui-input-block">
                <input type="text" name="name" lay-verify="required" placeholder="请输入分组名称" class="layui-input" autocomplete="off" style="width:400px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">描述<i class="layui-icon layui-icon-tips field-tips" data-tips="分组用途说明，仅后台展示，不影响调用"></i></label>
            <div class="layui-input-block">
                <input type="text" name="description" placeholder="分组描述" class="layui-input" autocomplete="off" style="width:560px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">排序<i class="layui-icon layui-icon-tips field-tips" data-tips="数值越小越靠前，影响后台列表与用户端分组的展示顺序"></i></label>
            <div class="layui-input-block">
                <input type="number" name="sort" value="0" class="layui-input" style="width:150px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">状态<i class="layui-icon layui-icon-tips field-tips" data-tips="禁用后该分组下的分类不再参与请求路由，已有配置保留"></i></label>
            <div class="layui-input-block">
                <input type="checkbox" name="status" lay-skin="switch" lay-text="启用|禁用" value="1" checked>
            </div>
        </div>
    </div>
    <div class="bottom">
        <div class="button-container">
            <button type="submit" class="layui-btn layui-btn-normal layui-btn-sm" lay-submit lay-filter="submitForm">
                <i class="layui-icon layui-icon-ok"></i> 提交保存
            </button>
            <button type="reset" class="layui-btn layui-btn-primary layui-btn-sm">
                <i class="layui-icon layui-icon-refresh"></i> 重置
            </button>
        </div>
    </div>
</form>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function() {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    // 字段说明：表单名称右侧问号图标悬停展示 tips
    $(document).on('mouseenter', '.field-tips', function() {
        var $icon = $(this);
        if (!$icon.attr('data-tips')) { return; }
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    }).on('mouseleave', '.field-tips', function() {
        layer.closeAll('tips');
    });

    var editId = new URLSearchParams(window.location.search).get('id');

    if (editId) {
        $.get('/admin/cmspro/aiproxy/api/category-groups/' + editId, function(r) {
            if (r.code === 0 && r.data) { form.val('categoryGroupForm', r.data); form.render(); }
            else { layer.msg(r.message || '加载数据失败', {icon:2}); }
        });
    }

    form.on('submit(submitForm)', function(d) {
        var url = editId ? '/admin/cmspro/aiproxy/api/category-groups/' + editId : '/admin/cmspro/aiproxy/api/category-groups';
        var method = editId ? 'PUT' : 'POST';
        $.ajax({
            url: url, type: method, contentType: 'application/json',
            data: JSON.stringify(d.field),
            success: function(r) {
                if (r.code === 0) {
                    layer.msg('保存成功', {icon:1}, function() {
                        parent.layer.close(parent.layer.getFrameIndex(window.name));
                        parent.layui.table.reload('category-group-table');
                    });
                } else { layer.msg(r.message || '保存失败', {icon:2}); }
            },
            error: function() { layer.msg('请求失败', {icon:2}); }
        });
        return false;
    });
});
</script>
</body>
</html>

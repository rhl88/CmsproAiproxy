<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>密钥管理 - AI聚合代理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 20px;
            background: #fff;
            border-radius: 6px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            margin-bottom: 16px;
        }
        .page-header .title { font-size: 18px; font-weight: 600; color: #333; }
        .page-header .title small { font-size: 13px; font-weight: 400; color: #999; margin-left: 10px; }

        .key-list { display: flex; flex-direction: column; gap: 12px; }
        .key-card {
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            padding: 16px 20px;
            transition: box-shadow 0.2s;
        }
        .key-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,0.1); }
        .key-card .row1 {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        .key-card .name { font-size: 15px; font-weight: 600; color: #333; }
        .key-card .actions { display: flex; gap: 8px; align-items: center; }
        .key-card .key-value {
            font-family: 'Consolas', 'Courier New', monospace;
            font-size: 13px;
            background: #f7f9fc;
            padding: 8px 12px;
            border-radius: 4px;
            border: 1px solid #e8e8e8;
            color: #555;
            word-break: break-all;
            cursor: pointer;
            transition: background 0.2s;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .key-card .key-value:hover { background: #f0f4ff; border-color: #1e9fff; }
        .key-card .key-value .key-text { flex: 1; min-width: 0; }
        .key-card .key-value .copy-btn {
            flex-shrink: 0;
            margin-left: 8px;
            color: #1e9fff;
            font-size: 12px;
            cursor: pointer;
        }
        .key-card .meta {
            display: flex;
            gap: 16px;
            font-size: 12px;
            color: #999;
            margin-top: 8px;
        }
        .key-card .meta span { display: inline-flex; align-items: center; gap: 4px; }
        .key-card .meta .fa { font-size: 13px; }
        .key-card .disabled-overlay { opacity: 0.6; }
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #bbb;
        }
        .empty-state .fa { font-size: 48px; margin-bottom: 16px; display: block; }
        .empty-state p { font-size: 14px; margin: 0; }

        .copy-toast {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: rgba(0,0,0,0.75);
            color: #fff;
            padding: 10px 24px;
            border-radius: 6px;
            font-size: 14px;
            z-index: 9999;
            pointer-events: none;
            animation: fadeInOut 1.5s ease;
        }
        @keyframes fadeInOut {
            0% { opacity: 0; }
            15% { opacity: 1; }
            85% { opacity: 1; }
            100% { opacity: 0; }
        }
    </style>
</head>
<body>
<div class="pear-container" style="padding: 15px;">
    <div class="page-header">
        <div class="title">
            <i class="fa fa-key"></i> 我的密钥
            <small>最多可创建 <span id="max-count">5</span> 个密钥</small>
        </div>
        <div>
            <button class="layui-btn layui-btn-sm layui-btn-normal" id="btn-create-key">
                <i class="fa fa-plus"></i> 申请密钥
            </button>
            <a href="{{ url('user/cmspro/aiproxy') }}" class="layui-btn layui-btn-sm layui-btn-primary">
                <i class="fa fa-arrow-left"></i> 返回
            </a>
        </div>
    </div>

    <!-- 密钥列表 -->
    <div id="key-list-container">
        <div class="empty-state">
            <i class="fa fa-key"></i>
            <p>暂无密钥，点击右上角「申请密钥」创建</p>
        </div>
    </div>
</div>

<!-- 申请密钥弹窗 -->
<div id="create-key-dialog" style="display:none;padding:20px;">
    <form class="layui-form" lay-filter="createKeyForm">
        <div class="layui-form-item">
            <label class="layui-form-label">密钥名称</label>
            <div class="layui-input-block">
                <input type="text" name="name" class="layui-input" placeholder="例如：开发环境、测试用" maxlength="100">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">分组</label>
            <div class="layui-input-block">
                <input type="text" name="group_name" class="layui-input" placeholder="default（默认分组）" maxlength="64">
                <div class="layui-form-mid layui-word-aux" style="font-size:12px;color:#999;">留空则使用默认分组</div>
            </div>
        </div>
    </form>
</div>

<!-- 查看密钥弹窗 -->
<div id="show-key-dialog" style="display:none;padding:20px;">
    <div style="text-align:center;">
        <div style="font-size:13px;color:#999;margin-bottom:10px;">请妥善保管以下密钥，关闭后将不再显示完整密钥</div>
        <div id="new-key-display" style="
            font-family:'Consolas','Courier New',monospace;
            font-size:16px;
            background:#f7f9fc;
            padding:14px 18px;
            border-radius:6px;
            border:2px solid #5fb878;
            color:#333;
            word-break:break-all;
            margin-bottom:14px;
            user-select:all;
        "></div>
        <button class="layui-btn layui-btn-normal" id="btn-copy-new-key">
            <i class="fa fa-copy"></i> 复制密钥
        </button>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['jquery', 'layer', 'form'], function() {
    var $ = layui.jquery;
    var layer = layui.layer;
    var form = layui.form;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    // 检查是否开启
    function checkEnabled() {
        return $.ajax({
            url: '/api/user/cmspro/aiproxy/keys',
            type: 'GET',
            dataType: 'json',
        });
    }

    // 当前用户是否可申请密钥（由列表接口返回，用户组不在允许范围时为 false）
    var canCreate = true;

    // 加载密钥列表
    function loadKeys() {
        $.ajax({
            url: '/api/user/cmspro/aiproxy/keys',
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                if (res.code === 0 && res.data) {
                    canCreate = res.data.can_create !== false;
                    if (!canCreate) {
                        $('#btn-create-key').hide();
                    } else {
                        $('#btn-create-key').show();
                    }
                    renderKeys(res.data.items || [], res.data.pagination);
                } else if (res.code === 50001) {
                    // 用户端密钥管理未开启
                    $('#key-list-container').html(
                        '<div class="layui-card" style="padding:40px;text-align:center;color:#999;">' +
                        '<i class="fa fa-lock" style="font-size:36px;display:block;margin-bottom:12px;"></i>' +
                        '<p>' + (res.message || '用户端密钥管理未开启，请联系管理员') + '</p>' +
                        '</div>'
                    );
                    $('#btn-create-key').hide();
                }
            },
            error: function() {
                $('#key-list-container').html(
                    '<div class="layui-card" style="padding:40px;text-align:center;color:#999;">' +
                    '<i class="fa fa-exclamation-triangle" style="font-size:36px;display:block;margin-bottom:12px;"></i>' +
                    '<p>加载失败，请刷新重试</p>' +
                    '</div>'
                );
            }
        });
    }

    function renderKeys(items, pagination) {
        var container = $('#key-list-container');
        if (!items || items.length === 0) {
            container.html(
                '<div class="empty-state">' +
                '<i class="fa fa-key"></i>' +
                (canCreate
                    ? '<p>暂无密钥，点击右上角「申请密钥」创建</p>'
                    : '<p>你所在的用户组暂无申请权限，请联系管理员</p>') +
                '</div>'
            );
            return;
        }
        var html = '<div class="key-list">';
        $.each(items, function(i, item) {
            var disabledClass = item.status === 0 ? 'disabled-overlay' : '';
            var statusBtn = item.status === 1
                ? '<button class="layui-btn layui-btn-xs layui-btn-warm btn-toggle-status" data-id="' + item.id + '" data-status="0">禁用</button>'
                : '<button class="layui-btn layui-btn-xs layui-btn-normal btn-toggle-status" data-id="' + item.id + '" data-status="1">启用</button>';
            html +=
                '<div class="key-card ' + disabledClass + '" data-id="' + item.id + '">' +
                '  <div class="row1">' +
                '    <div class="name">' + escapeHtml(item.name) + '</div>' +
                '    <div class="actions">' +
                '      <span class="layui-badge ' + (item.status === 1 ? 'layui-bg-blue' : 'layui-bg-gray') + '">' + (item.status === 1 ? '已启用' : '已禁用') + '</span>' +
                '      ' + statusBtn +
                '      <button class="layui-btn layui-btn-xs layui-btn-danger btn-delete-key" data-id="' + item.id + '"><i class="fa fa-trash"></i></button>' +
                '    </div>' +
                '  </div>' +
                '  <div class="key-value" data-key="' + escapeHtml(item.key_masked || '') + '">' +
                '    <span class="key-text">' + escapeHtml(item.key_masked || '') + '</span>' +
                '    <span class="copy-btn" data-key-full=""><i class="fa fa-copy"></i> 复制</span>' +
                '  </div>' +
                '  <div class="meta">' +
                '    <span><i class="fa fa-tag"></i> ' + escapeHtml(item.group_name || 'default') + '</span>' +
                '    <span><i class="fa fa-calendar"></i> 创建于 ' + (item.create_time || '-') + '</span>' +
                '  </div>' +
                '</div>';
        });
        html += '</div>';

        // 如果有分页信息，添加分页
        if (pagination && pagination.last_page > 1) {
            html += '<div style="text-align:center;padding:16px 0;color:#999;">共 ' + pagination.total + ' 条</div>';
        }

        container.html(html);
    }

    function escapeHtml(text) {
        return String(text == null ? '' : text).replace(/[&<>"']/g, function(s) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s];
        });
    }

    // 显示复制提示
    function showCopyToast(text) {
        var existing = document.querySelector('.copy-toast');
        if (existing) existing.remove();
        var toast = $('<div class="copy-toast">已复制</div>');
        $('body').append(toast);
        setTimeout(function() { toast.remove(); }, 1500);

        // 复制到剪贴板
        var textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        try { document.execCommand('copy'); } catch(e) {}
        document.body.removeChild(textarea);
    }

    // 事件代理：复制密钥
    $(document).on('click', '.key-value .copy-btn', function() {
        var $card = $(this).closest('.key-card');
        var keyId = $card.data('id');

        // 从服务器获取完整密钥并直接复制
        $.ajax({
            url: '/api/user/cmspro/aiproxy/keys/' + keyId,
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                if (res.code === 0 && res.data && res.data.key) {
                    showCopyToast(res.data.key);
                } else {
                    layer.msg(res.message || '获取密钥失败', { icon: 2, time: 1500 });
                }
            },
            error: function() {
                layer.msg('请求失败，请重试', { icon: 2, time: 1500 });
            }
        });
    });

    // 事件代理：点击整行密钥区域也可以触发复制
    $(document).on('click', '.key-card .key-value', function(e) {
        if ($(e.target).closest('.copy-btn').length) return;
        $(this).find('.copy-btn').trigger('click');
    });

    // 事件代理：切换密钥状态
    $(document).on('click', '.btn-toggle-status', function() {
        var $btn = $(this);
        var id = $btn.data('id');
        var status = $btn.data('status');
        var label = status === 1 ? '启用' : '禁用';

        layer.confirm('确定' + label + '该密钥？', {
            icon: 3,
            title: '提示'
        }, function(index) {
            $.ajax({
                url: '/api/user/cmspro/aiproxy/keys/' + id + '/status',
                type: 'PUT',
                dataType: 'json',
                contentType: 'application/json',
                data: JSON.stringify({ status: status }),
                success: function(res) {
                    layer.close(index);
                    if (res.code === 0) {
                        layer.msg(label + '成功', { icon: 1, time: 1000 });
                        loadKeys();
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
    });

    // 事件代理：删除密钥
    $(document).on('click', '.btn-delete-key', function() {
        var id = $(this).data('id');

        layer.confirm('确定删除该密钥？删除后不可恢复', {
            icon: 3,
            title: '警告',
            btn: ['确定删除', '取消']
        }, function(index) {
            $.ajax({
                url: '/api/user/cmspro/aiproxy/keys/' + id,
                type: 'DELETE',
                dataType: 'json',
                success: function(res) {
                    layer.close(index);
                    if (res.code === 0) {
                        layer.msg('删除成功', { icon: 1, time: 1000 });
                        loadKeys();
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
    });

    // 申请密钥
    $('#btn-create-key').on('click', function() {
        // 用户组无申请权限时拦截（正常情况下按钮已隐藏，此处为兜底）
        if (!canCreate) {
            layer.msg('你所在的用户组暂无申请权限，请联系管理员', { icon: 2, time: 2000 });
            return;
        }

        // 重置表单
        $('input[name="name"]').val('');
        $('input[name="group_name"]').val('');

        layer.open({
            type: 1,
            title: '申请新密钥',
            area: ['480px', '280px'],
            shade: 0.3,
            content: $('#create-key-dialog').html(),
            btn: ['确认申请', '取消'],
            yes: function(index, layero) {
                var name = $(layero).find('input[name="name"]').val().trim();
                var groupName = $(layero).find('input[name="group_name"]').val().trim();

                if (!name) {
                    layer.msg('请输入密钥名称', { icon: 2, time: 1500 });
                    return;
                }

                var data = { name: name };
                if (groupName) data.group_name = groupName;

                $.ajax({
                    url: '/api/user/cmspro/aiproxy/keys',
                    type: 'POST',
                    dataType: 'json',
                    contentType: 'application/json',
                    data: JSON.stringify(data),
                    success: function(res) {
                        layer.close(index);
                        if (res.code === 0 && res.data) {
                            // 显示新创建的密钥
                            var rawKey = res.data.raw_key || '';
                            var keyDisplay = $('#show-key-dialog');
                            $('#new-key-display').text(rawKey);
                            layer.open({
                                type: 1,
                                title: '密钥创建成功',
                                area: ['520px', '280px'],
                                shade: 0.3,
                                content: keyDisplay.html(),
                                btn: ['我已保存'],
                                yes: function(confirmIdx) {
                                    layer.close(confirmIdx);
                                    loadKeys();
                                },
                                cancel: function() {
                                    loadKeys();
                                }
                            });
                        } else {
                            layer.msg(res.message || '申请失败', { icon: 2, time: 1500 });
                        }
                    },
                    error: function() {
                        layer.msg('请求失败', { icon: 2, time: 1500 });
                    }
                });
            }
        });
    });

    // 复制新密钥弹窗中的密钥
    $(document).on('click', '#btn-copy-new-key', function() {
        var key = $('#new-key-display').text();
        if (key) {
            showCopyToast(key);
        }
    });

    // 初始加载
    loadKeys();
});
</script>
</body>
</html>

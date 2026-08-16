<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>AI聚合代理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .feature-card {
            display: flex;
            align-items: center;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            padding: 24px 20px;
            margin-bottom: 16px;
            transition: box-shadow 0.3s, transform 0.2s;
            cursor: pointer;
            text-decoration: none;
            color: #333;
        }
        .feature-card:hover {
            box-shadow: 0 6px 24px rgba(0,0,0,0.12);
            transform: translateY(-2px);
            color: #1e9fff;
        }
        .feature-card .icon {
            font-size: 36px;
            width: 60px;
            height: 60px;
            line-height: 60px;
            text-align: center;
            border-radius: 12px;
            margin-right: 16px;
            flex-shrink: 0;
        }
        .feature-card .icon.key { background: #e8f4ff; color: #1e9fff; }
        .feature-card .info { flex: 1; }
        .feature-card .info h3 { font-size: 16px; font-weight: 600; margin: 0 0 4px; }
        .feature-card .info p { font-size: 13px; color: #999; margin: 0; }
        .feature-card .arrow { font-size: 18px; color: #ccc; }
        .welcome-header {
            padding: 24px 20px;
            background: linear-gradient(135deg, #1e9fff 0%, #1079d0 100%);
            border-radius: 8px;
            margin-bottom: 16px;
            color: #fff;
        }
        .welcome-header h2 { margin: 0 0 8px; font-size: 22px; }
        .welcome-header p { margin: 0; opacity: 0.85; font-size: 14px; }
        .status-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 20px; }
        .status-card { background: #fff; border-radius: 8px; box-shadow: 0 2px 12px rgba(0,0,0,0.06); padding: 20px; text-align: center; }
        .status-card .num { font-size: 28px; font-weight: 700; color: #1e9fff; }
        .status-card .label { font-size: 13px; color: #999; margin-top: 4px; }
    </style>
</head>
<body>
<div class="pear-container" style="padding: 15px;">
    <div class="welcome-header">
        <h2><i class="fa fa-robot"></i> AI聚合代理</h2>
        <p>管理你的 API 密钥，快速接入 AI 服务</p>
    </div>

    <div class="status-grid" id="stats-panel">
        <div class="status-card">
            <div class="num" id="stat-total">-</div>
            <div class="label">密钥总数</div>
        </div>
        <div class="status-card">
            <div class="num" id="stat-enabled" style="color:#5fb878;">-</div>
            <div class="label">已启用</div>
        </div>
        <div class="status-card">
            <div class="num" id="stat-disabled" style="color:#ff5722;">-</div>
            <div class="label">已禁用</div>
        </div>
    </div>

    <a class="feature-card" href="{{ url('user/cmspro/aiproxy/keys') }}">
        <div class="icon key"><i class="fa fa-key"></i></div>
        <div class="info">
            <h3>密钥管理</h3>
            <p>创建和管理你的 API 密钥，查看密钥使用情况</p>
        </div>
        <div class="arrow"><i class="fa fa-angle-right"></i></div>
    </a>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['jquery', 'layer'], function() {
    var $ = layui.jquery;
    var layer = layui.layer;

    // 加载统计信息
    $.ajax({
        url: '/api/user/cmspro/aiproxy/keys',
        type: 'GET',
        dataType: 'json',
        success: function(res) {
            if (res.code === 0 && res.data && res.data.items) {
                var items = res.data.items;
                var total = items.length;
                var enabled = items.filter(function(item) { return item.status === 1; }).length;
                var disabled = total - enabled;
                $('#stat-total').text(total);
                $('#stat-enabled').text(enabled);
                $('#stat-disabled').text(disabled);
            }
        },
        error: function(xhr) {
            if (xhr.status === 401) {
                $('#stats-panel').html('<div class="layui-card" style="padding:20px;text-align:center;color:#999;">用户端密钥管理未开启，请联系管理员</div>');
            }
        }
    });
});
</script>
</body>
</html>

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>数据统计</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<style>
    .stat-card { background: #fff; border-radius: 4px; padding: 20px; text-align: center; margin-bottom: 15px; box-shadow: 0 1px 4px rgba(0,0,0,0.08); }
    .stat-card .stat-num { font-size: 32px; font-weight: 700; color: #1e9fff; }
    .stat-card .stat-label { font-size: 14px; color: #666; margin-top: 5px; }
    .stat-card.green .stat-num { color: #16b777; }
    .stat-card.orange .stat-num { color: #ffb800; }
    .stat-card.red .stat-num { color: #ff5722; }
    .chart-container { background: #fff; border-radius: 4px; padding: 15px; margin-bottom: 15px; box-shadow: 0 1px 4px rgba(0,0,0,0.08); }
    .chart-container h3 { margin-bottom: 10px; padding-bottom: 8px; border-bottom: 1px solid #f0f0f0; }
</style>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" action="">
                <div class="layui-row layui-col-space10">
                    <div class="layui-col-md3">
                        <input type="text" name="start_date" id="start_date" placeholder="开始日期" class="layui-input" autocomplete="off">
                    </div>
                    <div class="layui-col-md3">
                        <input type="text" name="end_date" id="end_date" placeholder="结束日期" class="layui-input" autocomplete="off">
                    </div>
                    <div class="layui-col-md2">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="search"><i class="layui-icon layui-icon-search"></i> 查询</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="layui-row layui-col-space15">
        <div class="layui-col-md3">
            <div class="stat-card">
                <div class="stat-num" id="stat-total">0</div>
                <div class="stat-label">总请求数</div>
            </div>
        </div>
        <div class="layui-col-md3">
            <div class="stat-card green">
                <div class="stat-num" id="stat-success-rate">0%</div>
                <div class="stat-label">成功率</div>
            </div>
        </div>
        <div class="layui-col-md3">
            <div class="stat-card orange">
                <div class="stat-num" id="stat-tokens">0</div>
                <div class="stat-label">总Token消耗</div>
            </div>
        </div>
        <div class="layui-col-md3">
            <div class="stat-card red">
                <div class="stat-num" id="stat-avg-duration">0ms</div>
                <div class="stat-label">平均耗时</div>
            </div>
        </div>
    </div>

    <div class="layui-row layui-col-space15">
        <div class="layui-col-md6">
            <div class="chart-container">
                <h3>渠道统计</h3>
                <table id="channel-stats-table" lay-filter="channel-stats-table"></table>
            </div>
        </div>
        <div class="layui-col-md6">
            <div class="chart-container">
                <h3>模型类型统计</h3>
                <table id="model-type-stats-table" lay-filter="model-type-stats-table"></table>
            </div>
        </div>
    </div>

    <div class="layui-row layui-col-space15">
        <div class="layui-col-md12">
            <div class="chart-container">
                <h3>密钥统计</h3>
                <table id="api-key-stats-table" lay-filter="api-key-stats-table"></table>
            </div>
        </div>
    </div>

    <div class="chart-container">
        <h3>日期趋势</h3>
        <table id="trend-table" lay-filter="trend-table"></table>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'laydate'], function() {
    var table = layui.table;
    var form = layui.form;
    var $ = layui.jquery;
    var laydate = layui.laydate;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    // 默认近7天
    var now = new Date();
    var sevenDaysAgo = new Date(now.getTime() - 7 * 24 * 3600 * 1000);
    function formatDate(d) {
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    $('#start_date').val(formatDate(sevenDaysAgo));
    $('#end_date').val(formatDate(now));

    laydate.render({ elem: '#start_date', type: 'date' });
    laydate.render({ elem: '#end_date', type: 'date' });

    function loadOverview(params) {
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/stats/overview',
            type: 'GET', dataType: 'json', data: params,
            success: function(res) {
                if (res.code === 0 && res.data) {
                    var d = res.data;
                    $('#stat-total').text(d.total_requests || 0);
                    $('#stat-success-rate').text(d.success_rate !== undefined ? d.success_rate + '%' : '0%');
                    $('#stat-tokens').text(d.total_tokens || 0);
                    $('#stat-avg-duration').text(d.avg_duration !== undefined ? d.avg_duration + 'ms' : '0ms');
                }
            }
        });
    }

    function loadChannelStats(params) {
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/stats/by-channel',
            type: 'GET', dataType: 'json', data: params,
            success: function(res) {
                if (res.code === 0 && res.data) {
                    table.render({
                        elem: '#channel-stats-table',
                        data: res.data.items || res.data || [],
                        cols: [[
                            { title: '渠道名称', field: 'channel_name', align: 'center' },
                            { title: '总请求数', field: 'total', align: 'center', width: 90, sort: true },
                            { title: '成功数', field: 'success', align: 'center', width: 80, sort: true },
                            { title: '失败数', field: 'failed', align: 'center', width: 80, sort: true },
                            { title: 'Token数', field: 'total_tokens', align: 'center', width: 90, sort: true },
                            { title: '平均耗时', field: 'avg_duration', align: 'center', width: 90 }
                        ]],
                        skin: false, size: 'sm'
                    });
                }
            }
        });
    }

    function loadModelTypeStats(params) {
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/stats/by-model-type',
            type: 'GET', dataType: 'json', data: params,
            success: function(res) {
                if (res.code === 0 && res.data) {
                    table.render({
                        elem: '#model-type-stats-table',
                        data: res.data.items || res.data || [],
                        cols: [[
                            { title: '模型类型', field: 'model_type', align: 'center' },
                            { title: '总请求数', field: 'total', align: 'center', width: 100, sort: true },
                            { title: 'Token数', field: 'total_tokens', align: 'center', width: 100, sort: true },
                            { title: '平均耗时', field: 'avg_duration', align: 'center', width: 100 }
                        ]],
                        skin: false, size: 'sm'
                    });
                }
            }
        });
    }

    function loadTrend(params) {
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/stats/trend',
            type: 'GET', dataType: 'json', data: params,
            success: function(res) {
                if (res.code === 0 && res.data) {
                    table.render({
                        elem: '#trend-table',
                        data: res.data.items || res.data || [],
                        cols: [[
                            { title: '日期', field: 'date', align: 'center', width: 150 },
                            { title: '总请求数', field: 'total', align: 'center', sort: true },
                            { title: '成功数', field: 'success', align: 'center', sort: true },
                            { title: '失败数', field: 'failed', align: 'center', sort: true },
                            { title: 'Token数', field: 'total_tokens', align: 'center', sort: true }
                        ]],
                        skin: false, size: 'sm', page: { limit: 30 }
                    });
                }
            }
        });
    }

    function loadApiKeyStats(params) {
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/stats/by-api-key',
            type: 'GET', dataType: 'json', data: params,
            success: function(res) {
                if (res.code === 0 && res.data) {
                    table.render({
                        elem: '#api-key-stats-table',
                        data: res.data.items || res.data || [],
                        cols: [[
                            { title: '密钥名称', field: 'api_key_name', align: 'center' },
                            { title: '总请求数', field: 'total', align: 'center', width: 90, sort: true },
                            { title: '成功数', field: 'success', align: 'center', width: 80, sort: true },
                            { title: '失败数', field: 'failed', align: 'center', width: 80, sort: true },
                            { title: 'Token数', field: 'total_tokens', align: 'center', width: 90, sort: true },
                            { title: '平均耗时', field: 'avg_duration', align: 'center', width: 90 }
                        ]],
                        skin: false, size: 'sm'
                    });
                }
            }
        });
    }

    function loadAll(params) {
        loadOverview(params);
        loadChannelStats(params);
        loadModelTypeStats(params);
        loadTrend(params);
        loadApiKeyStats(params);
    }

    loadAll({ start_date: formatDate(sevenDaysAgo), end_date: formatDate(now) });

    form.on('submit(search)', function(data) {
        loadAll(data.field);
        return false;
    });
});
</script>
</body>
</html>

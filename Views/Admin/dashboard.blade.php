<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>模型统计大屏</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .dash-toolbar { display:flex; align-items:center; gap:10px; margin-bottom:12px; flex-wrap:wrap; }
        .dash-window-group .layui-btn { border-radius:0; margin:0 -1px 0 0; }
        .dash-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(420px, 1fr)); gap:12px; }
        .model-card { background:#fff; border:1px solid #e6e6e6; border-radius:6px; padding:14px 16px; cursor:pointer; transition:box-shadow .2s; }
        .model-card:hover { box-shadow:0 2px 12px rgba(0,0,0,.08); }
        .model-card.expanded { border-color:#1E9FFF; }
        .model-card.idle-card { background:#fafafa; }
        .mc-head { display:flex; justify-content:space-between; align-items:flex-start; gap:8px; }
        .mc-title { font-size:15px; font-weight:600; color:#333; word-break:break-all; }
        .mc-sub { font-size:12px; color:#999; margin-top:2px; word-break:break-all; }
        .mc-metrics { display:grid; grid-template-columns:repeat(4, 1fr); gap:8px; margin:12px 0 8px; }
        .mc-metric { text-align:center; }
        .mc-metric .v { font-size:17px; font-weight:600; color:#333; }
        .mc-metric .v.warn-text { color:#FFB800; }
        .mc-metric .v.bad-text { color:#FF5722; }
        .mc-metric .k { font-size:12px; color:#999; margin-top:2px; }
        .mc-err { margin-top:6px; font-size:12px; }
        .mc-err .layui-badge { margin-right:4px; margin-bottom:2px; }
        .mc-expand-hint { font-size:12px; color:#1E9FFF; margin-top:8px; }
        /* 信号格：4根竖条，点亮数量/颜色表达健康度 */
        .signal { display:inline-flex; align-items:flex-end; gap:2px; height:14px; }
        .signal i { width:3px; border-radius:1px; background:#e0e0e0; display:inline-block; }
        .signal i:nth-child(1) { height:4px; }
        .signal i:nth-child(2) { height:7px; }
        .signal i:nth-child(3) { height:10px; }
        .signal i:nth-child(4) { height:13px; }
        .signal.sig-good i.lit { background:#16b777; }
        .signal.sig-warn i.lit { background:#FFB800; }
        .signal.sig-bad i.lit { background:#FF5722; }
        .signal.sig-idle i { background:#d2d2d2; }
        .health-label { font-size:12px; margin-left:6px; vertical-align:bottom; }
        /* 渠道明细 */
        .channel-wrap { display:none; margin-top:10px; border-top:1px dashed #e6e6e6; padding-top:10px; }
        .model-card.expanded .channel-wrap { display:block; }
        .model-card.expanded .mc-expand-hint .fa { transform:rotate(90deg); }
        .dash-footer { text-align:center; color:#bbb; font-size:12px; padding:16px 0 6px; }
        .quota-cell { font-size:12px; }
        .quota-cell .used { color:#16b777; font-weight:600; }
        .quota-cell .remaining { color:#FFB800; }
    </style>
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <div class="dash-toolbar">
                <div class="layui-btn-group dash-window-group" id="windowGroup">
                    <button class="layui-btn layui-btn-sm" data-window="1h">最近1小时</button>
                    <button class="layui-btn layui-btn-sm layui-btn-normal" data-window="24h">最近24小时</button>
                    <button class="layui-btn layui-btn-sm" data-window="7d">最近7天</button>
                    <button class="layui-btn layui-btn-sm" data-window="today">今天</button>
                </div>
                <button class="layui-btn layui-btn-sm" id="btnRefresh"><i class="fa fa-refresh"></i> 刷新</button>
                <input type="checkbox" id="autoRefresh" lay-skin="switch" lay-text="自动刷新(30s)|自动刷新关" checked>
                <span style="color:#999;font-size:12px;" id="lastUpdate">加载中...</span>
            </div>
            <div class="dash-grid" id="dashGrid"></div>
            <div class="dash-footer" id="dashFooter"></div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['jquery', 'form', 'layer'], function(){
    var $ = layui.jquery, form = layui.form, layer = layui.layer;

    var currentWindow = '24h';
    var expandedIds = {};   // 展开状态（category_id -> true），轮询刷新后保留
    var timer = null;

    // ---------- 工具函数 ----------
    function escapeHtml(str) {
        if (str == null) return '';
        return String(str).replace(/[&<>"']/g, function(m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[m];
        });
    }

    // 延迟展示：>=60s 用秒（1位小数），否则毫秒
    function fmtDuration(ms) {
        ms = ms || 0;
        if (ms >= 60000) return (ms / 1000).toFixed(1) + 's';
        return Math.round(ms) + 'ms';
    }

    // Token 数量 K/M 缩写
    function fmtTokens(n) {
        n = n || 0;
        if (n >= 1000000) return (n / 1000000).toFixed(1) + 'M';
        if (n >= 1000) return (n / 1000).toFixed(1) + 'K';
        return String(n);
    }

    function fmtTps(tps) {
        return (tps || 0) > 0 ? (tps + ' t/s') : '-';
    }

    var HEALTH_META = {
        good: {lit: 4, label: '健康', cls: 'sig-good', color: '#16b777'},
        warn: {lit: 3, label: '注意', cls: 'sig-warn', color: '#FFB800'},
        bad:  {lit: 1, label: '异常', cls: 'sig-bad', color: '#FF5722'},
        idle: {lit: 0, label: '无流量', cls: 'sig-idle', color: '#999'}
    };

    function signalHtml(health) {
        var meta = HEALTH_META[health] || HEALTH_META.idle;
        var bars = '';
        for (var i = 1; i <= 4; i++) {
            bars += '<i class="' + (i <= meta.lit ? 'lit' : '') + '"></i>';
        }
        return '<span class="signal ' + meta.cls + '" title="' + meta.label + '">' + bars + '</span>' +
            '<span class="health-label" style="color:' + meta.color + ';">' + meta.label + '</span>';
    }

    var TYPE_LABELS = {text:'文本', vision:'视觉', video:'视频', audio:'音频', multimodal:'多模态'};
    var CH_STATUS_CLS = {'启用':'layui-bg-green', '已停用':'layui-bg-gray', '已禁用':'layui-bg-gray', '熔断禁用':'', '熔断中':'', '限流冷却中':'layui-bg-orange'};

    // ---------- 渲染 ----------
    function renderErrors(errs) {
        if (!errs) return '';
        var parts = [];
        if (errs.rate_limit) parts.push('<span class="layui-badge layui-bg-orange">429限流 ' + errs.rate_limit + '</span>');
        if (errs.timeout) parts.push('<span class="layui-badge layui-bg-orange">超时 ' + errs.timeout + '</span>');
        if (errs.connect_error) parts.push('<span class="layui-badge">连接失败 ' + errs.connect_error + '</span>');
        if (errs.http_5xx) parts.push('<span class="layui-badge">上游5xx ' + errs.http_5xx + '</span>');
        if (errs.quota) parts.push('<span class="layui-badge layui-bg-black">额度耗尽 ' + errs.quota + '</span>');
        return parts.length ? '<div class="mc-err">' + parts.join('') + '</div>' : '';
    }

    function renderChannelRow(ch) {
        var quotaHtml = '-';
        if (ch.quota_used != null || ch.quota_remaining != null) {
            quotaHtml = '<span class="used">' + fmtTokens(ch.quota_used) + '</span> / <span class="remaining">' + fmtTokens(ch.quota_remaining) + '</span>';
        }
        var keyHtml = ch.key_total ? (ch.key_alive + '/' + ch.key_total) : '-';
        var callsHtml = ch.total ? (ch.total + ' <span style="color:#999;font-size:11px;">(败' + ch.failed + ' 降' + ch.degraded + ')</span>') : '0';
        var stCls = CH_STATUS_CLS[ch.channel_status_label] || 'layui-bg-red';
        return '<tr>' +
            '<td>' + signalHtml(ch.health) + '</td>' +
            '<td><span class="layui-badge ' + stCls + '">' + escapeHtml(ch.channel_status_label) + '</span></td>' +
            '<td style="word-break:break-all;">' + escapeHtml(ch.channel_name) + '</td>' +
            '<td style="word-break:break-all;">' + escapeHtml(ch.actual_model) + '</td>' +
            '<td class="quota-cell">' + quotaHtml + '</td>' +
            '<td>' + fmtDuration(ch.avg_duration_ms) + '</td>' +
            '<td>' + fmtTps(ch.tps) + '</td>' +
            '<td>' + callsHtml + '</td>' +
            '<td>' + keyHtml + '</td>' +
            '</tr>';
    }

    function renderModelCard(m) {
        var rateCls = m.total === 0 ? '' : (m.success_rate >= 95 ? '' : (m.success_rate >= 80 ? 'warn-text' : 'bad-text'));
        var durCls = m.avg_duration_ms < 30000 ? '' : (m.avg_duration_ms < 60000 ? 'warn-text' : 'bad-text');
        var typeBadge = TYPE_LABELS[m.model_type] ? '<span class="layui-badge layui-bg-blue">' + TYPE_LABELS[m.model_type] + '</span> ' : '';
        var groupBadge = m.group_name ? '<span class="layui-badge layui-bg-cyan">' + escapeHtml(m.group_name) + '</span> ' : '';

        var html = '<div class="model-card ' + (expandedIds[m.category_id] ? 'expanded' : '') + (m.health === 'idle' ? ' idle-card' : '') + '" data-cid="' + m.category_id + '">';
        html += '<div class="mc-head"><div><div class="mc-title">' + escapeHtml(m.name) + '</div>';
        html += '<div class="mc-sub">' + groupBadge + typeBadge + escapeHtml(m.alias) + '</div></div>';
        html += '<div style="white-space:nowrap;">' + signalHtml(m.health) + '</div></div>';

        html += '<div class="mc-metrics">' +
            '<div class="mc-metric"><div class="v ' + durCls + '">' + (m.total ? fmtDuration(m.avg_duration_ms) : '-') + '</div><div class="k">平均延迟</div></div>' +
            '<div class="mc-metric"><div class="v">' + (m.total ? fmtTps(m.tps) : '-') + '</div><div class="k">吞吐量</div></div>' +
            '<div class="mc-metric"><div class="v ' + rateCls + '">' + (m.total ? m.success_rate + '%' : '-') + '</div><div class="k">成功率</div></div>' +
            '<div class="mc-metric"><div class="v">' + m.total + '</div><div class="k">调用 <span style="color:#16b777;">成' + m.success + '</span> <span style="color:#FFB800;">降' + m.degraded + '</span> <span style="color:#FF5722;">败' + m.failed + '</span></div></div>' +
            '</div>';
        html += '<div class="mc-sub">Token：输入 ' + fmtTokens(m.prompt_tokens) + ' / 输出 ' + fmtTokens(m.completion_tokens) + '（共 ' + fmtTokens(m.total_tokens) + '）</div>';
        html += renderErrors(m.errors);
        html += '<div class="mc-expand-hint"><i class="fa fa-angle-right"></i> 渠道映射 ' + m.channels.length + ' 条</div>';

        // 渠道明细
        html += '<div class="channel-wrap">';
        if (!m.channels.length) {
            html += '<div style="color:#999;font-size:12px;">暂无启用的渠道映射</div>';
        } else {
            html += '<table class="layui-table" lay-size="sm" style="margin:0;"><thead><tr>' +
                '<th>状态信号</th><th>渠道状态</th><th>渠道</th><th>实际模型</th><th>配额 已用/剩余</th><th>延迟</th><th>吞吐</th><th>调用</th><th>Key存活</th>' +
                '</tr></thead><tbody>';
            m.channels.forEach(function(ch) { html += renderChannelRow(ch); });
            html += '</tbody></table>';
        }
        html += '</div></div>';
        return html;
    }

    function renderAll(data) {
        var models = data.models || [];
        if (!models.length) {
            $('#dashGrid').html('<div style="color:#999;padding:30px;text-align:center;">暂无启用的模型分类</div>');
            $('#dashFooter').text('');
            return;
        }
        var html = '';
        models.forEach(function(m) { html += renderModelCard(m); });
        $('#dashGrid').html(html);
        var healthy = models.filter(function(m){return m.health==='good';}).length;
        var warnCnt = models.filter(function(m){return m.health==='warn';}).length;
        var badCnt = models.filter(function(m){return m.health==='bad';}).length;
        $('#dashFooter').text('共 ' + models.length + ' 个模型：健康 ' + healthy + ' · 注意 ' + warnCnt + ' · 异常 ' + badCnt + ' · 统计口径：' + data.window.label);
    }

    // ---------- 数据加载 ----------
    function load() {
        $.get('/admin/cmspro/aiproxy/api/stats/dashboard', { window: currentWindow, _t: Date.now() }, function(res) {
            if (res.code === 0 && res.data) {
                renderAll(res.data);
                $('#lastUpdate').text(res.data.window.label + ' · 更新于 ' + new Date().toLocaleTimeString('zh-CN', {hour12:false}));
            } else {
                layer.msg(res.message || '加载失败', {icon:2});
            }
        }).fail(function() {
            layer.msg('请求失败', {icon:2});
        });
    }

    // ---------- 事件 ----------
    $('#windowGroup').on('click', 'button', function() {
        $('#windowGroup button').removeClass('layui-btn-normal');
        $(this).addClass('layui-btn-normal');
        currentWindow = $(this).data('window');
        load();
    });

    $('#btnRefresh').on('click', load);

    // 卡片点击：展开/收起渠道明细
    $('#dashGrid').on('click', '.model-card', function(e) {
        if ($(e.target).closest('.channel-wrap').length) return; // 明细区域内点击不收起
        var card = $(this), cid = card.data('cid');
        card.toggleClass('expanded');
        expandedIds[cid] = card.hasClass('expanded');
    });

    // 自动刷新开关
    form.on('switch(autoRefresh)', function(obj) {
        setupTimer(obj.elem.checked);
    });

    function setupTimer(on) {
        if (timer) { clearInterval(timer); timer = null; }
        if (on) { timer = setInterval(load, 30000); }
    }

    form.render();
    load();
    setupTimer(true);
});
</script>
</body>
</html>

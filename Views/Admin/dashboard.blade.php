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
        .layui-form-switch{margin-top: 0px;}
        .dash-toolbar { display:flex; align-items:center; gap:10px; margin-bottom:12px; flex-wrap:wrap; }
        .dash-toolbar .layui-form-select { width:160px; }
        .dash-window-group .layui-btn { border-radius:0; margin:0 -1px 0 0; }
        /* 信号格 */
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
        /* 指标数值颜色 */
        .v-warn { color:#FFB800; }
        .v-bad { color:#FF5722; }
        .v-good { color:#16b777; }
        /* 行展开 */
        .dash-row { cursor:pointer; transition:background .15s; }
        .dash-row:hover { background:#f6f8fc; }
        .dash-row.expanded { background:#f0f7ff; }
        .dash-row.idle-row { color:#aaa; }
        .channel-detail-row { display:none; }
        .channel-detail-row.show { display:table-row; }
        .channel-detail-row td { padding:0 8px 12px; }
        .dash-footer { text-align:center; color:#bbb; font-size:12px; padding:16px 0 6px; }
        .quota-cell { font-size:12px; }
        .quota-cell .used { color:#16b777; font-weight:600; }
        .quota-cell .remaining { color:#FFB800; }
        .expand-icon { transition:transform .2s; display:inline-block; }
        .dash-row.expanded .expand-icon { transform:rotate(90deg); }
    </style>
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <div class="dash-toolbar layui-form">
                <div class="layui-btn-group dash-window-group" id="windowGroup">
                    <button class="layui-btn layui-btn-sm" data-window="1h">最近1小时</button>
                    <button class="layui-btn layui-btn-sm layui-btn-normal" data-window="24h">最近24小时</button>
                    <button class="layui-btn layui-btn-sm" data-window="7d">最近7天</button>
                    <button class="layui-btn layui-btn-sm" data-window="today">今天</button>
                </div>
                <select id="groupFilter" lay-filter="groupFilter" lay-search>
                    <option value="">全部分组</option>
                </select>
                <button class="layui-btn layui-btn-sm" id="btnRefresh"><i class="fa fa-refresh"></i> 刷新</button>
                <input type="checkbox" id="autoRefresh" lay-skin="switch" lay-text="自动刷新(30s)|自动刷新关" checked>
                <span style="color:#999;font-size:12px;" id="lastUpdate">加载中...</span>
            </div>
            <table class="layui-table" lay-size="sm" id="dashTable" style="table-layout:fixed;">
                <colgroup>
                    <col style="width:130px;">
                    <col style="width:180px;">
                    <col style="width:80px;">
                    <col style="width:110px;">
                    <col style="width:100px;">
                    <col style="width:90px;">
                    <col style="width:160px;">
                    <col style="width:140px;">
                    <col style="width:110px;">
                    <col style="width:100px;">
                </colgroup>
                <thead>
                    <tr>
                        <th>状态信号</th>
                        <th>模型名称</th>
                        <th>类型</th>
                        <th>平均延迟</th>
                        <th>吞吐量</th>
                        <th>成功率</th>
                        <th>调用（成/降/败）</th>
                        <th>Token</th>
                        <th>错误</th>
                        <th>渠道</th>
                    </tr>
                </thead>
                <tbody id="dashBody"></tbody>
            </table>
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
    var currentGroupId = '';
    var expandedIds = {};
    var timer = null;

    // ---------- 工具函数 ----------
    function escapeHtml(str) {
        if (str == null) return '';
        return String(str).replace(/[&<>"']/g, function(m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[m];
        });
    }

    function fmtDuration(ms) {
        ms = ms || 0;
        if (ms >= 60000) return (ms / 1000).toFixed(1) + 's';
        return Math.round(ms) + 'ms';
    }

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
        if (errs.rate_limit) parts.push('<span class="layui-badge layui-bg-orange">限流' + errs.rate_limit + '</span>');
        if (errs.timeout) parts.push('<span class="layui-badge layui-bg-orange">超时' + errs.timeout + '</span>');
        if (errs.connect_error) parts.push('<span class="layui-badge">连接' + errs.connect_error + '</span>');
        if (errs.http_5xx) parts.push('<span class="layui-badge">5xx ' + errs.http_5xx + '</span>');
        if (errs.quota) parts.push('<span class="layui-badge layui-bg-black">额度' + errs.quota + '</span>');
        return parts.length ? '<span>' + parts.join(' ') + '</span>' : '';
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

    function renderModelRow(m) {
        var rateCls = m.total === 0 ? '' : (m.success_rate >= 95 ? '' : (m.success_rate >= 80 ? 'v-warn' : 'v-bad'));
        var durCls = m.avg_duration_ms < 30000 ? '' : (m.avg_duration_ms < 60000 ? 'v-warn' : 'v-bad');
        var typeLabel = TYPE_LABELS[m.model_type] || m.model_type || '-';
        var expanded = expandedIds[m.category_id];
        var rowCls = 'dash-row' + (expanded ? ' expanded' : '') + (m.health === 'idle' ? ' idle-row' : '');

        var nameHtml = '<div style="font-weight:600;">' + escapeHtml(m.name) + '</div>';
        if (m.group_name) {
            nameHtml += '<div style="font-size:11px;color:#999;">' + escapeHtml(m.group_name) + '</div>';
        }
        nameHtml += '<div style="font-size:11px;color:#aaa;">' + escapeHtml(m.alias) + '</div>';

        var callsHtml = m.total
            ? '<span class="v-good">成' + m.success + '</span> / <span style="color:#FFB800;">降' + m.degraded + '</span> / <span class="v-bad">败' + m.failed + '</span>'
            : '-';

        var tokenHtml = m.total
            ? '入' + fmtTokens(m.prompt_tokens) + ' / 出' + fmtTokens(m.completion_tokens) + '<br><span style="font-size:11px;color:#999;">共' + fmtTokens(m.total_tokens) + '</span>'
            : '-';

        var html = '<tr class="' + rowCls + '" data-cid="' + m.category_id + '">';
        html += '<td>' + signalHtml(m.health) + '</td>';
        html += '<td>' + nameHtml + '</td>';
        html += '<td><span class="layui-badge layui-bg-blue">' + typeLabel + '</span></td>';
        html += '<td><span class="' + durCls + '">' + (m.total ? fmtDuration(m.avg_duration_ms) : '-') + '</span></td>';
        html += '<td>' + (m.total ? fmtTps(m.tps) : '-') + '</td>';
        html += '<td><span class="' + rateCls + '">' + (m.total ? m.success_rate + '%' : '-') + '</span></td>';
        html += '<td style="font-size:12px;">' + callsHtml + '</td>';
        html += '<td style="font-size:12px;">' + tokenHtml + '</td>';
        html += '<td style="font-size:11px;">' + renderErrors(m.errors) + '</td>';
        html += '<td><i class="fa fa-angle-right expand-icon"></i> ' + m.channels.length + ' 条</td>';
        html += '</tr>';

        // 渠道明细行
        html += '<tr class="channel-detail-row' + (expanded ? ' show' : '') + '" data-cid="' + m.category_id + '"><td colspan="10">';
        if (!m.channels.length) {
            html += '<div style="color:#999;font-size:12px;padding:8px;">暂无启用的渠道映射</div>';
        } else {
            html += '<table class="layui-table" lay-size="sm" style="margin:0;width:100%;"><thead><tr>' +
                '<th>状态信号</th><th>渠道状态</th><th>渠道</th><th>实际模型</th><th>配额 已用/剩余</th><th>延迟</th><th>吞吐</th><th>调用</th><th>Key存活</th>' +
                '</tr></thead><tbody>';
            m.channels.forEach(function(ch) { html += renderChannelRow(ch); });
            html += '</tbody></table>';
        }
        html += '</td></tr>';

        return html;
    }

    function renderAll(data) {
        var models = data.models || [];
        if (!models.length) {
            $('#dashBody').html('<tr><td colspan="10" style="color:#999;padding:30px;text-align:center;">暂无模型数据</td></tr>');
            $('#dashFooter').text('');
            return;
        }
        var html = '';
        models.forEach(function(m) { html += renderModelRow(m); });
        $('#dashBody').html(html);
        var healthy = models.filter(function(m){return m.health==='good';}).length;
        var warnCnt = models.filter(function(m){return m.health==='warn';}).length;
        var badCnt = models.filter(function(m){return m.health==='bad';}).length;
        $('#dashFooter').text('共 ' + models.length + ' 个模型：健康 ' + healthy + ' · 注意 ' + warnCnt + ' · 异常 ' + badCnt + ' · 统计口径：' + data.window.label);
    }

    // ---------- 分组加载 ----------
    function loadGroups() {
        $.get('/admin/cmspro/aiproxy/api/category-groups/all', function(res) {
            if (res.code === 0 && res.data) {
                var groups = res.data;
                var opts = '<option value="">全部分组</option>';
                groups.forEach(function(g) {
                    opts += '<option value="' + g.id + '">' + escapeHtml(g.name) + '</option>';
                });
                $('#groupFilter').html(opts);
                form.render('select');
            }
        });
    }

    // ---------- 数据加载 ----------
    function load() {
        var params = { window: currentWindow, _t: Date.now() };
        if (currentGroupId) {
            params.group_id = currentGroupId;
        }
        $.get('/admin/cmspro/aiproxy/api/stats/dashboard', params, function(res) {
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

    // 分组筛选
    form.on('select(groupFilter)', function(obj) {
        currentGroupId = obj.value;
        load();
    });

    // 行点击：展开/收起渠道明细（手风琴模式，同时仅展开一个）
    $('#dashBody').on('click', '.dash-row', function(e) {
        var cid = $(this).data('cid');
        var row = $(this);
        var detailRow = $('#dashBody').find('.channel-detail-row[data-cid="' + cid + '"]');
        var wasExpanded = row.hasClass('expanded');
        // 先收起所有已展开的行
        $('#dashBody .dash-row.expanded').removeClass('expanded');
        $('#dashBody .channel-detail-row.show').removeClass('show');
        expandedIds = {};
        // 若当前行原本未展开，则展开它
        if (!wasExpanded) {
            row.addClass('expanded');
            detailRow.addClass('show');
            expandedIds[cid] = true;
        }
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
    loadGroups();
    load();
    setupTimer(true);
});
</script>
</body>
</html>
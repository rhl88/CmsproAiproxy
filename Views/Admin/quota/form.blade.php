<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>额度编辑</title>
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
<form class="layui-form" lay-filter="quotaForm">
    <input type="hidden" name="id" id="id">
    <div class="layui-row">
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>渠道<i class="layui-icon layui-icon-tips field-tips" data-tips="额度挂载的渠道，仅可选择启用状态的渠道；切换后会自动加载该渠道已绑定的模型"></i></label>
            <div class="layui-input-block">
                <select name="channel_id" id="channel_id" lay-verify="required" lay-filter="channelChange" lay-search>
                    <option value="">请选择渠道</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item" id="model-item" style="display:none;">
            <label class="layui-form-label">具体模型<i class="layui-icon layui-icon-tips field-tips" data-tips="留空表示该渠道的全部模型共用此额度；选择具体模型后仅对该模型生效"></i></label>
            <div class="layui-input-block">
                <select name="model" id="model_select">
                    <option value="">渠道级（全部模型）</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>额度类型<i class="layui-icon layui-icon-tips field-tips" data-tips="Token额度按消耗的 token 计数；请求次数按调用次数计数；RPM限制按每分钟请求数限制"></i></label>
            <div class="layui-input-block">
                <select name="quota_type" id="quota_type" lay-verify="required">
                    <option value="">请选择额度类型</option>
                    <option value="tokens">Token额度</option>
                    <option value="requests">请求次数</option>
                    <option value="rpm">RPM限制</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>重置类型<i class="layui-icon layui-icon-tips field-tips" data-tips="滚动窗口适合 RPM/短时配额；自然日/自然月适合日额度与月度免费次数；周期滚动适合订阅付费"></i></label>
            <div class="layui-input-block">
                <select name="reset_type" id="reset_type" lay-verify="required" lay-filter="resetTypeChange">
                    <option value="">请选择重置类型</option>
                    <option value="rolling_window">滚动窗口（RPM/短时配额）</option>
                    <option value="daily">自然日重置（日额度）</option>
                    <option value="monthly">自然月重置（月度免费次数）</option>
                    <option value="periodic">周期滚动（订阅付费）</option>
                </select>
            </div>
        </div>
        <!-- 滚动窗口参数 -->
        <div class="layui-form-item reset-option" id="opt-rolling_window" style="display:none;">
            <label class="layui-form-label">窗口时长<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：分钟。每次请求从窗口起点向后滚动，用完等窗口时长后自动恢复"></i></label>
            <div class="layui-input-block">
                <input type="number" name="window_minutes" id="window_minutes" placeholder="分钟数，如300表示5小时" class="layui-input" min="1" style="width:200px;">
            </div>
        </div>
        <!-- 日重置参数 -->
        <div class="layui-form-item reset-option" id="opt-daily" style="display:none;">
            <label class="layui-form-label">重置时间<i class="layui-icon layui-icon-tips field-tips" data-tips="UTC 时间，北京时间 = UTC + 8 小时；到点后已用额度自动归零"></i></label>
            <div class="layui-input-block">
                <input type="text" name="reset_hour" id="reset_hour" placeholder="选择时间（UTC）" class="layui-input" readonly style="width:180px;">
            </div>
        </div>
        <!-- 月重置参数 -->
        <div class="layui-form-item reset-option" id="opt-monthly" style="display:none;">
            <label class="layui-form-label">重置日期<i class="layui-icon layui-icon-tips field-tips" data-tips="每月几号归零；时间按 UTC 计，北京时间 = UTC + 8 小时"></i></label>
            <div class="layui-input-block">
                <div class="layui-input-inline" style="width:90px;">
                    <input type="text" name="reset_day" id="reset_day" placeholder="日期" class="layui-input" readonly>
                </div>
                <div class="layui-input-inline" style="width:180px;">
                    <input type="text" name="reset_hour_monthly" id="reset_hour_monthly" placeholder="时间（UTC）" class="layui-input" readonly>
                </div>
            </div>
        </div>
        <!-- 周期滚动参数 -->
        <div class="layui-form-item reset-option" id="opt-periodic" style="display:none;">
            <label class="layui-form-label">周期天数<i class="layui-icon layui-icon-tips field-tips" data-tips="按开通订阅那天算起，每 N 天一个周期，周期结束额度归零"></i></label>
            <div class="layui-input-block">
                <input type="number" name="period_days" id="period_days" placeholder="请输入周期天数" class="layui-input" min="1" style="width:200px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>额度上限<i class="layui-icon layui-icon-tips field-tips" data-tips="按额度类型计数的上限值：Token 额度填 token 数，请求次数填次数，RPM 填每分钟请求数"></i></label>
            <div class="layui-input-block">
                <input type="number" name="quota_limit" lay-verify="required|number" placeholder="请输入额度上限" class="layui-input" min="0" style="width:200px;">
            </div>
        </div>
        <div class="layui-form-item" id="quota-used-item" style="display:none;">
            <label class="layui-form-label">已使用量<i class="layui-icon layui-icon-tips field-tips" data-tips="已消耗的数量，可手工调整；改动后下一次重置或统计会以该值为起点"></i></label>
            <div class="layui-input-block">
                <input type="number" name="quota_used" placeholder="已使用量" class="layui-input" min="0" value="0" style="width:200px;">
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
layui.use(['form', 'layer', 'jquery', 'laydate'], function() {
    var $ = layui.jquery;
    var form = layui.form;
    var layer = layui.layer;
    var laydate = layui.laydate;

    // 字段说明：表单名称右侧问号图标悬停展示 tips
    $(document).on('mouseenter', '.field-tips', function() {
        var $icon = $(this);
        if (!$icon.attr('data-tips')) { return; }
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    }).on('mouseleave', '.field-tips', function() {
        layer.closeAll('tips');
    });

    // 初始化重置日期选择器（每月几号）
    laydate.render({
        elem: '#reset_day',
        type: 'date',
        format: 'dd',
        trigger: 'click'
    });

    // 日重置时间选择器
    laydate.render({
        elem: '#reset_hour',
        type: 'time',
        format: 'HH:mm:ss',
        trigger: 'click'
    });

    // 月重置时间选择器
    laydate.render({
        elem: '#reset_hour_monthly',
        type: 'time',
        format: 'HH:mm:ss',
        trigger: 'click'
    });

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    var editId = getUrlParam('id');
    var copyId = getUrlParam('copy_id');
    var isCopy = !!copyId;

    // 加载渠道列表（只加载启用的渠道）
    $.ajax({
        url: '/admin/cmspro/aiproxy/api/channels/all',
        type: 'GET',
        data: { status: 1 },
        dataType: 'json',
        success: function(res) {
            if (res.code === 0 && res.data) {
                var items = res.data.items || res.data || [];
                var html = '<option value="">请选择渠道</option>';
                for (var i = 0; i < items.length; i++) {
                    html += '<option value="' + items[i].id + '">' + items[i].name + '</option>';
                }
                $('#channel_id').html(html);

                if (editId || copyId) {
                    loadQuota(copyId || editId);
                } else {
                    form.render('select');
                }
            }
        }
    });

    function getUrlParam(name) {
        var reg = new RegExp('(^|&)' + name + '=([^&]*)(&|$)');
        var r = window.location.search.substr(1).match(reg);
        return r ? decodeURIComponent(r[2]) : null;
    }

    // 渠道切换时加载模型列表
    form.on('select(channelChange)', function(data) {
        var channelId = data.value;
        var $modelItem = $('#model-item');
        var $modelSelect = $('#model_select');

        if (!channelId) {
            $modelItem.hide();
            $modelSelect.html('<option value="">渠道级（全部模型）</option>');
            form.render('select');
            return;
        }

        $modelItem.show();
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/mappings/channels/' + channelId + '/used-models',
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                var html = '<option value="">渠道级（全部模型）</option>';
                if (res.code === 0 && res.data && res.data.models) {
                    res.data.models.forEach(function(m) {
                        var label = m.category ? m.name + '(' + m.category + ')' : m.name;
                        html += '<option value="' + m.name + '">' + label + '</option>';
                    });
                }
                $modelSelect.html(html);
                form.render('select');
            }
        });
    });

    // 重置类型切换时显示对应参数
    form.on('select(resetTypeChange)', function(data) {
        var type = data.value;
        $('.reset-option').hide();
        if (type) {
            $('#opt-' + type).show();
        }
    });

    // 编辑模式：加载数据回填
    function loadQuota(id) {
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/quotas/' + id,
            type: 'GET',
            dataType: 'json',
            success: function(res) {
                if (res.code === 0 && res.data) {
                    var d = res.data;
                    // 复制模式：清除id和已使用量，作为新建记录
                    if (isCopy) {
                        d.id = '';
                        d.quota_used = 0;
                    }
                    $('#id').val(d.id);
                    $('#channel_id').val(d.channel_id);
                    $('#quota_type').val(d.quota_type);
                    $('input[name="quota_limit"]').val(d.quota_limit);
                    $('input[name="quota_used"]').val(d.quota_used || 0);
                    if (!isCopy) { $('#quota-used-item').show(); }

                    // 回填重置类型和参数
                    if (d.reset_type) {
                        $('#reset_type').val(d.reset_type);
                        $('#opt-' + d.reset_type).show();

                        if (d.reset_type === 'rolling_window' && d.window_minutes) {
                            $('#window_minutes').val(d.window_minutes);
                        }
                        if (d.reset_type === 'daily' && d.reset_hour !== null && d.reset_hour !== '') {
                            var h = parseInt(d.reset_hour);
                            $('#reset_hour').val((h < 10 ? '0' + h : h) + ':00:00');
                        }
                        if (d.reset_type === 'monthly') {
                            if (d.reset_day) $('#reset_day').val(String(d.reset_day).padStart(2, '0'));
                            if (d.reset_hour !== null && d.reset_hour !== '') {
                                var hm = parseInt(d.reset_hour);
                                $('#reset_hour_monthly').val((hm < 10 ? '0' + hm : hm) + ':00:00');
                            }
                        }
                        if (d.reset_type === 'periodic' && d.period_days) {
                            $('#period_days').val(d.period_days);
                        }
                    }

                    // 回填后加载该渠道的模型并选中
                    if (d.channel_id) {
                        $('#model-item').show();
                        $.ajax({
                            url: '/admin/cmspro/aiproxy/api/mappings/channels/' + d.channel_id + '/used-models',
                            type: 'GET',
                            dataType: 'json',
                            success: function(res) {
                                var html = '<option value="">渠道级（全部模型）</option>';
                                if (res.code === 0 && res.data && res.data.models) {
                                    res.data.models.forEach(function(m) {
                                        var label = m.category ? m.name + '(' + m.category + ')' : m.name;
                                        html += '<option value="' + m.name + '">' + label + '</option>';
                                    });
                                }
                                $('#model_select').html(html);
                                $('#model_select').val(d.model || '');
                                form.render('select');
                            }
                        });
                    }

                    form.render();
                }
            }
        });
    }

    form.on('submit(submitForm)', function(data) {
        var editId = $('#id').val();
        var url = editId ? '/admin/cmspro/aiproxy/api/quotas/' + editId : '/admin/cmspro/aiproxy/api/quotas';
        var method = editId ? 'PUT' : 'POST';
        var loading = layer.load();

        // 构建重置参数
        var formData = data.field;
        formData.reset_type = formData.reset_type || 'daily';
        if (formData.reset_type === 'rolling_window') {
            formData.window_minutes = formData.window_minutes ? parseInt(formData.window_minutes) : null;
        }
        if (formData.reset_type === 'daily') {
            // 时间选择器返回 "HH:mm:ss" 格式，取小时部分
            if (formData.reset_hour) {
                formData.reset_hour = parseInt(formData.reset_hour.split(':')[0]);
            } else {
                formData.reset_hour = null;
            }
            formData.reset_day = null;
            formData.period_days = null;
        }
        if (formData.reset_type === 'monthly') {
            // 日期选择器返回 "dd" 格式
            if (formData.reset_day) {
                formData.reset_day = parseInt(formData.reset_day);
            } else {
                formData.reset_day = null;
            }
            // 时间选择器返回 "HH:mm:ss" 格式，取小时部分
            if (formData.reset_hour_monthly) {
                formData.reset_hour = parseInt(formData.reset_hour_monthly.split(':')[0]);
            } else {
                formData.reset_hour = null;
            }
        }
        if (formData.reset_type === 'periodic') {
            formData.period_days = formData.period_days ? parseInt(formData.period_days) : null;
        }

        $.ajax({
            url: url,
            method: method,
            data: formData,
            dataType: 'json',
            success: function(res) {
                layer.close(loading);
                if (res.code === 0) {
                    layer.msg('保存成功', { icon: 1, time: 1500 }, function() {
                        parent.layer.closeAll();
                        parent.layui.table.reload('quota-table');
                    });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2 });
                }
            },
            error: function() {
                layer.close(loading);
                layer.msg('请求失败', { icon: 2 });
            }
        });
        return false;
    });
});
</script>
</body>
</html>

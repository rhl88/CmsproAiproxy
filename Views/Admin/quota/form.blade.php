<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>额度编辑</title>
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
            <form class="layui-form" lay-filter="quotaForm">
                <input type="hidden" name="id" id="id">
                <div class="layui-form-item">
                    <label class="layui-form-label">渠道</label>
                    <div class="layui-input-block">
                        <select name="channel_id" id="channel_id" lay-verify="required" lay-filter="channelChange">
                            <option value="">请选择渠道</option>
                        </select>
                    </div>
                </div>
                <div class="layui-form-item" id="model-item" style="display:none;">
                    <label class="layui-form-label">具体模型</label>
                    <div class="layui-input-block">
                        <select name="model" id="model_select">
                            <option value="">渠道级（全部模型）</option>
                        </select>
                        <div class="layui-form-mid layui-word-aux">留空表示该渠道的全部模型共用此额度</div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">额度类型</label>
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
                    <label class="layui-form-label">重置类型</label>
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
                <div class="layui-form-item reset-option layui-inline-group" id="opt-rolling_window" style="display:none;">
                    <label class="layui-form-label">窗口时长</label>
                    <div class="layui-input-inline" style="width:250px;">
                        <input type="number" name="window_minutes" id="window_minutes" placeholder="分钟数，如300表示5小时" class="layui-input" min="1">
                    </div>
                    <div class="layui-form-mid layui-word-aux">每次请求从窗口起点向后滚动，用完等窗口时长自动恢复</div>
                </div>
                <!-- 日重置参数 -->
                <div class="layui-form-item reset-option layui-inline-group" id="opt-daily" style="display:none;">
                    <label class="layui-form-label">重置时间(UTC)</label>
                    <div class="layui-input-inline" style="width:180px;">
                        <input type="text" name="reset_hour" id="reset_hour" placeholder="选择时间" class="layui-input" readonly>
                    </div>
                    <div class="layui-form-mid layui-word-aux">北京时间 = UTC + 8 小时</div>
                </div>
                <!-- 月重置参数 -->
                <div class="layui-form-item reset-option layui-inline-group" id="opt-monthly" style="display:none;">
                    <label class="layui-form-label">重置日期</label>
                    <div class="layui-input-inline" style="width:75px;">
                        <input type="text" name="reset_day" id="reset_day" placeholder="日期" class="layui-input" readonly>
                    </div>
                    <label class="layui-form-label" style="width:auto;padding-left:10px;">时间(UTC)</label>
                    <div class="layui-input-inline" style="width:150px;">
                        <input type="text" name="reset_hour_monthly" id="reset_hour_monthly" placeholder="选择时间" class="layui-input" readonly>
                    </div>
                </div>
                <!-- 周期滚动参数 -->
                <div class="layui-form-item reset-option layui-inline-group" id="opt-periodic" style="display:none;">
                    <label class="layui-form-label">周期天数</label>
                    <div class="layui-input-inline" style="width:200px;">
                        <input type="number" name="period_days" id="period_days" placeholder="请输入周期天数" class="layui-input" min="1">
                    </div>
                    <div class="layui-form-mid layui-word-aux">按开通订阅那天算起，每N天一个周期</div>
                </div>
                
                <div class="layui-form-item">
                    <label class="layui-form-label">额度上限</label>
                    <div class="layui-input-block">
                        <input type="number" name="quota_limit" lay-verify="required|number" placeholder="请输入额度上限" class="layui-input" min="0">
                    </div>
                </div>
                <div class="layui-form-item" id="quota-used-item" style="display:none;">
                    <label class="layui-form-label">已使用量</label>
                    <div class="layui-input-block">
                        <input type="number" name="quota_used" placeholder="已使用量" class="layui-input" min="0" value="0">
                    </div>
                </div>
                <div class="layui-form-item" style="text-align:center;margin-top:30px">
                    <button type="button" class="layui-btn" lay-submit lay-filter="submitForm">保存</button>
                    <button type="reset" class="layui-btn layui-btn-primary">重置</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'laydate'], function() {
    var $ = layui.jquery;
    var form = layui.form;
    var layer = layui.layer;
    var laydate = layui.laydate;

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

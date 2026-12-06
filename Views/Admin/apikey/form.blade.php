<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>密钥编辑</title>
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
        /* 额度规则卡片：每条规则独立成块，便于增删 */
        .quota-item { border: 1px solid #e6e6e6; border-radius: 4px; padding: 15px 15px 5px; margin-bottom: 10px; position: relative; background: #fafafa; }
        .quota-item .remove-quota { position: absolute; top: 8px; right: 8px; cursor: pointer; color: #ff5722; font-size: 16px; }
        .quota-item .remove-quota:hover { color: #d32f2f; }
    </style>
</head>
<body>
<form class="layui-form" lay-filter="apiKeyForm">
    <input type="hidden" name="id" id="id">
    <div class="layui-row">
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>密钥名称<i class="layui-icon layui-icon-tips field-tips" data-tips="仅用于后台识别，如「张三的密钥」，不影响调用"></i></label>
            <div class="layui-input-block">
                <input type="text" name="name" id="name" lay-verify="required" placeholder="给密钥起个名称，如：张三的密钥" class="layui-input" autocomplete="off" style="width:400px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">允许分类<i class="layui-icon layui-icon-tips field-tips" data-tips="限定该密钥可调用的模型分类；不勾选任何分类表示允许访问全部分类"></i></label>
            <div class="layui-input-block">
                <div id="category-checkboxes" style="padding-top:8px;"></div>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">所属分组<i class="layui-icon layui-icon-tips field-tips" data-tips="API Key 所属分组，决定该密钥可路由的渠道范围与配额倍率"></i></label>
            <div class="layui-input-block">
                <select name="group_name" id="groupSelect">
                    <option value="default">default</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">状态<i class="layui-icon layui-icon-tips field-tips" data-tips="禁用后该密钥立即失效，调用返回 401，可随时重新启用"></i></label>
            <div class="layui-input-block">
                <input type="checkbox" name="status" id="status" lay-skin="switch" lay-text="启用|禁用" checked>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">过期时间<i class="layui-icon layui-icon-tips field-tips" data-tips="到点后该密钥自动失效；留空表示永不过期"></i></label>
            <div class="layui-input-block">
                <input type="text" name="expires_at" id="expires_at" placeholder="留空表示永不过期" class="layui-input" autocomplete="off" style="width:240px;">
            </div>
        </div>

        {{-- 额度配置区域 --}}
        <div class="layui-form-item">
            <label class="layui-form-label">额度配置<i class="layui-icon layui-icon-tips field-tips" data-tips="为该密钥单独设置额度规则；不添加任何规则则不限制该密钥的调用额度"></i></label>
            <div class="layui-input-block">
                <div id="quotas-container"></div>
                <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnAddQuota"><i class="fa fa-plus"></i> 添加额度规则</button>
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

    laydate.render({ elem: '#expires_at', type: 'datetime' });

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    var editId = getUrlParam('id');
    var copyId = getUrlParam('copy_id');
    var isCopy = !!copyId;
    var allCategories = [];

    function getUrlParam(name) {
        var reg = new RegExp('(^|&)' + name + '=([^&]*)(&|$)');
        var r = window.location.search.substr(1).match(reg);
        return r ? decodeURIComponent(r[2]) : null;
    }

    // 加载分类列表
    $.ajax({
        url: '/admin/cmspro/aiproxy/api/categories/all',
        type: 'GET', dataType: 'json',
        success: function(res) {
            if (res.code === 0 && res.data) {
                allCategories = res.data.items || res.data || [];
                var html = '';
                for (var i = 0; i < allCategories.length; i++) {
                    html += '<input type="checkbox" name="allowed_categories[]" value="' + allCategories[i].id + '" title="' + allCategories[i].name + '(' + allCategories[i].alias + ')">';
                }
                $('#category-checkboxes').html(html);

                if (editId || copyId) {
                    loadApiKey(copyId || editId);
                } else {
                    form.render();
                }
            }
        }
    });

    // 加载分组列表
    $.get('/admin/cmspro/aiproxy/api/groups/all', function(r) {
        if (r.code === 0 && r.data) {
            var html = '';
            r.data.forEach(function(g) { html += '<option value="' + g.name + '">' + g.name + (g.description ? ' (' + g.description + ')' : '') + '</option>'; });
            $('#groupSelect').html(html);
            form.render('select');
        }
    });

    // 额度规则模板（每条规则一块，行内不再覆盖 layui-form-label 宽度）
    var quotaIndex = 0;
    function addQuotaItem(data) {
        var idx = quotaIndex++;
        data = data || {};
        var html = '<div class="quota-item" data-idx="' + idx + '">';
        html += '<i class="fa fa-times remove-quota" title="移除此规则"></i>';
        html += '<div class="layui-form-item">';
        html += '  <label class="layui-form-label">额度类型</label>';
        html += '  <div class="layui-input-inline" style="width:180px;">';
        html += '    <select name="quotas[' + idx + '][quota_type]" lay-filter="qtype_' + idx + '">';
        html += '      <option value="tokens"' + (data.quota_type === 'tokens' ? ' selected' : '') + '>Token额度</option>';
        html += '      <option value="requests"' + (data.quota_type === 'requests' ? ' selected' : '') + '>请求次数</option>';
        html += '      <option value="rpm"' + (data.quota_type === 'rpm' ? ' selected' : '') + '>RPM限制</option>';
        html += '    </select>';
        html += '  </div>';
        html += '</div>';
        html += '<div class="layui-form-item">';
        html += '  <label class="layui-form-label">额度上限</label>';
        html += '  <div class="layui-input-inline" style="width:180px;">';
        html += '    <input type="number" name="quotas[' + idx + '][quota_limit]" value="' + (data.quota_limit || '') + '" class="layui-input" min="0" placeholder="按额度类型填数值">';
        html += '  </div>';
        html += '</div>';
        html += '<div class="layui-form-item">';
        html += '  <label class="layui-form-label">重置类型</label>';
        html += '  <div class="layui-input-inline" style="width:200px;">';
        html += '    <select name="quotas[' + idx + '][reset_type]" lay-filter="qreset_' + idx + '">';
        html += '      <option value="rolling_window"' + (data.reset_type === 'rolling_window' ? ' selected' : '') + '>滚动窗口</option>';
        html += '      <option value="daily"' + (data.reset_type === 'daily' ? ' selected' : '') + '>自然日重置</option>';
        html += '      <option value="monthly"' + (data.reset_type === 'monthly' ? ' selected' : '') + '>自然月重置</option>';
        html += '      <option value="periodic"' + (data.reset_type === 'periodic' ? ' selected' : '') + '>周期滚动</option>';
        html += '    </select>';
        html += '  </div>';
        html += '</div>';
        html += '<div class="layui-form-item qparam_' + idx + '" id="qparam-rolling_window_' + idx + '" style="display:' + (data.reset_type === 'rolling_window' || !data.reset_type ? 'block' : 'none') + ';">';
        html += '  <label class="layui-form-label">窗口时长</label>';
        html += '  <div class="layui-input-inline" style="width:180px;">';
        html += '    <input type="number" name="quotas[' + idx + '][window_minutes]" value="' + (data.window_minutes || '') + '" class="layui-input" min="1" placeholder="分钟数">';
        html += '  </div>';
        html += '</div>';
        html += '<div class="layui-form-item qparam_' + idx + '" id="qparam-daily_' + idx + '" style="display:' + (data.reset_type === 'daily' ? 'block' : 'none') + ';">';
        html += '  <label class="layui-form-label">重置时间</label>';
        html += '  <div class="layui-input-inline" style="width:180px;">';
        html += '    <input type="text" name="quotas[' + idx + '][reset_hour_daily]" id="qreset_hour_' + idx + '" value="' + (data.reset_hour_daily || '') + '" placeholder="时间（UTC）" class="layui-input" readonly>';
        html += '  </div>';
        html += '</div>';
        html += '<div class="layui-form-item qparam_' + idx + '" id="qparam-monthly_' + idx + '" style="display:' + (data.reset_type === 'monthly' ? 'block' : 'none') + ';">';
        html += '  <label class="layui-form-label">重置日期</label>';
        html += '  <div class="layui-input-inline" style="width:90px;">';
        html += '    <input type="text" name="quotas[' + idx + '][reset_day]" id="qreset_day_' + idx + '" value="' + (data.reset_day || '') + '" placeholder="日期" class="layui-input" readonly>';
        html += '  </div>';
        html += '  <div class="layui-input-inline" style="width:180px;">';
        html += '    <input type="text" name="quotas[' + idx + '][reset_hour_monthly]" id="qreset_hour_monthly_' + idx + '" value="' + (data.reset_hour_monthly || '') + '" placeholder="时间（UTC）" class="layui-input" readonly>';
        html += '  </div>';
        html += '</div>';
        html += '<div class="layui-form-item qparam_' + idx + '" id="qparam-periodic_' + idx + '" style="display:' + (data.reset_type === 'periodic' ? 'block' : 'none') + ';">';
        html += '  <label class="layui-form-label">周期天数</label>';
        html += '  <div class="layui-input-inline" style="width:180px;">';
        html += '    <input type="number" name="quotas[' + idx + '][period_days]" value="' + (data.period_days || '') + '" class="layui-input" min="1" placeholder="天数">';
        html += '  </div>';
        html += '</div>';
        html += '</div>';

        $('#quotas-container').append(html);
        form.render();

        // 绑定重置类型切换
        form.on('select(qreset_' + idx + ')', function(selData) {
            $('.qparam_' + idx).hide();
            $('#qparam-' + selData.value + '_' + idx).show();
        });

        // 初始化日期/时间选择器
        laydate.render({ elem: '#qreset_hour_' + idx, type: 'time', format: 'HH:mm:ss', trigger: 'click' });
        laydate.render({ elem: '#qreset_day_' + idx, type: 'date', format: 'dd', trigger: 'click' });
        laydate.render({ elem: '#qreset_hour_monthly_' + idx, type: 'time', format: 'HH:mm:ss', trigger: 'click' });
    }

    // 添加额度规则按钮
    $('#btnAddQuota').on('click', function() {
        addQuotaItem({ quota_type: 'requests', reset_type: 'daily' });
    });

    // 移除额度规则
    $(document).on('click', '.remove-quota', function() {
        $(this).closest('.quota-item').remove();
    });

    // 编辑/复制模式：加载数据
    function loadApiKey(id) {
        $.ajax({
            url: '/admin/cmspro/aiproxy/api/apikeys/' + id,
            type: 'GET', dataType: 'json',
            success: function(res) {
                if (res.code === 0 && res.data) {
                    var d = res.data;
                    if (isCopy) {
                        d.id = '';
                        d.name = d.name + ' (副本)';
                    }
                    $('#id').val(d.id || '');
                    $('#name').val(d.name);

                    // 回填分类复选框
                    if (d.allowed_categories && d.allowed_categories.length > 0) {
                        $('input[name="allowed_categories[]"]').each(function() {
                            if (d.allowed_categories.indexOf(parseInt($(this).val())) !== -1) {
                                $(this).prop('checked', true);
                            }
                        });
                    }

                    // 状态
                    if (d.status === 0) {
                        $('#status').removeAttr('checked');
                    }

                    // 回填分组
                    if (d.group_name) {
                        $('#groupSelect').val(d.group_name);
                    }

                    // 过期时间
                    if (d.expires_at) {
                        $('#expires_at').val(d.expires_at);
                    }

                    // 额度规则
                    if (d.quotas && d.quotas.length > 0) {
                        for (var i = 0; i < d.quotas.length; i++) {
                            var q = d.quotas[i];
                            var qData = {
                                quota_type: q.quota_type,
                                quota_limit: q.quota_limit,
                                reset_type: q.reset_type,
                                window_minutes: q.window_minutes,
                                reset_day: q.reset_day,
                                period_days: q.period_days
                            };
                            if (q.reset_type === 'daily' && q.reset_hour !== null && q.reset_hour !== '') {
                                var h = parseInt(q.reset_hour);
                                qData.reset_hour_daily = (h < 10 ? '0' + h : h) + ':00:00';
                            }
                            if (q.reset_type === 'monthly') {
                                if (q.reset_hour !== null && q.reset_hour !== '') {
                                    var hm = parseInt(q.reset_hour);
                                    qData.reset_hour_monthly = (hm < 10 ? '0' + hm : hm) + ':00:00';
                                }
                            }
                            addQuotaItem(qData);
                        }
                    }

                    form.render();
                }
            }
        });
    }

    // 提交表单
    form.on('submit(submitForm)', function(data) {
        var editId = $('#id').val();
        var url = editId ? '/admin/cmspro/aiproxy/api/apikeys/' + editId : '/admin/cmspro/aiproxy/api/apikeys';
        var method = editId ? 'PUT' : 'POST';
        var loading = layer.load();

        var formData = data.field;

        // 收集分类ID
        var categoryIds = [];
        $('input[name="allowed_categories[]"]:checked').each(function() {
            categoryIds.push($(this).val());
        });
        formData.allowed_categories = categoryIds.join(',');

        // 处理额度规则中的重置参数
        $('.quota-item').each(function() {
            var idx = $(this).data('idx');
            var resetType = formData['quotas[' + idx + '][reset_type]'] || 'daily';

            if (resetType === 'daily') {
                var hourVal = formData['quotas[' + idx + '][reset_hour_daily]'];
                if (hourVal) {
                    formData['quotas[' + idx + '][reset_hour]'] = parseInt(hourVal.split(':')[0]);
                }
                delete formData['quotas[' + idx + '][reset_hour_daily]'];
                delete formData['quotas[' + idx + '][reset_day]'];
                delete formData['quotas[' + idx + '][period_days]'];
            }
            if (resetType === 'monthly') {
                var dayVal = formData['quotas[' + idx + '][reset_day]'];
                if (dayVal) {
                    formData['quotas[' + idx + '][reset_day]'] = parseInt(dayVal);
                }
                var hourMVal = formData['quotas[' + idx + '][reset_hour_monthly]'];
                if (hourMVal) {
                    formData['quotas[' + idx + '][reset_hour]'] = parseInt(hourMVal.split(':')[0]);
                }
                delete formData['quotas[' + idx + '][reset_hour_monthly]'];
                delete formData['quotas[' + idx + '][period_days]'];
            }
            if (resetType === 'rolling_window') {
                delete formData['quotas[' + idx + '][reset_hour]'];
                delete formData['quotas[' + idx + '][reset_day]'];
                delete formData['quotas[' + idx + '][period_days]'];
                delete formData['quotas[' + idx + '][reset_hour_daily]'];
                delete formData['quotas[' + idx + '][reset_hour_monthly]'];
            }
            if (resetType === 'periodic') {
                delete formData['quotas[' + idx + '][reset_hour]'];
                delete formData['quotas[' + idx + '][reset_day]'];
                delete formData['quotas[' + idx + '][window_minutes]'];
                delete formData['quotas[' + idx + '][reset_hour_daily]'];
                delete formData['quotas[' + idx + '][reset_hour_monthly]'];
            }
        });

        // 处理状态
        formData.status = formData.status === 'on' ? 1 : 0;

        $.ajax({
            url: url,
            method: method,
            data: formData,
            dataType: 'json',
            success: function(res) {
                layer.close(loading);
                if (res.code === 0) {
                    var msg = '保存成功';
                    // 新建时展示完整密钥
                    if (res.data && res.data.raw_key) {
                        msg = '密钥创建成功！\n密钥为：' + res.data.raw_key;
                    }
                    layer.msg(msg, { icon: 1, time: res.data && res.data.raw_key ? 10000 : 1500 }, function() {
                        parent.layer.closeAll();
                        parent.layui.table.reload('apikey-table');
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

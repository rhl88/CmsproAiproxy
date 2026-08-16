<!DOCTYPE html>
<html>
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
        .quota-item { border: 1px solid #e6e6e6; border-radius: 4px; padding: 15px; margin-bottom: 10px; position: relative; }
        .quota-item .remove-quota { position: absolute; top: 8px; right: 8px; cursor: pointer; color: #FF5722; font-size: 16px; }
        .quota-item .remove-quota:hover { color: #d32f2f; }
    </style>
</head>
<body>
<div>
    <div class="layui-card">
        <div class="layui-card-body" style="padding:20px">
            <form class="layui-form" lay-filter="apiKeyForm">
                <input type="hidden" name="id" id="id">
                <div class="layui-form-item">
                    <label class="layui-form-label">密钥名称</label>
                    <div class="layui-input-block">
                        <input type="text" name="name" id="name" lay-verify="required" placeholder="给密钥起个名称，如：张三的密钥" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">允许分类</label>
                    <div class="layui-input-block">
                        <div id="category-checkboxes" style="padding-top:8px;"></div>
                        <div class="layui-form-mid layui-word-aux">不选则允许访问所有分类</div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">所属分组</label>
                    <div class="layui-input-block">
                        <select name="group_name" id="groupSelect">
                            <option value="default">default</option>
                        </select>
                        <div class="layui-form-mid layui-word-aux">API Key 所属分组，决定可路由的渠道范围</div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">状态</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="status" id="status" lay-skin="switch" lay-text="启用|禁用" checked>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">过期时间</label>
                    <div class="layui-input-block">
                        <input type="text" name="expires_at" id="expires_at" placeholder="留空表示永不过期" class="layui-input" autocomplete="off">
                    </div>
                </div>

                <!-- 额度配置区域 -->
                <div class="layui-form-item">
                    <label class="layui-form-label">额度配置</label>
                    <div class="layui-input-block">
                        <div id="quotas-container"></div>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnAddQuota"><i class="fa fa-plus"></i> 添加额度规则</button>
                        <div class="layui-form-mid layui-word-aux">不添加额度规则则不限制该密钥的调用额度</div>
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

    // 额度规则模板
    var quotaIndex = 0;
    function addQuotaItem(data) {
        var idx = quotaIndex++;
        data = data || {};
        var html = '<div class="quota-item" data-idx="' + idx + '">';
        html += '<i class="fa fa-times remove-quota" title="移除此规则"></i>';
        html += '<div class="layui-form-item">';
        html += '  <label class="layui-form-label">额度类型</label>';
        html += '  <div class="layui-input-inline" style="width:150px;">';
        html += '    <select name="quotas[' + idx + '][quota_type]" lay-filter="qtype_' + idx + '">';
        html += '      <option value="tokens"' + (data.quota_type === 'tokens' ? ' selected' : '') + '>Token额度</option>';
        html += '      <option value="requests"' + (data.quota_type === 'requests' ? ' selected' : '') + '>请求次数</option>';
        html += '      <option value="rpm"' + (data.quota_type === 'rpm' ? ' selected' : '') + '>RPM限制</option>';
        html += '    </select>';
        html += '  </div>';
        html += '  <label class="layui-form-label" style="width:auto;padding-left:10px;">额度上限</label>';
        html += '  <div class="layui-input-inline" style="width:120px;">';
        html += '    <input type="number" name="quotas[' + idx + '][quota_limit]" value="' + (data.quota_limit || '') + '" class="layui-input" min="0">';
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
        html += '  <label class="layui-form-label">窗口时长(分)</label>';
        html += '  <div class="layui-input-inline" style="width:120px;">';
        html += '    <input type="number" name="quotas[' + idx + '][window_minutes]" value="' + (data.window_minutes || '') + '" class="layui-input" min="1">';
        html += '  </div>';
        html += '</div>';
        html += '<div class="layui-form-item qparam_' + idx + '" id="qparam-daily_' + idx + '" style="display:' + (data.reset_type === 'daily' ? 'block' : 'none') + ';">';
        html += '  <label class="layui-form-label">重置时间(UTC)</label>';
        html += '  <div class="layui-input-inline" style="width:150px;">';
        html += '    <input type="text" name="quotas[' + idx + '][reset_hour_daily]" id="qreset_hour_' + idx + '" value="' + (data.reset_hour_daily || '') + '" placeholder="选择时间" class="layui-input" readonly>';
        html += '  </div>';
        html += '</div>';
        html += '<div class="layui-form-item qparam_' + idx + '" id="qparam-monthly_' + idx + '" style="display:' + (data.reset_type === 'monthly' ? 'block' : 'none') + ';">';
        html += '  <label class="layui-form-label">重置日期</label>';
        html += '  <div class="layui-input-inline" style="width:75px;">';
        html += '    <input type="text" name="quotas[' + idx + '][reset_day]" id="qreset_day_' + idx + '" value="' + (data.reset_day || '') + '" placeholder="日期" class="layui-input" readonly>';
        html += '  </div>';
        html += '  <label class="layui-form-label" style="width:auto;padding-left:10px;">时间(UTC)</label>';
        html += '  <div class="layui-input-inline" style="width:150px;">';
        html += '    <input type="text" name="quotas[' + idx + '][reset_hour_monthly]" id="qreset_hour_monthly_' + idx + '" value="' + (data.reset_hour_monthly || '') + '" placeholder="选择时间" class="layui-input" readonly>';
        html += '  </div>';
        html += '</div>';
        html += '<div class="layui-form-item qparam_' + idx + '" id="qparam-periodic_' + idx + '" style="display:' + (data.reset_type === 'periodic' ? 'block' : 'none') + ';">';
        html += '  <label class="layui-form-label">周期天数</label>';
        html += '  <div class="layui-input-inline" style="width:120px;">';
        html += '    <input type="number" name="quotas[' + idx + '][period_days]" value="' + (data.period_days || '') + '" class="layui-input" min="1">';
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

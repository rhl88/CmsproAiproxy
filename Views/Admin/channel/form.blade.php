<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>渠道编辑</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<style>
    .adv-toggle { cursor: pointer; color: #1e9fff; font-size: 14px; user-select: none; padding: 8px 0; display: inline-block; }
    .adv-toggle:hover { color: #108ee9; }
    .adv-toggle .arrow { display: inline-block; transition: transform 0.2s; margin-right: 4px; font-size: 12px; }
    .adv-toggle.expanded .arrow { transform: rotate(90deg); }
    .adv-section { display: none; border-left: 3px solid #e6e6e6; margin-left: 8px; padding-left: 16px; margin-bottom: 10px; }
</style>
<body>
<div>
    <div class="layui-card">
        <div class="layui-card-body" style="padding:20px">
            <form class="layui-form" lay-filter="channelForm">
                <input type="hidden" name="id" id="channelId">
                <div class="layui-form-item">
                    <label class="layui-form-label">名称</label>
                    <div class="layui-input-block">
                        <input type="text" name="name" lay-verify="required" placeholder="请输入渠道名称" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">供应商</label>
                    <div class="layui-input-block">
                        <select name="provider" id="providerSelect" lay-verify="required" lay-filter="providerChange">
                            <option value="">请选择供应商</option>
                            <option value="dashscope">DashScope (通义千问)</option>
                            <option value="zhipu">智谱 (GLM)</option>
                            <option value="deepseek">DeepSeek</option>
                            <option value="yi">零一万物 (Yi)</option>
                            <option value="groq">Groq</option>
                            <option value="together">Together</option>
                            <option value="openrouter">OpenRouter</option>
                            <option value="cline">Cline</option>
                            <option value="gemini">Gemini</option>
                            <option value="anthropic">Anthropic</option>
                            <option value="custom">自定义</option>
                        </select>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">上游协议</label>
                    <div class="layui-input-block">
                        <select name="upstream_protocol" id="upstreamProtocolSelect" lay-filter="protocolChange">
                            <option value="">跟随供应商</option>
                            <option value="openai_compatible">OpenAI Compatible</option>
                            <option value="gemini">Gemini</option>
                            <option value="anthropic">Anthropic</option>
                        </select>
                        <div class="layui-form-mid layui-word-aux">不选则根据供应商自动判断</div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">分组</label>
                    <div class="layui-input-block">
                        <select name="group_name" id="groupNameSelect" lay-filter="groupChange">
                            <option value="default">default（默认）</option>
                        </select>
                        <div class="layui-form-mid layui-word-aux">渠道所属分组，影响配额倍率与路由</div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">标签</label>
                    <div class="layui-input-block">
                        <input type="text" name="tag" placeholder="标签（用于批量管理）" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">API地址</label>
                    <div class="layui-input-block">
                        <input type="text" name="api_base" id="apiBaseInput" lay-verify="required" placeholder="请输入API地址" class="layui-input">
                    </div>
                </div>
                <div id="singleKeySection">
                <div class="layui-form-item">
                    <label class="layui-form-label">API密钥</label>
                    <div class="layui-input-block">
                        <input type="text" name="api_key" id="apiKeyInput" placeholder="请输入API密钥" class="layui-input">
                    </div>
                </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">多Key模式</label>
                    <div class="layui-input-block" id="multiKeySwitchSection">
                        <input type="checkbox" name="is_multi_key" lay-skin="switch" lay-text="开启|关闭" value="1" lay-filter="multiKeySwitch">
                    </div>
                </div>
                <div class="layui-form-item" id="multiKeySection" style="display:none;">
                    <label class="layui-form-label">API密钥列表</label>
                    <div class="layui-input-block">
                        <div id="multiKeyRows"></div>
                        <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnAddKeyRow"><i class="fa fa-plus"></i> 增加密钥</button>
                        <div class="layui-form-mid layui-word-aux">多Key模式：每个密钥可填写备注，系统自动轮询使用</div>
                    </div>
                </div>
                <div class="layui-form-item" id="multiKeyModeSection" style="display:none;">
                    <label class="layui-form-label">Key选择策略</label>
                    <div class="layui-input-block">
                        <select name="multi_key_mode" id="multiKeyModeSelect">
                            <option value="polling">轮询（按顺序循环）</option>
                            <option value="random">随机</option>
                        </select>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">鉴权方式</label>
                    <div class="layui-input-block">
                        <select name="auth_type">
                            <option value="bearer">Bearer Token</option>
                            <option value="query_key">Query参数</option>
                            <option value="header_key">自定义Header</option>
                        </select>
                    </div>
                </div>
                <div style="padding-left:110px;margin-bottom:10px">
                    <span class="adv-toggle" id="advToggle"><span class="arrow">▶</span> 高级配置（选填）</span>
                </div>
                <div class="adv-section" id="advSection">
                <div class="layui-form-item">
                    <label class="layui-form-label">鉴权配置</label>
                    <div class="layui-input-block">
                        <textarea name="auth_config" placeholder='JSON配置，如 {"key_name":"x-api-key"}' class="layui-textarea" rows="2"></textarea>
                        <div class="layui-form-mid layui-word-aux">query_key时填参数名，header_key时填Header名</div>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">自定义Header</label>
                    <div class="layui-input-block">
                        <textarea name="headers_config" placeholder='JSON配置，如 {"X-Org-Id":"org123"}' class="layui-textarea" rows="2"></textarea>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">端点配置</label>
                    <div class="layui-input-block">
                        <textarea name="endpoint_config" placeholder='JSON配置，如 {"chat":"/chat/completions","models":"/models"}' class="layui-textarea" rows="2"></textarea>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">协议配置</label>
                    <div class="layui-input-block">
                        <textarea name="protocol_config" placeholder="JSON配置，协议特有参数" class="layui-textarea" rows="2"></textarea>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">模型发现</label>
                    <div class="layui-input-block">
                        <textarea name="discover_models_config" placeholder='JSON配置，如 {"path":"/models","field":"data[].id"}' class="layui-textarea" rows="2"></textarea>
                        <div class="layui-form-mid layui-word-aux">配置如何从上游获取模型列表，留空使用默认方式</div>
                    </div>
                </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">备注</label>
                    <div class="layui-input-block">
                        <textarea name="remark" placeholder="渠道备注信息" class="layui-textarea" rows="2"></textarea>
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">优先级</label>
                    <div class="layui-input-block">
                        <input type="number" name="priority" value="0" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">超时(秒)</label>
                    <div class="layui-input-block">
                        <input type="number" name="timeout" value="60" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">最大重试</label>
                    <div class="layui-input-block">
                        <input type="number" name="max_retries" value="1" class="layui-input">
                    </div>
                </div>
                <div class="layui-form-item">
                    <label class="layui-form-label">状态</label>
                    <div class="layui-input-block">
                        <input type="checkbox" name="status" lay-skin="switch" lay-text="启用|禁用" value="1" checked>
                    </div>
                </div>
                <div class="layui-form-item" style="text-align:center;margin-top:30px">
                    <button class="layui-btn" lay-submit lay-filter="submitForm">保存</button>
                    <button type="reset" class="layui-btn layui-btn-primary">重置</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function() {
    var form = layui.form,
        layer = layui.layer,
        $ = layui.jquery;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    var editId = new URLSearchParams(window.location.search).get('id');
    var copyFromId = new URLSearchParams(window.location.search).get('copy_from');
    // 复制渠道时是否一并复制额度配置（由列表页确认框选择后传入）
    var copyQuotas = new URLSearchParams(window.location.search).get('copy_quotas') === '1';

    // 加载分组列表填充下拉框
    function loadGroups(callback) {
        $.get('/admin/cmspro/aiproxy/api/groups/all', function(r) {
            if (r.code === 0 && r.data) {
                var html = '<option value="default">default（默认）</option>';
                r.data.forEach(function(g) {
                    if (g.name && g.name !== 'default') {
                        var label = g.name;
                        if (g.description) {
                            label += '（' + g.description + '）';
                        }
                        if (g.quota_multiplier && Number(g.quota_multiplier) !== 1) {
                            label += ' [倍率x' + g.quota_multiplier + ']';
                        }
                        html += '<option value="' + g.name + '">' + label + '</option>';
                    }
                });
                $('#groupNameSelect').html(html);
                form.render('select');
            }
            if (callback) callback();
        }).fail(function() {
            if (callback) callback();
        });
    }

    // 供应商默认API地址映射
    var providerApiBase = {
        dashscope: 'https://dashscope.aliyuncs.com/compatible-mode/v1',
        zhipu: 'https://open.bigmodel.cn/api/paas/v1',
        deepseek: 'https://api.deepseek.com/v1',
        yi: 'https://api.lingyiwanwu.com/v1',
        groq: 'https://api.groq.com/openai/v1',
        together: 'https://api.together.xyz/v1',
        openrouter: 'https://openrouter.ai/api/v1',
        cline: 'https://api.cline.bot/api/v1',
        gemini: 'https://generativelanguage.googleapis.com/v1beta',
        anthropic: 'https://api.anthropic.com/v1',
        custom: ''
    };

    // 供应商对应的默认上游协议
    var providerProtocolMap = {
        dashscope: 'openai_compatible',
        zhipu: 'openai_compatible',
        deepseek: 'openai_compatible',
        yi: 'openai_compatible',
        groq: 'openai_compatible',
        together: 'openai_compatible',
        openrouter: 'openai_compatible',
        gemini: 'gemini',
        anthropic: 'anthropic',
        custom: ''
    };

    // 上游协议对应的鉴权方式和高级配置
    var protocolAuthMap = {
        '': { auth_type: 'bearer', auth_config: '' },
        openai_compatible: { auth_type: 'bearer', auth_config: '' },
        gemini: { auth_type: 'query_key', auth_config: '{"key_name":"key"}' },
        anthropic: { auth_type: 'header_key', auth_config: '{"key_name":"x-api-key"}' }
    };

    // 根据上游协议自动设置鉴权方式和配置
    function applyProtocolAuth(protocol) {
        var cfg = protocolAuthMap[protocol] || protocolAuthMap[''];
        $('select[name="auth_type"]').val(cfg.auth_type);
        $('textarea[name="auth_config"]').val(cfg.auth_config);
        form.render('select');
    }

    // 供应商切换时自动填充API地址和上游协议
    form.on('select(providerChange)', function(data) {
        var baseUrl = providerApiBase[data.value] || '';
        if (baseUrl && !$('#apiBaseInput').val()) {
            $('#apiBaseInput').val(baseUrl);
        }
        var protocol = providerProtocolMap[data.value] || '';
        $('#upstreamProtocolSelect').val(protocol);
        applyProtocolAuth(protocol);
        form.render('select');
    });

    // 上游协议切换时自动设置鉴权方式
    form.on('select(protocolChange)', function(data) {
        applyProtocolAuth(data.value);
    });

    // 高级配置折叠切换
    $('#advToggle').on('click', function() {
        var $toggle = $(this);
        var $section = $('#advSection');
        if ($toggle.hasClass('expanded')) {
            $toggle.removeClass('expanded');
            $section.slideUp(200);
        } else {
            $toggle.addClass('expanded');
            $section.slideDown(200);
        }
    });

    // 编辑模式：先加载分组下拉框，再加载数据回显
    // 复制模式：加载数据但作为新增提交，名称自动加后缀，密钥明文回显
    if (editId || copyFromId) {
        var loadId = editId || copyFromId;
        loadGroups(function() {
            $.get('/admin/cmspro/aiproxy/api/channels/' + loadId, function(r) {
                if (r.code === 0 && r.data) {
                    var d = r.data;
                    // 复制模式：清空 id，名称加后缀
                    if (copyFromId) {
                        d.id = null;
                        d.name = (d.name || '') + '_copy';
                    }
                    form.val('channelForm', d);

                    // 回显JSON字段为字符串
                    ['auth_config', 'headers_config', 'endpoint_config', 'protocol_config', 'discover_models_config'].forEach(function(field) {
                        if (d[field]) {
                            var val = typeof d[field] === 'string' ? d[field] : JSON.stringify(d[field]);
                            $('textarea[name="' + field + '"]').val(val);
                        }
                    });

                    // 编辑时已有高级配置值则自动展开
                    var hasAdvConfig = ['auth_config', 'headers_config', 'endpoint_config', 'protocol_config', 'discover_models_config'].some(function(f) {
                        return d[f] && (typeof d[f] === 'string' ? d[f].trim() : Object.keys(d[f]).length > 0);
                    });
                    if (hasAdvConfig) {
                        $('#advToggle').addClass('expanded');
                        $('#advSection').show();
                    }

                    // 编辑时密钥字段提示
                    if (editId) {
                        $('#apiKeyInput').attr('placeholder', '留空则不修改');
                    }

                    // 多Key模式编辑回显
                    if (d.is_multi_key) {
                        $('#singleKeySection').hide();
                        $('#multiKeySection').show();
                        $('#multiKeyModeSection').show();
                        if (d.keys && d.keys.length) {
                            d.keys.forEach(function(k) {
                                // 兼容旧数据：keys 元素可能是字符串或 {key, remark}
                                var keyVal = typeof k === 'string' ? k : (k.key || '');
                                var remarkVal = typeof k === 'string' ? '' : (k.remark || '');
                                addKeyRow(keyVal, remarkVal);
                            });
                        } else {
                            addKeyRow();
                        }
                    }
                    form.render();
                } else {
                    layer.msg(r.message || '加载数据失败', {icon:2});
                }
            });
        });
    } else {
        // 新增模式：加载分组下拉框
        loadGroups();
    }

    // 多Key模式：创建密钥行
    function createKeyRow(keyValue, remark) {
        return $('<div class="multi-key-row" style="display:flex;gap:8px;margin-bottom:8px;align-items:center;">' +
            '<input type="text" class="layui-input key-input" placeholder="API密钥" style="flex:1;" value="' + (keyValue || '') + '">' +
            '<input type="text" class="layui-input remark-input" placeholder="备注" style="flex:1;" value="' + (remark || '') + '">' +
            '<button type="button" class="layui-btn layui-btn-sm btn-add-key-row"><i class="fa fa-plus"></i></button>' +
            '<button type="button" class="layui-btn layui-btn-danger layui-btn-sm btn-remove-key-row"><i class="fa fa-trash"></i></button>' +
            '</div>');
    }

    // 多Key模式：绑定密钥行事件（+ 在当前行下方新增，删除移除当前行）
    function bindKeyRowEvents($row) {
        $row.find('.btn-add-key-row').on('click', function() {
            var $newRow = createKeyRow();
            bindKeyRowEvents($newRow);
            $row.after($newRow);
        });
        $row.find('.btn-remove-key-row').on('click', function() {
            $row.remove();
        });
    }

    // 多Key模式：追加密钥行
    function addKeyRow(keyValue, remark) {
        var $row = createKeyRow(keyValue, remark);
        bindKeyRowEvents($row);
        $('#multiKeyRows').append($row);
    }

    // 收集多Key模式的密钥列表（含备注）
    function collectMultiKeys() {
        var keys = [];
        $('#multiKeyRows .multi-key-row').each(function() {
            var key = $(this).find('.key-input').val();
            var remark = $(this).find('.remark-input').val();
            if (key && key.trim() !== '') {
                keys.push({ key: key.trim(), remark: (remark || '').trim() });
            }
        });
        return keys;
    }

    // 增加密钥按钮
    $('#btnAddKeyRow').on('click', function() {
        addKeyRow();
    });

    // 多Key模式切换
    form.on('switch(multiKeySwitch)', function(obj) {
        var isMulti = obj.elem.checked;
        $('#singleKeySection').toggle(!isMulti);
        $('#multiKeySection').toggle(isMulti);
        $('#multiKeyModeSection').toggle(isMulti);
        if (isMulti && $('#multiKeyRows .multi-key-row').length === 0) {
            addKeyRow();
        }
        form.render('select');
    });

    /**
     * 复制源渠道的额度配置到新渠道
     * 获取源渠道额度列表，逐一创建到新渠道（已使用量归零，仅复制配置）
     * @param {number} sourceChannelId 源渠道ID
     * @param {number} newChannelId 新渠道ID
     * @param {function} callback 完成回调 callback(success, message)
     */
    function copyChannelQuotas(sourceChannelId, newChannelId, callback) {
        $.get('/admin/cmspro/aiproxy/api/quotas', { channel_id: sourceChannelId, per_page: 200 }, function(res) {
            if (res.code !== 0 || !res.data || !res.data.items) {
                callback(false, res.message || '获取源渠道额度失败');
                return;
            }
            var items = res.data.items;
            if (!items.length) {
                // 源渠道无额度配置，无需复制
                callback(true, '');
                return;
            }
            var done = 0, success = 0, errors = [];
            items.forEach(function(item) {
                // 仅复制额度配置，已使用量归零
                var payload = {
                    channel_id: newChannelId,
                    model: item.model || '',
                    quota_type: item.quota_type,
                    quota_limit: item.quota_limit,
                    quota_used: 0,
                    reset_type: item.reset_type,
                    window_minutes: item.window_minutes,
                    reset_hour: item.reset_hour,
                    reset_day: item.reset_day,
                    period_days: item.period_days
                };
                $.ajax({
                    url: '/admin/cmspro/aiproxy/api/quotas',
                    type: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify(payload),
                    success: function(r) {
                        done++;
                        if (r.code === 0) { success++; }
                        else { errors.push(item.model + ': ' + (r.message || '失败')); }
                        if (done === items.length) {
                            callback(errors.length === 0, errors.length ? (success + '/' + items.length + '成功，' + errors.join('; ')) : '');
                        }
                    },
                    error: function() {
                        done++;
                        errors.push(item.model + ': 请求失败');
                        if (done === items.length) {
                            callback(false, success + '/' + items.length + '成功，' + errors.join('; '));
                        }
                    }
                });
            });
        }, 'json').fail(function() {
            callback(false, '请求源渠道额度失败');
        });
    }

    form.on('submit(submitForm)', function(d) {
        var url = editId ? '/admin/cmspro/aiproxy/api/channels/' + editId : '/admin/cmspro/aiproxy/api/channels';
        var method = editId ? 'PUT' : 'POST';

        var payload = {
            name: d.field.name,
            provider: d.field.provider,
            upstream_protocol: d.field.upstream_protocol || '',
            api_base: d.field.api_base,
            is_multi_key: d.field.is_multi_key ? 1 : 0,
            multi_key_mode: d.field.multi_key_mode || 'polling',
            api_key: d.field.is_multi_key ? '' : d.field.api_key,
            keys: d.field.is_multi_key ? collectMultiKeys() : null,
            auth_type: d.field.auth_type,
            auth_config: d.field.auth_config ? JSON.parse(d.field.auth_config) : null,
            headers_config: d.field.headers_config ? JSON.parse(d.field.headers_config) : null,
            endpoint_config: d.field.endpoint_config ? JSON.parse(d.field.endpoint_config) : null,
            protocol_config: d.field.protocol_config ? JSON.parse(d.field.protocol_config) : null,
            discover_models_config: d.field.discover_models_config ? JSON.parse(d.field.discover_models_config) : null,
            group_name: d.field.group_name || 'default',
            tag: d.field.tag || '',
            remark: d.field.remark || '',
            priority: d.field.priority,
            timeout: d.field.timeout,
            max_retries: d.field.max_retries,
            status: d.field.status ? 1 : 0
        };

        $.ajax({
            url: url,
            type: method,
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function(r) {
                if (r.code === 0) {
                    // 后端降级：用户尝试启用未绑定模型的渠道时被自动降级为「未配置模型」状态，提示用户后关闭弹窗
                    if (r.data && r.data.status == 2) {
                        layer.msg(r.message || '该渠道未绑定模型，已自动降级为「未配置模型」状态', {icon:2}, function() {
                            var parentIndex = parent.layer.getFrameIndex(window.name);
                            parent.layer.close(parentIndex);
                            parent.layui.table.reload('channel-table');
                        });
                    } else {
                        // 复制渠道且用户选择复制额度：提交成功后复制源渠道额度配置到新渠道
                        if (copyFromId && copyQuotas && r.data && r.data.id) {
                            copyChannelQuotas(copyFromId, r.data.id, function(ok, msg) {
                                var tip = ok ? '保存成功，额度已复制' : ('保存成功，额度复制失败：' + (msg || ''));
                                layer.msg(tip, {icon: ok ? 1 : 2, time: ok ? 2000 : 5000}, function() {
                                    var parentIndex = parent.layer.getFrameIndex(window.name);
                                    parent.layer.close(parentIndex);
                                    parent.layui.table.reload('channel-table');
                                });
                            });
                        } else {
                            layer.msg('保存成功', {icon:1}, function() {
                                var parentIndex = parent.layer.getFrameIndex(window.name);
                                parent.layer.close(parentIndex);
                                parent.layui.table.reload('channel-table');
                            });
                        }
                    }
                } else {
                    layer.msg(r.message || '保存失败', {icon:2});
                }
            },
            error: function() { layer.msg('请求失败', {icon:2}); }
        });
        return false;
    });
});
</script>
</body>
</html>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>渠道编辑</title>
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
        /* 高级配置折叠 */
        .adv-toggle { cursor: pointer; color: #1e9fff; font-size: 14px; user-select: none; padding: 8px 0; display: inline-block; }
        .adv-toggle:hover { color: #108ee9; }
        .adv-toggle .arrow { display: inline-block; transition: transform 0.2s; margin-right: 4px; font-size: 12px; }
        .adv-toggle.expanded .arrow { transform: rotate(90deg); }
        .adv-section { display: none; border-left: 3px solid #e6e6e6; margin-left: 8px; padding-left: 16px; margin-bottom: 10px; }
    </style>
</head>
<body>
<form class="layui-form" lay-filter="channelForm">
    <input type="hidden" name="id" id="channelId">
    <div class="layui-row">
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>名称<i class="layui-icon layui-icon-tips field-tips" data-tips="渠道展示名称，用于后台列表与映射选择，建议体现供应商与用途"></i></label>
            <div class="layui-input-block">
                <input type="text" name="name" lay-verify="required" placeholder="请输入渠道名称" class="layui-input" autocomplete="off" style="width:400px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>供应商<i class="layui-icon layui-icon-tips field-tips" data-tips="选择上游服务商后会自动填充默认 API 地址与上游协议，可再手工修改"></i></label>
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
            <label class="layui-form-label">上游协议<i class="layui-icon layui-icon-tips field-tips" data-tips="不选则根据供应商自动判断；选定后会按协议自动设置鉴权方式与鉴权配置"></i></label>
            <div class="layui-input-block">
                <select name="upstream_protocol" id="upstreamProtocolSelect" lay-filter="protocolChange">
                    <option value="">跟随供应商</option>
                    <option value="openai_compatible">OpenAI Compatible</option>
                    <option value="gemini">Gemini</option>
                    <option value="anthropic">Anthropic</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">分组<i class="layui-icon layui-icon-tips field-tips" data-tips="渠道所属分组，影响配额倍率与路由范围；分组倍率会显示在下拉选项后"></i></label>
            <div class="layui-input-block">
                <select name="group_name" id="groupNameSelect" lay-filter="groupChange">
                    <option value="default">default（默认）</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">标签<i class="layui-icon layui-icon-tips field-tips" data-tips="自由填写的分类标签，用于列表批量筛选与批量管理"></i></label>
            <div class="layui-input-block">
                <input type="text" name="tag" placeholder="标签（用于批量管理）" class="layui-input" autocomplete="off" style="width:300px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label"><span class="required-mark">*</span>API地址<i class="layui-icon layui-icon-tips field-tips" data-tips="上游接口基址，如 https://api.openai.com/v1；代理会在此地址后拼接待调用的端点"></i></label>
            <div class="layui-input-block">
                <input type="text" name="api_base" id="apiBaseInput" lay-verify="required" placeholder="请输入API地址" class="layui-input" autocomplete="off" style="width:560px;">
            </div>
        </div>
        <div id="singleKeySection">
            <div class="layui-form-item">
                <label class="layui-form-label">API密钥<i class="layui-icon layui-icon-tips field-tips" data-tips="上游供应商的密钥；编辑已有渠道时留空表示不修改原密钥"></i></label>
                <div class="layui-input-block">
                    <input type="text" name="api_key" id="apiKeyInput" placeholder="请输入API密钥" class="layui-input" autocomplete="off" style="width:560px;">
                </div>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">多Key<i class="layui-icon layui-icon-tips field-tips" data-tips="开启后该渠道维护一组密钥，请求时按策略分配，单Key失效不会影响整个渠道"></i></label>
            <div class="layui-input-block" id="multiKeySwitchSection">
                <input type="checkbox" name="is_multi_key" lay-skin="switch" lay-text="开启|关闭" value="1" lay-filter="multiKeySwitch">
            </div>
        </div>
        <div class="layui-form-item" id="multiKeySection" style="display:none;">
            <label class="layui-form-label">密钥列表<i class="layui-icon layui-icon-tips field-tips" data-tips="每个密钥可填备注便于区分；系统按选择的策略轮询或随机使用，失败密钥会被临时停用"></i></label>
            <div class="layui-input-block">
                <div id="multiKeyRows"></div>
                <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnAddKeyRow"><i class="fa fa-plus"></i> 增加密钥</button>
            </div>
        </div>
        <div class="layui-form-item" id="multiKeyModeSection" style="display:none;">
            <label class="layui-form-label">Key策略<i class="layui-icon layui-icon-tips field-tips" data-tips="轮询按顺序循环使用密钥；随机每次随机挑选，适合上游按密钥独立限流的场景"></i></label>
            <div class="layui-input-block">
                <select name="multi_key_mode" id="multiKeyModeSelect">
                    <option value="polling">轮询（按顺序循环）</option>
                    <option value="random">随机</option>
                </select>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">鉴权方式<i class="layui-icon layui-icon-tips field-tips" data-tips="Bearer Token 走 Authorization 头；Query参数拼在 URL；自定义Header 写入指定请求头。切换上游协议时会自动带出默认值"></i></label>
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
                <label class="layui-form-label">鉴权配置<i class="layui-icon layui-icon-tips field-tips" data-tips="JSON 配置：query_key 时填参数名，header_key 时填 Header 名，如 {&quot;key_name&quot;:&quot;x-api-key&quot;}"></i></label>
                <div class="layui-input-block">
                    <textarea name="auth_config" placeholder='JSON配置，如 {"key_name":"x-api-key"}' class="layui-textarea" rows="2" style="max-width:560px;"></textarea>
                </div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">自定义头<i class="layui-icon layui-icon-tips field-tips" data-tips="附加到上游请求的额外 Header，JSON 格式，如 {&quot;X-Org-Id&quot;:&quot;org123&quot;}"></i></label>
                <div class="layui-input-block">
                    <textarea name="headers_config" placeholder='JSON配置，如 {"X-Org-Id":"org123"}' class="layui-textarea" rows="2" style="max-width:560px;"></textarea>
                </div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">端点配置<i class="layui-icon layui-icon-tips field-tips" data-tips="自定义各能力对应的上游路径，JSON 格式，如 {&quot;chat&quot;:&quot;/chat/completions&quot;,&quot;models&quot;:&quot;/models&quot;}"></i></label>
                <div class="layui-input-block">
                    <textarea name="endpoint_config" placeholder='JSON配置，如 {"chat":"/chat/completions","models":"/models"}' class="layui-textarea" rows="2" style="max-width:560px;"></textarea>
                </div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">协议配置<i class="layui-icon layui-icon-tips field-tips" data-tips="上游协议的特有参数，JSON 格式；一般留空使用协议默认值"></i></label>
                <div class="layui-input-block">
                    <textarea name="protocol_config" placeholder="JSON配置，协议特有参数" class="layui-textarea" rows="2" style="max-width:560px;"></textarea>
                </div>
            </div>
            <div class="layui-form-item">
                <label class="layui-form-label">模型发现<i class="layui-icon layui-icon-tips field-tips" data-tips="配置如何从上游拉取模型列表，JSON 格式，如 {&quot;path&quot;:&quot;/models&quot;,&quot;field&quot;:&quot;data[].id&quot;}；留空使用默认方式"></i></label>
                <div class="layui-input-block">
                    <textarea name="discover_models_config" placeholder='JSON配置，如 {"path":"/models","field":"data[].id"}' class="layui-textarea" rows="2" style="max-width:560px;"></textarea>
                </div>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">备注<i class="layui-icon layui-icon-tips field-tips" data-tips="渠道备注信息，仅后台展示，可记录额度到期时间等"></i></label>
            <div class="layui-input-block">
                <textarea name="remark" placeholder="渠道备注信息" class="layui-textarea" rows="2" style="max-width:560px;"></textarea>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">优先级<i class="layui-icon layui-icon-tips field-tips" data-tips="数值越大越优先调度；动态优先级开启后会围绕该值基线自动升降"></i></label>
            <div class="layui-input-block">
                <input type="number" name="priority" value="0" class="layui-input" style="width:150px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">超时<i class="layui-icon layui-icon-tips field-tips" data-tips="单位：秒。单次上游请求的超时时间，流式请求按首字节与空闲超时计算"></i></label>
            <div class="layui-input-block">
                <input type="number" name="timeout" value="60" class="layui-input" style="width:150px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">最大重试<i class="layui-icon layui-icon-tips field-tips" data-tips="该渠道内单请求的最大重试次数，与全局「最大尝试数」共同约束重试总量"></i></label>
            <div class="layui-input-block">
                <input type="number" name="max_retries" value="1" class="layui-input" style="width:150px;">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">状态<i class="layui-icon layui-icon-tips field-tips" data-tips="启用后参与调度；未绑定模型的渠道启用时会被自动降级为「未配置模型」"></i></label>
            <div class="layui-input-block">
                <input type="checkbox" name="status" lay-skin="switch" lay-text="启用|禁用" value="1" checked>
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
layui.use(['form', 'layer', 'jquery'], function() {
    var form = layui.form,
        layer = layui.layer,
        $ = layui.jquery;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    // 字段说明：表单名称右侧问号图标悬停展示 tips
    $(document).on('mouseenter', '.field-tips', function() {
        var $icon = $(this);
        if (!$icon.attr('data-tips')) { return; }
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    }).on('mouseleave', '.field-tips', function() {
        layer.closeAll('tips');
    });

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

<?php

namespace App\Apps\CmsproAiproxy\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class Channel extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    // 渠道状态：0=禁用 1=启用 2=未配置模型(自动停用，避免空渠道被启用) 3=停用(用户决策，持久退出调度)
    public const STATUS_DISABLED = 0;
    public const STATUS_ENABLED = 1;
    public const STATUS_NO_MODELS = 2;
    public const STATUS_STOPPED = 3;

    protected $table = 'app_cmspro_aiproxy_channels';

    protected $fillable = [
        'name', 'provider', 'upstream_protocol', 'api_base', 'api_key',
        'auth_type', 'auth_config', 'headers_config',
        'endpoint_config', 'protocol_config', 'discover_models_config',
        'remark', 'models', 'priority', 'base_priority', 'weight', 'status', 'max_retries', 'timeout',
        'group_name', 'tag', 'auto_ban', 'response_time',
        'balance', 'balance_updated_time', 'used_quota',
        'model_mapping', 'status_code_mapping',
        'is_multi_key', 'multi_key_mode', 'multi_key_polling_index',
        'circuit_state', 'consecutive_failures',
        'last_failure_time', 'last_success_time',
        'rate_limited_until', 'disabled_source',
    ];

    protected $casts = [
        'models' => 'array',
        'auth_config' => 'array',
        'headers_config' => 'array',
        'endpoint_config' => 'array',
        'protocol_config' => 'array',
        'discover_models_config' => 'array',
        'priority' => 'integer',
        'base_priority' => 'integer',
        'weight' => 'integer',
        'status' => 'integer',
        'max_retries' => 'integer',
        'timeout' => 'integer',
        'auto_ban' => 'boolean',
        'response_time' => 'integer',
        'balance' => 'float',
        'used_quota' => 'integer',
        'is_multi_key' => 'boolean',
        'multi_key_polling_index' => 'integer',
        'circuit_state' => 'integer',
        'consecutive_failures' => 'integer',
        'last_failure_time' => 'datetime:Y-m-d H:i:s',
        'last_success_time' => 'datetime:Y-m-d H:i:s',
        'rate_limited_until' => 'datetime:Y-m-d H:i:s',
        'balance_updated_time' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    protected $attributes = [
        'models' => '[]',
    ];

    // API密钥加密存储
    public function setApiKeyAttribute($value): void
    {
        if (!empty($value)) {
            $this->attributes['api_key'] = Crypt::encryptString($value);
        }
    }

    // API密钥解密读取
    public function getApiKeyAttribute($value): string
    {
        if (empty($value)) {
            return '';
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            return $value;
        }
    }

    // 获取脱敏后的API密钥（列表展示用）
    public function getApiKeyMaskedAttribute(): string
    {
        $key = $this->api_key;
        if (empty($key) || strlen($key) < 8) {
            return '****';
        }
        return substr($key, 0, 4) . '****' . substr($key, -4);
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(ModelMapping::class, 'channel_id');
    }

    public function quotas(): HasMany
    {
        return $this->hasMany(Quota::class, 'channel_id');
    }

    public function channelKeys(): HasMany
    {
        return $this->hasMany(ChannelKey::class, 'channel_id');
    }
}

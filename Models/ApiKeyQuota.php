<?php

namespace App\Apps\CmsproAiproxy\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiKeyQuota extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aiproxy_api_key_quotas';

    protected $fillable = [
        'api_key_id', 'quota_type', 'quota_limit', 'quota_used',
        'quota_remaining', 'reset_type', 'window_minutes', 'reset_hour',
        'reset_day', 'period_days',
    ];

    protected $casts = [
        'quota_limit' => 'integer',
        'quota_used' => 'integer',
        'quota_remaining' => 'integer',
        'window_minutes' => 'integer',
        'reset_hour' => 'integer',
        'reset_day' => 'integer',
        'period_days' => 'integer',
        'reset_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }
}

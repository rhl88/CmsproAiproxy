<?php

namespace App\Apps\CmsproAiproxy\Models;

use App\Models\BaseModel;

class Log extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = null;

    protected $table = 'app_cmspro_aiproxy_logs';

    protected $fillable = [
        'request_id', 'channel_id', 'channel_name', 'api_key_id', 'key_index', 'model', 'model_type',
        'actual_model', 'is_stream', 'prompt_tokens', 'completion_tokens',
        'total_tokens', 'duration_ms', 'status', 'error_message', 'client_ip',
        'http_status', 'error_type', 'fallback_reason', 'attempt_no',
    ];

    protected $casts = [
        'is_stream' => 'integer',
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'total_tokens' => 'integer',
        'duration_ms' => 'integer',
        'status' => 'integer',
        'key_index' => 'integer',
        'http_status' => 'integer',
        'attempt_no' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function apiKey(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }
}

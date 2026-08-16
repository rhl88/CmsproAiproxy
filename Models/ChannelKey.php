<?php

namespace App\Apps\CmsproAiproxy\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChannelKey extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aiproxy_channel_keys';

    protected $fillable = [
        'channel_id', 'key_index', 'key_value', 'remark', 'status',
        'disabled_reason', 'disabled_time', 'disabled_until', 'last_used_at',
    ];

    protected $casts = [
        'key_index' => 'integer',
        'status' => 'integer',
        'disabled_time' => 'datetime:Y-m-d H:i:s',
        'disabled_until' => 'datetime:Y-m-d H:i:s',
        'last_used_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }
}

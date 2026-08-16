<?php

namespace App\Apps\CmsproAiproxy\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ability extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aiproxy_abilities';

    protected $fillable = [
        'group_name', 'model', 'channel_id', 'enabled',
        'priority', 'weight', 'tag',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'priority' => 'integer',
        'weight' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }
}

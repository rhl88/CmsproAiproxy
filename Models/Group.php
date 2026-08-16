<?php

namespace App\Apps\CmsproAiproxy\Models;

use App\Models\BaseModel;

class Group extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aiproxy_groups';

    protected $fillable = [
        'name', 'description', 'quota_multiplier', 'status',
    ];

    protected $casts = [
        'quota_multiplier' => 'float',
        'status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}

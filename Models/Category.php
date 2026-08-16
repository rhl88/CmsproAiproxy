<?php

namespace App\Apps\CmsproAiproxy\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aiproxy_categories';

    /** 合法的模型类型值 */
    public const MODEL_TYPES = ['text', 'vision', 'video', 'audio', 'multimodal'];

    protected $fillable = [
        'name', 'alias', 'model_type', 'category_group_id', 'description', 'sort', 'status',
    ];

    protected $casts = [
        'sort' => 'integer',
        'status' => 'integer',
        'category_group_id' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function mappings(): HasMany
    {
        return $this->hasMany(ModelMapping::class, 'category_id');
    }

    public function categoryGroup(): BelongsTo
    {
        return $this->belongsTo(CategoryGroup::class, 'category_group_id');
    }

    public static function isValidModelType(?string $type): bool
    {
        return in_array($type, self::MODEL_TYPES, true);
    }
}

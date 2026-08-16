<?php

namespace App\Apps\CmsproAiproxy\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelMapping extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aiproxy_model_mappings';

    protected $fillable = [
        'category_id', 'channel_id', 'actual_model', 'client_model',
        'capabilities', 'parameter_rules', 'model_aliases',
        'priority', 'status',
    ];

    protected $casts = [
        'capabilities' => 'array',
        'parameter_rules' => 'array',
        'model_aliases' => 'array',
        'priority' => 'integer',
        'status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    /**
     * 上下文长度（输入+输出总 token 上限）
     * 来源：parameter_rules.context_length
     * 用于在渠道/映射管理时直观看到模型上限，避免会话过大触发 finish_reason=length
     */
    public function getContextLengthAttribute(): ?int
    {
        $rules = $this->parameter_rules ?? [];
        $value = $rules['context_length'] ?? null;
        return $value !== null ? (int) $value : null;
    }

    /**
     * 最大输出 tokens（单次响应上限）
     * 来源：parameter_rules.max_output_tokens
     * ProxyService 会用此值限制客户端 max_tokens，避免上游强制截断
     */
    public function getMaxOutputTokensAttribute(): ?int
    {
        $rules = $this->parameter_rules ?? [];
        $value = $rules['max_output_tokens'] ?? null;
        return $value !== null ? (int) $value : null;
    }
}

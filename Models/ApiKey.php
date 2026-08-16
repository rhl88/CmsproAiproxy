<?php

namespace App\Apps\CmsproAiproxy\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class ApiKey extends BaseModel
{
    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $table = 'app_cmspro_aiproxy_api_keys';

    protected $fillable = [
        'user_id', 'name', 'key', 'secret_hash', 'allowed_categories', 'status', 'expires_at', 'group_name',
    ];

    protected $casts = [
        'allowed_categories' => 'array',
        'status' => 'integer',
        'expires_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    // 密钥加密存储
    public function setKeyAttribute($value): void
    {
        if (!empty($value)) {
            $this->attributes['key'] = Crypt::encryptString($value);
        }
    }

    // 密钥解密读取
    public function getKeyAttribute($value): string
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

    // 获取脱敏后的密钥（列表展示用）
    public function getKeyMaskedAttribute(): string
    {
        $key = $this->key;
        if (empty($key) || strlen($key) < 8) {
            return '****';
        }
        return substr($key, 0, 8) . '****' . substr($key, -4);
    }

    /**
     * 是否允许所有分类
     */
    public function isAllCategoriesAllowed(): bool
    {
        return empty($this->allowed_categories);
    }

    /**
     * 检查是否允许访问指定分类ID
     */
    public function isCategoryAllowed(int $categoryId): bool
    {
        if ($this->isAllCategoriesAllowed()) {
            return true;
        }
        return in_array($categoryId, $this->allowed_categories ?? []);
    }

    /**
     * 检查密钥是否有效（启用且未过期）
     */
    public function isActive(): bool
    {
        if ($this->status !== 1) {
            return false;
        }
        if ($this->expires_at && now()->isAfter($this->expires_at)) {
            return false;
        }
        return true;
    }

    public function quotas(): HasMany
    {
        return $this->hasMany(ApiKeyQuota::class, 'api_key_id');
    }
}

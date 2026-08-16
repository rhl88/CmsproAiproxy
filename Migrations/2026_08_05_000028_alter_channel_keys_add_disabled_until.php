<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为渠道密钥表新增 disabled_until 字段
 *
 * 记录自动恢复时间点：
 * - 429 rate_limit（速率限制）→ disabled_until = now + 60秒
 * - 429 quota_exceeded / 402（额度耗尽）→ disabled_until = now + 24小时
 * - 401/403（鉴权失败）→ disabled_until = null（永久禁用，需人工恢复）
 * - 查询时自动激活已到期的 Key（lazy 恢复，无需单独定时任务）
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_channel_keys')) {
            return;
        }

        if (!Schema::hasColumn('app_cmspro_aiproxy_channel_keys', 'disabled_until')) {
            Schema::table('app_cmspro_aiproxy_channel_keys', function (Blueprint $table) {
                $table->datetime('disabled_until')->nullable()->comment('自动恢复时间点（null表示永久禁用，需人工恢复）')->after('disabled_time');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_channel_keys')) {
            return;
        }

        if (Schema::hasColumn('app_cmspro_aiproxy_channel_keys', 'disabled_until')) {
            Schema::table('app_cmspro_aiproxy_channel_keys', function (Blueprint $table) {
                $table->dropColumn('disabled_until');
            });
        }
    }
};

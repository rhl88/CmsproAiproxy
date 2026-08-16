<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为日志表新增 key_index 字段
 *
 * 记录多 Key 渠道调用时实际使用的渠道 Key 索引（从 0 开始）
 * 单 Key 渠道记录为 0；未实际调用上游（如配额不足）记录为 null
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_logs')) {
            return;
        }

        if (!Schema::hasColumn('app_cmspro_aiproxy_logs', 'key_index')) {
            Schema::table('app_cmspro_aiproxy_logs', function (Blueprint $table) {
                $table->integer('key_index')->nullable()->comment('渠道Key索引（多Key渠道记录实际使用的Key序号，单Key渠道记录为0，未调用上游为null）')->after('api_key_id');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_logs')) {
            return;
        }

        if (Schema::hasColumn('app_cmspro_aiproxy_logs', 'key_index')) {
            Schema::table('app_cmspro_aiproxy_logs', function (Blueprint $table) {
                $table->dropColumn('key_index');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为渠道密钥表新增 remark 字段
 *
 * 多Key模式下，每个密钥可配置独立备注，便于运维识别密钥用途。
 * 兼容性处理：使用 hasTable/hasColumn 判断，避免重复执行报错。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_channel_keys')) {
            return;
        }

        if (!Schema::hasColumn('app_cmspro_aiproxy_channel_keys', 'remark')) {
            Schema::table('app_cmspro_aiproxy_channel_keys', function (Blueprint $table) {
                $table->string('remark', 255)->nullable()->comment('密钥备注')->after('key_value');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_channel_keys')) {
            return;
        }

        if (Schema::hasColumn('app_cmspro_aiproxy_channel_keys', 'remark')) {
            Schema::table('app_cmspro_aiproxy_channel_keys', function (Blueprint $table) {
                $table->dropColumn('remark');
            });
        }
    }
};

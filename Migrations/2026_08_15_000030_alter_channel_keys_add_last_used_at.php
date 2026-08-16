<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为渠道密钥表新增 last_used_at 字段
 *
 * 记录 Key 最后一次被调度使用的时间点，用于 Key 级最小复用间隔（节流）调度：
 * - 上游供应商通常按 Key 独立限流（如每 Key 每 2000ms 最多 1 次请求）
 * - 轮询/随机调度时优先选择"距上次使用已超过最小间隔"的 Key
 * - 所有 Key 均处于冷却期时，等待最早使用的 Key 冷却完毕，避免盲目请求触发 429
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_channel_keys')) {
            return;
        }

        if (!Schema::hasColumn('app_cmspro_aiproxy_channel_keys', 'last_used_at')) {
            Schema::table('app_cmspro_aiproxy_channel_keys', function (Blueprint $table) {
                $table->datetime('last_used_at')->nullable()->comment('最后调度使用时间，用于Key级最小复用间隔节流')->after('disabled_until');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_channel_keys')) {
            return;
        }

        if (Schema::hasColumn('app_cmspro_aiproxy_channel_keys', 'last_used_at')) {
            Schema::table('app_cmspro_aiproxy_channel_keys', function (Blueprint $table) {
                $table->dropColumn('last_used_at');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 渠道级限流冷却字段
 *
 * 上游对渠道的 429 rate_limit 是"渠道级共享限流"（同一渠道所有 Key 同时被限），
 * 逐个切换 Key 重试只会制造海量无效 429 请求。新增该字段标记渠道级限流冷却期，
 * 冷却期内跳过该渠道（不再发起请求），冷却结束后自动恢复。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'rate_limited_until')) {
            Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
                $table->dateTime('rate_limited_until')->nullable()->comment('渠道限流冷却截止时间')->after('last_success_time');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_cmspro_aiproxy_channels', 'rate_limited_until')) {
            Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
                $table->dropColumn('rate_limited_until');
            });
        }
    }
};
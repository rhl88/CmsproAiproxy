<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_quotas', function (Blueprint $table) {
            // 重置类型：rolling_window / daily / monthly / periodic
            $table->string('reset_type', 30)->default('daily')->comment('重置类型')->after('quota_remaining');
            // 滚动窗口：窗口分钟数
            $table->integer('window_minutes')->nullable()->comment('滚动窗口分钟数')->after('reset_type');
            // 日重置：UTC小时点 (0-23)
            $table->integer('reset_hour')->nullable()->comment('日/月重置的小时(UTC)')->after('window_minutes');
            // 月重置：每月几号 (1-31)
            $table->integer('reset_day')->nullable()->comment('月重置的日期(1-31)')->after('reset_hour');
            // 周期滚动：天数
            $table->integer('period_days')->nullable()->comment('周期滚动天数')->after('reset_day');
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_quotas', function (Blueprint $table) {
            $table->dropColumn(['reset_type', 'window_minutes', 'reset_hour', 'reset_day', 'period_days']);
        });
    }
};

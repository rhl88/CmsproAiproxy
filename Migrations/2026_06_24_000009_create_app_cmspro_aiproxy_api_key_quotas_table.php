<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_cmspro_aiproxy_api_key_quotas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('api_key_id')->comment('关联密钥ID');
            $table->string('quota_type', 30)->comment('额度类型：tokens/requests/rpm');
            $table->unsignedBigInteger('quota_limit')->default(0)->comment('额度上限');
            $table->unsignedBigInteger('quota_used')->default(0)->comment('已用额度');
            $table->unsignedBigInteger('quota_remaining')->default(0)->comment('剩余额度');
            $table->string('reset_type', 30)->default('daily')->comment('重置类型');
            $table->unsignedInteger('window_minutes')->nullable()->comment('滚动窗口分钟数');
            $table->unsignedInteger('reset_hour')->nullable()->comment('日/月重置小时(UTC)');
            $table->unsignedInteger('reset_day')->nullable()->comment('月重置日期(1-31)');
            $table->unsignedInteger('period_days')->nullable()->comment('周期天数');
            $table->timestamp('reset_at')->nullable()->comment('额度重置时间');
            $table->timestamp('create_time')->nullable()->useCurrent();
            $table->timestamp('update_time')->nullable()->useCurrentOnUpdate();

            $table->index('api_key_id', 'idx_api_key_id');
            $table->index('quota_type', 'idx_quota_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_api_key_quotas');
    }
};

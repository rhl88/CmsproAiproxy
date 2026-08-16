<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aiproxy_quotas')) {
            return;
        }

        Schema::create('app_cmspro_aiproxy_quotas', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('channel_id')->comment('关联渠道ID');
            $table->string('quota_type', 30)->comment('额度类型：tokens/requests/rpm');
            $table->unsignedBigInteger('quota_limit')->comment('额度上限');
            $table->unsignedBigInteger('quota_used')->default(0)->comment('已用额度');
            $table->unsignedBigInteger('quota_remaining')->comment('剩余额度');
            $table->timestamp('reset_at')->nullable()->comment('额度重置时间');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('channel_id', 'idx_channel_id');
            $table->index('quota_type', 'idx_quota_type');
        });

        // 表注释仅 MySQL 支持，sqlite 等驱动跳过
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aiproxy_quotas` COMMENT 'AI代理渠道额度表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_quotas');
    }
};

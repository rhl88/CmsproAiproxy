<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aiproxy_logs')) {
            return;
        }

        Schema::create('app_cmspro_aiproxy_logs', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('request_id', 36)->comment('请求唯一ID');
            $table->unsignedBigInteger('channel_id')->nullable()->comment('关联渠道ID');
            $table->string('channel_name', 100)->nullable()->comment('渠道名称冗余');
            $table->string('model', 100)->comment('请求的模型名');
            $table->string('model_type', 30)->nullable()->comment('模型类型');
            $table->string('actual_model', 100)->nullable()->comment('实际调用的模型名');
            $table->unsignedTinyInteger('is_stream')->default(0)->comment('是否流式：0否1是');
            $table->unsignedInteger('prompt_tokens')->nullable()->comment('输入Token数');
            $table->unsignedInteger('completion_tokens')->nullable()->comment('输出Token数');
            $table->unsignedInteger('total_tokens')->nullable()->comment('总Token数');
            $table->unsignedInteger('duration_ms')->nullable()->comment('耗时毫秒');
            $table->unsignedTinyInteger('status')->default(0)->comment('0失败1成功2降级成功');
            $table->text('error_message')->nullable()->comment('错误信息');
            $table->string('client_ip', 45)->nullable()->comment('客户端IP');
            $table->timestamp('create_time')->nullable()->comment('创建时间');

            $table->index('request_id', 'idx_request_id');
            $table->index('channel_id', 'idx_channel_id');
            $table->index('model', 'idx_model');
            $table->index('model_type', 'idx_model_type');
            $table->index('status', 'idx_status');
            $table->index('create_time', 'idx_create_time');
        });

        // 表注释仅 MySQL 支持，sqlite 等驱动跳过
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aiproxy_logs` COMMENT 'AI代理调用日志表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_logs');
    }
};

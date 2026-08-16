<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aiproxy_channels')) {
            return;
        }

        Schema::create('app_cmspro_aiproxy_channels', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('渠道名称');
            $table->string('provider', 50)->comment('供应商标识');
            $table->string('api_base', 500)->comment('API基础地址');
            $table->string('api_key', 500)->comment('API密钥加密存储');
            $table->json('models')->comment('支持的模型列表如[{"name":"qwen-turbo","type":"text"}]');
            $table->integer('priority')->default(0)->comment('优先级越小越优先');
            $table->integer('weight')->default(1)->comment('权重预留');
            $table->unsignedTinyInteger('status')->default(1)->comment('0禁用1启用');
            $table->unsignedTinyInteger('max_retries')->default(1)->comment('最大重试次数');
            $table->unsignedInteger('timeout')->default(60)->comment('超时秒');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('provider', 'idx_provider');
            $table->index('status', 'idx_status');
            $table->index('priority', 'idx_priority');
        });

        // 表注释仅 MySQL 支持，sqlite 等驱动跳过
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aiproxy_channels` COMMENT 'AI代理渠道表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_channels');
    }
};

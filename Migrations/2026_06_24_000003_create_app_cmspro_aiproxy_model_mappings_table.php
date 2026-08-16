<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aiproxy_model_mappings')) {
            return;
        }

        Schema::create('app_cmspro_aiproxy_model_mappings', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('category_id')->comment('关联分类ID');
            $table->unsignedBigInteger('channel_id')->comment('关联渠道ID');
            $table->string('actual_model', 100)->comment('实际模型名');
            $table->integer('priority')->default(0)->comment('优先级越小越优先');
            $table->unsignedTinyInteger('status')->default(1)->comment('0禁用1启用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('category_id', 'idx_category_id');
            $table->index('channel_id', 'idx_channel_id');
            $table->index(['category_id', 'priority'], 'idx_category_priority');
        });

        // 表注释仅 MySQL 支持，sqlite 等驱动跳过
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aiproxy_model_mappings` COMMENT 'AI代理模型映射表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_model_mappings');
    }
};

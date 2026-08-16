<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aiproxy_categories')) {
            return;
        }

        Schema::create('app_cmspro_aiproxy_categories', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('分类名称');
            $table->string('alias', 100)->comment('分类别名唯一，调用API时使用');
            $table->string('model_type', 30)->comment('模型类型：text/vision/video/audio/multimodal');
            $table->string('description', 500)->nullable()->comment('分类描述');
            $table->integer('sort')->default(0)->comment('排序');
            $table->unsignedTinyInteger('status')->default(1)->comment('0禁用1启用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique('alias', 'uniq_alias');
            $table->index('model_type', 'idx_model_type');
            $table->index('status', 'idx_status');
        });

        // 表注释仅 MySQL 支持，sqlite 等驱动跳过
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aiproxy_categories` COMMENT 'AI代理模型分类表'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_categories');
    }
};

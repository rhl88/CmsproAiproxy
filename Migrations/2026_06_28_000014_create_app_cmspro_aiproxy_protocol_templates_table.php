<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aiproxy_protocol_templates')) {
            return;
        }

        Schema::create('app_cmspro_aiproxy_protocol_templates', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('模板名称');
            $table->string('code', 50)->unique()->comment('模板标识');
            $table->string('direction', 20)->default('outbound')->comment('方向: inbound / outbound');
            $table->json('config_schema')->nullable()->comment('配置结构定义JSON');
            $table->json('default_config')->nullable()->comment('默认配置JSON');
            $table->unsignedTinyInteger('status')->default(1)->comment('0禁用1启用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('code', 'idx_code');
            $table->index('direction', 'idx_direction');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_protocol_templates');
    }
};

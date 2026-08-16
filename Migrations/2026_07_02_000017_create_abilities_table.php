<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_cmspro_aiproxy_abilities', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('group_name', 64)->default('default')->comment('分组名');
            $table->string('model', 255)->comment('模型名');
            $table->unsignedBigInteger('channel_id')->comment('渠道ID');
            $table->tinyInteger('enabled')->default(1)->comment('是否启用');
            $table->bigInteger('priority')->default(0)->comment('优先级(越大越高)');
            $table->unsignedInteger('weight')->default(0)->comment('权重(同优先级加权随机)');
            $table->string('tag', 128)->nullable()->comment('标签(批量管理用)');
            $table->dateTime('create_time')->useCurrent();
            $table->dateTime('update_time')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['group_name', 'model', 'channel_id'], 'uk_group_model_channel');
            $table->index('channel_id');
            $table->index('priority');
            $table->index('tag');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_abilities');
    }
};

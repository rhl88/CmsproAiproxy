<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_cmspro_aiproxy_channel_keys', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('channel_id')->comment('渠道ID');
            $table->integer('key_index')->comment('Key序号(从0开始)');
            $table->text('key_value')->comment('加密后的API Key');
            $table->tinyInteger('status')->default(1)->comment('状态 1=启用 0=禁用');
            $table->string('disabled_reason', 255)->nullable()->comment('禁用原因');
            $table->dateTime('disabled_time')->nullable()->comment('禁用时间');
            $table->dateTime('create_time')->useCurrent();
            $table->dateTime('update_time')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['channel_id', 'key_index'], 'uk_channel_key_index');
            $table->index('channel_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_channel_keys');
    }
};

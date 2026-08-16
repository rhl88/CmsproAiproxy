<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_aiproxy_discovered_models')) {
            return;
        }

        Schema::create('app_cmspro_aiproxy_discovered_models', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('channel_id')->comment('渠道ID');
            $table->json('raw_payload')->nullable()->comment('原始响应JSON');
            $table->json('normalized_models')->nullable()->comment('标准化模型列表JSON');
            $table->timestamp('synced_at')->nullable()->comment('同步时间');
            $table->timestamp('create_time')->nullable()->comment('创建时间');

            $table->index('channel_id', 'idx_channel_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_discovered_models');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_cmspro_aiproxy_api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->comment('密钥名称/备注');
            $table->string('key', 64)->unique()->comment('密钥前缀（展示用）');
            $table->string('secret_hash', 128)->comment('密钥完整值的SHA-256哈希');
            $table->json('allowed_categories')->nullable()->comment('允许的分类ID列表，空=所有分类');
            $table->unsignedTinyInteger('status')->default(1)->comment('0禁用/1启用');
            $table->timestamp('expires_at')->nullable()->comment('过期时间，null=永不过期');
            $table->timestamp('create_time')->nullable()->useCurrent();
            $table->timestamp('update_time')->nullable()->useCurrentOnUpdate();

            $table->index('status', 'idx_status');
            $table->index('expires_at', 'idx_expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_api_keys');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_api_keys', function (Blueprint $table) {
            // 加密后的字符串较长，需要扩展字段长度，同时去掉唯一索引
            $table->dropUnique(['key']);
            $table->string('key', 500)->comment('加密存储的完整密钥')->change();
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_api_keys', function (Blueprint $table) {
            $table->string('key', 64)->unique()->comment('密钥前缀（展示用）')->change();
        });
    }
};

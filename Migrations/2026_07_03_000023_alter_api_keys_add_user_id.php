<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_api_keys', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->default(null)->comment('用户ID（用户端创建的密钥）')->after('id');
            $table->index('user_id', 'idx_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_api_keys', function (Blueprint $table) {
            $table->dropIndex('idx_user_id');
            $table->dropColumn('user_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('api_key_id')->nullable()->after('channel_name')->comment('关联密钥ID');
            $table->index('api_key_id', 'idx_api_key_id');
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_logs', function (Blueprint $table) {
            $table->dropIndex('idx_api_key_id');
            $table->dropColumn('api_key_id');
        });
    }
};

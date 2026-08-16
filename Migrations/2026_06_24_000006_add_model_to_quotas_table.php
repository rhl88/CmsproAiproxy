<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_quotas', function (Blueprint $table) {
            $table->string('model', 100)->nullable()->comment('具体模型名，为空表示渠道级额度')->after('channel_id');
            $table->index('model', 'idx_model');
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_quotas', function (Blueprint $table) {
            $table->dropIndex('idx_model');
            $table->dropColumn('model');
        });
    }
};

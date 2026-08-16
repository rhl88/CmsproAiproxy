<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
            if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'remark')) {
                $table->string('remark', 500)->nullable()->after('discover_models_config')->comment('备注信息');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
            if (Schema::hasColumn('app_cmspro_aiproxy_channels', 'remark')) {
                $table->dropColumn('remark');
            }
        });
    }
};

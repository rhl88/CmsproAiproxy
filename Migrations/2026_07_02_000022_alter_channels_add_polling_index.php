<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
            if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'multi_key_polling_index')) {
                $table->integer('multi_key_polling_index')->default(0)->comment('多Key轮询索引')->after('multi_key_mode');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
            if (Schema::hasColumn('app_cmspro_aiproxy_channels', 'multi_key_polling_index')) {
                $table->dropColumn('multi_key_polling_index');
            }
        });
    }
};

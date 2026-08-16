<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_api_keys', function (Blueprint $table) {
            $table->string('group_name', 64)->default('default')->comment('所属分组')->after('allowed_categories');
            $table->index('group_name');
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_api_keys', function (Blueprint $table) {
            $table->dropIndex(['group_name']);
            $table->dropColumn('group_name');
        });
    }
};

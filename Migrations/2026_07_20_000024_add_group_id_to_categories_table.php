<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_categories', function (Blueprint $table) {
            $table->bigInteger('group_id')->nullable()->after('model_type')
                ->comment('所属分组ID，关联 app_cmspro_aiproxy_groups.id');
            $table->index('group_id', 'idx_group_id');
        });

        // 默认将已有分类归入 default 分组
        $defaultGroup = DB::table('app_cmspro_aiproxy_groups')->where('name', 'default')->value('id');
        if ($defaultGroup) {
            DB::table('app_cmspro_aiproxy_categories')
                ->whereNull('group_id')
                ->update(['group_id' => $defaultGroup]);
        }
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_categories', function (Blueprint $table) {
            $table->dropIndex('idx_group_id');
            $table->dropColumn('group_id');
        });
    }
};

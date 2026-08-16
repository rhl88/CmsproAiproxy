<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. 创建分类分组表
        Schema::create('app_cmspro_aiproxy_category_groups', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 100)->comment('分组名称');
            $table->string('description', 500)->nullable()->comment('分组描述');
            $table->integer('sort')->default(0)->comment('排序');
            $table->unsignedTinyInteger('status')->default(1)->comment('0禁用1启用');
            $table->dateTime('create_time')->useCurrent()->comment('创建时间');
            $table->dateTime('update_time')->useCurrent()->useCurrentOnUpdate()->comment('更新时间');
        });
        // 表注释仅 MySQL 支持，sqlite 等驱动跳过
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE `app_cmspro_aiproxy_category_groups` COMMENT 'AI代理分类分组表'");
        }

        // 插入默认分组
        DB::table('app_cmspro_aiproxy_category_groups')->insert([
            'name' => '默认分组',
            'description' => '默认分类分组',
            'sort' => 0,
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);

        // 2. 替换 categories 表中的 group_id → category_group_id
        Schema::table('app_cmspro_aiproxy_categories', function (Blueprint $table) {
            $table->dropIndex('idx_group_id');
            $table->dropColumn('group_id');
        });

        Schema::table('app_cmspro_aiproxy_categories', function (Blueprint $table) {
            $table->bigInteger('category_group_id')->nullable()->after('model_type')
                ->comment('所属分类分组ID，关联 app_cmspro_aiproxy_category_groups.id');
            $table->index('category_group_id', 'idx_category_group_id');
        });

        // 已有分类归入默认分组
        $defaultGroupId = DB::table('app_cmspro_aiproxy_category_groups')
            ->where('name', '默认分组')->value('id');
        if ($defaultGroupId) {
            DB::table('app_cmspro_aiproxy_categories')
                ->whereNull('category_group_id')
                ->update(['category_group_id' => $defaultGroupId]);
        }
    }

    public function down(): void
    {
        // 回滚：恢复旧字段
        Schema::table('app_cmspro_aiproxy_categories', function (Blueprint $table) {
            $table->dropIndex('idx_category_group_id');
            $table->dropColumn('category_group_id');
        });

        Schema::table('app_cmspro_aiproxy_categories', function (Blueprint $table) {
            $table->bigInteger('group_id')->nullable()->after('model_type')
                ->comment('所属分组ID');
            $table->index('group_id', 'idx_group_id');
        });

        Schema::dropIfExists('app_cmspro_aiproxy_category_groups');
    }
};

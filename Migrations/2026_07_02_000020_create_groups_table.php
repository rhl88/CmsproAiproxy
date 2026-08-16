<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_cmspro_aiproxy_groups', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 64)->unique()->comment('分组名');
            $table->string('description', 255)->nullable()->comment('描述');
            $table->decimal('quota_multiplier', 5, 2)->default(1.00)->comment('配额消耗倍率');
            $table->tinyInteger('status')->default(1);
            $table->dateTime('create_time')->useCurrent();
            $table->dateTime('update_time')->useCurrent()->useCurrentOnUpdate();
        });

        // 插入默认分组
        DB::table('app_cmspro_aiproxy_groups')->insert([
            'name' => 'default',
            'description' => '默认分组',
            'quota_multiplier' => 1.00,
            'status' => 1,
            'create_time' => now(),
            'update_time' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_aiproxy_groups');
    }
};

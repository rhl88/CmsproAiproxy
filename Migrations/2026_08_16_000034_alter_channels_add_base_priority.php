<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 渠道优先级基线字段
 *
 * 动态优先级的锚点：base_priority 保存管理员手工配置的优先级，
 * AutoPriorityService 根据使用情况在 [base-30, base] 区间内自动调整
 * priority 字段（表现差降级、恢复后回升，均以 base 为界不越界）。
 * 管理员手工编辑渠道优先级时 base_priority 同步更新。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'base_priority')) {
            Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
                $table->integer('base_priority')->nullable()->comment('手工配置的优先级基线，动态调整围绕其浮动')->after('priority');
            });
        }

        // 存量渠道基线回填为当前优先级（chunkById 避免大表内存溢出）
        \Illuminate\Support\Facades\DB::table('app_cmspro_aiproxy_channels')
            ->whereNull('base_priority')
            ->orderBy('id')
            ->chunkById(500, function ($channels) {
                foreach ($channels as $channel) {
                    \Illuminate\Support\Facades\DB::table('app_cmspro_aiproxy_channels')
                        ->where('id', $channel->id)
                        ->whereNull('base_priority')
                        ->update(['base_priority' => $channel->priority]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_cmspro_aiproxy_channels', 'base_priority')) {
            Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
                $table->dropColumn('base_priority');
            });
        }
    }
};

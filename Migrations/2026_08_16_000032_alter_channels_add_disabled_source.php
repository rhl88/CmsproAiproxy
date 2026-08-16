<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 渠道禁用来源字段
 *
 * 区分「手动禁用」与「熔断自动禁用」：
 * - manual：管理员在后台手动禁用，自动恢复任务与健康检查不得将其自动恢复
 * - circuit：连续失败达到阈值的自动熔断，冷却期满后可由恢复任务自动拉起
 * 未标记（NULL）视为历史数据，保持原有自动恢复行为
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'disabled_source')) {
            Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
                $table->string('disabled_source', 20)->nullable()->comment('禁用来源：manual=手动禁用 circuit=熔断自动禁用')->after('rate_limited_until');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_cmspro_aiproxy_channels', 'disabled_source')) {
            Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
                $table->dropColumn('disabled_source');
            });
        }
    }
};

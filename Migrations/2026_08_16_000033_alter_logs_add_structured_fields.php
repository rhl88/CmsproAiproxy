<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 调用日志结构化字段
 *
 * 失败日志此前仅有 error_message 文本，排查 429/降级问题需靠文本猜测。
 * 新增结构化字段后可直接按字段过滤统计：
 * - http_status：上游 HTTP 状态码（连接失败为 NULL）
 * - error_type：错误分类（rate_limit/quota_exceeded/auth_error/connect_error/stream_error/upstream_error）
 * - fallback_reason：降级原因（rate_limited/quota_exhausted/circuit_open/no_keys/http_error/attempt_budget）
 * - attempt_no：该次上游尝试在单请求全局预算中的序号（从 1 开始）
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_logs')) {
            return;
        }

        // 全部字段已存在时跳过，避免空 ALTER 产生无效 SQL
        $pending = array_diff(['http_status', 'error_type', 'fallback_reason', 'attempt_no'],
            Schema::getColumnListing('app_cmspro_aiproxy_logs'));
        if (empty($pending)) {
            return;
        }

        Schema::table('app_cmspro_aiproxy_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('app_cmspro_aiproxy_logs', 'http_status')) {
                $table->unsignedSmallInteger('http_status')->nullable()->comment('上游HTTP状态码，连接失败为NULL')->after('client_ip');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_logs', 'error_type')) {
                $table->string('error_type', 50)->nullable()->comment('错误分类：rate_limit/quota_exceeded/auth_error/connect_error/stream_error/upstream_error')->after('http_status');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_logs', 'fallback_reason')) {
                $table->string('fallback_reason', 50)->nullable()->comment('降级原因：rate_limited/quota_exhausted/circuit_open/no_keys/http_error/attempt_budget')->after('error_type');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_logs', 'attempt_no')) {
                $table->unsignedInteger('attempt_no')->default(0)->comment('该次上游尝试在单请求全局预算中的序号，0表示未发起上游调用')->after('fallback_reason');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_logs')) {
            return;
        }

        Schema::table('app_cmspro_aiproxy_logs', function (Blueprint $table) {
            foreach (['http_status', 'error_type', 'fallback_reason', 'attempt_no'] as $column) {
                if (Schema::hasColumn('app_cmspro_aiproxy_logs', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

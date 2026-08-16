<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
            if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'upstream_protocol')) {
                $table->string('upstream_protocol', 50)->default('openai_compatible')->after('provider')->comment('上游协议标识');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'auth_type')) {
                $table->string('auth_type', 50)->default('bearer')->after('api_key')->comment('鉴权类型');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'auth_config')) {
                $table->json('auth_config')->nullable()->after('auth_type')->comment('鉴权配置JSON');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'headers_config')) {
                $table->json('headers_config')->nullable()->after('auth_config')->comment('额外请求头JSON');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'endpoint_config')) {
                $table->json('endpoint_config')->nullable()->after('headers_config')->comment('接口路径模板JSON');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'protocol_config')) {
                $table->json('protocol_config')->nullable()->after('endpoint_config')->comment('协议附加配置JSON');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_channels', 'discover_models_config')) {
                $table->json('discover_models_config')->nullable()->after('protocol_config')->comment('模型发现配置JSON');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
            $columns = ['upstream_protocol', 'auth_type', 'auth_config', 'headers_config', 'endpoint_config', 'protocol_config', 'discover_models_config'];
            foreach ($columns as $col) {
                if (Schema::hasColumn('app_cmspro_aiproxy_channels', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

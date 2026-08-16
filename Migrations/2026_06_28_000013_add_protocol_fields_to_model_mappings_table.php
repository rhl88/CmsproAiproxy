<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_model_mappings', function (Blueprint $table) {
            if (!Schema::hasColumn('app_cmspro_aiproxy_model_mappings', 'client_model')) {
                $table->string('client_model', 100)->nullable()->after('actual_model')->comment('客户端可见模型名');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_model_mappings', 'capabilities')) {
                $table->json('capabilities')->nullable()->after('client_model')->comment('能力集合JSON');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_model_mappings', 'parameter_rules')) {
                $table->json('parameter_rules')->nullable()->after('capabilities')->comment('参数映射降级规则JSON');
            }
            if (!Schema::hasColumn('app_cmspro_aiproxy_model_mappings', 'model_aliases')) {
                $table->json('model_aliases')->nullable()->after('parameter_rules')->comment('别名集合JSON');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_model_mappings', function (Blueprint $table) {
            $columns = ['client_model', 'capabilities', 'parameter_rules', 'model_aliases'];
            foreach ($columns as $col) {
                if (Schema::hasColumn('app_cmspro_aiproxy_model_mappings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

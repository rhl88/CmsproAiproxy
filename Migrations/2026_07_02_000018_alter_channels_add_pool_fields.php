<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
            $table->string('group_name', 64)->default('default')->comment('所属分组')->after('name');
            $table->string('tag', 128)->nullable()->comment('标签(批量管理用)')->after('weight');
            $table->tinyInteger('auto_ban')->default(1)->comment('是否自动禁用')->after('status');
            $table->integer('response_time')->default(0)->comment('响应时间(ms)')->after('timeout');
            $table->decimal('balance', 12, 4)->default(0)->comment('账户余额(USD)')->after('response_time');
            $table->dateTime('balance_updated_time')->nullable()->comment('余额更新时间')->after('balance');
            $table->bigInteger('used_quota')->default(0)->comment('已用配额')->after('balance_updated_time');
            $table->text('model_mapping')->nullable()->comment('模型名映射(JSON)')->after('models');
            $table->string('status_code_mapping', 1024)->default('')->comment('状态码映射')->after('model_mapping');
            $table->tinyInteger('is_multi_key')->default(0)->comment('是否多Key模式')->after('status_code_mapping');
            $table->string('multi_key_mode', 16)->default('polling')->comment('多Key模式(polling/random)')->after('is_multi_key');
            $table->tinyInteger('circuit_state')->default(2)->comment('熔断状态 0=开启 1=半开 2=关闭')->after('multi_key_mode');
            $table->integer('consecutive_failures')->default(0)->comment('连续失败次数')->after('circuit_state');
            $table->dateTime('last_failure_time')->nullable()->comment('最后失败时间')->after('consecutive_failures');
            $table->dateTime('last_success_time')->nullable()->comment('最后成功时间')->after('last_failure_time');

            $table->index('group_name', 'idx_group_name');
            $table->index('tag', 'idx_tag');
            $table->index('circuit_state', 'idx_circuit_state');
        });
    }

    public function down(): void
    {
        Schema::table('app_cmspro_aiproxy_channels', function (Blueprint $table) {
            $table->dropIndex('idx_group_name');
            $table->dropIndex('idx_tag');
            $table->dropIndex('idx_circuit_state');

            $table->dropColumn([
                'group_name', 'tag', 'auto_ban', 'response_time',
                'balance', 'balance_updated_time', 'used_quota',
                'model_mapping', 'status_code_mapping',
                'is_multi_key', 'multi_key_mode',
                'circuit_state', 'consecutive_failures',
                'last_failure_time', 'last_success_time',
            ]);
        });
    }
};

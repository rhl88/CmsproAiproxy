<?php

namespace App\Apps\CmsproAiproxy\Tests;

use App\Apps\CmsproAiproxy\ServiceProvider;
use App\Models\AdminRole;
use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * AI代理应用测试基类
 *
 * 系统核心表由 install.sql 创建、不在默认迁移路径，SQLite 内存库需手动补建：
 * - admin_users / admin_roles / admin_user_roles：后台路由 auth:admin 认证所需最小结构
 * - app_cmspro_aiproxy_channels / channel_keys / logs / quotas：额度Key统计所需最小结构
 *
 * 应用开关表（app_installs）在测试库中不存在，AppServiceProvider 不会自动注册
 * 应用 Provider，此处手动注册 CmsproAiproxy ServiceProvider 以加载后台API路由。
 *
 * 注意：SQLite 内存库在测试进程内共享，各测试方法数据会累积，setUp 统一清空。
 */
abstract class AiproxyTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createAdminTables();
        $this->createAiproxyTables();
        $this->truncateAppData();

        // 手动注册应用 ServiceProvider（应用已 booted，register() 会立即执行其 boot()）
        $this->app->register(ServiceProvider::class);
    }

    /**
     * 补建后台认证相关最小表（auth:admin 中间件依赖），结构对齐 install.sql
     */
    protected function createAdminTables(): void
    {
        if (!Schema::hasTable('admin_users')) {
            Schema::create('admin_users', function ($table) {
                $table->bigIncrements('id');
                $table->string('username', 50)->unique();
                $table->string('password', 255);
                $table->string('name', 50)->nullable();
                $table->string('email', 100)->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('avatar', 255)->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('last_login_at')->nullable();
                $table->string('last_login_ip', 45)->nullable();
                $table->unsignedInteger('login_count')->default(0);
                $table->timestamp('password_changed_at')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('admin_roles')) {
            Schema::create('admin_roles', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 50);
                $table->string('code', 50)->unique();
                $table->string('description', 255)->nullable();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('admin_user_roles')) {
            Schema::create('admin_user_roles', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('role_id');
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    /**
     * 补建额度Key统计所需应用表（对齐应用迁移文件最终结构，宽松化非必填默认值）
     */
    protected function createAiproxyTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_channels')) {
            Schema::create('app_cmspro_aiproxy_channels', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 100);
                $table->string('provider', 50)->default('');
                $table->string('upstream_protocol', 50)->default('openai_compatible');
                $table->string('api_base', 500)->default('');
                $table->text('api_key')->nullable();
                // 协议扩展列（对齐 2026_06_28_000012 迁移最终结构，生产列 NOT NULL + default）
                $table->string('auth_type', 50)->default('bearer');
                $table->json('auth_config')->nullable();
                $table->json('headers_config')->nullable();
                $table->json('endpoint_config')->nullable();
                $table->json('protocol_config')->nullable();
                $table->json('discover_models_config')->nullable();
                $table->text('models')->default('[]');
                $table->integer('priority')->default(0);
                $table->integer('base_priority')->nullable()->comment('手工配置的优先级基线，动态调整围绕其浮动');
                $table->integer('weight')->default(1);
                $table->unsignedTinyInteger('status')->default(1);
                $table->unsignedTinyInteger('max_retries')->default(1);
                $table->unsignedInteger('timeout')->default(60);
                $table->unsignedTinyInteger('is_multi_key')->default(0);
                $table->string('multi_key_mode', 20)->default('polling');
                $table->integer('multi_key_polling_index')->default(0);
                $table->string('group_name', 64)->default('default');
                $table->string('tag', 128)->nullable();
                $table->string('remark', 500)->nullable();
                $table->unsignedTinyInteger('auto_ban')->default(1);
                $table->unsignedTinyInteger('circuit_state')->default(2);
                $table->unsignedInteger('consecutive_failures')->default(0);
                $table->timestamp('last_failure_time')->nullable();
                $table->timestamp('last_success_time')->nullable();
                $table->timestamp('rate_limited_until')->nullable();
                $table->string('disabled_source', 20)->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        // 共享库中已存在的旧表补 base_priority 列（对齐 2026_08_16_000034 迁移）
        if (Schema::hasTable('app_cmspro_aiproxy_channels')
            && !Schema::hasColumn('app_cmspro_aiproxy_channels', 'base_priority')) {
            Schema::table('app_cmspro_aiproxy_channels', function ($table) {
                $table->integer('base_priority')->nullable()->comment('手工配置的优先级基线，动态调整围绕其浮动')->after('priority');
            });
        }

        if (!Schema::hasTable('app_cmspro_aiproxy_abilities')) {
            Schema::create('app_cmspro_aiproxy_abilities', function ($table) {
                $table->bigIncrements('id');
                $table->string('group_name', 64)->default('default');
                $table->string('model', 255);
                $table->unsignedBigInteger('channel_id');
                $table->tinyInteger('enabled')->default(1);
                $table->bigInteger('priority')->default(0);
                $table->unsignedInteger('weight')->default(0);
                $table->string('tag', 128)->nullable();
                $table->dateTime('create_time')->nullable();
                $table->dateTime('update_time')->nullable();
                $table->unique(['group_name', 'model', 'channel_id'], 'uk_group_model_channel');
            });
        }

        if (!Schema::hasTable('app_cmspro_aiproxy_category_groups')) {
            Schema::create('app_cmspro_aiproxy_category_groups', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 100);
                $table->string('description', 500)->nullable();
                $table->integer('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('app_cmspro_aiproxy_categories')) {
            Schema::create('app_cmspro_aiproxy_categories', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 100);
                $table->string('alias', 100);
                $table->string('model_type', 20)->default('text');
                $table->unsignedBigInteger('category_group_id')->default(0);
                $table->string('description', 500)->nullable();
                $table->integer('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('app_cmspro_aiproxy_model_mappings')) {
            Schema::create('app_cmspro_aiproxy_model_mappings', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('category_id')->default(0);
                $table->unsignedBigInteger('channel_id');
                $table->string('actual_model', 100);
                $table->text('parameter_rules')->nullable();
                $table->integer('priority')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('app_cmspro_aiproxy_channel_keys')) {
            Schema::create('app_cmspro_aiproxy_channel_keys', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('channel_id');
                $table->integer('key_index');
                $table->text('key_value')->nullable();
                $table->string('remark', 100)->nullable();
                $table->tinyInteger('status')->default(1);
                $table->string('disabled_reason', 255)->nullable();
                $table->dateTime('disabled_time')->nullable();
                $table->dateTime('disabled_until')->nullable();
                $table->dateTime('last_used_at')->nullable();
                $table->dateTime('create_time')->nullable();
                $table->dateTime('update_time')->nullable();
                $table->unique(['channel_id', 'key_index'], 'uk_channel_key_index');
            });
        }

        if (!Schema::hasTable('config_items')) {
            Schema::create('config_items', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('group_id')->nullable();
                $table->string('code', 150)->unique();
                $table->string('name', 100)->nullable();
                $table->text('value')->nullable();
                $table->string('type', 30)->nullable();
                $table->integer('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('app_cmspro_aiproxy_logs')) {
            Schema::create('app_cmspro_aiproxy_logs', function ($table) {
                $table->bigIncrements('id');
                $table->string('request_id', 36);
                $table->unsignedBigInteger('channel_id')->nullable();
                $table->string('channel_name', 100)->nullable();
                $table->unsignedBigInteger('api_key_id')->nullable();
                $table->integer('key_index')->nullable();
                $table->string('model', 100);
                $table->string('model_type', 30)->nullable();
                $table->string('actual_model', 100)->nullable();
                $table->unsignedTinyInteger('is_stream')->default(0);
                $table->unsignedInteger('prompt_tokens')->nullable();
                $table->unsignedInteger('completion_tokens')->nullable();
                $table->unsignedInteger('total_tokens')->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->unsignedTinyInteger('status')->default(0);
                $table->text('error_message')->nullable();
                $table->string('client_ip', 45)->nullable();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('error_type', 50)->nullable();
                $table->string('fallback_reason', 50)->nullable();
                $table->unsignedInteger('attempt_no')->default(0);
                $table->timestamp('create_time')->nullable();
            });
        }

        if (!Schema::hasTable('app_cmspro_aiproxy_quotas')) {
            Schema::create('app_cmspro_aiproxy_quotas', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('channel_id');
                $table->string('model', 100)->nullable();
                $table->string('quota_type', 30)->default('tokens');
                $table->unsignedBigInteger('quota_limit')->default(0);
                $table->unsignedBigInteger('quota_used')->default(0);
                $table->unsignedBigInteger('quota_remaining')->default(0);
                $table->string('reset_type', 30)->default('daily');
                $table->integer('window_minutes')->nullable();
                $table->integer('reset_hour')->nullable();
                $table->integer('reset_day')->nullable();
                $table->integer('period_days')->nullable();
                $table->timestamp('reset_at')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    /**
     * 清空应用相关表数据，保证各测试方法互不影响
     */
    protected function truncateAppData(): void
    {
        DB::table('admin_user_roles')->delete();
        DB::table('admin_roles')->delete();
        DB::table('admin_users')->delete();
        DB::table('app_cmspro_aiproxy_channel_keys')->delete();
        DB::table('app_cmspro_aiproxy_logs')->delete();
        DB::table('app_cmspro_aiproxy_quotas')->delete();
        DB::table('app_cmspro_aiproxy_channels')->delete();
        DB::table('app_cmspro_aiproxy_abilities')->delete();
        DB::table('app_cmspro_aiproxy_categories')->delete();
        DB::table('app_cmspro_aiproxy_category_groups')->delete();
        DB::table('app_cmspro_aiproxy_model_mappings')->delete();
        DB::table('config_items')->delete();
    }

    /**
     * 创建超级管理员并登录 admin guard（permission:admin 中间件直接放行）
     */
    protected function loginAsAdmin(): AdminUser
    {
        $role = AdminRole::create([
            'name' => '超级管理员',
            'code' => 'super_admin',
            'status' => 1,
        ]);

        $user = AdminUser::create([
            'username' => 'admin',
            'password' => bcrypt('password'),
            'name' => '管理员',
            'status' => 1,
        ]);

        $user->roles()->attach($role->id);

        $this->actingAs($user, 'admin');

        return $user;
    }
}

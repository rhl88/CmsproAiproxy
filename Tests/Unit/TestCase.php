<?php

namespace App\Apps\CmsproAiproxy\Tests\Unit;

use App\Apps\CmsproAiproxy\ServiceProvider as AiproxyServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase as BaseTestCase;

/**
 * CmsproAiproxy 应用测试基类
 *
 * 使用 RefreshDatabase 自动运行系统核心表迁移，
 * 再通过 runAiproxyMigrations() 加载应用专属迁移文件创建应用表。
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['config']->set(
            'apps.cmspro.aiproxy',
            require __DIR__ . '/../../Config/aiproxy.php'
        );

        if (!$this->app->providerIsLoaded(AiproxyServiceProvider::class)) {
            $this->app->register(AiproxyServiceProvider::class);
        }

        $this->runAiproxyMigrations();
    }

    /**
     * 加载渠道与渠道密钥相关的迁移文件并执行 up()
     * 仅运行测试所需的最小迁移集合，避免无关迁移（如 categories 等）
     * 在 sqlite 下因索引名全局唯一而产生冲突。
     */
    protected function runAiproxyMigrations(): void
    {
        $migrationsPath = __DIR__ . '/../../Migrations';

        if (!is_dir($migrationsPath)) {
            return;
        }

        // 渠道与渠道密钥相关迁移（按文件名排序执行）
        $relevant = [
            '2026_06_24_000001_create_app_cmspro_aiproxy_channels_table.php',
            '2026_06_28_000012_add_protocol_fields_to_channels_table.php',
            '2026_06_28_000016_add_remark_to_channels_table.php',
            '2026_07_02_000017_create_abilities_table.php',
            '2026_07_02_000018_alter_channels_add_pool_fields.php',
            '2026_07_02_000019_create_channel_keys_table.php',
            '2026_07_20_000026_alter_channels_change_api_key_to_text.php',
            '2026_08_05_000028_alter_channel_keys_add_disabled_until.php',
            '2026_08_15_000029_alter_channel_keys_add_remark.php',
            '2026_08_16_000032_alter_channels_add_disabled_source.php',
        ];

        foreach ($relevant as $file) {
            $path = $migrationsPath . '/' . $file;
            if (!file_exists($path)) {
                continue;
            }
            $migration = require $path;
            if (method_exists($migration, 'up')) {
                $migration->up();
            }
        }

        // formatItem 依赖 model_mappings / quotas 表做 count 统计。
        // 这两个迁移在 sqlite 下因索引名全局唯一（idx_channel_id 重复）会冲突，
        // 故在测试基类中手动创建，使用不同的索引名。
        $this->createSupportTables();
    }

    /**
     * 手动创建 formatItem 依赖的辅助表（model_mappings / quotas）
     */
    protected function createSupportTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_model_mappings')) {
            Schema::create('app_cmspro_aiproxy_model_mappings', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('category_id');
                $table->unsignedBigInteger('channel_id');
                $table->string('actual_model', 100);
                $table->integer('priority')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
                $table->index('category_id', 'idx_mm_category_id');
                $table->index('channel_id', 'idx_mm_channel_id');
            });
        }

        if (!Schema::hasTable('app_cmspro_aiproxy_quotas')) {
            Schema::create('app_cmspro_aiproxy_quotas', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('channel_id');
                $table->string('quota_type', 30);
                $table->unsignedBigInteger('quota_limit');
                $table->unsignedBigInteger('quota_used')->default(0);
                $table->unsignedBigInteger('quota_remaining');
                $table->timestamp('reset_at')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
                $table->index('channel_id', 'idx_q_channel_id');
                $table->index('quota_type', 'idx_q_quota_type');
            });
        }
    }
}
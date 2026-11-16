<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use App\Models\ConfigItem;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 用户端密钥申请用户组限制测试
 *
 * 覆盖：
 * - 代理设置「允许申请用户组」配置的保存（数组转逗号分隔）与回显（含用户组选项）
 * - POST /api/user/cmspro/aiproxy/keys：
 *   - 未配置用户组时全员拒绝申请（未勾选任何组 = 不开放）
 *   - 配置用户组后仅同组用户可申请，其他组 / 无所属组用户被拒绝
 * - GET /api/user/cmspro/aiproxy/keys：返回 can_create 标志供前端控制申请入口
 */
class UserKeyGroupTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createWebUserTables();
        $this->createApiKeysTable();

        // 清理本测试涉及的数据表
        DB::table('app_cmspro_aiproxy_api_keys')->delete();
        DB::table('users')->delete();
        DB::table('user_groups')->delete();

        // 用户端密钥管理总开关开启
        ConfigItem::create([
            'code' => 'app_cmspro_aiproxy_user_key_enabled',
            'name' => 'user_key_enabled',
            'value' => '1',
        ]);
    }

    /**
     * 补建用户端认证与用户组最小表（users / user_groups），结构对齐系统表
     */
    protected function createWebUserTables(): void
    {
        if (!Schema::hasTable('user_groups')) {
            Schema::create('user_groups', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 50);
                $table->string('code', 50)->unique();
                $table->string('description', 255)->nullable();
                $table->string('icon', 255)->nullable();
                $table->string('color', 20)->nullable();
                $table->unsignedTinyInteger('is_default')->default(0);
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('users')) {
            Schema::create('users', function ($table) {
                $table->bigIncrements('id');
                $table->string('username', 50)->unique();
                $table->string('email', 100)->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('password', 255)->nullable();
                $table->string('nickname', 50)->nullable();
                $table->string('avatar', 255)->nullable();
                $table->unsignedBigInteger('group_id')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->string('remember_token', 100)->nullable();
                $table->timestamp('last_login_at')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        // 设置接口 ConfigGroup::firstOrCreate 依赖（含 app_id 列，对齐生产结构）
        if (!Schema::hasTable('config_groups')) {
            Schema::create('config_groups', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 100);
                $table->string('code', 100)->unique();
                $table->string('app_id', 50)->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        // 设置接口同步用户端菜单显隐（AdminMenu::where(...)->update）依赖
        if (!Schema::hasTable('admin_menus')) {
            Schema::create('admin_menus', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('parent_id')->default(0);
                $table->string('app_id', 100)->default('');
                $table->string('title', 50);
                $table->string('path', 200)->default('');
                $table->string('icon', 100)->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->unsignedTinyInteger('visible')->default(1);
                $table->unsignedTinyInteger('status')->default(1);
                $table->string('terminal_type', 20)->default('admin');
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    /**
     * 补建用户密钥表（对齐迁移最终结构：key 加密存储用 text、含 user_id / group_name）
     */
    protected function createApiKeysTable(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_api_keys')) {
            Schema::create('app_cmspro_aiproxy_api_keys', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('name', 100);
                $table->text('key')->nullable();
                $table->string('secret_hash', 128);
                $table->json('allowed_categories')->nullable();
                $table->string('group_name', 64)->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    /**
     * 创建用户组
     */
    protected function makeGroup(string $name, string $code): UserGroup
    {
        return UserGroup::create([
            'name' => $name,
            'code' => $code,
            'status' => 1,
            'is_default' => 0,
            'sort' => 0,
        ]);
    }

    /**
     * 创建前台用户并以 web guard 登录
     */
    protected function loginAsUser(int $groupId = 0): User
    {
        $user = User::create([
            'username' => 'u' . uniqid(),
            'password' => bcrypt('password'),
            'nickname' => '测试用户',
            'group_id' => $groupId,
            'status' => 1,
        ]);

        $this->actingAs($user, 'web');
        $this->withoutMiddleware(VerifyCsrfToken::class);

        return $user;
    }

    /**
     * 写入允许申请用户组配置（逗号分隔组ID）
     */
    protected function setAllowedGroups(string $ids): void
    {
        ConfigItem::updateOrCreate(
            ['code' => 'app_cmspro_aiproxy_user_key_groups'],
            ['name' => 'user_key_groups', 'value' => $ids]
        );
    }

    public function test_未配置用户组时拒绝申请(): void
    {
        $this->loginAsUser(0);

        $this->postJson('/api/user/cmspro/aiproxy/keys', ['name' => '我的密钥'])
            ->assertOk()
            ->assertJsonPath('code', 50004);

        $this->assertDatabaseCount('app_cmspro_aiproxy_api_keys', 0);
    }

    public function test_列表接口未配置组时返回不可申请标志(): void
    {
        $this->loginAsUser(0);

        $this->getJson('/api/user/cmspro/aiproxy/keys')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.can_create', false);
    }

    public function test_列表接口同组用户返回可申请标志(): void
    {
        $group = $this->makeGroup('VIP组', 'vip');
        $this->setAllowedGroups((string) $group->id);
        $this->loginAsUser($group->id);

        $this->getJson('/api/user/cmspro/aiproxy/keys')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.can_create', true);
    }

    public function test_列表接口其他组用户返回不可申请标志(): void
    {
        $vip = $this->makeGroup('VIP组', 'vip');
        $normal = $this->makeGroup('普通组', 'normal');
        $this->setAllowedGroups((string) $vip->id);
        $this->loginAsUser($normal->id);

        $this->getJson('/api/user/cmspro/aiproxy/keys')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.can_create', false);
    }

    public function test_配置用户组后同组用户可申请(): void
    {
        $group = $this->makeGroup('VIP组', 'vip');
        $this->setAllowedGroups((string) $group->id);
        $this->loginAsUser($group->id);

        $this->postJson('/api/user/cmspro/aiproxy/keys', ['name' => 'VIP密钥'])
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertDatabaseCount('app_cmspro_aiproxy_api_keys', 1);
    }

    public function test_配置用户组后其他组用户被拒绝(): void
    {
        $vip = $this->makeGroup('VIP组', 'vip');
        $normal = $this->makeGroup('普通组', 'normal');
        $this->setAllowedGroups((string) $vip->id);
        $this->loginAsUser($normal->id);

        $this->postJson('/api/user/cmspro/aiproxy/keys', ['name' => '普通用户密钥'])
            ->assertOk()
            ->assertJsonPath('code', 50004);

        $this->assertDatabaseCount('app_cmspro_aiproxy_api_keys', 0);
    }

    public function test_无所属组用户被拒绝(): void
    {
        $vip = $this->makeGroup('VIP组', 'vip');
        $this->setAllowedGroups((string) $vip->id);
        $this->loginAsUser(0);

        $this->postJson('/api/user/cmspro/aiproxy/keys', ['name' => '无组密钥'])
            ->assertOk()
            ->assertJsonPath('code', 50004);
    }

    public function test_设置接口保存并回显用户组配置(): void
    {
        $this->loginAsAdmin();
        $vip = $this->makeGroup('VIP组', 'vip');
        $normal = $this->makeGroup('普通组', 'normal');

        // 数组提交 → 存逗号分隔
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->putJson('/admin/cmspro/aiproxy/api/settings', [
            'user_key_groups' => [$vip->id, $normal->id],
        ])->assertOk()->assertJsonPath('code', 0);

        $this->assertDatabaseHas('config_items', [
            'code' => 'app_cmspro_aiproxy_user_key_groups',
            'value' => $vip->id . ',' . $normal->id,
        ]);

        // 回显：配置值 + 用户组选项
        $response = $this->getJson('/admin/cmspro/aiproxy/api/settings')
            ->assertOk()
            ->assertJsonPath('code', 0);

        $this->assertSame($vip->id . ',' . $normal->id, $response->json('data.user_key_groups'));

        $options = collect($response->json('data.user_group_options'));
        $this->assertSame(2, $options->count());
        $this->assertTrue($options->contains(fn ($g) => $g['id'] === $vip->id && $g['name'] === 'VIP组'));
    }
}

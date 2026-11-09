<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Category;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\Log;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use App\Models\ConfigItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Go 透传通道测试
 *
 * 覆盖 CmsproLocalservice AI 透传契约的 PHP 侧对接层（DispatchService）：
 * - models 端点本地短路
 * - 对外鉴权（全局密钥 / 密钥表）
 * - 决策载荷（上游地址/凭证/body 改写/重试策略）
 * - 换号重试已试 Key 排除
 * - 日志回调：成功落日志、auth 失败禁用 Key、quota 失败冷却
 * - 设置项 forward_channel 保存校验（本地服务未安装时拒绝开启）
 */
class GoChannelDispatchTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->createExtraTables();
    }

    /**
     * 补建决策链路依赖的最小表（基类未覆盖）：
     * - app_cmspro_aiproxy_api_keys：密钥表鉴权（validateBearerToken）
     * - config_groups：设置保存的配置分组（ConfigGroup::firstOrCreate）
     */
    protected function createExtraTables(): void
    {
        if (!Schema::hasTable('app_cmspro_aiproxy_api_keys')) {
            Schema::create('app_cmspro_aiproxy_api_keys', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 100)->nullable();
                $table->string('key', 255)->nullable();
                $table->string('secret_hash', 64)->nullable();
                $table->string('group_name', 64)->default('default');
                $table->text('allowed_categories')->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        if (!Schema::hasTable('config_groups')) {
            Schema::create('config_groups', function ($table) {
                $table->bigIncrements('id');
                $table->string('code', 150)->unique();
                $table->string('name', 100)->nullable();
                $table->string('app_id', 100)->nullable();
                $table->integer('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        // 设置接口的用户组选项数据源（UserGroup::orderBy）
        if (!Schema::hasTable('user_groups')) {
            Schema::create('user_groups', function ($table) {
                $table->bigIncrements('id');
                $table->string('name', 100)->nullable();
                $table->integer('sort')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }

        // 设置接口的用户端菜单显隐同步（AdminMenu::update，既有逻辑依赖）
        if (!Schema::hasTable('admin_menus')) {
            Schema::create('admin_menus', function ($table) {
                $table->bigIncrements('id');
                $table->string('app_id', 100)->nullable();
                $table->string('terminal_type', 20)->nullable();
                $table->unsignedTinyInteger('visible')->default(1);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
            });
        }
    }

    /**
     * 创建 OpenAI 兼容单 Key 渠道 + 分类别名映射
     */
    protected function createOpenAiChannel(array $overrides = []): Channel
    {
        $channel = Channel::create(array_merge([
            'name' => 'Go通道测试渠道',
            'provider' => 'custom',
            'upstream_protocol' => 'openai_compatible',
            'api_base' => 'https://upstream.example.com/v1',
            'api_key' => 'sk-upstream-key',
            'models' => ['glm-4-upstream'],
            'priority' => 100,
            'weight' => 10,
            'status' => Channel::STATUS_ENABLED,
            'group_name' => 'default',
            'timeout' => 60,
        ], $overrides));

        return $channel;
    }

    protected function createCategoryMapping(Channel $channel, string $alias = 'text-v1', string $actualModel = 'glm-4-upstream', ?Category $category = null): Category
    {
        $category = $category ?? Category::create([
            'name' => '文本对话',
            'alias' => $alias,
            'model_type' => 'text',
            'status' => 1,
        ]);

        ModelMapping::create([
            'category_id' => $category->id,
            'channel_id' => $channel->id,
            'actual_model' => $actualModel,
            'priority' => $channel->priority,
            'status' => 1,
        ]);

        return $category;
    }

    protected function dispatchPayload(array $overrides = []): array
    {
        return array_merge([
            'model' => 'text-v1',
            'stream' => true,
            'client_ip' => '127.0.0.1',
            'tried_account_ids' => [],
            'body' => [
                'model' => 'text-v1',
                'messages' => [['role' => 'user', 'content' => '你好']],
                'stream' => true,
            ],
        ], $overrides);
    }

    protected function postDispatch(array $payload, string $path = 'v1/chat/completions', string $auth = 'Bearer sk-global'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/aiproxy/internal/dispatch', $payload, [
            'X-Cmspro-Dispatch-Path' => $path,
            'Authorization' => $auth,
        ]);
    }

    protected function setGlobalApiKey(string $key): void
    {
        ConfigItem::updateOrCreate(
            ['code' => 'app_cmspro_aiproxy_api_key'],
            ['group_id' => null, 'value' => $key, 'type' => 'password', 'name' => 'api_key']
        );
    }

    public function testModels端点本地短路返回分类模型列表(): void
    {
        $channel = $this->createOpenAiChannel();
        $this->createCategoryMapping($channel);

        $response = $this->postDispatch($this->dispatchPayload(['model' => '']), 'v1/models', '');

        $response->assertOk()->assertJson(['code' => 0]);
        $data = $response->json('data');
        $this->assertSame(200, $data['local_response']['status']);
        $this->assertSame('list', $data['local_response']['body']['object']);
        $this->assertSame('text-v1', $data['local_response']['body']['data'][0]['id']);
        // models 端点不建租约、不发日志回调
        $this->assertSame(0, Log::count());
    }

    public function test鉴权失败返回401(): void
    {
        $this->setGlobalApiKey('sk-global');

        $response = $this->postDispatch($this->dispatchPayload(), 'v1/chat/completions', 'Bearer wrong-key');

        $response->assertStatus(401)->assertJson(['code' => 401]);
    }

    public function test决策返回上游地址凭证与请求体改写(): void
    {
        $this->setGlobalApiKey('sk-global');
        $channel = $this->createOpenAiChannel(['api_key' => 'sk-upstream-key', 'api_base' => 'https://upstream.example.com/v1']);
        $this->createCategoryMapping($channel, 'text-v1', 'glm-4-upstream');

        $payload = $this->dispatchPayload([
            'body' => [
                'model' => 'text-v1',
                'messages' => [['role' => 'user', 'content' => '你好']],
                'stream' => true,
                'tools' => [['type' => 'function', 'function' => ['name' => 'read', 'parameters' => new \stdClass()]]],
            ],
        ]);

        $response = $this->postDispatch($payload);

        $response->assertOk()->assertJson(['code' => 0]);
        $data = $response->json('data');

        $this->assertNotEmpty($data['dispatch_id']);
        $this->assertSame('https://upstream.example.com/v1/chat/completions', $data['upstream_url']);
        $this->assertSame('Bearer sk-upstream-key', $data['auth_header']);
        $this->assertSame([], (array) $data['auth_extra']);
        $this->assertNull($data['proxy']);

        // body 改写：上游模型名回写 + include_usage 兜底注入 + 嵌套空对象保真
        $bodyOverride = $data['body_override'];
        $this->assertSame('glm-4-upstream', $bodyOverride['model']);
        $this->assertTrue($bodyOverride['stream_options']['include_usage']);
        $this->assertSame([], $bodyOverride['tools'][0]['function']['parameters'], '嵌套空对象应保真为 {} 而非变形为 []');

        // 重试策略：对齐渠道 timeout 与全局尝试预算
        $this->assertSame(6, $data['retry_policy']['max_retries']);
        $this->assertSame(60000, $data['retry_policy']['header_timeout_ms']);

        // account_id 语义为 channel_keys.id（单 Key 渠道同步后存在唯一记录）
        $keyRecord = ChannelKey::where('channel_id', $channel->id)->orderBy('key_index')->first();
        $this->assertNotNull($keyRecord);
        $this->assertSame($keyRecord->id, $data['account_id']);
    }

    public function test换号重试排除已试Key(): void
    {
        $this->setGlobalApiKey('sk-global');
        $channel = $this->createOpenAiChannel([
            'api_key' => '',
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
        ]);
        $key1 = ChannelKey::create(['channel_id' => $channel->id, 'key_index' => 0, 'key_value' => 'sk-ch-key-1', 'status' => 1]);
        $key2 = ChannelKey::create(['channel_id' => $channel->id, 'key_index' => 1, 'key_value' => 'sk-ch-key-2', 'status' => 1]);
        $this->createCategoryMapping($channel);

        // 已试 key1：决策应选择 key2
        $response = $this->postDispatch($this->dispatchPayload(['tried_account_ids' => [$key1->id]]));
        $response->assertOk()->assertJson(['code' => 0]);
        $this->assertSame($key2->id, $response->json('data.account_id'));
        $this->assertSame('Bearer sk-ch-key-2', $response->json('data.auth_header'));

        // 两个 Key 都已试：所有渠道均不可用
        $response = $this->postDispatch($this->dispatchPayload(['tried_account_ids' => [$key1->id, $key2->id]]));
        $response->assertStatus(503)->assertJson(['code' => 503]);
    }

    public function testGemini上游渠道不参与Go通道调度(): void
    {
        $this->setGlobalApiKey('sk-global');
        // 同一分类下两个渠道：Gemini 协议渠道优先级更高，应被跳过并调度 OpenAI 兼容渠道
        $geminiChannel = $this->createOpenAiChannel([
            'name' => 'Gemini渠道',
            'upstream_protocol' => 'gemini',
            'priority' => 200,
            'api_key' => 'sk-gemini',
        ]);
        $openAiChannel = $this->createOpenAiChannel([
            'name' => 'OpenAI渠道',
            'priority' => 100,
        ]);
        // 同一分类下两条映射：Gemini 渠道优先级更高，应被协议过滤跳过并降级 OpenAI 兼容渠道
        $category = $this->createCategoryMapping($geminiChannel);
        $this->createCategoryMapping($openAiChannel, category: $category);

        $response = $this->postDispatch($this->dispatchPayload());

        $response->assertOk()->assertJson(['code' => 0]);
        $this->assertStringContainsString('upstream.example.com', $response->json('data.upstream_url'), '应调度 OpenAI 兼容渠道而非 Gemini 渠道');
        $openAiKey = ChannelKey::where('channel_id', $openAiChannel->id)->orderBy('key_index')->first();
        $this->assertSame($openAiKey->id, $response->json('data.account_id'));
    }

    public function test回调成功落日志并消费配额(): void
    {
        $this->setGlobalApiKey('sk-global');
        $channel = $this->createOpenAiChannel();
        $this->createCategoryMapping($channel);

        $dispatchResponse = $this->postDispatch($this->dispatchPayload());
        $dispatchId = $dispatchResponse->json('data.dispatch_id');

        // 创建渠道级 requests 额度记录验证消费
        \App\Apps\CmsproAiproxy\Models\Quota::create([
            'channel_id' => $channel->id,
            'model' => 'glm-4-upstream',
            'quota_type' => 'requests',
            'quota_limit' => 100,
            'quota_used' => 0,
            'quota_remaining' => 100,
        ]);

        $response = $this->postJson('/api/aiproxy/internal/log-callback', [
            'dispatch_id' => $dispatchId,
            'status' => 'success',
            'error_kind' => '',
            'attempt' => 1,
            'stream' => true,
            'model' => 'text-v1',
            'account_id' => $dispatchResponse->json('data.account_id'),
            'prompt_tokens' => 1024,
            'completion_tokens' => 256,
            'total_tokens' => 1280,
        ]);

        $response->assertOk()->assertJson(['code' => 0]);

        $log = Log::first();
        $this->assertNotNull($log);
        $this->assertSame(1, $log->status);
        $this->assertSame(200, $log->http_status);
        $this->assertSame('glm-4-upstream', $log->actual_model);
        $this->assertSame(1280, $log->total_tokens);
        $this->assertNull($log->error_message);

        // 租约已消费：重复回调返回 404（防重放）
        $replay = $this->postJson('/api/aiproxy/internal/log-callback', [
            'dispatch_id' => $dispatchId,
            'status' => 'success',
        ]);
        $replay->assertStatus(404);

        // 配额已消费
        $quota = \App\Apps\CmsproAiproxy\Models\Quota::where('channel_id', $channel->id)->first();
        $this->assertSame(1, (int) $quota->quota_used);
    }

    public function test回调auth失败永久禁用Key(): void
    {
        $this->setGlobalApiKey('sk-global');
        $channel = $this->createOpenAiChannel([
            'api_key' => '',
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
        ]);
        $key = ChannelKey::create(['channel_id' => $channel->id, 'key_index' => 0, 'key_value' => 'sk-bad-key', 'status' => 1]);
        $this->createCategoryMapping($channel);

        $dispatchId = $this->postDispatch($this->dispatchPayload())->json('data.dispatch_id');

        $response = $this->postJson('/api/aiproxy/internal/log-callback', [
            'dispatch_id' => $dispatchId,
            'status' => 'failed',
            'error_kind' => 'auth',
            'attempt' => 1,
            'http_code' => 401,
            'error_message' => '上游返回 401: invalid api key',
        ]);

        $response->assertOk()->assertJson(['code' => 0]);

        $key->refresh();
        $this->assertSame(0, $key->status, 'auth 失败应永久禁用 Key');
        $this->assertNull($key->disabled_until);

        $log = Log::first();
        $this->assertSame(0, $log->status);
        $this->assertSame('auth_error', $log->error_type);
        $this->assertSame(401, $log->http_status);
    }

    public function test回调quota失败触发连击止损(): void
    {
        $this->setGlobalApiKey('sk-global');
        $channel = $this->createOpenAiChannel([
            'api_key' => '',
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
        ]);
        $key1 = ChannelKey::create(['channel_id' => $channel->id, 'key_index' => 0, 'key_value' => 'sk-q1', 'status' => 1]);
        $key2 = ChannelKey::create(['channel_id' => $channel->id, 'key_index' => 1, 'key_value' => 'sk-q2', 'status' => 1]);
        $this->createCategoryMapping($channel);

        // 第一次 quota 失败：仅禁用当前 Key
        $dispatchId1 = $this->postDispatch($this->dispatchPayload())->json('data.dispatch_id');
        $this->postJson('/api/aiproxy/internal/log-callback', [
            'dispatch_id' => $dispatchId1,
            'status' => 'failed',
            'error_kind' => 'quota',
            'attempt' => 1,
            'http_code' => 402,
            'error_message' => '上游返回 402: insufficient balance',
        ]);

        $key1->refresh();
        $this->assertSame(0, $key1->status, '首次 quota 失败应禁用当前 Key');
        $this->assertNotNull($key1->disabled_until);
        $channel->refresh();
        $this->assertNull($channel->rate_limited_until, '连击未达阈值不应触发渠道冷却');

        // 第二次 quota 失败：连击 ≥2 判定组级耗尽 → 渠道冷却，不再禁 Key
        $dispatchId2 = $this->postDispatch($this->dispatchPayload(['tried_account_ids' => [$key1->id]]))->json('data.dispatch_id');
        $this->postJson('/api/aiproxy/internal/log-callback', [
            'dispatch_id' => $dispatchId2,
            'status' => 'failed',
            'error_kind' => 'quota',
            'attempt' => 2,
            'http_code' => 402,
            'error_message' => '上游返回 402: insufficient balance',
        ]);

        $key2->refresh();
        $this->assertSame(1, $key2->status, '连击 ≥2 时 Key 无辜不应被禁用');
        $channel->refresh();
        $this->assertNotNull($channel->rate_limited_until, '连击 ≥2 应触发渠道冷却');
    }

    public function test回调rate_limit失败冷却渠道不禁Key(): void
    {
        $this->setGlobalApiKey('sk-global');
        $channel = $this->createOpenAiChannel([
            'api_key' => '',
            'is_multi_key' => 1,
            'multi_key_mode' => 'polling',
        ]);
        $key = ChannelKey::create(['channel_id' => $channel->id, 'key_index' => 0, 'key_value' => 'sk-r1', 'status' => 1]);
        $this->createCategoryMapping($channel);

        $dispatchId = $this->postDispatch($this->dispatchPayload())->json('data.dispatch_id');
        $this->postJson('/api/aiproxy/internal/log-callback', [
            'dispatch_id' => $dispatchId,
            'status' => 'failed',
            'error_kind' => 'rate_limit',
            'attempt' => 1,
            'http_code' => 429,
            'error_message' => '上游返回 429: rpm exhausted',
        ]);

        $key->refresh();
        $this->assertSame(1, $key->status, '渠道级共享限流不应禁 Key');
        $channel->refresh();
        $this->assertNotNull($channel->rate_limited_until, '429 rate_limit 应触发渠道冷却');

        $log = Log::first();
        $this->assertSame('rate_limit', $log->error_type);
    }

    public function test设置保存Go通道需本地服务应用支持(): void
    {
        $this->loginAsAdmin();

        // 测试环境无本地服务应用：开启 Go 通道应被拒绝
        $response = $this->putJson('/admin/cmspro/aiproxy/api/settings', ['forward_channel' => 'go']);
        $response->assertOk();
        $this->assertNotEquals(0, $response->json('code'), '本地服务未安装时开启 Go 通道应返回业务错误');

        // PHP 通道保存不受限
        $response = $this->putJson('/admin/cmspro/aiproxy/api/settings', ['forward_channel' => 'php']);
        $response->assertOk()->assertJson(['code' => 0]);
        $this->assertSame('php', ConfigItem::where('code', 'app_cmspro_aiproxy_forward_channel')->value('value'));

        // 设置接口返回 Go 接入信息（未安装时 localservice_installed=false）
        $response = $this->getJson('/admin/cmspro/aiproxy/api/settings');
        $response->assertOk()->assertJson(['code' => 0]);
        $this->assertFalse($response->json('data.localservice_installed'));
        $this->assertSame('', $response->json('data.go_relay_url'));
    }
}

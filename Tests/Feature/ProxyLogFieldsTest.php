<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Ability;
use App\Apps\CmsproAiproxy\Models\Category;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Services\ProxyService;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Support\Facades\DB;

/**
 * Ability 路由日志字段完整性测试
 *
 * 覆盖 model_type / total_tokens 日志字段：
 * - model_type：Ability 路由构建映射时应找到分类（映射记录关联或按别名查询），日志不再为空
 * - 流式 usage 估算：上游不返回 usage 时按文本估算，日志 Token 数有值
 */
class ProxyLogFieldsTest extends AiproxyTestCase
{
    /**
     * 场景1：Ability 路由命中渠道，日志 model_type 应记录分类的模型类型
     * 修复前：buildAbilityMapping 的 category 恒为 null，日志 model_type 为空
     */
    public function test_ability路由日志记录模型类型(): void
    {
        $category = Category::create([
            'name' => 'GLM 测试分类',
            'alias' => 'GLM-5.2',
            'model_type' => 'text',
            'status' => 1,
        ]);
        $channel = $this->createChannel('渠道A');
        $this->createAbility($channel->id, ['model' => 'glm-5.2']);
        $this->createMapping($category->id, $channel->id, 'glm-5.2');

        // 上游不可达，请求失败，但失败日志同样应记录 model_type
        app(ProxyService::class)->chatCompletions([
            'model' => 'GLM-5.2',
            'messages' => [['role' => 'user', 'content_parts' => [['type' => 'text', 'text' => 'hi']]]],
        ], '127.0.0.1');

        $log = DB::table('app_cmspro_aiproxy_logs')->first();
        $this->assertNotNull($log, '应产生调用日志');
        $this->assertSame('text', $log->model_type, '日志 model_type 应记录分类的模型类型');
        $this->assertSame('glm-5.2', $log->actual_model, '实际模型应为映射表的上游模型名');
    }

    /**
     * 场景2：无映射记录时（Ability 表直接路由），按分类别名兜底查询 model_type
     */
    public function test_无映射记录时按别名查询模型类型(): void
    {
        Category::create([
            'name' => '视觉分类',
            'alias' => 'vision-pro',
            'model_type' => 'vision',
            'status' => 1,
        ]);
        $channel = $this->createChannel('渠道B');
        $this->createAbility($channel->id, ['model' => 'vision-pro']);
        // 注意：不创建 model_mappings 记录

        app(ProxyService::class)->chatCompletions([
            'model' => 'vision-pro',
            'messages' => [['role' => 'user', 'content_parts' => [['type' => 'text', 'text' => '看图']]]],
        ], '127.0.0.1');

        $log = DB::table('app_cmspro_aiproxy_logs')->first();
        $this->assertNotNull($log);
        $this->assertSame('vision', $log->model_type, '无映射记录时应按分类别名查询 model_type');
    }

    /**
     * 场景3：estimateUsage 估算中文与英文混合文本的 token 数
     */
    public function test_usage估算中文英文混合文本(): void
    {
        $service = new class extends ProxyService {
            public function exposeEstimateUsage(array $params, string $completion): array
            {
                return $this->estimateUsage($params, $completion);
            }
        };

        $params = [
            'messages' => [
                ['role' => 'user', 'content_parts' => [['type' => 'text', 'text' => '回复收到两个字']]],
            ],
        ];
        $usage = $service->exposeEstimateUsage($params, '收到');

        // prompt 7 个汉字 + 换行，completion 2 个汉字
        $this->assertSame(8, $usage['prompt_tokens']);
        $this->assertSame(2, $usage['completion_tokens']);
        $this->assertSame(10, $usage['total_tokens']);
    }

    /**
     * 场景4：estimateUsage 空文本返回全 0
     */
    public function test_usage估算空文本返回零(): void
    {
        $service = new class extends ProxyService {
            public function exposeEstimateUsage(array $params, string $completion): array
            {
                return $this->estimateUsage($params, $completion);
            }
        };

        $usage = $service->exposeEstimateUsage(['messages' => []], '');
        $this->assertSame(0, $usage['prompt_tokens']);
        $this->assertSame(0, $usage['completion_tokens']);
        $this->assertSame(0, $usage['total_tokens']);
    }

    // ---------- 数据构造 ----------

    protected function createChannel(string $name, int $status = 1): Channel
    {
        return Channel::create([
            'name' => $name,
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test',
            'status' => $status,
            'group_name' => 'default',
            'timeout' => 3,
        ]);
    }

    protected function createAbility(int $channelId, array $overrides = []): Ability
    {
        return Ability::create(array_merge([
            'group_name' => 'default',
            'model' => 'test-model',
            'channel_id' => $channelId,
            'enabled' => 1,
            'priority' => 0,
            'weight' => 0,
        ], $overrides));
    }

    protected function createMapping(int $categoryId, int $channelId, string $actualModel): ModelMapping
    {
        return ModelMapping::create([
            'category_id' => $categoryId,
            'channel_id' => $channelId,
            'actual_model' => $actualModel,
            'priority' => 0,
            'status' => 1,
        ]);
    }
}

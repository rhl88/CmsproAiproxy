<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Category;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;

/**
 * 分类批量删除测试
 *
 * 前端批量删除按钮对选中分类循环调用 DELETE /admin/cmspro/aiproxy/api/categories/{id}，
 * 此处模拟相同调用序列验证后端行为：
 * - 多个分类全部删除成功，级联删除关联映射
 * - 混合不存在 ID 时不影响其他分类删除（部分成功场景）
 * - 删除后分类与映射表数据一致性
 */
class CategoryBatchDeleteTest extends AiproxyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->loginAsAdmin();
    }

    /**
     * 场景1：选中多个分类批量删除，全部成功且映射级联删除
     */
    public function test_批量删除多个分类并级联删除映射(): void
    {
        $categoryA = $this->createCategory('分类A');
        $categoryB = $this->createCategory('分类B');
        $categoryC = $this->createCategory('分类C');
        $this->createMapping($categoryA->id);
        $this->createMapping($categoryB->id);
        // 分类C 无映射

        // 模拟前端批量删除：循环调用单删除接口
        $selectedIds = [$categoryA->id, $categoryB->id, $categoryC->id];
        foreach ($selectedIds as $id) {
            $this->deleteJson("/admin/cmspro/aiproxy/api/categories/{$id}")
                ->assertOk()
                ->assertJson(['code' => 0]);
        }

        // 分类全部删除
        $this->assertDatabaseMissing('app_cmspro_aiproxy_categories', ['id' => $categoryA->id]);
        $this->assertDatabaseMissing('app_cmspro_aiproxy_categories', ['id' => $categoryB->id]);
        $this->assertDatabaseMissing('app_cmspro_aiproxy_categories', ['id' => $categoryC->id]);
        $this->assertSame(0, DB::table('app_cmspro_aiproxy_categories')->count());

        // 映射级联删除
        $this->assertSame(0, DB::table('app_cmspro_aiproxy_model_mappings')->count());
    }

    /**
     * 场景2：部分分类已被删除（如他人并发操作）时，其余分类仍删除成功
     */
    public function test_批量删除含不存在id时其余分类正常删除(): void
    {
        $categoryA = $this->createCategory('分类A');
        $nonexistentId = 99999;

        // 先删不存在的 ID：返回业务错误但不抛异常
        $this->deleteJson("/admin/cmspro/aiproxy/api/categories/{$nonexistentId}")
            ->assertOk()
            ->assertJson(['code' => 50002, 'message' => '分类不存在']);

        // 其余分类正常删除
        $this->deleteJson("/admin/cmspro/aiproxy/api/categories/{$categoryA->id}")
            ->assertOk()
            ->assertJson(['code' => 0]);

        $this->assertSame(0, DB::table('app_cmspro_aiproxy_categories')->count());
    }

    // ---------- 数据构造 ----------

    protected function createCategory(string $name): Category
    {
        return Category::create([
            'name' => $name,
            'alias' => 'alias-' . uniqid(),
            'model_type' => 'text',
            'status' => 1,
        ]);
    }

    protected function createMapping(int $categoryId): ModelMapping
    {
        return ModelMapping::create([
            'category_id' => $categoryId,
            'channel_id' => 1,
            'actual_model' => 'test-model',
            'priority' => 0,
            'status' => 1,
        ]);
    }
}

<?php

namespace App\Apps\CmsproAiproxy\Tests\Feature;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Tests\AiproxyTestCase;

/**
 * 渠道「可用模型」弹窗上下文能力编辑器测试
 *
 * 前端交互（channel/index.blade.php openModelsLayer）：
 * 已映射模型的上下文/最大输出渲染为小文本框 + 保存按钮；点击「测试上限」探测值填入文本框；
 * 保存时先 GET 映射详情合并 parameter_rules 再 PUT 回写；未映射模型探测后点「映射」创建时自动带入文本框值。
 *
 * 本测试覆盖后端链路：页面渲染、创建携带 parameter_rules、更新合并语义、
 * used-models 接口返回上下文字段（编辑器初始值来源）、映射详情返回 parameter_rules（保存前读取合并依赖）。
 */
class ChannelContextEditorTest extends AiproxyTestCase
{
    private function createChannel(): Channel
    {
        return Channel::create([
            'name' => '编辑器测试渠道',
            'provider' => 'custom',
            'api_base' => 'http://127.0.0.1:1/v1',
            'api_key' => 'sk-test',
            'models' => [],
            'priority' => 100,
            'status' => Channel::STATUS_ENABLED,
            'group_name' => 'default',
            'auto_ban' => 1,
        ]);
    }

    private function createMapping(int $channelId, array $rules = null): ModelMapping
    {
        return ModelMapping::create([
            'category_id' => 0,
            'channel_id' => $channelId,
            'actual_model' => 'test-model',
            'parameter_rules' => $rules,
            'priority' => 0,
            'status' => 1,
        ]);
    }

    public function test渠道页面渲染上下文编辑器脚本(): void
    {
        $this->loginAsAdmin();
        $response = $this->get('/admin/cmspro/aiproxy/channels');

        $response->assertOk();
        $response->assertSee('buildContextEditor', false);
        $response->assertSee('btn-save-ctx', false);
        $response->assertSee('ctx-len-input', false);
        $response->assertSee('ctx-max-input', false);
        $response->assertSee('bindContextSave', false);
    }

    public function test创建映射携带上下文能力参数规则(): void
    {
        $channel = $this->createChannel();
        $this->loginAsAdmin();

        $response = $this->postJson('/admin/cmspro/aiproxy/api/mappings', [
            'category_id' => 0,
            'channel_id' => $channel->id,
            'actual_model' => 'editor-model',
            'status' => 1,
            'parameter_rules' => ['context_length' => 128000, 'max_output_tokens' => 8192],
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $mapping = ModelMapping::where('channel_id', $channel->id)->where('actual_model', 'editor-model')->first();
        $this->assertNotNull($mapping, '映射应创建成功');
        $rules = is_string($mapping->parameter_rules) ? json_decode($mapping->parameter_rules, true) : $mapping->parameter_rules;
        $this->assertSame(128000, $rules['context_length']);
        $this->assertSame(8192, $rules['max_output_tokens']);
    }

    public function test保存上下文能力时合并既有参数规则(): void
    {
        $channel = $this->createChannel();
        // 既有规则含其他参数（如 temperature），保存上下文能力时不得覆盖
        $mapping = $this->createMapping($channel->id, ['temperature' => 0.7, 'context_length' => 4096]);
        $this->loginAsAdmin();

        $response = $this->putJson("/admin/cmspro/aiproxy/api/mappings/{$mapping->id}", [
            'parameter_rules' => ['temperature' => 0.7, 'context_length' => 256000, 'max_output_tokens' => 16384],
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $mapping->refresh();
        $rules = is_string($mapping->parameter_rules) ? json_decode($mapping->parameter_rules, true) : $mapping->parameter_rules;
        $this->assertSame(0.7, $rules['temperature'], '既有参数规则应保留');
        $this->assertSame(256000, $rules['context_length'], '上下文长度应更新');
        $this->assertSame(16384, $rules['max_output_tokens'], '最大输出应写入');
    }

    public function test清空文本框语义移除上下文配置项(): void
    {
        $channel = $this->createChannel();
        $mapping = $this->createMapping($channel->id, ['context_length' => 4096, 'max_output_tokens' => 2048]);
        $this->loginAsAdmin();

        // 前端保存逻辑：文本框清空时从 parameter_rules 中删除对应键
        $response = $this->putJson("/admin/cmspro/aiproxy/api/mappings/{$mapping->id}", [
            'parameter_rules' => [],
        ]);

        $response->assertOk()->assertJson(['code' => 0]);
        $mapping->refresh();
        $rules = is_string($mapping->parameter_rules) ? json_decode($mapping->parameter_rules, true) : $mapping->parameter_rules;
        $this->assertArrayNotHasKey('context_length', $rules ?: []);
        $this->assertArrayNotHasKey('max_output_tokens', $rules ?: []);
    }

    public function test映射详情返回参数规则供前端合并(): void
    {
        $channel = $this->createChannel();
        $mapping = $this->createMapping($channel->id, ['context_length' => 32000]);
        $this->loginAsAdmin();

        $response = $this->getJson("/admin/cmspro/aiproxy/api/mappings/{$mapping->id}");

        $response->assertOk()->assertJson(['code' => 0]);
        $this->assertNotEmpty($response->json('data.parameter_rules'), '保存前读取合并依赖 parameter_rules 字段');
    }

    public function test渠道已用模型接口返回上下文字段(): void
    {
        $channel = $this->createChannel();
        $this->createMapping($channel->id, ['context_length' => 64000, 'max_output_tokens' => 4096]);
        $this->loginAsAdmin();

        $response = $this->getJson("/admin/cmspro/aiproxy/api/mappings/channels/{$channel->id}/used-models");

        $response->assertOk()->assertJson(['code' => 0]);
        $models = $response->json('data.models');
        $this->assertNotEmpty($models, '应返回已映射模型列表');
        $this->assertSame(64000, $models[0]['context_length'], '编辑器初始值依赖 context_length 字段');
        $this->assertSame(4096, $models[0]['max_output_tokens'], '编辑器初始值依赖 max_output_tokens 字段');
    }
}

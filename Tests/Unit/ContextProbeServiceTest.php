<?php

namespace App\Apps\CmsproAiproxy\Tests\Unit;

use App\Apps\CmsproAiproxy\Services\ContextProbeService;
use App\Apps\CmsproAiproxy\Tests\Unit\TestCase;

/**
 * 上下文上限探测服务测试
 * 覆盖干草堆构造、响应判定（完整可见/硬超限/静默截断/其他错误）、元信息解析与 guard_limit 计算
 */
class ContextProbeServiceTest extends TestCase
{
    private function service(): ContextProbeService
    {
        return new ContextProbeService();
    }

    /**
     * token 估算：中文按 1 字 1 token，英文按 4 字符 1 token
     */
    public function test_estimate_tokens_for_cjk_and_ascii(): void
    {
        $service = $this->service();

        $this->assertSame(100, $service->estimateTokens(str_repeat('中', 100)));
        $this->assertSame(25, $service->estimateTokens(str_repeat('a', 100)));
        $this->assertSame(0, $service->estimateTokens(''));
    }

    /**
     * 干草堆构造：估算规模接近目标，needle 位于文本中部
     */
    public function test_build_haystack_hits_target_and_centers_needle(): void
    {
        $service = $this->service();
        $needle = $service->makeNeedle();
        $haystack = $service->buildHaystack(8192, $needle);

        $this->assertStringContainsString($needle, $haystack['prompt']);
        $deviation = abs($haystack['estimated_tokens'] - 8192) / 8192;
        $this->assertLessThan(0.2, $deviation, '干草堆规模应接近目标 token');

        $needlePos = mb_strpos($haystack['prompt'], $needle, 0, 'UTF-8');
        $ratio = $needlePos / max(1, mb_strlen($haystack['prompt'], 'UTF-8'));
        $this->assertGreaterThan(0.35, $ratio);
        $this->assertLessThan(0.65, $ratio);
    }

    /**
     * needle 格式：两段大写字母/数字，中间以短横线分隔
     */
    public function test_make_needle_format(): void
    {
        $needle = $this->service()->makeNeedle();

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{5}-[A-Z2-9]{4}$/', $needle);
    }

    /**
     * 判定：200 且返回编码视为完整可见
     */
    public function test_judge_ok_when_needle_present(): void
    {
        $needle = 'Z7S9K-82GQ';
        $body = json_encode([
            'choices' => [['message' => ['content' => '编码是 ' . $needle]]],
            'usage' => ['prompt_tokens' => 8000],
        ]);

        $result = $this->service()->judge('openai', 200, (string) $body, $needle);

        $this->assertSame('ok', $result['result']);
        $this->assertSame(8000, $result['prompt_tokens']);
    }

    /**
     * 判定：200 但响应丢失编码视为静默截断
     */
    public function test_judge_truncated_when_needle_missing(): void
    {
        $body = json_encode(['choices' => [['message' => ['content' => '未找到相关编码']]]]);

        $result = $this->service()->judge('openai', 200, (string) $body, 'Z7S9K-82GQ');

        $this->assertSame('truncated', $result['result']);
    }

    /**
     * 判定：400 上下文超限错误视为硬超限
     */
    public function test_judge_overflow_for_context_length_error(): void
    {
        $body = json_encode([
            'error' => ['message' => "This model's maximum context length is 8192 tokens"],
        ]);

        $result = $this->service()->judge('openai', 400, (string) $body, 'Z7S9K-82GQ');

        $this->assertSame('overflow', $result['result']);
    }

    /**
     * 判定：200 内嵌错误且属于上下文超限时同样视为硬超限
     */
    public function test_judge_overflow_for_embedded_error(): void
    {
        $body = json_encode(['error' => ['message' => 'context_length_exceeded: 输入超过长度上限']]);

        $result = $this->service()->judge('openai', 200, (string) $body, 'Z7S9K-82GQ');

        $this->assertSame('overflow', $result['result']);
    }

    /**
     * 判定：鉴权类错误应终止探测而非误判为超限
     */
    public function test_judge_error_for_auth_failure(): void
    {
        $body = json_encode(['error' => ['message' => 'invalid api key']]);

        $result = $this->service()->judge('openai', 401, (string) $body, 'Z7S9K-82GQ');

        $this->assertSame('error', $result['result']);
    }

    /**
     * 判定：模型改写编码格式（小写/去连字符）仍视为完整可见
     */
    public function test_judge_ok_when_needle_reformatted(): void
    {
        $body = json_encode([
            'choices' => [['message' => ['content' => '关键编码是 z7s9k 82gq 请查收']]],
        ]);

        $result = $this->service()->judge('openai', 200, (string) $body, 'Z7S9K-82GQ');

        $this->assertSame('ok', $result['result']);
    }

    /**
     * 判定：模型回复本身即上下文超限提示时按硬超限处理
     */
    public function test_judge_overflow_when_answer_reports_context_limit(): void
    {
        $body = json_encode([
            'choices' => [['message' => ['content' => '上下文长度超出上限，请缩短输入后重试']]],
        ]);

        $result = $this->service()->judge('openai', 200, (string) $body, 'Z7S9K-82GQ');

        $this->assertSame('overflow', $result['result']);
    }

    /**
     * 判定：推理模型仅返回 reasoning_content 时也能读到编码
     */
    public function test_judge_ok_when_answer_only_in_reasoning_content(): void
    {
        $body = json_encode([
            'choices' => [[
                'message' => ['content' => '', 'reasoning_content' => '已找到关键编码 Z7S9K-82GQ'],
            ]],
        ]);

        $result = $this->service()->judge('openai', 200, (string) $body, 'Z7S9K-82GQ');

        $this->assertSame('ok', $result['result']);
        $this->assertStringContainsString('Z7S9K-82GQ', $result['reply']);
    }

    /**
     * 元信息解析：OpenAI 兼容网关扩展字段
     */
    public function test_extract_nominal_context_from_openai_models(): void
    {
        $body = json_encode([
            'data' => [
                ['id' => 'other-model'],
                [
                    'id' => 'models/gpt-test',
                    'context_length' => 131072,
                    'max_output_tokens' => 8192,
                ],
            ],
        ]);

        [$context, $output] = $this->service()->extractNominalContext('openai', (string) $body, 'gpt-test');

        $this->assertSame(131072, $context);
        $this->assertSame(8192, $output);
    }

    /**
     * 元信息解析：Gemini inputTokenLimit / outputTokenLimit
     */
    public function test_extract_nominal_context_from_gemini_models(): void
    {
        $body = json_encode([
            'models' => [[
                'name' => 'models/gemini-test',
                'inputTokenLimit' => 1048576,
                'outputTokenLimit' => 65536,
            ]],
        ]);

        [$context, $output] = $this->service()->extractNominalContext('gemini', (string) $body, 'gemini-test');

        $this->assertSame(1048576, $context);
        $this->assertSame(65536, $output);
    }

    /**
     * 元信息缺失时返回空值，不影响二分探测
     */
    public function test_extract_nominal_context_returns_null_when_absent(): void
    {
        [$context, $output] = $this->service()->extractNominalContext(
            'openai',
            (string) json_encode(['data' => [['id' => 'gpt-test']]]),
            'gpt-test'
        );

        $this->assertNull($context);
        $this->assertNull($output);
    }

    /**
     * guard_limit 计算：大模型扣 8k 余量，小模型扣 2k 余量，且始终扣除预留输出
     */
    public function test_compute_guard_limit(): void
    {
        $service = $this->service();

        $large = $service->computeGuardLimit(131072);
        $this->assertSame(8192, $large['safety_gap']);
        $this->assertSame(118784, $large['guard_limit']);

        $small = $service->computeGuardLimit(32768);
        $this->assertSame(2048, $small['safety_gap']);
        $this->assertSame(26624, $small['guard_limit']);
    }

    /**
     * 探测请求构造：各协议端点与关键参数正确
     */
    public function test_build_request_by_protocol(): void
    {
        $service = $this->service();

        [$url, $headers, $body] = $service->buildRequest([
            'protocol' => 'openai',
            'base_url' => 'https://api.example.com/v1/',
            'api_key' => 'sk-test',
            'model' => 'gpt-test',
        ], 'hello');

        $this->assertSame('https://api.example.com/v1/chat/completions', $url);
        $this->assertSame('Bearer sk-test', $headers['Authorization']);
        $this->assertFalse($body['stream']);
        $this->assertSame('gpt-test', $body['model']);

        [$geminiUrl, , $geminiBody] = $service->buildRequest([
            'protocol' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'api_key' => 'g-key',
            'model' => 'gemini-test',
        ], 'hello');

        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/gemini-test:generateContent', $geminiUrl);
        $this->assertSame('hello', $geminiBody['contents'][0]['parts'][0]['text']);
    }
}
<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Adapters\ClineAdapter;

/**
 * 模型上下文上限探测服务
 *
 * 背景：OpenAI 兼容标准没有接口返回真实可用上下文窗口，/v1/models 中的标称值
 * 不等于平台实际限制，也不等于模型有效召回窗口。本服务提供二分探测所需的基础能力：
 * - 构造带 needle（唯一随机串）的干草堆 prompt，用于识别「静默截断」；
 * - 估算文本 token 数（中文按 1 字 ≈ 1 token，其他字符按 4 字符 ≈ 1 token）；
 * - 判定上游响应属于「安全可用 / 硬超限 / 静默截断 / 其他错误」；
 * - 从上游模型列表元信息中提取标称上下文与最大输出。
 *
 * 说明：估算口径与 ProxyService 的 token 估算保持一致，仅用于探测二分，
 * 实际精度由上游返回的 usage.prompt_tokens 校准。
 */
class ContextProbeService
{
    /** 未获取到元信息时的保守探测上界（token） */
    public const DEFAULT_MAX_LIMIT = 131072;

    /** 探测上界绝对上限（token），避免异常元信息导致超长请求 */
    public const ABSOLUTE_MAX_LIMIT = 4194304;

    /** 探测下界（token） */
    public const MIN_LIMIT = 1024;

    /** 二分收敛精度（token） */
    public const CONVERGENCE = 1024;

    /**
     * 单次探测请求允许的最大输出 token
     *
     * 需预留足够空间：推理模型的思考 token 也计入输出上限，取值过小会导致
     * content 为空或答案被截断，从而被误判为静默截断。
     */
    public const PROBE_MAX_OUTPUT = 512;

    /** needle 随机字符集（去掉易混淆的 I/O/0/1） */
    private const NEEDLE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** 干草堆填充语料（中文，估算 token 与字符数接近 1:1） */
    private const FILLER_CORPUS = '在信息检索与知识管理的长期实践中，长文档的理解效果取决于模型对细节的持续关注程度。'
        . '当资料篇幅不断增长时，关键信息很容易被淹没在大量无关内容之中，因此需要设计明确的检索任务，'
        . '验证模型是否真正读到了指定的位置。服务端的上下文处理策略、分词器的实现差异以及请求参数的限制，'
        . '都会影响最终可见的内容范围。工程团队通常会在网关层提前计算输入规模，并结合历史经验设置安全阈值，'
        . '以避免请求被上游拒绝，或者出现响应正常但内容被静默截断的情况。对于超长会话，常见做法是保留最近的'
        . '若干轮对话，对更早的内容进行摘要压缩，再与系统提示词一起组装成新的请求。';

    /**
     * 生成唯一探测编码，形如 Z7S9K-82GQ
     */
    public function makeNeedle(): string
    {
        $chunk = function (int $length): string {
            $text = '';
            for ($i = 0; $i < $length; $i++) {
                $text .= self::NEEDLE_ALPHABET[random_int(0, strlen(self::NEEDLE_ALPHABET) - 1)];
            }
            return $text;
        };

        return $chunk(5) . '-' . $chunk(4);
    }

    /**
     * 估算文本 token 数（与 ProxyService 口径一致）
     */
    public function estimateTokens(string $text): int
    {
        if ($text === '') {
            return 0;
        }

        $cjk = preg_match_all('/[\x{3000}-\x{303F}\x{4E00}-\x{9FFF}\x{FF00}-\x{FFEF}]/u', $text);
        $cjk = is_int($cjk) ? $cjk : 0;
        $other = max(0, mb_strlen($text, 'UTF-8') - $cjk);

        return max(1, $cjk + (int) ceil($other / 4));
    }

    /**
     * 构造指定目标 token 规模的干草堆 prompt，needle 埋在约一半位置
     *
     * @param int $targetTokens 期望的输入 token 数（已按校准系数折算）
     * @param string $needle 唯一编码
     * @return array{prompt: string, estimated_tokens: int}
     */
    public function buildHaystack(int $targetTokens, string $needle): array
    {
        $targetTokens = max(128, $targetTokens);

        $instruction = "下面是一段很长的资料，资料中埋藏了一个唯一的编码（由大写字母、数字和短横线组成）。\n"
            . "请通读全文，只输出你找到的编码，不要输出任何解释或多余内容。\n\n";
        $tail = "\n\n请只输出编码。";

        // 填充部分按「中文字符 ≈ 1 token」折算，扣除指令与 needle 自身开销
        $overhead = $this->estimateTokens($instruction . $tail . $needle);
        $fillerTokens = max(64, $targetTokens - $overhead);
        $filler = $this->buildFiller($fillerTokens);

        $half = (int) floor($fillerTokens / 2);
        $prompt = $instruction
            . mb_substr($filler, 0, $half, 'UTF-8')
            . "\n\n【关键编码】" . $needle . "\n\n"
            . mb_substr($filler, $half, null, 'UTF-8')
            . $tail;

        return [
            'prompt' => $prompt,
            'estimated_tokens' => $this->estimateTokens($prompt),
        ];
    }

    /**
     * 生成指定估算 token 规模的填充文本
     *
     * 语料为纯中文，单字估算约 1 token，因此按字符数截取即可接近目标规模。
     */
    private function buildFiller(int $targetTokens): string
    {
        $unit = self::FILLER_CORPUS;
        $times = (int) ceil($targetTokens / max(1, mb_strlen($unit, 'UTF-8')));

        return mb_substr(str_repeat($unit, max(1, $times)), 0, $targetTokens, 'UTF-8');
    }

    /**
     * 按协议构造非流式探测请求（URL、请求头、请求体）
     *
     * @param array $data 探测参数：protocol/base_url/api_key/model
     * @return array{0: string, 1: array, 2: array}
     */
    public function buildRequest(array $data, string $prompt, int $maxOutput = self::PROBE_MAX_OUTPUT): array
    {
        $protocol = $data['protocol'] ?? 'openai';
        $baseUrl = rtrim((string) ($data['base_url'] ?? ''), '/');
        $apiKey = (string) ($data['api_key'] ?? '');
        $model = (string) ($data['model'] ?? '');

        switch ($protocol) {
            case 'gemini':
                return [
                    $baseUrl . '/' . $model . ':generateContent',
                    [
                        'Content-Type' => 'application/json',
                        'Authorization' => 'Bearer ' . $apiKey,
                    ],
                    [
                        'contents' => [
                            ['role' => 'user', 'parts' => [['text' => $prompt]]],
                        ],
                        'generationConfig' => ['maxOutputTokens' => $maxOutput],
                    ],
                ];
            case 'anthropic':
                return [
                    $baseUrl . '/messages',
                    [
                        'Content-Type' => 'application/json',
                        'x-api-key' => $apiKey,
                        'anthropic-version' => '2023-06-01',
                    ],
                    [
                        'model' => $model,
                        'messages' => [['role' => 'user', 'content' => $prompt]],
                        'max_tokens' => $maxOutput,
                        'stream' => false,
                    ],
                ];
            default: // openai / cline
                $headers = [
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $apiKey,
                ];
                if ($protocol === 'cline') {
                    $headers += ClineAdapter::PRODUCT_HEADERS;
                }

                return [
                    $baseUrl . '/chat/completions',
                    $headers,
                    [
                        'model' => $model,
                        'messages' => [['role' => 'user', 'content' => $prompt]],
                        'max_tokens' => $maxOutput,
                        'stream' => false,
                    ],
                ];
        }
    }

    /**
     * 判定一次探测请求的结果
     *
     * @return array{result: string, message: string, prompt_tokens: int|null, reply: string}
     *         result 取值：ok（完整可见）/ overflow（硬超限）/ truncated（静默截断）/ error（其他错误）
     */
    public function judge(string $protocol, int $status, string $rawBody, string $needle): array
    {
        $json = json_decode($rawBody, true);
        $json = is_array($json) ? $json : [];
        $promptTokens = $this->extractPromptTokens($json);

        if ($status >= 200 && $status < 300) {
            // 部分网关以 200 返回错误结构
            if (!empty($json['error'])) {
                return $this->judgeFailure($rawBody, $promptTokens);
            }

            $answer = $this->parseAnswer($protocol, $json);
            $reply = $this->snippet($answer);

            // 部分网关把超限提示以 200 文本返回，仍按硬超限处理
            if ($this->isOverflowAnswer($reply)) {
                return [
                    'result' => 'overflow',
                    'message' => $reply,
                    'prompt_tokens' => $promptTokens,
                    'reply' => $reply,
                ];
            }

            $found = $this->matchesNeedle($answer, $needle);

            if ($found) {
                $message = '成功返回编码，上下文完整可见';
            } elseif ($reply === '') {
                $message = '响应正常但回复为空，疑似被静默截断或输出被思考 token 占用';
            } else {
                $message = '响应正常但未找到编码，疑似被静默截断或模型未按要求回显';
            }

            return [
                'result' => $found ? 'ok' : 'truncated',
                'message' => $message,
                'prompt_tokens' => $promptTokens,
                'reply' => $reply,
            ];
        }

        return $this->judgeFailure($rawBody, $promptTokens);
    }

    /**
     * 判定回复中是否包含 needle
     *
     * 归一化比较（忽略大小写、短横线与空格），兼容模型把编码改写为
     * 「z7s9k-82gq」「Z7S9K 82GQ」「Z7S9K82GQ」等情况，避免误判为静默截断。
     */
    private function matchesNeedle(string $answer, string $needle): bool
    {
        if ($answer === '') {
            return false;
        }

        $normalize = static fn (string $text): string
            => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $text));

        return str_contains($normalize($answer), $normalize($needle));
    }

    /**
     * 模型回复本身即为上下文超限提示（严格匹配，避免误伤普通回答中的「超出」等词）
     */
    private function isOverflowAnswer(string $answer): bool
    {
        if ($answer === '') {
            return false;
        }

        $pattern = '/context[\s_-]?(length|window|limit)|maximum\s+context|too\s+many\s+tokens|'
            . 'prompt\s+is\s+too\s+long|input\s+is\s+too\s+long|'
            . '上下文(长度|窗口|上限)|(超出|超过).{0,8}(上下文|长度|上限)/ui';

        return (bool) preg_match($pattern, $answer);
    }

    /**
     * 截取回复片段用于诊断展示
     */
    private function snippet(string $text): string
    {
        return mb_substr(trim($text), 0, 200, 'UTF-8');
    }

    /**
     * 判定非 2xx（或 2xx 内嵌 error）响应的错误类型
     */
    private function judgeFailure(string $rawBody, ?int $promptTokens): array
    {
        $message = $this->extractErrorText($rawBody);
        if ($this->isContextOverflow($message)) {
            return [
                'result' => 'overflow',
                'message' => $message !== '' ? $message : '上游返回上下文超限错误',
                'prompt_tokens' => $promptTokens,
                'reply' => '',
            ];
        }

        return [
            'result' => 'error',
            'message' => $message !== '' ? $message : '上游返回错误',
            'prompt_tokens' => $promptTokens,
            'reply' => '',
        ];
    }

    /**
     * 从上游响应中提取回复文本
     */
    public function parseAnswer(string $protocol, array $json): string
    {
        switch ($protocol) {
            case 'gemini':
                $parts = $json['candidates'][0]['content']['parts'] ?? [];
                $text = '';
                foreach ((array) $parts as $part) {
                    if (is_array($part) && isset($part['text'])) {
                        $text .= (string) $part['text'];
                    }
                }
                return $text;
            case 'anthropic':
                $text = '';
                foreach ((array) ($json['content'] ?? []) as $block) {
                    if (is_array($block) && ($block['type'] ?? 'text') === 'text' && isset($block['text'])) {
                        $text .= (string) $block['text'];
                    }
                }
                return $text;
            default: // openai / cline
                $message = $json['choices'][0]['message'] ?? [];
                $content = is_array($message) ? ($message['content'] ?? '') : '';

                if (is_string($content) && trim($content) !== '') {
                    return $content;
                }

                // 推理模型可能只返回思考内容，答案可能落在 reasoning 字段
                $reasoning = is_array($message)
                    ? ($message['reasoning_content'] ?? $message['reasoning'] ?? '')
                    : '';
                if (is_string($reasoning) && trim($reasoning) !== '') {
                    return $reasoning;
                }

                // 兼容旧版文本补全字段
                $legacy = $json['choices'][0]['text'] ?? '';
                if (is_string($legacy) && trim($legacy) !== '') {
                    return $legacy;
                }

                // 新版 content 可能为分段数组
                $text = '';
                foreach ((array) $content as $part) {
                    if (is_array($part) && isset($part['text'])) {
                        $text .= (string) $part['text'];
                    }
                }
                return $text;
        }
    }

    /**
     * 从 usage 中提取输入 token 数（用于校准估算偏差）
     */
    private function extractPromptTokens(array $json): ?int
    {
        $value = $json['usage']['prompt_tokens']
            ?? $json['usage']['input_tokens']
            ?? $json['usageMetadata']['promptTokenCount']
            ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * 提取上游错误描述文本
     */
    private function extractErrorText(string $rawBody): string
    {
        $json = json_decode($rawBody, true);
        if (!is_array($json)) {
            return mb_substr(trim($rawBody), 0, 500);
        }

        $message = $json['error']['message']
            ?? $json['error']['detail']
            ?? $json['message']
            ?? $json['error']
            ?? '';

        if (is_array($message)) {
            $message = json_encode($message, JSON_UNESCAPED_UNICODE);
        }

        return mb_substr(trim((string) $message), 0, 500);
    }

    /**
     * 是否为上下文超限类错误（硬限制）
     */
    private function isContextOverflow(string $message): bool
    {
        if ($message === '') {
            return false;
        }

        $pattern = '/context[\s_-]?(length|window|limit)|context_length_exceeded|maximum\s+context|'
            . 'max[\s_-]?context|too\s+many\s+tokens|prompt\s+is\s+too\s+long|input\s+is\s+too\s+long|'
            . 'reduce\s+the\s+length|exceeds?\s+the\s+(maximum|max)|token\s+(count|limit)\s+exceed|'
            . '上下文|超出|超过|过长|长度上限|token\s*数量/u';

        return (bool) preg_match($pattern, $message);
    }

    /**
     * 从上游模型列表元信息中提取标称上下文与最大输出
     *
     * @return array{0: int|null, 1: int|null} [标称上下文, 最大输出]
     */
    public function extractNominalContext(string $protocol, string $rawBody, string $model): array
    {
        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            return [null, null];
        }

        if ($protocol === 'gemini') {
            return $this->extractGeminiMeta($data, $model);
        }

        $items = [];
        foreach (['data', 'models'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                $items = $data[$key];
                break;
            }
        }

        foreach ($items as $item) {
            if (!is_array($item) || !$this->isSameModel((string) ($item['id'] ?? $item['name'] ?? ''), $model)) {
                continue;
            }

            $context = $item['context_length']
                ?? $item['max_context_length']
                ?? $item['max_context_tokens']
                ?? $item['max_input_tokens']
                ?? $item['context_window']
                ?? $item['max_model_len']
                ?? $item['top_provider']['context_length']
                ?? null;
            $output = $item['max_output_tokens']
                ?? $item['max_completion_tokens']
                ?? $item['top_provider']['max_output_tokens']
                ?? null;

            return [
                is_numeric($context) ? (int) $context : null,
                is_numeric($output) ? (int) $output : null,
            ];
        }

        return [null, null];
    }

    /**
     * Gemini 模型列表元信息（inputTokenLimit / outputTokenLimit）
     */
    private function extractGeminiMeta(array $data, string $model): array
    {
        foreach ((array) ($data['models'] ?? []) as $item) {
            if (!is_array($item) || !$this->isSameModel((string) ($item['name'] ?? ''), $model)) {
                continue;
            }

            $context = $item['inputTokenLimit'] ?? null;
            $output = $item['outputTokenLimit'] ?? null;

            return [
                is_numeric($context) ? (int) $context : null,
                is_numeric($output) ? (int) $output : null,
            ];
        }

        return [null, null];
    }

    /**
     * 模型名比对（兼容 models/xxx 前缀与大小写差异）
     */
    private function isSameModel(string $candidate, string $model): bool
    {
        $normalize = static function (string $name): string {
            $name = trim($name);
            if (str_starts_with($name, 'models/')) {
                $name = substr($name, 7);
            }
            return strtolower($name);
        };

        return $normalize($candidate) === $normalize($model);
    }

    /**
     * 计算网关侧建议的可用输入上限
     *
     * 总窗口 = 输入 messages + 输出 max_tokens，因此需扣除预留输出与安全余量。
     *
     * @return array{guard_limit: int, reserve_output: int, safety_gap: int}
     */
    public function computeGuardLimit(int $safeMaxInput, int $reserveOutput = 4096, ?int $safetyGap = null): array
    {
        $safetyGap = $safetyGap ?? ($safeMaxInput >= 131072 ? 8192 : 2048);
        $guardLimit = max(self::MIN_LIMIT, $safeMaxInput - $reserveOutput - $safetyGap);

        return [
            'guard_limit' => $guardLimit,
            'reserve_output' => $reserveOutput,
            'safety_gap' => $safetyGap,
        ];
    }
}
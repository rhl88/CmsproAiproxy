<?php

namespace App\Apps\CmsproAiproxy\Adapters;

use App\Apps\CmsproAiproxy\OutboundProtocols\GeminiOutboundProtocol;
use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalRequestBuilder;
use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalStreamEvent;

class GeminiAdapter extends BaseAdapter
{
    /**
     * Gemini 鉴权请求头
     *
     * 密钥通过 x-goog-api-key Header 传递，不再拼接 URL 查询参数：
     * - 避免密钥出现在 URL 中（Guzzle 异常消息、访问日志、代理日志均可能带出 URL）
     * - 单次请求只调用一次 getApiKey()（BaseAdapter 请求级缓存保证）
     */
    protected function authHeaders(): array
    {
        $headers = [
            'Content-Type' => 'application/json',
        ];

        $apiKey = $this->getApiKey();
        if ($apiKey !== '') {
            $headers['x-goog-api-key'] = $apiKey;
        }

        return $headers;
    }

    /**
     * 非流式Chat补全（Gemini格式转换）
     */
    public function chatCompletions(array $params): array
    {
        $client = $this->createClient();
        $model = $params['model'] ?? 'gemini-pro';
        $url = rtrim($this->channel->api_base, '/') . '/' . $model . ':generateContent';

        $geminiParams = $this->convertToGeminiFormat($params);

        $response = $client->post($url, [
            'json' => $geminiParams,
            'headers' => $this->authHeaders(),
        ]);

        $body = $response->getBody()->getContents();
        $result = json_decode($body, true);

        // 上游返回非 JSON（如 HTML 错误页、空响应、路径错误）时给出可排查的友好错误
        if (!is_array($result)) {
            throw new \RuntimeException(
                '上游返回非 JSON 响应（HTTP ' . $response->getStatusCode() . '）：'
                . mb_substr((string) $body, 0, 200)
            );
        }

        return $this->convertToOpenAIFormat($result, $model);
    }

    /**
     * 流式Chat补全 —— 输出统一流事件（由调用方决定最终格式）
     */
    public function chatCompletionsStream(array $params): \Generator
    {
        $client = $this->createClient(['stream' => true]);
        $model = $params['model'] ?? 'gemini-pro';
        $url = rtrim($this->channel->api_base, '/') . '/' . $model . ':streamGenerateContent?alt=sse';

        $geminiParams = $this->convertToGeminiFormat($params);

        $response = $client->post($url, [
            'json' => $geminiParams,
            'headers' => $this->authHeaders(),
        ]);

        $body = $response->getBody();
        $buffer = '';
        $messageId = 'chatcmpl-' . bin2hex(random_bytes(12));
        // 是否输出过任何有效内容（text / functionCall）—— 空流检测用
        $hasDeltaOutput = false;

        yield CanonicalStreamEvent::messageStart($messageId, $model);

        // keep-alive 机制：上游长时间无数据时定期 yield SSE 注释行
        // 防止 Nginx fastcgi_read_timeout / 反向代理 / 客户端因空闲超时关闭连接
        $lastDataTime = microtime(true);
        $keepAliveInterval = 15;

        while (!$body->eof()) {
            $chunk = $body->read(1024);
            if ($chunk === '' || $chunk === false) {
                // 无数据：检查是否需要发 keep-alive
                if (microtime(true) - $lastDataTime >= $keepAliveInterval) {
                    yield ": keep-alive\n\n";
                    $lastDataTime = microtime(true);
                }
                usleep(10000); // 10ms 防止空转 CPU
                continue;
            }
            $lastDataTime = microtime(true);
            $buffer .= $chunk;

            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $pos);
                $buffer = substr($buffer, $pos + 1);
                $line = trim($line);

                if (empty($line) || !str_starts_with($line, 'data: ')) {
                    continue;
                }

                $data = substr($line, 6);
                $geminiChunk = json_decode($data, true);
                if (!$geminiChunk) {
                    continue;
                }

                // 流内错误检测：Gemini 流式错误以 {"error": {...}} 载荷返回（如配额耗尽、
                // 模型不可用），抛异常走上层降级链换渠道，静默跳过会透传空流
                if (isset($geminiChunk['error'])) {
                    $errMessage = is_array($geminiChunk['error'])
                        ? (string) ($geminiChunk['error']['message'] ?? '')
                        : (string) $geminiChunk['error'];
                    throw new \RuntimeException('上游流内错误: ' . ($errMessage !== '' ? $errMessage : 'unknown'));
                }

                $candidate = $geminiChunk['candidates'][0] ?? [];
                // 收集所有 text parts 中的文本
                $text = '';
                foreach ($candidate['content']['parts'] ?? [] as $part) {
                    if (isset($part['text'])) {
                        $text .= $part['text'];
                    }
                    // 函数调用是有效输出（空流检测豁免，避免工具调用流被误判为空流）
                    if (isset($part['functionCall'])) {
                        $hasDeltaOutput = true;
                    }
                }

                if ($text !== '') {
                    $hasDeltaOutput = true;
                    yield CanonicalStreamEvent::deltaText($text);
                }
            }
        }

        // 空流检测（对齐宝塔"API 无任何返回抛异常"防护思路）：
        // 流结束无任何有效内容时抛异常触发降级，而非透传空流
        if (!$hasDeltaOutput) {
            throw new \RuntimeException('上游空流：流结束无任何 delta 内容');
        }

        yield CanonicalStreamEvent::messageEnd('stop');
    }

    /**
     * 测试连通性
     */
    public function testConnection(): array
    {
        try {
            $client = new \GuzzleHttp\Client([
                'timeout' => 10,
                'connect_timeout' => 5,
            ]);
            $url = rtrim($this->channel->api_base, '/') . '/models';

            $response = $client->get($url, ['headers' => $this->authHeaders()]);
            $data = json_decode($response->getBody()->getContents(), true);
            $items = $data['models'] ?? [];
            $models = [];
            foreach ($items as $item) {
                $name = $item['name'] ?? '';
                if ($name === '') {
                    continue;
                }
                $models[] = [
                    'name' => $name,
                    'type' => '',
                ];
            }

            return [
                'success' => true,
                'message' => '连接成功',
                'models_count' => count($models),
                'models' => $models,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 将参数转为 Gemini 格式
     * 支持两种输入：OpenAI 原始格式（测试用）和已解析的标准请求（生产用）
     */
    protected function convertToGeminiFormat(array $params): array
    {
        // 如果已是标准格式（message 含 content_parts），直接使用
        $isCanonical = false;
        foreach ($params['messages'] ?? [] as $msg) {
            if (isset($msg['content_parts'])) {
                $isCanonical = true;
                break;
            }
        }

        if (!$isCanonical) {
            $params = (new CanonicalRequestBuilder())->fromOpenAI($params);
        }

        $params['max_tokens'] = $params['max_tokens'] ?? null;

        return (new GeminiOutboundProtocol($this->channel))->buildPayload($params);
    }

    /**
     * Gemini响应转OpenAI格式
     * 支持 text 和 inlineData 多模态响应
     */
    protected function convertToOpenAIFormat(array $geminiResult, string $model): array
    {
        $candidate = $geminiResult['candidates'][0] ?? [];
        $parts = $candidate['content']['parts'] ?? [];
        $usage = $geminiResult['usageMetadata'] ?? [];

        // 构建 OpenAI content
        $content = '';
        $contentBlocks = [];

        foreach ($parts as $part) {
            if (isset($part['text'])) {
                $contentBlocks[] = ['type' => 'text', 'text' => $part['text']];
                $content .= $part['text'];
            } elseif (isset($part['inlineData'])) {
                $mimeType = $part['inlineData']['mimeType'] ?? 'image/png';
                $data = $part['inlineData']['data'] ?? '';
                $contentBlocks[] = [
                    'type' => 'image_url',
                    'image_url' => [
                        'url' => 'data:' . $mimeType . ';base64,' . $data,
                        'detail' => 'auto',
                    ],
                ];
            }
        }

        // 纯文本响应：content 为字符串；多模态响应：content 为数组
        if (count($contentBlocks) === 1 && ($contentBlocks[0]['type'] ?? '') === 'text') {
            $content = $contentBlocks[0]['text'] ?? '';
        } elseif (count($contentBlocks) > 1) {
            $content = $contentBlocks;
        }

        return [
            'id' => 'chatcmpl-' . bin2hex(random_bytes(12)),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => $model,
            'choices' => [[
                'index' => 0,
                'message' => [
                    'role' => 'assistant',
                    'content' => $content,
                ],
                'finish_reason' => 'stop',
            ]],
            'usage' => [
                'prompt_tokens' => $usage['promptTokenCount'] ?? 0,
                'completion_tokens' => $usage['candidatesTokenCount'] ?? 0,
                'total_tokens' => $usage['totalTokenCount'] ?? 0,
            ],
        ];
    }

}

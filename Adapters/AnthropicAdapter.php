<?php

namespace App\Apps\CmsproAiproxy\Adapters;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\OutboundProtocols\AnthropicOutboundProtocol;
use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalStreamEvent;

class AnthropicAdapter extends BaseAdapter
{
    /**
     * 非流式 Chat 补全 —— Anthropic /v1/messages
     */
    public function chatCompletions(array $params): array
    {
        $client = $this->createAnthropicClient();
        $url = rtrim($this->channel->api_base, '/') . '/v1/messages';

        $protocol = new AnthropicOutboundProtocol($this->channel);
        $payload = $protocol->buildPayload($params);
        $payload['stream'] = false;

        $response = $client->post($url, [
            'json' => $payload,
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

        return $this->convertToOpenAIFormat($result, $payload['model'] ?? '');
    }

    /**
     * 流式 Chat 补全 —— 输出统一流事件
     */
    public function chatCompletionsStream(array $params): \Generator
    {
        $client = $this->createAnthropicClient([
            'stream' => true,
            'timeout' => 0,           // 总超时关闭，流式响应不掐断
            'read_timeout' => 600,    // 单次读超时 10 分钟，防上游卡死
        ]);
        $url = rtrim($this->channel->api_base, '/') . '/v1/messages';

        $protocol = new AnthropicOutboundProtocol($this->channel);
        $payload = $protocol->buildPayload($params);
        $payload['stream'] = true;

        $response = $client->post($url, [
            'json' => $payload,
        ]);

        $body = $response->getBody();
        $buffer = '';
        $messageId = 'chatcmpl-' . bin2hex(random_bytes(12));
        $model = $payload['model'] ?? '';
        $started = false;
        $ended = false;
        $contentBlocks = [];

        // 记录上游的 stop_reason，映射为 OpenAI 的 finish_reason
        // Anthropic stop_reason: end_turn→stop, max_tokens→length, stop_sequence→stop, tool_use→tool_calls
        $stopReason = null;

        // 是否输出过任何有效内容（text_delta / tool_use 块）—— 空流检测用
        $hasDeltaOutput = false;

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

            while (($pos = strpos($buffer, "\n\n")) !== false) {
                $pair = substr($buffer, 0, $pos);
                $buffer = substr($buffer, $pos + 2);

                $lines = explode("\n", trim($pair));
                $eventType = '';
                $eventData = '';

                foreach ($lines as $line) {
                    if (str_starts_with($line, 'event: ')) {
                        $eventType = trim(substr($line, 7));
                    }
                    if (str_starts_with($line, 'data: ')) {
                        $eventData = trim(substr($line, 6));
                    }
                }

                if ($eventData === '') {
                    continue;
                }

                $data = json_decode($eventData, true);
                if (!$data) {
                    continue;
                }

                // 流内错误检测：error 事件在 messageStart 输出前拦截抛异常，
                // 走上层降级链换渠道（错误为首事件时异常在 rewind() 阶段抛出直接触发降级）；
                // yield error 事件仅能把错误透传给客户端，无法触发渠道切换
                if ($eventType === 'error') {
                    $errMessage = (string) ($data['error']['message'] ?? '');
                    throw new \RuntimeException('上游流内错误: ' . ($errMessage !== '' ? $errMessage : '未知错误'));
                }

                if (!$started) {
                    $started = true;
                    yield CanonicalStreamEvent::messageStart($messageId, $model);
                }

                switch ($eventType) {
                    case 'content_block_start':
                        $block = $data['content_block'] ?? [];
                        $blockIndex = $data['index'] ?? 0;
                        $contentBlocks[$blockIndex] = $block;
                        // 工具调用块是有效输出，空流检测豁免（避免工具调用流被误判为空流）
                        if (($block['type'] ?? '') === 'tool_use') {
                            $hasDeltaOutput = true;
                        }
                        break;

                    case 'content_block_delta':
                        $delta = $data['delta'] ?? [];
                        $deltaType = $delta['type'] ?? '';

                        if ($deltaType === 'text_delta') {
                            $hasDeltaOutput = true;
                            yield CanonicalStreamEvent::deltaText((string) ($delta['text'] ?? ''));
                        }
                        break;

                    case 'message_delta':
                        // 提取 stop_reason（Anthropic 的结束原因）
                        $deltaData = $data['delta'] ?? [];
                        if (isset($deltaData['stop_reason'])) {
                            $stopReason = $deltaData['stop_reason'];
                        }
                        // Anthropic message_delta 的 usage 只含 output_tokens（input_tokens 在 message_start 中）
                        $deltaUsage = $data['usage'] ?? [];
                        if (isset($deltaUsage['output_tokens'])) {
                            yield CanonicalStreamEvent::usage(
                                0,
                                (int) ($deltaUsage['output_tokens'] ?? 0),
                                (int) ($deltaUsage['output_tokens'] ?? 0),
                            );
                        }
                        break;

                    case 'message_stop':
                        // 空流检测：正常结束但无任何有效内容时抛异常触发降级，而非透传空流
                        if (!$hasDeltaOutput) {
                            throw new \RuntimeException('上游空流：流结束无任何 delta 内容');
                        }
                        yield CanonicalStreamEvent::messageEnd($this->mapStopReason($stopReason));
                        $ended = true;
                        return;
                }
            }
        }

        // EOF 兜底：上游关闭连接但未发 message_stop 时补发 messageEnd
        // 防止 Generator 不 yield 任何值就关闭，导致下游 foreach 报
        // "Cannot traverse an already closed generator" 错误
        if ($started && !$ended) {
            yield CanonicalStreamEvent::messageEnd($this->mapStopReason($stopReason));
        }

        // 空流检测（对齐宝塔"API 无任何返回抛异常"防护思路）：
        // 流结束无任何有效内容时抛异常触发降级；完全空流（无任何事件）
        // 时异常在 rewind() 阶段抛出、被降级循环捕获换渠道
        if (!$hasDeltaOutput) {
            throw new \RuntimeException('上游空流：流结束无任何 delta 内容');
        }
    }

    /**
     * 将 Anthropic 的 stop_reason 映射为 OpenAI 的 finish_reason
     * Anthropic: end_turn, max_tokens, stop_sequence, tool_use
     * OpenAI:    stop,     length,     stop,           tool_calls
     */
    private function mapStopReason(?string $stopReason): string
    {
        return match ($stopReason) {
            'max_tokens' => 'length',
            'tool_use' => 'tool_calls',
            'end_turn', 'stop_sequence', null => 'stop',
            default => 'stop',
        };
    }

    /**
     * 测试连通性 —— 拉取模型列表
     */
    public function testConnection(): array
    {
        try {
            $client = $this->createAnthropicClient();
            $url = rtrim($this->channel->api_base, '/') . '/v1/models';

            $response = $client->get($url, [
                'timeout' => 10,
                'connect_timeout' => 5,
            ]);

            $data = json_decode($response->getBody()->getContents(), true);
            $items = $data['data'] ?? [];
            $models = [];
            foreach ($items as $item) {
                $name = $item['id'] ?? '';
                if ($name === '') {
                    continue;
                }
                $models[] = [
                    'name' => $name,
                    'type' => $item['type'] ?? '',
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
     * 创建 Anthropic HTTP 客户端（x-api-key 鉴权）
     * 免密钥渠道（api_key 为空）不附加 x-api-key 头，适配免密钥上游接口
     */
    protected function createAnthropicClient(array $options = []): \GuzzleHttp\Client
    {
        $apiKey = $this->getApiKey();

        $headers = [
            'Content-Type' => 'application/json',
            'anthropic-version' => '2023-06-01',
        ];
        if ($apiKey !== '') {
            $headers['x-api-key'] = $apiKey;
        }

        $defaults = [
            'timeout' => $this->getTimeout(),
            'connect_timeout' => 10,
            'headers' => $headers,
            'verify' => $this->shouldVerifySsl(),
        ];

        return new \GuzzleHttp\Client(array_merge($defaults, $options));
    }

    /**
     * Anthropic 响应转 OpenAI 格式
     * 支持 text 和 image 多模态响应
     */
    protected function convertToOpenAIFormat(array $anthropicResult, string $model): array
    {
        $contentBlocks = [];

        foreach ($anthropicResult['content'] ?? [] as $block) {
            $type = $block['type'] ?? '';
            if ($type === 'text') {
                $contentBlocks[] = [
                    'type' => 'text',
                    'text' => $block['text'] ?? '',
                ];
            } elseif ($type === 'image') {
                $source = $block['source'] ?? [];
                if (($source['type'] ?? '') === 'base64') {
                    $contentBlocks[] = [
                        'type' => 'image_url',
                        'image_url' => [
                            'url' => 'data:' . ($source['media_type'] ?? 'image/png') . ';base64,' . ($source['data'] ?? ''),
                            'detail' => 'auto',
                        ],
                    ];
                } elseif (($source['type'] ?? '') === 'url') {
                    $contentBlocks[] = [
                        'type' => 'image_url',
                        'image_url' => [
                            'url' => $source['url'] ?? '',
                            'detail' => 'auto',
                        ],
                    ];
                }
            }
        }

        // 纯文本响应：content 为字符串；多模态响应：content 为数组
        $hasOnlyText = true;
        foreach ($contentBlocks as $block) {
            if (($block['type'] ?? '') !== 'text') {
                $hasOnlyText = false;
                break;
            }
        }

        if ($hasOnlyText) {
            $content = '';
            foreach ($contentBlocks as $block) {
                $content .= $block['text'] ?? '';
            }
        } else {
            $content = $contentBlocks;
        }

        $usage = $anthropicResult['usage'] ?? [];

        return [
            'id' => $anthropicResult['id'] ?? ('chatcmpl-' . bin2hex(random_bytes(12))),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => $model,
            'choices' => [[
                'index' => 0,
                'message' => [
                    'role' => 'assistant',
                    'content' => $content,
                ],
                'finish_reason' => $this->mapStopReason($anthropicResult['stop_reason'] ?? null),
            ]],
            'usage' => [
                'prompt_tokens' => $usage['input_tokens'] ?? 0,
                'completion_tokens' => $usage['output_tokens'] ?? 0,
                'total_tokens' => ($usage['input_tokens'] ?? 0) + ($usage['output_tokens'] ?? 0),
            ],
        ];
    }
}

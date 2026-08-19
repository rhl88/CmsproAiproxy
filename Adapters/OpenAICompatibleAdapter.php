<?php

namespace App\Apps\CmsproAiproxy\Adapters;

use App\Apps\CmsproAiproxy\OutboundProtocols\OpenAICompatibleOutboundProtocol;
use App\Apps\CmsproAiproxy\Support\Canonical\CanonicalStreamEvent;

class OpenAICompatibleAdapter extends BaseAdapter
{
    /**
     * 将标准请求转为 OpenAI 格式后发送非流式请求
     */
    public function chatCompletions(array $params): array
    {
        $client = $this->createClient();
        $url = rtrim($this->channel->api_base, '/') . '/chat/completions';

        $protocol = new OpenAICompatibleOutboundProtocol($this->channel);
        $payload = $protocol->buildPayload($params);
        $payload['stream'] = false;

        $response = $client->post($url, [
            'json' => $payload,
        ]);

        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * 流式Chat补全 —— 输出统一流事件
     *
     * 关于超时：流式响应中 Guzzle 的 `timeout` 是总超时（含响应体读取），
     * 多模态/长输出模型（如 deepseek-v4-flash-all）单次响应可能远超 60s，
     * 强制总超时会掐断流式响应。这里把 timeout 设为 0（无限制），
     * 仅保留 connect_timeout 防止连接建立阶段卡死。
     */
    public function chatCompletionsStream(array $params): \Generator
    {
        $client = $this->createClient([
            'stream' => true,
            'timeout' => 0,           // 总超时关闭，流式响应不掐断
            'read_timeout' => 600,    // 单次读超时 10 分钟，防上游卡死
        ]);
        $url = rtrim($this->channel->api_base, '/') . '/chat/completions';

        $protocol = new OpenAICompatibleOutboundProtocol($this->channel);
        $payload = $protocol->buildPayload($params);
        $payload['stream'] = true;

        $response = $client->post($url, [
            'json' => $payload,
        ]);

        $body = $response->getBody();
        $buffer = '';
        $started = false;
        $ended = false;
        $messageId = '';
        $model = $payload['model'] ?? '';
        // 记录上游的 finish_reason，messageEnd 时传递给客户端
        // 上游可能因 max_tokens 限制返回 finish_reason=length，
        // 若硬编码 'stop'，客户端会误以为输出完整，实际被截断
        $finishReason = null;
        // 是否输出过任何 delta 内容（text/thinking/tool_call）—— 空流检测用
        $hasDeltaOutput = false;

        // keep-alive 机制：上游长时间无数据时定期 yield SSE 注释行
        // 防止 Nginx fastcgi_read_timeout（默认 60s）/反向代理/客户端因空闲超时关闭连接
        // 间隔 15 秒（小于 Nginx 默认 60s）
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

                if (empty($line)) {
                    continue;
                }

                if (str_starts_with($line, 'data: ')) {
                    $data = substr($line, 6);
                    if ($data === '[DONE]') {
                        // 用上游的 finish_reason，默认 stop
                        yield CanonicalStreamEvent::messageEnd($finishReason ?? 'stop');
                        $ended = true;
                        return;
                    }

                    $chunkData = json_decode($data, true);
                    if (!$chunkData) {
                        continue;
                    }

                    // 流内错误检测：上游返回 200 但流中携带 error 载荷（如模型下线、
                    // 内容审核拦截、余额不足），此时抛异常走上层降级链换渠道重试；
                    // 静默跳过会导致空流透传（客户端收到 200 但无任何内容，解码报错）
                    if (isset($chunkData['error'])) {
                        $errMessage = is_array($chunkData['error'])
                            ? (string) ($chunkData['error']['message'] ?? '')
                            : (string) $chunkData['error'];
                        throw new \RuntimeException('上游流内错误: ' . ($errMessage !== '' ? $errMessage : 'unknown'));
                    }

                    if (!$started) {
                        $started = true;
                        $messageId = $chunkData['id'] ?? '';
                        $model = $chunkData['model'] ?? $model;
                        yield CanonicalStreamEvent::messageStart($messageId, $model);
                    }

                    $choice = $chunkData['choices'][0] ?? [];
                    $delta = $choice['delta'] ?? [];

                    // 记录上游的 finish_reason（length=截断/max_tokens 限制, stop=正常结束, tool_calls=工具调用）
                    // 在 messageEnd 时传递给客户端，让客户端能正确识别输出是否完整
                    if (isset($choice['finish_reason']) && $choice['finish_reason'] !== null) {
                        $finishReason = $choice['finish_reason'];
                    }

                    if (isset($delta['reasoning_content']) && $delta['reasoning_content'] !== '') {
                        $hasDeltaOutput = true;
                        yield CanonicalStreamEvent::deltaThinking($delta['reasoning_content']);
                    } elseif (isset($delta['reasoning']) && $delta['reasoning'] !== '') {
                        $hasDeltaOutput = true;
                        yield CanonicalStreamEvent::deltaThinking($delta['reasoning']);
                    }

                    if (isset($delta['content']) && $delta['content'] !== '') {
                        $hasDeltaOutput = true;
                        yield CanonicalStreamEvent::deltaText($delta['content']);
                    }

                    if (isset($delta['tool_calls'])) {
                        $hasDeltaOutput = true;
                        foreach ($delta['tool_calls'] as $tc) {
                            yield CanonicalStreamEvent::deltaToolCall(
                                $tc['index'] ?? 0,
                                $tc['id'] ?? '',
                                $tc['function']['name'] ?? '',
                                $tc['function']['arguments'] ?? ''
                            );
                        }
                    }

                    if (isset($chunkData['usage'])) {
                        yield CanonicalStreamEvent::usage(
                            $chunkData['usage']['prompt_tokens'] ?? 0,
                            $chunkData['usage']['completion_tokens'] ?? 0,
                            $chunkData['usage']['total_tokens'] ?? 0,
                        );
                    }
                }
            }
        }

        // 上游 EOF 但未发 [DONE]：补发 messageEnd 防止客户端等待
        // 聚合 API（如 OpenRouter 的多模态别名）常见此行为
        // 用记录的 finish_reason，让客户端知道是否被 max_tokens 截断
        if ($started && !$ended) {
            yield CanonicalStreamEvent::messageEnd($finishReason ?? 'stop');
        }

        // 空流检测（对齐宝塔"API 无任何返回抛异常"防护思路）：
        // 流结束无任何 delta 内容时抛异常，而非透传空流导致客户端解码报错。
        // 完全空流（无任何 yield）时 Generator 主体在 rewind() 阶段执行到此，
        // 异常在 rewind() 中抛出、被降级循环捕获换渠道；
        // 已有 message_start 等前置事件时异常在主循环迭代中抛出、由流式闭包 catch 兜底
        if (!$hasDeltaOutput) {
            throw new \RuntimeException('上游空流：流结束无任何 delta 内容');
        }
    }

    /**
     * 测试连通性
     */
    public function testConnection(): array
    {
        try {
            $client = $this->createClient();
            $url = rtrim($this->channel->api_base, '/') . '/models';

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
}

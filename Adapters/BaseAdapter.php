<?php

namespace App\Apps\CmsproAiproxy\Adapters;

use App\Apps\CmsproAiproxy\Contracts\UpstreamProtocolInterface;
use App\Apps\CmsproAiproxy\Models\Channel;

abstract class BaseAdapter implements UpstreamProtocolInterface
{
    protected Channel $channel;

    /**
     * 外部强制指定的 Key（用于多 Key 渠道的 Key 级降级重试）
     * 为 null 时走原轮询/单 Key 逻辑
     */
    protected ?string $forcedKey = null;

    /**
     * 与 forcedKey 对应的 Key 索引
     */
    protected ?int $forcedKeyIndex = null;

    /**
     * 当前请求实际使用的 Key 索引（供 ProxyService 读取以决定禁用哪个 Key）
     * 仅在 getApiKey() 被调用后才有值
     */
    protected ?int $currentKeyIndex = null;

    /**
     * 当前请求实际使用的 Key 值（请求级缓存）
     *
     * 同一 Adapter 实例（即同一请求生命周期，含流式自动续接）内只调度一次 Key：
     * 之前 createClient() 与子类 URL 拼接各自调用 getApiKey() 会调度两次，
     * 多 Key 渠道下轮询节奏翻倍且 Key 归因（currentKeyIndex）不可靠
     */
    protected ?string $currentKeyValue = null;

    public function __construct(Channel $channel)
    {
        $this->channel = $channel;
    }

    /**
     * 强制指定下一次请求使用的 Key（Key 级降级重试时调用）
     */
    public function setForcedKey(string $key, int $keyIndex): void
    {
        $this->forcedKey = $key;
        $this->forcedKeyIndex = $keyIndex;
        $this->currentKeyIndex = $keyIndex;
        $this->currentKeyValue = $key;
    }

    /**
     * 获取当前请求实际使用的 Key 索引
     * 仅在 createClient()/getApiKey() 被调用后有效
     */
    public function getCurrentKeyIndex(): ?int
    {
        return $this->currentKeyIndex;
    }

    /**
     * 非流式Chat补全
     */
    abstract public function chatCompletions(array $params): array;

    /**
     * 流式Chat补全，返回Generator逐块输出
     */
    abstract public function chatCompletionsStream(array $params): \Generator;

    /**
     * 测试连通性
     */
    abstract public function testConnection(): array;

    /**
     * 从上游获取可用模型列表
     * 子类可覆写以支持从上游 API 拉取，默认返回渠道存储的模型列表
     */
    public function discoverModels(): array
    {
        $models = [];
        foreach ($this->channel->models as $m) {
            $models[] = [
                'id' => $m['name'] ?? '',
                'name' => $m['name'] ?? '',
                'type' => $m['type'] ?? '',
            ];
        }
        return $models;
    }

    /**
     * 获取超时时间
     */
    protected function getTimeout(): int
    {
        return $this->channel->timeout ?: 60;
    }

    /**
     * 获取当前请求可用的 API 密钥
     * 优先级：请求级缓存 > 外部强制指定 (Key 级降级重试) > 多 Key 轮询/随机 > 单 Key
     * 多 Key 模式下自动从 ChannelKeyService 轮询/随机获取单个密钥
     * 单 Key 模式直接返回渠道的 api_key
     *
     * 支持免密钥渠道：渠道未配置任何 API 密钥时返回空字符串，
     * 由调用方（createClient 等）决定是否附加鉴权头，避免抛异常阻塞请求。
     *
     * 请求级缓存：同一 Adapter 实例（同一请求生命周期，含流式自动续接）内
     * 首次调度后缓存 Key，后续调用直接复用——既保证 Key 归因一致，
     * 也避免 createClient 与子类 URL/Header 拼接多次调度加速轮询耗尽
     */
    protected function getApiKey(): string
    {
        // 请求级缓存：同一请求生命周期内只调度一次
        if ($this->currentKeyValue !== null) {
            return $this->currentKeyValue;
        }

        // 外部强制指定 Key（Key 级降级重试场景）
        if ($this->forcedKey !== null) {
            $this->currentKeyIndex = $this->forcedKeyIndex;
            return $this->currentKeyValue = $this->forcedKey;
        }

        if (!$this->channel->is_multi_key) {
            $key = $this->channel->api_key;
            $this->currentKeyIndex = 0;
            // 免密钥渠道：返回空字符串，交由调用方决定是否附加鉴权头
            return $this->currentKeyValue = ($key ?? '');
        }

        $keyService = app(\App\Apps\CmsproAiproxy\Services\ChannelKeyService::class);
        [$key, $keyIndex, $error] = $keyService->getNextEnabledKey($this->channel);

        if ($error !== null || empty($key)) {
            // 多 Key 渠道无可用密钥：返回空字符串，交由调用方决定（避免抛异常）
            $this->currentKeyIndex = $keyIndex;
            return $this->currentKeyValue = '';
        }

        $this->currentKeyIndex = $keyIndex;
        return $this->currentKeyValue = $key;
    }

    /**
     * 子类可覆写的额外请求头钩子
     * 用于供应商特殊标识（如 Cline 的 X-CLIENT-TYPE 产品标识头）
     */
    protected function extraHeaders(): array
    {
        return [];
    }

    /**
     * 创建Guzzle HTTP客户端
     * 免密钥渠道（api_key 为空）不附加 Authorization 头，适配免密钥上游接口
     * 请求头合并顺序：基础头 < extraHeaders() < 渠道 headers_config（用户自定义优先级最高）
     */
    protected function createClient(array $options = []): \GuzzleHttp\Client
    {
        $apiKey = $this->getApiKey();

        $headers = [
            'Content-Type' => 'application/json',
        ];
        if ($apiKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        $headers = array_merge($headers, $this->extraHeaders(), $this->channel->headers_config ?? []);

        $defaults = [
            'timeout' => $this->getTimeout(),
            'connect_timeout' => 10,
            'headers' => $headers,
            'verify' => $this->shouldVerifySsl(),
        ];

        return new \GuzzleHttp\Client(array_merge($defaults, $options));
    }

    /**
     * 是否启用 SSL 证书校验
     * 生产环境必须开启；本地开发若遇 cURL error 60 可临时关闭
     */
    protected function shouldVerifySsl(): bool
    {
        try {
            $value = \App\Models\ConfigItem::where('code', 'app_cmspro_aiproxy_verify_ssl')->value('value');
            return (bool) (int) ($value ?? 1);
        } catch (\Throwable $e) {
            return true;
        }
    }
}

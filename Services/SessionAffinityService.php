<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\ApiKey;
use App\Models\ConfigItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * 会话亲和（粘性）调度服务
 *
 * 背景：上游供应商（如 sensenova 等免费平台）多按 IP 级限流，单会话低频客户端
 * （如宝塔面板等一次一问的场景）可正常使用，而代理多渠道高频轮询极易触发 429。
 *
 * 机制（对所有渠道通用，非针对特定供应商）：
 * 1. 同一会话粘住同一渠道：会话指纹 = 客户端身份（API Key ID / IP）+ 首条非 system
 *    消息内容，多轮对话历史前缀稳定 → 各轮指纹一致 → 始终路由到同一渠道，
 *    对上游而言等效于"单用户单会话低频请求"，不触发限流
 * 2. 新会话无感分散：新会话优先分配"当前活跃会话数最少"的渠道，
 *    避免全部流量压在同一渠道放大请求频率
 * 3. 降级成功后重绑：粘住渠道失败降级到其他渠道成功时，会话粘到实际成功渠道
 *    （下轮请求不再首选已失败渠道，减少无效尝试）
 *
 * 配置项：
 * - sticky_session_enabled：开关（默认开启）
 * - sticky_session_ttl：会话粘性时长（分钟，默认 60，命中即刷新）
 *
 * 运行态存储（Cache，无需持久化）：
 * - aiproxy:sticky:sess:{fingerprint} → 绑定的渠道 ID（TTL 滑动刷新）
 * - aiproxy:sticky:ch:{channelId}:cnt → 渠道当前活跃会话数（近似计数，TTL 到期自然衰减）
 */
class SessionAffinityService
{
    /** 缓存键前缀 */
    public const CACHE_PREFIX = 'aiproxy:sticky:';

    /** 指纹内容截断长度（字符）：足够区分会话开场，同时避免长文本哈希开销 */
    protected const FINGERPRINT_CONTENT_LIMIT = 256;

    /**
     * 计算会话指纹
     *
     * 取首条非 system 消息作为会话标识：多轮对话中历史消息逐轮累积但首条不变，
     * 因此同一会话各轮指纹一致；新会话首条消息几乎必然不同，指纹自然区分。
     * 结合客户端身份（API Key 优先，无 Key 时退化为 IP）避免跨客户端误粘。
     *
     * @param array $params 代理请求参数（含 messages）
     * @param string $clientIp 客户端 IP
     * @param ApiKey|null $apiKey 客户端 API Key（无 Key 请求时为 null）
     * @return string|null 无法识别会话（空消息等）时返回 null
     */
    public function fingerprint(array $params, string $clientIp, ?ApiKey $apiKey = null): ?string
    {
        $messages = $params['messages'] ?? [];
        if (!is_array($messages) || $messages === []) {
            return null;
        }

        foreach ($messages as $message) {
            $role = $message['role'] ?? '';
            if ($role === 'system') {
                continue;
            }

            $content = $message['content'] ?? '';
            if (!is_string($content)) {
                // 多模态等结构化 content：序列化后截断
                $content = json_encode($content) ?: '';
            }

            $identity = $apiKey !== null ? 'k' . $apiKey->id : 'ip' . $clientIp;
            $stable = $role . ':' . mb_substr($content, 0, self::FINGERPRINT_CONTENT_LIMIT);

            return md5($identity . '|' . $stable);
        }

        // 仅含 system 消息：无法识别有效会话
        return null;
    }

    /**
     * 应用会话亲和调度：重排候选映射集合，将目标渠道提升到首位
     *
     * - 会话已绑定渠道且仍在候选列表：粘住渠道提到首位（刷新 TTL，不重复计数）
     * - 绑定渠道已不在候选（被禁用/模型变更）：清理旧绑定，走新会话分配
     * - 新会话：分配"当前活跃会话数最少"的候选渠道（平局保持原优先级顺序）
     *
     * @param Collection $mappings 候选渠道映射集合（每项含 ->channel 关系）
     * @param string $fingerprint 会话指纹
     * @return Collection 重排后的映射集合
     */
    public function apply(Collection $mappings, string $fingerprint): Collection
    {
        if ($mappings->isEmpty()) {
            return $mappings;
        }

        $sessionKey = $this->sessionKey($fingerprint);
        $boundChannelId = Cache::get($sessionKey);

        // 已绑定渠道仍在候选列表：粘住并刷新 TTL
        if ($boundChannelId !== null) {
            $index = $mappings->search(function ($mapping) use ($boundChannelId) {
                return $mapping->channel && (int) $mapping->channel->id === (int) $boundChannelId;
            });

            if ($index !== false) {
                $sticky = $mappings->pull($index);
                $mappings->prepend($sticky);
                Cache::put($sessionKey, (int) $boundChannelId, $this->ttlSeconds());

                return $mappings->values();
            }

            // 绑定渠道已不在候选列表（被禁用/模型变更）：清理旧绑定与计数后重新分配
            Cache::forget($sessionKey);
            $this->decrementChannelCount((int) $boundChannelId);
        }

        // 新会话分配：选择当前活跃会话数最少的候选渠道（平局取原顺序第一，保持优先级语义）
        $bestIndex = null;
        $bestCount = PHP_INT_MAX;
        foreach ($mappings as $index => $mapping) {
            if (!$mapping->channel) {
                continue;
            }

            $count = (int) Cache::get($this->channelCountKey($mapping->channel->id), 0);
            if ($count < $bestCount) {
                $bestCount = $count;
                $bestIndex = $index;
                if ($count === 0) {
                    break; // 计数为 0 已是最优，无需继续扫描
                }
            }
        }

        if ($bestIndex === null) {
            return $mappings->values();
        }

        $assigned = $mappings->pull($bestIndex);
        $mappings->prepend($assigned);

        $channelId = (int) $assigned->channel->id;
        Cache::put($sessionKey, $channelId, $this->ttlSeconds());
        $this->incrementChannelCount($channelId);

        return $mappings->values();
    }

    /**
     * 降级成功后重绑：会话粘到实际成功渠道
     *
     * 首选渠道（绑定渠道）请求成功时调用为幂等刷新（仅更新 TTL，不重复计数）；
     * 降级到其他渠道成功时迁移绑定与活跃计数，下轮请求直接首选实际可用渠道。
     *
     * @param string $fingerprint 会话指纹
     * @param int $channelId 实际成功的渠道 ID
     */
    public function rebind(string $fingerprint, int $channelId): void
    {
        $sessionKey = $this->sessionKey($fingerprint);
        $oldChannelId = Cache::get($sessionKey);

        if ($oldChannelId !== null && (int) $oldChannelId !== $channelId) {
            $this->decrementChannelCount((int) $oldChannelId);
        }

        Cache::put($sessionKey, $channelId, $this->ttlSeconds());

        if ($oldChannelId === null || (int) $oldChannelId !== $channelId) {
            $this->incrementChannelCount($channelId);
        }
    }

    /**
     * 会话绑定缓存键
     */
    public function sessionKey(string $fingerprint): string
    {
        return self::CACHE_PREFIX . 'sess:' . $fingerprint;
    }

    /**
     * 渠道活跃会话计数缓存键
     */
    public function channelCountKey(int $channelId): string
    {
        return self::CACHE_PREFIX . 'ch:' . $channelId . ':cnt';
    }

    /**
     * 渠道活跃会话计数 +1（键不存在时以 TTL 初始化，近似计数随 TTL 自然衰减）
     */
    protected function incrementChannelCount(int $channelId): void
    {
        $key = $this->channelCountKey($channelId);
        Cache::add($key, 0, $this->countTtlSeconds());
        Cache::increment($key);
    }

    /**
     * 渠道活跃会话计数 -1（下限 0）
     */
    protected function decrementChannelCount(int $channelId): void
    {
        $key = $this->channelCountKey($channelId);
        $count = (int) Cache::get($key, 0);
        if ($count > 0) {
            Cache::put($key, $count - 1, $this->countTtlSeconds());
        }
    }

    /**
     * 会话粘性开关（默认开启）
     */
    public function isEnabled(): bool
    {
        try {
            $value = ConfigItem::where('code', 'app_cmspro_aiproxy_sticky_session_enabled')->value('value');
            return ($value ?? '1') === '1';
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * 会话粘性 TTL（秒，默认 60 分钟，命中即滑动刷新）
     */
    protected function ttlSeconds(): int
    {
        try {
            $minutes = (int) (ConfigItem::where('code', 'app_cmspro_aiproxy_sticky_session_ttl')->value('value') ?: 60);
        } catch (\Throwable $e) {
            $minutes = 60;
        }

        return max(1, $minutes) * 60;
    }

    /**
     * 渠道计数 TTL（秒）：略长于会话 TTL，保证会话存续期间计数不提前衰减
     */
    protected function countTtlSeconds(): int
    {
        return $this->ttlSeconds() * 2;
    }
}

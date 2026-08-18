<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\Quota;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class ChannelKeyService
{
    /**
     * 同步渠道的 Keys 到 channel_keys 表（差量同步）
     * 当 channel.is_multi_key=1 时，按换行分割多个 Key
     *
     * 差量同步策略（按 key_value 指纹比对）：
     * - 已存在的 Key：保留运行状态（status、disabled 系列字段、last_used_at）与原记录 ID，仅更新备注
     * - 新增的 Key：插入并继承渠道启用状态
     * - 已移除的 Key：删除
     * - key_index 按最新顺序重排为 0..n-1（轮询取模依赖连续索引）
     *
     * 此前的全删重建会清掉全部禁用/冷却状态：编辑一次渠道即把被限流 Key
     * 全部放出，重新撞上游限流风暴
     *
     * @param Channel $channel
     * @param array|null $keys 多Key模式的密钥列表，元素可为字符串或 ['key'=>..., 'remark'=>...]；
     *                         传 null 时从 channel.api_key 按换行分割（兼容旧数据）
     */
    public function syncChannelKeys(Channel $channel, ?array $keys = null): void
    {
        if (!$channel->is_multi_key) {
            // 单 Key 模式：重建 key_index=0 的单条记录（无运行状态可保留）
            ChannelKey::where('channel_id', $channel->id)->delete();

            $apiKeyRaw = $channel->getRawOriginal('api_key');
            if (!empty($apiKeyRaw)) {
                ChannelKey::create([
                    'channel_id' => $channel->id,
                    'key_index' => 0,
                    'key_value' => $channel->api_key,
                    // Key 的 status 表达 Key 自身健康度（运行期由限流/quota 机制禁用/恢复），
                    // 不继承渠道生命周期状态（新建渠道初始 status=2，继承会把 Key 禁用落库）
                    'status' => 1,
                ]);
            }
            return;
        }

        // 数据保护：多 Key 渠道更新未携带 keys 且主表 api_key 为空时跳过同步。
        // 多 Key 渠道主表 api_key 恒为空，若继续走下方换行分割会得到空列表，
        // 把现有 Key 全部差量删除（实测渠道 117 Key 清空事故）。
        // 主表 api_key 非空时不跳过：兼容「单Key→多Key 切换按历史 api_key 分割」
        // 与「channel_keys 表为空但 api_key 有值」的兜底同步场景。
        if ($keys === null && trim((string) $channel->api_key) === '') {
            return;
        }

        // 多 Key 模式：优先使用传入的 keys 数组，否则按换行分割（兼容旧数据）
        if ($keys === null) {
            $keys = explode("\n", str_replace("\r\n", "\n", $channel->api_key ?? ''));
        }

        // 解析并规范化新 Key 列表（去除空行，保留备注）
        $newKeys = [];
        foreach ($keys as $key) {
            if (is_array($key)) {
                $keyValue = trim((string) ($key['key'] ?? ''));
                $remark = trim((string) ($key['remark'] ?? ''));
            } else {
                $keyValue = trim((string) $key);
                $remark = '';
            }

            if ($keyValue === '') {
                continue;
            }

            $newKeys[] = ['key' => $keyValue, 'remark' => $remark];
        }

        // 去重（同值保留首个）
        $newKeys = collect($newKeys)->unique('key')->values()->all();

        $existingKeys = ChannelKey::where('channel_id', $channel->id)->get();
        $existingByKey = $existingKeys->keyBy(fn ($k) => $this->keyFingerprint($k->key_value));

        // 新 Key 的临时索引基值：取现存最大 key_index 之上，避开待删除记录的占用，防止唯一约束冲突。
        // 同步完成后所有 Key 会统一重排为 0..n-1，临时值不需要连续。
        $nextTempIndex = ($existingKeys->max('key_index') ?? -1) + 1;

        $keepIds = [];
        foreach ($newKeys as $tempIndex => $newKey) {
            $fingerprint = $this->keyFingerprint($newKey['key']);
            $existing = $existingByKey->get($fingerprint);

            if ($existing) {
                // 已存在：保留运行状态，仅同步备注
                $keepIds[] = $existing->id;
                if ($existing->remark !== ($newKey['remark'] ?: null)) {
                    $existing->update(['remark' => $newKey['remark'] ?: null]);
                }
            } else {
                // 新 Key：默认启用。Key 的 status 表达 Key 自身健康度（运行期由限流/
                // quota 机制禁用/恢复），不继承渠道生命周期状态——新建渠道初始
                // status=2（未配置模型），此前按渠道状态继承会把 Key 以禁用落库，
                // 渠道启用前点「映射」测试时取不到可用 Key，以空 Bearer 请求上游
                // 报 401 Invalid token（实测渠道 120 事故）。渠道级调度控制由渠道
                // 状态与熔断器负责，Key 保持启用在渠道停用期间无副作用
                $created = ChannelKey::create([
                    'channel_id' => $channel->id,
                    'key_index' => $nextTempIndex + $tempIndex,
                    'key_value' => $newKey['key'],
                    'remark' => $newKey['remark'] ?: null,
                    'status' => 1,
                ]);
                $keepIds[] = $created->id;
            }
        }

        // 删除已移除的 Key
        ChannelKey::where('channel_id', $channel->id)
            ->whereNotIn('id', $keepIds)
            ->delete();

        // key_index 重排为 0..n-1（轮询取模依赖连续索引）
        $orderedIds = $keepIds;
        foreach ($orderedIds as $index => $id) {
            ChannelKey::where('id', $id)->update(['key_index' => $index]);
        }

        // 轮询指针收敛到合法范围
        $count = count($orderedIds);
        if ($count > 0 && ($channel->multi_key_polling_index ?? 0) >= $count) {
            $channel->multi_key_polling_index = 0;
            $channel->save();
        }
    }

    /**
     * Key 指纹（差量同步的比对依据）
     */
    protected function keyFingerprint(string $keyValue): string
    {
        return md5(trim($keyValue));
    }

    /**
     * 激活已过期的临时禁用 Key（lazy 恢复）
     * 将 status=0 且 disabled_until 不为空且已到期的记录恢复为 status=1
     */
    public function reactivateExpiredKeys(Channel $channel): int
    {
        if (!$channel->is_multi_key) {
            return 0;
        }

        $expired = ChannelKey::where('channel_id', $channel->id)
            ->where('status', 0)
            ->whereNotNull('disabled_until')
            ->where('disabled_until', '<=', now())
            ->get();

        foreach ($expired as $key) {
            $key->update([
                'status' => 1,
                'disabled_reason' => null,
                'disabled_time' => null,
                'disabled_until' => null,
            ]);
        }

        return $expired->count();
    }

    /**
     * 获取下一个可用的 Key（支持 Key 级最小复用间隔节流）
     *
     * 上游供应商通常按 Key 独立限流（如每 Key 每 2000ms 最多 1 次请求），
     * 轮询/随机调度时优先选择"距上次使用已超过最小间隔"的 Key，
     * 所有 Key 均处于冷却期时等待最早使用的 Key 冷却完毕，避免盲目请求触发 429 连环限流。
     *
     * @return array [keyValue, keyIndex, error|null]
     */
    public function getNextEnabledKey(Channel $channel): array
    {
        // 先激活已过期的临时禁用 Key
        $this->reactivateExpiredKeys($channel);

        if (!$channel->is_multi_key) {
            // 单 Key 模式：直接从 Channel 对象获取（无可调度空间，不做节流）
            // 免 Key 渠道（api_key 为空，如 Kilo 按 IP 认证的免费网关）返回空 Key 放行，
            // BaseAdapter 对空 Key 不附加 Authorization 头
            $key = $channel->api_key;
            return [$key ?? '', 0, null];
        }

        // 多 Key 模式
        $keys = ChannelKey::where('channel_id', $channel->id)
            ->where('status', 1)
            ->orderBy('key_index')
            ->get();

        // 兜底：channel_keys 表为空但 channel.api_key 有值时，自动同步一次
        // 场景：渠道在 syncChannelKeys 逻辑上线前创建，或同步失败
        if ($keys->isEmpty()) {
            $this->syncChannelKeys($channel);
            $keys = ChannelKey::where('channel_id', $channel->id)
                ->where('status', 1)
                ->orderBy('key_index')
                ->get();
        }

        if ($keys->isEmpty()) {
            return ['', 0, new \RuntimeException('渠道没有可用的API密钥')];
        }

        $interval = $this->getKeyMinIntervalSeconds();

        if ($channel->multi_key_mode === 'random') {
            // 随机模式：从冷却完毕的 Key 中随机
            $selected = $this->pickRandomKeyWithThrottle($keys, $interval);
        } else {
            // 轮询模式（默认）：从 polling_index 开始找冷却完毕的 Key
            $selected = $this->pickPollingKeyWithThrottle($channel, $keys, $interval);
        }

        if (!$selected) {
            return ['', 0, new \RuntimeException('渠道没有可用的API密钥')];
        }

        $this->markKeyUsed($selected);

        return [$selected->key_value, $selected->key_index, null];
    }

    /**
     * 轮询模式节流选 Key
     * 从 polling_index 开始按序找冷却完毕且未被并发租用的 Key；全部冷却中时等待最早使用的 Key
     */
    protected function pickPollingKeyWithThrottle(Channel $channel, $keys, int $interval): ?ChannelKey
    {
        $keyCount = $keys->count();
        $pollingIndex = $channel->multi_key_polling_index ?? 0;

        // 第一轮：从 polling_index 开始找冷却完毕且未被并发占用的 Key（间隔为 0 时等价于原轮询逻辑）
        for ($i = 0; $i < $keyCount; $i++) {
            $idx = ($pollingIndex + $i) % $keyCount;
            $candidate = $keys->firstWhere('key_index', $idx);
            if ($candidate && $this->isKeyCooledDown($candidate, $interval) && $this->acquireKeyLease($candidate, $interval)) {
                // 更新 polling index 到下一个位置
                $channel->multi_key_polling_index = ($idx + 1) % $keyCount;
                $channel->save();
                return $candidate;
            }
        }

        // 第二轮：所有 Key 均在冷却期，等待最早使用（最久未冷却完）的 Key
        $earliest = $keys->sortBy(fn ($k) => $k->last_used_at?->getTimestamp() ?? 0)->first();
        if ($earliest) {
            $this->waitForKeyCooldown($earliest, $interval);
            $channel->multi_key_polling_index = ($earliest->key_index + 1) % $keyCount;
            $channel->save();
            return $earliest;
        }

        return null;
    }

    /**
     * 随机模式节流选 Key
     * 从冷却完毕且未被并发租用的 Key 中随机；全部冷却中时等待最早使用的 Key
     */
    protected function pickRandomKeyWithThrottle($keys, int $interval): ?ChannelKey
    {
        $cooled = $keys->filter(fn ($k) => $this->isKeyCooledDown($k, $interval))->values();

        // 逐个尝试获取租约：被并发请求占用的 Key 跳过，避免同一 Key 被并发选中突破最小间隔
        foreach ($cooled as $candidate) {
            if ($this->acquireKeyLease($candidate, $interval)) {
                return $candidate;
            }
        }

        // 全部冷却中或租约被占：等待最早使用的 Key（等待完成后租约随冷却期一起释放）
        $earliest = $keys->sortBy(fn ($k) => $k->last_used_at?->getTimestamp() ?? 0)->first();
        if ($earliest) {
            $this->waitForKeyCooldown($earliest, $interval);
            return $earliest;
        }

        return null;
    }

    /**
     * 判断 Key 是否已冷却完毕（距上次使用达到最小间隔）
     * 间隔为 0（不限制）或从未使用过时视为冷却完毕
     */
    protected function isKeyCooledDown(ChannelKey $key, int $interval): bool
    {
        if ($interval <= 0 || !$key->last_used_at) {
            return true;
        }
        return $key->last_used_at->copy()->addSeconds($interval)->lte(now());
    }

    /**
     * 等待 Key 冷却完毕（阻塞等待，上限为最小间隔秒数）
     * 适应上游 Key 级限流（如每 2 秒 1 次），等待远优于盲打触发 429 连环限流
     */
    protected function waitForKeyCooldown(ChannelKey $key, int $interval): void
    {
        if ($interval <= 0 || !$key->last_used_at) {
            return;
        }
        $waitSeconds = $key->last_used_at->copy()->addSeconds($interval)->getTimestamp() - time();
        if ($waitSeconds > 0) {
            // 附加 50ms 缓冲弥补 last_used_at 秒级精度的截断误差
            usleep(($waitSeconds * 1000 + 50) * 1000);
        }
    }

    /**
     * 标记 Key 已被调度使用（刷新 last_used_at）
     */
    protected function markKeyUsed(ChannelKey $key): void
    {
        $key->update(['last_used_at' => now()]);
    }

    /**
     * 获取 Key 最小复用间隔（秒）
     * 读取全局配置 app_cmspro_aiproxy_key_min_interval，默认 2 秒，0 表示不限制
     */
    protected function getKeyMinIntervalSeconds(): int
    {
        try {
            $value = \App\Models\ConfigItem::where('code', 'app_cmspro_aiproxy_key_min_interval')->value('value');
            $seconds = (int) ($value ?? 2);
            return max(0, min(60, $seconds));
        } catch (\Throwable $e) {
            return 2;
        }
    }

    /**
     * 获取排除指定 Key 之后的下一个可用 Key（支持 Key 级最小复用间隔节流）
     * 用于 Key 级降级重试：当某个 Key 失败时，从剩余可用 Key 中取下一个
     *
     * 随机模式下排除整个已尝试集合，避免同一请求重复命中已失败 Key；
     * 轮询模式按索引顺序推进，天然不重复
     *
     * @param Channel $channel
     * @param int|null $excludeKeyIndex 需要排除的 Key 索引（即刚失败的 Key）
     * @param array $excludeIndexes 额外排除的 Key 索引集合（本请求内已尝试过的所有 Key）
     * @return array [keyValue, keyIndex, error|null]
     */
    public function getNextEnabledKeyExcluding(Channel $channel, ?int $excludeKeyIndex, array $excludeIndexes = []): array
    {
        // 先激活已过期的临时禁用 Key
        $this->reactivateExpiredKeys($channel);

        if (!$channel->is_multi_key) {
            // 单 Key 模式没有可切换的 Key
            return ['', 0, new \RuntimeException('单 Key 渠道无可用 Key 切换')];
        }

        $excluded = array_values(array_unique(array_merge(
            $excludeIndexes,
            $excludeKeyIndex !== null ? [$excludeKeyIndex] : []
        )));

        $query = ChannelKey::where('channel_id', $channel->id)
            ->where('status', 1)
            ->orderBy('key_index');

        if (!empty($excluded)) {
            $query->whereNotIn('key_index', $excluded);
        }

        $keys = $query->get();

        // 兜底：channel_keys 表为空时自动同步一次
        if ($keys->isEmpty()) {
            $this->syncChannelKeys($channel);
            $keys = $query->get();
        }

        if ($keys->isEmpty()) {
            return ['', 0, new \RuntimeException('渠道没有其他可用的API密钥')];
        }

        $interval = $this->getKeyMinIntervalSeconds();

        if ($channel->multi_key_mode === 'random') {
            $selected = $this->pickRandomKeyWithThrottle($keys, $interval);
        } else {
            $selected = $this->pickPollingKeyAfterIndex($keys, $excludeKeyIndex, $interval);
        }

        if (!$selected) {
            return ['', 0, new \RuntimeException('渠道没有其他可用的API密钥')];
        }

        $this->markKeyUsed($selected);

        return [$selected->key_value, $selected->key_index, null];
    }

    /**
     * 降级重试场景的轮询节流选 Key
     * 优先从排除索引之后按序找冷却完毕且未被并发租用的 Key，未命中回退到最前的 Key；全部冷却中时等待最早使用的 Key
     */
    protected function pickPollingKeyAfterIndex($keys, ?int $afterIndex, int $interval): ?ChannelKey
    {
        $ordered = $keys->values();

        // 保持原"排除索引之后优先"的轮询语义
        if ($afterIndex !== null) {
            $after = $ordered->filter(fn ($k) => $k->key_index > $afterIndex)->values();
            $before = $ordered->filter(fn ($k) => $k->key_index <= $afterIndex)->values();
            $ordered = $after->concat($before);
        }

        // 第一轮：按序找冷却完毕且未被并发占用的 Key
        foreach ($ordered as $candidate) {
            if ($this->isKeyCooledDown($candidate, $interval) && $this->acquireKeyLease($candidate, $interval)) {
                return $candidate;
            }
        }

        // 第二轮：全部冷却中，等待最早使用的 Key
        $earliest = $ordered->sortBy(fn ($k) => $k->last_used_at?->getTimestamp() ?? 0)->first();
        if ($earliest) {
            $this->waitForKeyCooldown($earliest, $interval);
            return $earliest;
        }

        return null;
    }

    /**
     * 尝试获取 Key 租约（原子操作，防止并发请求选中同一 Key 突破最小复用间隔）
     * 原理：Cache::add 仅在 Key 不存在时写入成功，TTL 与最小复用间隔一致——
     * 租约到期 = 冷却期结束，自然释放；间隔为 0（不限制）时无需租约
     */
    protected function acquireKeyLease(ChannelKey $key, int $interval): bool
    {
        if ($interval <= 0) {
            return true;
        }

        try {
            return Cache::add("cmspro_aiproxy:key_lease:{$key->channel_id}:{$key->key_index}", 1, $interval);
        } catch (\Throwable $e) {
            // 缓存异常（如驱动不可用）时降级为无锁调度，不阻断请求
            return true;
        }
    }

    /**
     * 获取渠道级（组级）请求闸门（组级 RPM 节流）
     *
     * 上游限流作用域常为"组"（渠道内全部 Key 共享 RPM），仅靠 Key 级间隔
     * 无法约束组级速率（20 Key × 2s 间隔 = 600 RPM，远超组上限）。
     * 发起上游请求前先获取渠道租约：间隔内已被占用则跳过该渠道降级尝试下一渠道，
     * 从源头压住组级 RPM，避免 429 风暴。
     *
     * @return bool true=获得闸门可发起请求；false=渠道级间隔未到应跳过
     */
    public function acquireChannelSlot(Channel $channel, ?string $model = null): bool
    {
        // 渠道/模型级 RPM 额度记录折算间隔优先，与全局配置取更严格者（间隔更大）
        [$rpmInterval, $modelScoped] = $this->resolveChannelGate($channel, $model);
        $interval = max($rpmInterval, $this->getChannelMinIntervalSeconds());

        if ($interval <= 0) {
            return true;
        }

        // 模型级 RPM 命中时闸门按渠道+模型维度独立计时，避免与渠道级闸门互相挤占
        $gateKey = $modelScoped
            ? "cmspro_aiproxy:channel_gate:{$channel->id}:m:{$model}"
            : "cmspro_aiproxy:channel_gate:{$channel->id}";

        try {
            $acquired = Cache::add($gateKey, 1, $interval);
        } catch (\Throwable $e) {
            // 缓存异常时降级为不限制，不阻断请求
            return true;
        }

        // 过闸计数：额度页"已使用/剩余"可视（与 tokens/requests 记账口径一致，
        // 窗口重置由 QuotaService::maybeResetQuota 按记录的重置规则处理）
        if ($acquired && $rpmInterval > 0) {
            try {
                app(QuotaService::class)->consumeQuota(
                    $channel->id,
                    $modelScoped ? $model : null,
                    'rpm'
                );
            } catch (\Throwable $e) {
                // 计数失败不影响放行
            }
        }

        return $acquired;
    }

    /**
     * 解析渠道闸门的 RPM 折算间隔
     *
     * 额度页配置的 rpm 记录按 60/rpm 折算为最小请求间隔（秒）：
     * - 模型级记录（channel_id + model + rpm）优先命中，闸门为渠道+模型维度
     * - 渠道级记录（model 为空）次之，闸门为渠道维度
     * - quota_limit <= 0 视为不限速（返回 0），查询异常同样降级为不限速
     *
     * @return array{0: float, 1: bool} [间隔秒数, 是否模型级维度]
     */
    protected function resolveChannelGate(Channel $channel, ?string $model): array
    {
        try {
            if ($model !== null && $model !== '') {
                $modelQuota = Quota::where('channel_id', $channel->id)
                    ->where('quota_type', 'rpm')
                    ->where('model', $model)
                    ->first();
                if ($modelQuota && $modelQuota->quota_limit > 0) {
                    return [round(60 / $modelQuota->quota_limit, 3), true];
                }
            }

            $channelQuota = Quota::where('channel_id', $channel->id)
                ->where('quota_type', 'rpm')
                ->where(fn ($q) => $q->where('model', '')->orWhereNull('model'))
                ->first();
            if ($channelQuota && $channelQuota->quota_limit > 0) {
                return [round(60 / $channelQuota->quota_limit, 3), false];
            }
        } catch (\Throwable $e) {
            // 额度查询异常时降级为不限速，不阻断请求
        }

        return [0.0, false];
    }

    /**
     * 获取渠道级最小请求间隔（秒）
     * 读取全局配置 app_cmspro_aiproxy_channel_min_interval，默认 0 表示不限制。
     * 按上游组级 RPM 折算：如组上限 30 RPM 则填 2（60/30）
     */
    protected function getChannelMinIntervalSeconds(): int
    {
        try {
            $value = \App\Models\ConfigItem::where('code', 'app_cmspro_aiproxy_channel_min_interval')->value('value');
            $seconds = (int) ($value ?? 0);
            return max(0, min(60, $seconds));
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * 获取渠道可用 Key 数量
     */
    public function getEnabledKeyCount(Channel $channel): int
    {
        // 先激活已过期的临时禁用 Key
        $this->reactivateExpiredKeys($channel);

        if (!$channel->is_multi_key) {
            // 单 Key 模式恒为 1 个槽位：api_key 为空即免 Key 渠道（按 IP 认证等），
            // 请求可正常发出（不带鉴权头），不应被判为"无可用 Key"而跳过
            return 1;
        }

        return ChannelKey::where('channel_id', $channel->id)
            ->where('status', 1)
            ->count();
    }

    /**
     * 禁用指定 Key
     *
     * @param ChannelKey $key 渠道 Key 实例
     * @param string $reason 禁用原因（用于运维排查）
     * @param Carbon|null $until 自动恢复时间点；null 表示永久禁用（需人工恢复）
     */
    public function disableKey(ChannelKey $key, string $reason, ?Carbon $until = null): void
    {
        $key->update([
            'status' => 0,
            'disabled_reason' => $reason,
            'disabled_time' => now(),
            'disabled_until' => $until,
        ]);
    }

    /**
     * 恢复指定 Key（人工启用）
     */
    public function enableKey(ChannelKey $key): void
    {
        $key->update([
            'status' => 1,
            'disabled_reason' => null,
            'disabled_time' => null,
            'disabled_until' => null,
        ]);
    }

    /**
     * 检查渠道是否还有可用 Key
     */
    public function hasEnabledKeys(Channel $channel): bool
    {
        // 先激活已过期的临时禁用 Key
        $this->reactivateExpiredKeys($channel);

        if (!$channel->is_multi_key) {
            return !empty($channel->api_key);
        }

        return ChannelKey::where('channel_id', $channel->id)
            ->where('status', 1)
            ->exists();
    }

    /**
     * 获取渠道的 Key 列表
     */
    public function getChannelKeys(Channel $channel)
    {
        return ChannelKey::where('channel_id', $channel->id)
            ->orderBy('key_index')
            ->get();
    }
}


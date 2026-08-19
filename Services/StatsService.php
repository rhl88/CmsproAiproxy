<?php

namespace App\Apps\CmsproAiproxy\Services;

use App\Apps\CmsproAiproxy\Models\Category;
use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use App\Apps\CmsproAiproxy\Models\Log;
use App\Apps\CmsproAiproxy\Models\ModelMapping;
use App\Apps\CmsproAiproxy\Models\Quota;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\DB;

class StatsService
{
    /**
     * 获取概览统计
     */
    public function getOverview(array $params): array
    {
        $dateRange = $this->getDateRange($params);

        $baseQuery = Log::whereBetween('create_time', $dateRange);

        $totalRequests = (clone $baseQuery)->count();
        // whereIn 分组替代 orWhere：orWhere 无闭包分组会生成
        // `BETWEEN .. AND status=1 OR status=2`，导致时间范围外的降级日志被计入
        $successRequests = (clone $baseQuery)->whereIn('status', [1, 2])->count();
        $failedRequests = (clone $baseQuery)->where('status', 0)->count();
        $fallbackRequests = (clone $baseQuery)->where('status', 2)->count();
        $totalTokens = (clone $baseQuery)->sum('total_tokens');
        $avgDuration = (clone $baseQuery)->avg('duration_ms');
        $successRate = $totalRequests > 0 ? round($successRequests / $totalRequests * 100, 1) : 0;

        return ApiResponse::success([
            'total_requests' => $totalRequests,
            'success_requests' => $successRequests,
            'failed_requests' => $failedRequests,
            'fallback_requests' => $fallbackRequests,
            'success_rate' => $successRate,
            'total_tokens' => (int) $totalTokens,
            'avg_duration' => round($avgDuration ?? 0),
        ]);
    }

    /**
     * 按渠道统计
     */
    public function getByChannel(array $params): array
    {
        $dateRange = $this->getDateRange($params);

        $stats = Log::whereBetween('create_time', $dateRange)
            ->select('channel_id', 'channel_name', DB::raw('COUNT(*) as total'), DB::raw('SUM(CASE WHEN status > 0 THEN 1 ELSE 0 END) as success'), DB::raw('SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as failed'), DB::raw('SUM(total_tokens) as total_tokens'), DB::raw('AVG(duration_ms) as avg_duration'))
            ->groupBy('channel_id', 'channel_name')
            ->orderByDesc('total')
            ->get();

        return ApiResponse::success($stats->toArray());
    }

    /**
     * 按模型类型统计
     */
    public function getByModelType(array $params): array
    {
        $dateRange = $this->getDateRange($params);

        $stats = Log::whereBetween('create_time', $dateRange)
            ->select('model_type', DB::raw('COUNT(*) as total'), DB::raw('SUM(total_tokens) as total_tokens'), DB::raw('AVG(duration_ms) as avg_duration'))
            ->groupBy('model_type')
            ->orderByDesc('total')
            ->get();

        return ApiResponse::success($stats->toArray());
    }

    /**
     * 按密钥统计
     */
    public function getByApiKey(array $params): array
    {
        $dateRange = $this->getDateRange($params);

        $stats = Log::whereBetween('create_time', $dateRange)
            ->whereNotNull('api_key_id')
            ->select('api_key_id', DB::raw('COUNT(*) as total'), DB::raw('SUM(CASE WHEN status > 0 THEN 1 ELSE 0 END) as success'), DB::raw('SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as failed'), DB::raw('SUM(total_tokens) as total_tokens'), DB::raw('AVG(duration_ms) as avg_duration'))
            ->groupBy('api_key_id')
            ->orderByDesc('total')
            ->get();

        // 加载密钥名称
        $apiKeyIds = $stats->pluck('api_key_id')->unique()->toArray();
        $apiKeys = \App\Apps\CmsproAiproxy\Models\ApiKey::whereIn('id', $apiKeyIds)->pluck('name', 'id');

        $stats->each(function ($item) use ($apiKeys) {
            $item->api_key_name = $apiKeys[$item->api_key_id] ?? '未知密钥';
        });

        return ApiResponse::success($stats->toArray());
    }

    /**
     * 按日期趋势统计
     */
    public function getTrend(array $params): array
    {
        $dateRange = $this->getDateRange($params);

        $stats = Log::whereBetween('create_time', $dateRange)
            ->select(DB::raw('DATE(create_time) as date'), DB::raw('COUNT(*) as total'), DB::raw('SUM(CASE WHEN status > 0 THEN 1 ELSE 0 END) as success'), DB::raw('SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as failed'), DB::raw('SUM(total_tokens) as total_tokens'))
            ->groupBy(DB::raw('DATE(create_time)'))
            ->orderBy('date')
            ->get();

        return ApiResponse::success($stats->toArray());
    }

    /**
     * 调用日志列表
     */
    public function getLogList(array $params): array
    {
        $query = Log::query();

        if (isset($params['channel_id']) && $params['channel_id'] !== '') {
            $query->where('channel_id', $params['channel_id']);
        }
        if (isset($params['model']) && $params['model'] !== '') {
            $query->where('model', $params['model']);
        }
        if (isset($params['model_type']) && $params['model_type'] !== '') {
            $query->where('model_type', $params['model_type']);
        }
        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', $params['status']);
        }
        if (isset($params['api_key_name']) && $params['api_key_name'] !== '') {
            $query->whereHas('apiKey', function ($q) use ($params) {
                $q->where('name', 'like', '%' . $params['api_key_name'] . '%');
            });
        }
        if (isset($params['start_time']) && $params['start_time'] !== '') {
            $query->where('create_time', '>=', $params['start_time']);
        }
        if (isset($params['end_time']) && $params['end_time'] !== '') {
            // 仅日期（≤10字符）时补全为当日结束时刻；已含时间部分则原样使用，避免重复拼接
            $endTime = $params['end_time'];
            if (strlen($endTime) <= 10) {
                $endTime .= ' 23:59:59';
            }
            $query->where('create_time', '<=', $endTime);
        }

        // per_page 收敛到 1~100，防止一次拉全表
        $perPage = min(max((int) ($params['per_page'] ?? 20), 1), 100);
        $items = $query->with('apiKey')->orderBy('id', 'desc')->paginate($perPage);

        // 失败日志附加最终结局：区分"中间失败（同请求后续已降级成功，用户无感知）"
        // 与"最终失败（所有渠道耗尽）"。同一 request_id 存在 status∈{1,2} 记录即已恢复
        // （降级链先失败后成功，成功必然存在），批量查询避免 N+1
        $failedReqIds = $items->getCollection()
            ->where('status', 0)
            ->pluck('request_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $recoveredMap = [];
        if ($failedReqIds !== []) {
            $recoveredMap = Log::query()
                ->distinct()
                ->whereIn('request_id', $failedReqIds)
                ->whereIn('status', [1, 2])
                ->pluck('request_id')
                ->mapWithKeys(fn ($rid) => [$rid => true])
                ->all();
        }

        $items->through(function ($item) use ($recoveredMap) {
            $data = $item->toArray();
            $data['api_key_name'] = $item->apiKey?->name;
            if ((int) $item->status === 0) {
                $data['final_outcome'] = isset($recoveredMap[$item->request_id]) ? 'recovered' : 'final_fail';
            }
            return $data;
        });

        return ApiResponse::paginate($items);
    }

    protected function getDateRange(array $params): array
    {
        $end = $params['end_date'] ?? now()->format('Y-m-d');
        $start = $params['start_date'] ?? now()->subDays(7)->format('Y-m-d');

        return [$start . ' 00:00:00', $end . ' 23:59:59'];
    }

    /**
     * 统计大屏：模型卡片 + 渠道映射明细 + 综合健康评级
     *
     * 窗口：1h|24h|7d|today（默认 24h）
     * 以「启用分类」为主体：有窗口日志的展示统计，无流量的展示 idle 灰卡
     */
    public function getDashboard(array $params): array
    {
        $windowKey = $params['window'] ?? '24h';
        [$from, $windowLabel, $windowKey] = $this->resolveDashboardWindow($windowKey);
        $fromStr = $from->format('Y-m-d H:i:s');

        // 分类（对外模型）基础信息，按别名索引对齐日志 model 字段
        $categoryQuery = Category::with('categoryGroup')
            ->where('status', 1);
        if (!empty($params['group_id'])) {
            $categoryQuery->where('category_group_id', (int) $params['group_id']);
        }
        $categories = $categoryQuery->orderBy('sort')->orderBy('id')->get();

        // 窗口内模型级聚合（model = 对外别名）
        $modelAgg = Log::where('create_time', '>=', $fromStr)
            ->selectRaw("model,
                COUNT(*) AS total,
                SUM(status = 1) AS success,
                SUM(status = 2) AS degraded,
                SUM(status = 0) AS failed,
                AVG(duration_ms) AS avg_ms,
                SUM(duration_ms) AS sum_ms,
                SUM(total_tokens) AS tokens,
                SUM(prompt_tokens) AS prompt_tokens,
                SUM(completion_tokens) AS completion_tokens,
                SUM(error_type = 'rate_limit') AS err_rate_limit,
                SUM(error_type = 'quota') AS err_quota,
                SUM(error_type = 'timeout') AS err_timeout,
                SUM(error_type = 'connect_error') AS err_connect,
                SUM(http_status >= 500) AS err_5xx")
            ->groupBy('model')
            ->get()
            ->keyBy('model');

        // 窗口内渠道×模型聚合（渠道明细行）
        $channelAgg = Log::where('create_time', '>=', $fromStr)
            ->selectRaw("channel_id, model,
                COUNT(*) AS total,
                SUM(status = 1) AS success,
                SUM(status = 2) AS degraded,
                SUM(status = 0) AS failed,
                AVG(duration_ms) AS avg_ms,
                SUM(duration_ms) AS sum_ms,
                SUM(total_tokens) AS tokens")
            ->groupBy('channel_id', 'model')
            ->get()
            ->keyBy(fn ($r) => $r->channel_id . '|' . $r->model);

        // 渠道映射（启用）+ 渠道 + 配额
        $mappings = ModelMapping::with('channel')
            ->where('status', 1)
            ->orderByDesc('priority')
            ->get()
            ->groupBy('category_id');
        $quotas = Quota::all()->keyBy(fn ($q) => $q->channel_id . '|' . $q->model);
        $now = now();
        // Key 存活统计：参数绑定当前时间，兼容 MySQL/SQLite
        $keyAlive = ChannelKey::selectRaw('channel_id, COUNT(*) AS total, SUM(CASE WHEN disabled_until IS NULL OR disabled_until <= ? THEN 1 ELSE 0 END) AS alive', [$now->format('Y-m-d H:i:s')])
            ->groupBy('channel_id')
            ->get()
            ->keyBy('channel_id');

        $models = [];
        foreach ($categories as $cat) {
            $agg = $modelAgg->get($cat->alias);
            $channels = [];
            foreach ($mappings->get($cat->id, collect()) as $map) {
                $ch = $map->channel;
                if (!$ch) {
                    continue;
                }
                $cAgg = $channelAgg->get($ch->id . '|' . $cat->alias);
                $quota = $quotas->get($ch->id . '|' . $map->actual_model);
                $keys = $keyAlive->get($ch->id);
                $channels[] = [
                    'mapping_id' => $map->id,
                    'channel_id' => $ch->id,
                    'channel_name' => $ch->name,
                    'actual_model' => $map->actual_model,
                    'priority' => $map->priority,
                    'channel_status' => $ch->status,
                    'channel_status_label' => $this->channelStatusLabel($ch),
                    'rate_limited' => $ch->rate_limited_until && $now->lt($ch->rate_limited_until),
                    'quota_used' => $quota?->quota_used,
                    'quota_remaining' => $quota?->quota_remaining,
                    'key_alive' => $keys?->alive,
                    'key_total' => $keys?->total,
                    'total' => (int) ($cAgg->total ?? 0),
                    'success' => (int) ($cAgg->success ?? 0),
                    'degraded' => (int) ($cAgg->degraded ?? 0),
                    'failed' => (int) ($cAgg->failed ?? 0),
                    'avg_duration_ms' => (int) ($cAgg->avg_ms ?? 0),
                    'tps' => $this->calcTps($cAgg->tokens ?? 0, $cAgg->sum_ms ?? 0),
                    'health' => $this->rateChannelHealth($ch, $cAgg, $now),
                ];
            }

            $models[] = [
                'category_id' => $cat->id,
                'name' => $cat->name,
                'alias' => $cat->alias,
                'model_type' => $cat->model_type,
                'group_name' => $cat->categoryGroup?->name,
                'total' => (int) ($agg->total ?? 0),
                'success' => (int) ($agg->success ?? 0),
                'degraded' => (int) ($agg->degraded ?? 0),
                'failed' => (int) ($agg->failed ?? 0),
                'success_rate' => $this->calcSuccessRate($agg->total ?? 0, ($agg->success ?? 0) + ($agg->degraded ?? 0)),
                'avg_duration_ms' => (int) ($agg->avg_ms ?? 0),
                'tps' => $this->calcTps($agg->tokens ?? 0, $agg->sum_ms ?? 0),
                'prompt_tokens' => (int) ($agg->prompt_tokens ?? 0),
                'completion_tokens' => (int) ($agg->completion_tokens ?? 0),
                'total_tokens' => (int) ($agg->tokens ?? 0),
                'errors' => [
                    'rate_limit' => (int) ($agg->err_rate_limit ?? 0),
                    'quota' => (int) ($agg->err_quota ?? 0),
                    'timeout' => (int) ($agg->err_timeout ?? 0),
                    'connect_error' => (int) ($agg->err_connect ?? 0),
                    'http_5xx' => (int) ($agg->err_5xx ?? 0),
                ],
                'health' => $this->rateModelHealth($agg),
                'channels' => $channels,
            ];
        }

        return ApiResponse::success([
            'window' => ['key' => $windowKey, 'label' => $windowLabel, 'from' => $fromStr],
            'models' => $models,
        ]);
    }

    /**
     * 大屏时间窗口解析：1h|24h|7d|today，非法值回退 24h
     *
     * @return array{0: \Carbon\CarbonInterface, 1: string, 2: string} [起始时刻, 窗口标签, 规范化key]
     */
    protected function resolveDashboardWindow(string $key): array
    {
        return match ($key) {
            '1h' => [now()->subHour(), '最近1小时', '1h'],
            '7d' => [now()->subDays(7), '最近7天', '7d'],
            'today' => [now()->startOfDay(), '今天', 'today'],
            default => [now()->subDay(), '最近24小时', '24h'],
        };
    }

    /**
     * 吞吐量（tokens/s）= 总 Token / 总耗时秒，保留 1 位小数
     */
    protected function calcTps($tokens, $sumMs): float
    {
        $seconds = ((int) $sumMs) / 1000;
        if ($seconds <= 0) {
            return 0.0;
        }
        return round(((int) $tokens) / $seconds, 1);
    }

    /**
     * 成功率 =（成功 + 降级最终成功）/ 总量，降级请求最终拿到了响应故计入成功口径，单独展示降级计数
     */
    protected function calcSuccessRate($total, $okCount): float
    {
        return ((int) $total) > 0 ? round($okCount / $total * 100, 1) : 0.0;
    }

    /**
     * 模型综合健康评级（大屏信号格）：
     * - idle: 窗口内无流量
     * - good: 成功率≥95% 且平均延迟<30s
     * - warn: 成功率≥80% 且平均延迟<60s
     * - bad:  其余（低成功率或长延迟）
     */
    protected function rateModelHealth(?object $agg): string
    {
        if (!$agg || (int) $agg->total === 0) {
            return 'idle';
        }
        $rate = $this->calcSuccessRate($agg->total, $agg->success + $agg->degraded);
        $avgSeconds = ((int) $agg->avg_ms) / 1000;
        if ($rate >= 95 && $avgSeconds < 30) {
            return 'good';
        }
        if ($rate >= 80 && $avgSeconds < 60) {
            return 'warn';
        }
        return 'bad';
    }

    /**
     * 渠道行健康评级：渠道硬件状态优先（停用/熔断/禁用/冷却），无异常再按窗口流量评级
     */
    protected function rateChannelHealth(Channel $ch, ?object $agg, \Carbon\CarbonInterface $now): string
    {
        if ($ch->status === Channel::STATUS_STOPPED) {
            return 'idle';
        }
        if ($ch->status == 0 || (int) $ch->circuit_state === CircuitBreakerService::STATE_OPEN) {
            return 'bad';
        }
        if ($ch->rate_limited_until && $now->lt($ch->rate_limited_until)) {
            return 'warn';
        }
        return $this->rateModelHealth($agg);
    }

    /**
     * 渠道状态中文标签（含停用/冷却/熔断组合态）
     */
    protected function channelStatusLabel(Channel $ch): string
    {
        if ($ch->status === Channel::STATUS_STOPPED) {
            return '已停用';
        }
        if ($ch->status == 0) {
            return $ch->disabled_source === CircuitBreakerService::SOURCE_CIRCUIT ? '熔断禁用' : '已禁用';
        }
        if ($ch->rate_limited_until && now()->lt($ch->rate_limited_until)) {
            return '限流冷却中';
        }
        if ((int) $ch->circuit_state === CircuitBreakerService::STATE_OPEN) {
            return '熔断中';
        }
        return '启用';
    }
}

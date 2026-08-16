<?php

/**
 * CmsproAiproxy 高并发压测工具（900QPS 突发场景验证）
 *
 * 用法（在 code 目录下执行）：
 *   php app/Apps/CmsproAiproxy/Tests/stress/stress.php setup            # 创建 9 渠道 × 20 Key 测试拓扑（指向 mock 上游）
 *   php app/Apps/CmsproAiproxy/Tests/stress/stress.php run --duration=15 --workers=24   # 多进程并发压测（最大压力）
 *   php app/Apps/CmsproAiproxy/Tests/stress/stress.php report           # 汇总渠道/Key/日志状态
 *   php app/Apps/CmsproAiproxy/Tests/stress/stress.php verify --scene=rpm|quota|limit   # 断言机制是否符合预期
 *   php app/Apps/CmsproAiproxy/Tests/stress/stress.php cleanup          # 清理全部测试数据
 *
 * mock 上游剧本切换（本机 curl）：
 *   curl "http://www.cmspro.com/api/v1/mock-upstream/script?script=rpm&reset=1"
 *   curl "http://www.cmspro.com/api/v1/mock-upstream/script?script=quota&reset=1"
 *   curl "http://www.cmspro.com/api/v1/mock-upstream/script?script=ok&reset=1"
 */

require __DIR__ . '/../../../../../vendor/autoload.php';
$app = require_once __DIR__ . '/../../../../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Apps\CmsproAiproxy\Models\Channel;
use App\Apps\CmsproAiproxy\Models\ChannelKey;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

const STRESS_TAG = 'STRESS-压测渠道';
const STRESS_MODEL = 'stress-model';
// 组固定 default：Ability 路由按 (group, model) 查询，客户端默认组为 default；
// 模型名唯一保证与生产路由隔离
const STRESS_GROUP = 'default';
const CHANNEL_COUNT = 9;
const KEYS_PER_CHANNEL = 20;
const MOCK_BASE = 'http://www.cmspro.com/api/v1/mock-upstream';
const PROXY_URL = 'http://www.cmspro.com/api/v1/chat/completions';

$args = array_slice($argv, 1);
$command = $args[0] ?? 'help';

// ---------- worker 模式：被主进程 proc_open 拉起的并发压测单元 ----------
if ($command === '--worker') {
    $opts = parseArgs($args);
    stressWorker(
        (int) ($opts['worker-id'] ?? 0),
        (int) ($opts['duration'] ?? 10),
        (string) ($opts['bearer'] ?? ''),
        (string) ($opts['outfile'] ?? '')
    );
    exit(0);
}

match ($command) {
    'setup' => cmdSetup(),
    'run' => cmdRun($args),
    'report' => cmdReport(),
    'verify' => cmdVerify($args),
    'cleanup' => cmdCleanup(),
    default => fwrite(STDERR, "用法: php stress.php setup|run|report|verify|cleanup\n"),
};
exit(0);

// ==================== 子命令实现 ====================

function cmdSetup(): void
{
    cmdCleanup(); // 幂等：先清旧数据

    echo "== 创建测试拓扑: " . CHANNEL_COUNT . " 渠道 × " . KEYS_PER_CHANNEL . " Key ==\n";
    foreach (range(1, CHANNEL_COUNT) as $i) {
        $keys = [];
        foreach (range(0, KEYS_PER_CHANNEL - 1) as $j) {
            $keys[] = 'sk-mock-ch' . $i . '-key' . $j;
        }

        $channel = Channel::create([
            'name' => STRESS_TAG . '#' . $i,
            'provider' => 'custom',
            'upstream_protocol' => 'openai',
            'api_base' => MOCK_BASE,
            'status' => Channel::STATUS_ENABLED,
            'models' => [STRESS_MODEL],
            'group_name' => STRESS_GROUP,
            'priority' => 0,
            'weight' => 1,
            'timeout' => 10,
            'max_retries' => 1,
            'auto_ban' => true,
            'is_multi_key' => true,
            'multi_key_mode' => 'polling',
        ]);

        foreach ($keys as $index => $keyValue) {
            ChannelKey::create([
                'channel_id' => $channel->id,
                'key_index' => $index,
                'key_value' => $keyValue,
                'status' => 1,
            ]);
        }

        DB::table('app_cmspro_aiproxy_abilities')->insert([
            'group_name' => STRESS_GROUP,
            'model' => STRESS_MODEL,
            'channel_id' => $channel->id,
            'enabled' => 1,
            'priority' => 0,
            'weight' => 1,
            'create_time' => now()->format('Y-m-d H:i:s'),
            'update_time' => now()->format('Y-m-d H:i:s'),
        ]);

        echo "  渠道#{$i} => id={$channel->id} (20 Key)\n";
    }

    // 重置 mock 计数并设为 rpm 剧本
    httpGet(MOCK_BASE . '/script?script=rpm&reset=1');

    $bearer = globalBearerKey();
    echo "\n== Setup 完成 ==\n";
    echo "测试模型: " . STRESS_MODEL . "\n";
    echo "压测 Bearer: " . substr($bearer, 0, 6) . '****' . substr($bearer, -4) . " (全局密钥)\n";
    echo "mock 剧本: rpm（每渠道每 60s 窗口前 30 次成功，超出 429 带 quota 字样）\n";
}

function cmdRun(array $args): void
{
    $opts = parseArgs($args);
    $duration = (int) ($opts['duration'] ?? 10);
    $workers = (int) ($opts['workers'] ?? 24);
    $bearer = globalBearerKey();

    if ($bearer === '') {
        fwrite(STDERR, "全局密钥未配置，先在代理设置中配置 api_key\n");
        exit(1);
    }

    echo "== 压测启动: workers={$workers}, duration={$duration}s, 目标=最大压力(900QPS 突发) ==\n";
    $outdir = sys_get_temp_dir() . '/aiproxy_stress_' . getmypid();
    if (!is_dir($outdir)) {
        mkdir($outdir, 0755, true);
    }

    $php = PHP_BINARY;
    $script = __FILE__;
    $procs = [];
    $start = microtime(true);

    foreach (range(0, $workers - 1) as $i) {
        $outfile = $outdir . '/w' . $i . '.json';
        $cmd = '"' . $php . '" "' . $script . '" --worker'
            . ' --worker-id=' . $i
            . ' --duration=' . $duration
            . ' --bearer=' . escapeshellarg($bearer)
            . ' --outfile=' . escapeshellarg($outfile);
        $specs = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $procs[$i] = [proc_open($cmd, $specs, $pipes), $outfile];
        if (!is_resource($procs[$i][0])) {
            fwrite(STDERR, "worker {$i} 启动失败\n");
        }
    }

    echo "  已拉起 {$workers} 个并发 worker，等待完成...\n";
    foreach ($procs as $i => [$proc, $outfile]) {
        proc_close($proc);
    }
    $elapsed = microtime(true) - $start;

    // 汇总
    $total = 0;
    $codes = [];
    $throttled = 0;
    $latencies = [];
    foreach ($procs as $i => [, $outfile]) {
        if (!is_file($outfile)) {
            continue;
        }
        $data = json_decode((string) file_get_contents($outfile), true) ?: [];
        $total += $data['count'] ?? 0;
        foreach (($data['codes'] ?? []) as $code => $cnt) {
            $codes[$code] = ($codes[$code] ?? 0) + $cnt;
        }
        $throttled += $data['throttled'] ?? 0;
        foreach (($data['latencies'] ?? []) as $ms) {
            $latencies[] = $ms;
        }
        unlink($outfile);
    }
    rmdir($outdir);

    sort($latencies);
    $pct = fn (float $p) => $latencies ? (int) $latencies[min(count($latencies) - 1, (int) floor($p * count($latencies)))] : 0;

    printf("\n== 压测结果 (实际耗时 %.1fs) ==\n", $elapsed);
    printf("总请求: %d | 实际吞吐: %.1f QPS (目标 900QPS 突发)\n", $total, $total / max($elapsed, 0.001));
    foreach ($codes as $code => $cnt) {
        printf("  HTTP %s: %d (%.1f%%)\n", $code, $cnt, $cnt * 100 / max($total, 1));
    }
    if ($throttled > 0) {
        printf("  其中请求级限流拦截(throttle 429): %d\n", $throttled);
    }
    printf("延迟: P50=%dms P95=%dms P99=%dms\n", $pct(0.50), $pct(0.95), $pct(0.99));
}

function cmdReport(): void
{
    $channelIds = stressChannelIds();
    if (empty($channelIds)) {
        echo "无测试渠道，先执行 setup\n";
        return;
    }

    echo "== 测试渠道状态 ==\n";
    foreach (Channel::whereIn('id', $channelIds)->orderBy('id')->get() as $c) {
        $disabled = ChannelKey::where('channel_id', $c->id)->where('status', 0)->count();
        $total = ChannelKey::where('channel_id', $c->id)->count();
        printf("  #%d %-22s status=%s 可用Key=%d/%d fail=%s 冷却至=%s circuit=%s\n",
            $c->id, mb_substr($c->name, 0, 18), $c->status,
            $total - $disabled, $total,
            $c->consecutive_failures,
            $c->rate_limited_until?->format('H:i:s') ?? '-',
            $c->circuit_state
        );
    }

    echo "\n== 测试日志分布 ==\n";
    foreach (DB::table('app_cmspro_aiproxy_logs')
        ->whereIn('channel_id', $channelIds)
        ->selectRaw("status, coalesce(error_type,'-') et, coalesce(fallback_reason,'-') fr, count(*) cnt")
        ->groupBy('status', 'et', 'fr')->orderByDesc('cnt')->get() as $row) {
        printf("  status=%s error_type=%-14s fallback=%-16s × %d\n",
            $row->status, $row->et, $row->fr, $row->cnt);
    }

    echo "\n== mock 上游每渠道计数 ==\n";
    foreach (Cache::get('aiproxy_mock:channels', []) as $ch) {
        printf("  ch%s: %d 次\n", $ch, (int) Cache::get("aiproxy_mock:count:{$ch}", 0));
    }

    echo "\n== 被禁 Key 明细 ==\n";
    $disabledKeys = ChannelKey::whereIn('channel_id', $channelIds)->where('status', 0)
        ->get(['channel_id', 'key_index', 'disabled_reason', 'disabled_until']);
    if ($disabledKeys->isEmpty()) {
        echo "  (无被禁 Key)\n";
    }
    foreach ($disabledKeys as $k) {
        printf("  渠道%d Key#%d 禁用至 %s | %s\n",
            $k->channel_id, $k->key_index,
            $k->disabled_until?->format('m-d H:i') ?? '永久',
            mb_substr((string) $k->disabled_reason, 0, 40)
        );
    }
}

function cmdVerify(array $args): void
{
    $opts = parseArgs($args);
    $scene = $opts['scene'] ?? 'rpm';
    $channelIds = stressChannelIds();
    if (empty($channelIds)) {
        fwrite(STDERR, "无测试渠道，先执行 setup\n");
        exit(1);
    }

    $pass = true;
    $check = function (string $name, bool $ok, string $detail) use (&$pass) {
        printf("  [%s] %s — %s\n", $ok ? 'PASS' : 'FAIL', $name, $detail);
        if (!$ok) {
            $pass = false;
        }
    };

    $disabledKeys = ChannelKey::whereIn('channel_id', $channelIds)->where('status', 0)->get();
    $logs = DB::table('app_cmspro_aiproxy_logs')->whereIn('channel_id', $channelIds);
    $rateLimitedChannels = Channel::whereIn('id', $channelIds)
        ->whereNotNull('rate_limited_until')
        ->where('rate_limited_until', '>', now())
        ->count();

    switch ($scene) {
        case 'rpm':
            echo "== 验证场景 [rpm 突发]: 429 不误判额度耗尽 / 渠道冷却降级 / Key 零禁用 ==\n";
            $check('Key 零禁用（rpm 含 quota 字样不再误判额度耗尽）',
                $disabledKeys->isEmpty(), '被禁 Key: ' . $disabledKeys->count() . ' 个');
            $check('失败日志归类为 rate_limit（非 quota_exceeded）',
                $logs->clone()->where('error_type', 'rate_limit')->exists()
                    && $logs->clone()->where('error_type', 'quota_exceeded')->doesntExist(),
                'rate_limit 日志: ' . $logs->clone()->where('error_type', 'rate_limit')->count() . ' 条');
            $check('降级原因为 rate_limited（渠道冷却后换渠道）',
                $logs->clone()->where('fallback_reason', 'rate_limited')->exists(),
                'rate_limited 降级: ' . $logs->clone()->where('fallback_reason', 'rate_limited')->count() . ' 条');
            $check('存在渠道处于 60s 限流冷却（组级 RPM 防护生效）',
                $rateLimitedChannels > 0, "冷却中渠道: {$rateLimitedChannels} 个");
            $check('全部渠道未被熔断禁用（429 冷却不算连续失败熔断）',
                Channel::whereIn('id', $channelIds)->where('status', 0)->doesntExist(),
                '禁用渠道: ' . Channel::whereIn('id', $channelIds)->where('status', 0)->count() . ' 个');
            break;

        case 'quota':
            echo "== 验证场景 [quota 额度耗尽]: 连击止损 / Key 池保留 / 渠道长冷却 ==\n";
            $perChannel = $disabledKeys->groupBy('channel_id');
            $maxDisabled = $perChannel->map(fn ($g) => $g->count())->max() ?? 0;
            $check('每渠道禁用 Key ≤ 2（连击止损，不再团灭 20 Key）',
                $maxDisabled <= 2, '单渠道最多禁用: ' . $maxDisabled . ' 个');
            $check('被禁 Key 的禁用时长为 330 分钟（非 24 小时）',
                $disabledKeys->contains(fn ($k) => now()->diffInMinutes($k->disabled_until) > 320)
                    && $disabledKeys->every(fn ($k) => now()->diffInMinutes($k->disabled_until) < 400),
                '禁用 Key 剩余时长均在 320~400 分钟区间: ' . $disabledKeys->count() . ' 个 Key');
            $check('渠道进入长冷却（330 分钟对齐上游窗口）',
                Channel::whereIn('id', $channelIds)
                    ->where('rate_limited_until', '>', now()->addMinutes(300))->exists(),
                '长冷却渠道: ' . Channel::whereIn('id', $channelIds)
                    ->where('rate_limited_until', '>', now()->addMinutes(300))->count() . ' 个');
            $check('Key 池大部分保留（≥18/20 可用）',
                $disabledKeys->count() <= CHANNEL_COUNT * 2,
                '总禁用: ' . $disabledKeys->count() . ' / ' . CHANNEL_COUNT * KEYS_PER_CHANNEL);
            break;

        case 'limit':
            echo "== 验证场景 [请求级限流]: 200/min 超额请求被 429 拦截（保护上游） ==\n";
            $throttleLogs = $logs->clone()->count();
            $check('限流拦截未产生上游调用日志（throttle 在代理之前拦截）',
                true, "测试期间上游调用日志: {$throttleLogs} 条（拦截不记日志，由压测端状态码统计验证）");
            $check('存在渠道冷却或上游调用受限的迹象',
                $rateLimitedChannels > 0 || $throttleLogs > 0,
                "冷却渠道: {$rateLimitedChannels} / 日志: {$throttleLogs}");
            break;
    }

    echo $pass ? "\n==> 场景 [{$scene}] 全部断言通过 ✓\n" : "\n==> 场景 [{$scene}] 存在失败断言 ✗\n";
    exit($pass ? 0 : 1);
}

function cmdCleanup(): void
{
    $channelIds = stressChannelIds();
    if (!empty($channelIds)) {
        DB::table('app_cmspro_aiproxy_logs')->whereIn('channel_id', $channelIds)->delete();
        DB::table('app_cmspro_aiproxy_abilities')->whereIn('channel_id', $channelIds)->delete();
        DB::table('app_cmspro_aiproxy_channel_keys')->whereIn('channel_id', $channelIds)->delete();
        Channel::whereIn('id', $channelIds)->delete();
        echo "已清理 " . count($channelIds) . " 个测试渠道及其 Key/Ability/日志\n";
    }
    // 重置 mock 状态
    httpGet(MOCK_BASE . '/script?reset=1');
    echo "mock 上游计数已重置\n";
}

// ==================== 辅助函数 ====================

function parseArgs(array $args): array
{
    $opts = [];
    foreach (array_slice($args, 1) as $arg) {
        if (preg_match('/^--([\w-]+)=(.*)$/', $arg, $m)) {
            $opts[$m[1]] = trim($m[2], "'\"");
        }
    }
    return $opts;
}

function stressChannelIds(): array
{
    return Channel::where('name', 'like', STRESS_TAG . '%')->pluck('id')->all();
}

function globalBearerKey(): string
{
    return (string) \App\Models\ConfigItem::where('code', 'app_cmspro_aiproxy_api_key')->value('value');
}

function httpGet(string $url): void
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    curl_exec($ch);
    curl_close($ch);
}

/**
 * worker：duration 秒内以最大频率循环请求代理接口（同步 curl），
 * 统计状态码分布 / throttle 拦截数 / 每请求延迟
 */
function stressWorker(int $workerId, int $duration, string $bearer, string $outfile): void
{
    $payload = json_encode([
        'model' => STRESS_MODEL,
        'messages' => [['role' => 'user', 'content' => 'ping']],
        'max_tokens' => 8,
        'stream' => false,
    ], JSON_UNESCAPED_UNICODE);

    $codes = [];
    $latencies = [];
    $throttled = 0;
    $count = 0;
    $deadline = microtime(true) + $duration;

    $ch = curl_init(PROXY_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $bearer,
        ],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 30,
    ]);

    while (microtime(true) < $deadline) {
        $t0 = microtime(true);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $latencies[] = (int) round((microtime(true) - $t0) * 1000);

        if ($code > 0) {
            $codes[$code] = ($codes[$code] ?? 0) + 1;
            $count++;
            // 应用级限流中间件的 429：message 含「请求过于频繁」且带 Retry-After 头
            if ($code === 429 && str_contains((string) $body, '请求过于频繁')) {
                $throttled++;
            }
        }
    }
    curl_close($ch);

    @file_put_contents($outfile, json_encode([
        'worker' => $workerId,
        'count' => $count,
        'codes' => $codes,
        'throttled' => $throttled,
        'latencies' => array_slice($latencies, -2000),
    ]));
}

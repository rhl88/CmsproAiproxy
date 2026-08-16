<?php

/**
 * CmsproAiproxy 并发阻塞验证脚本
 *
 * 场景：GLM-5.2 长流式对话进行中，并发发送 DeepSeek-v4-Flash 请求，
 * 验证服务端是否存在请求串行/阻塞（单 worker、通道互斥等）。
 *
 * 原理：
 *   1. 发起 GLM 流式请求（诱导长输出，持续数十秒）
 *   2. 收到 GLM 首个 SSE 字节后（确认流式已在进行中），立即并发发起 DeepSeek 请求
 *   3. DeepSeek 正常完成（耗时≈上游正常水平）且早于 GLM 流结束 => 无阻塞
 *      DeepSeek 耗时接近 GLM 剩余时长或超时 => 存在串行阻塞
 *
 * 用法（在 code 目录下执行）：
 *   php app/Apps/CmsproAiproxy/Tests/stress/concurrency-check.php
 *
 * 认证：自动读取代理设置的「全局超级密钥」(app_cmspro_aiproxy_api_key)
 */

require __DIR__ . '/../../../../../vendor/autoload.php';
$app = require_once __DIR__ . '/../../../../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\ConfigItem;

const PROXY_URL = 'http://www.cmspro.com/api/v1/chat/completions';
const GLM_MODEL = 'GLM-5.2';
const DS_MODEL = 'DeepSeek-v4-Flash';
const DS_TIMEOUT = 120; // DeepSeek 请求超时（秒），超过视为疑似阻塞

// ---------- 准备认证 ----------
$apiKey = ConfigItem::where('code', 'app_cmspro_aiproxy_api_key')->value('value');
if (!$apiKey) {
    exit("[FAIL] 未配置全局超级密钥（代理设置 -> 接口密钥），无法发起测试请求\n");
}

// ---------- 构造两个请求 ----------
function buildHandle(string $model, bool $stream, array $messages, int $maxTokens, int $timeout, ?callable $onWrite = null)
{
    $ch = curl_init(PROXY_URL);
    $payload = json_encode([
        'model' => $model,
        'stream' => $stream,
        'max_tokens' => $maxTokens,
        'messages' => $messages,
    ], JSON_UNESCAPED_UNICODE);
    $opts = [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . getConfigValue('api_key'),
        ],
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_RETURNTRANSFER => false,
    ];
    if ($onWrite) {
        $opts[CURLOPT_WRITEFUNCTION] = $onWrite;
    }
    curl_setopt_array($ch, $opts);
    return $ch;
}

// 配置读取（全局超级密钥在闭包外已查，此处简单返回）
function getConfigValue(string $name): string
{
    global $apiKey;
    return $apiKey;
}

$t0 = microtime(true);
$glmFirstByteAt = null;
$glmBytes = 0;

// GLM 长流式：诱导持续数十秒的输出
$chGlm = buildHandle(GLM_MODEL, true, [[
    'role' => 'user',
    'content' => '请从 1 慢慢数到 2000，每个数字单独一行完整输出，不要省略、不要总结。',
]], 8192, 300, function ($ch, $data) use (&$glmFirstByteAt, &$glmBytes) {
    if ($glmFirstByteAt === null && strlen($data) > 0) {
        $glmFirstByteAt = microtime(true);
    }
    $glmBytes += strlen($data);
    return strlen($data);
});

$mh = curl_multi_init();
curl_multi_add_handle($mh, $chGlm);

// DeepSeek：GLM 首字节到达后并发发起
$chDs = null;
$dsStartedAt = null;
$dsDoneAt = null;
$dsHttpCode = null;
$dsBody = '';

echo '[' . date('H:i:s') . "] 发起 " . GLM_MODEL . " 长流式请求...\n";

$active = 0;
do {
    curl_multi_exec($mh, $active);

    // 触发条件：GLM 流式已收到首字节（对话进行中）且 DeepSeek 尚未发起
    if ($glmFirstByteAt !== null && $chDs === null) {
        $dsStartedAt = microtime(true);
        $chDs = buildHandle(DS_MODEL, false, [[
            'role' => 'user',
            'content' => '用一句话介绍你自己。',
        ]], 512, DS_TIMEOUT, function ($ch, $data) use (&$dsBody) {
            $dsBody .= $data;
            return strlen($data);
        });
        curl_multi_add_handle($mh, $chDs);
        printf(
            "[%s] %s 首字节已到达(流式进行中, 已收 %dKB)，并发发起 %s 请求\n",
            date('H:i:s'),
            GLM_MODEL,
            intdiv($glmBytes, 1024),
            DS_MODEL
        );
    }

    // 完成检测
    while (($info = curl_multi_info_read($mh)) !== false) {
        $doneAt = microtime(true);
        if ($info['handle'] === $chDs) {
            $dsDoneAt = $doneAt;
            $dsHttpCode = curl_getinfo($chDs, CURLINFO_HTTP_CODE);
        }
    }

    if ($active > 0) {
        curl_multi_select($mh, 0.2);
    }
} while ($active > 0);

$glmDoneAt = microtime(true);

// ---------- 报告 ----------
$glmTotal = $glmDoneAt - $t0;
$glmTtfb = $glmFirstByteAt ? $glmFirstByteAt - $t0 : -1;
$dsTotal = $dsDoneAt && $dsStartedAt ? $dsDoneAt - $dsStartedAt : -1;
$dsOverlap = ($dsDoneAt !== null && $glmDoneAt !== null && $dsDoneAt < $glmDoneAt);

echo "\n========== 验证报告 ==========\n";
printf("%s 流式: 首字节 %.1fs, 总时长 %.1fs, 接收 %dKB\n", GLM_MODEL, $glmTtfb, $glmTotal, intdiv($glmBytes, 1024));
if ($dsStartedAt === null) {
    echo DS_MODEL . ": 未发起（GLM 未收到首字节，异常）\n";
    exit(1);
}
printf(
    "%s: 发起于 GLM 开始后 %.1fs (GLM 流仍在进行), 耗时 %.1fs, HTTP %d\n",
    DS_MODEL,
    $dsStartedAt - $t0,
    $dsTotal,
    $dsHttpCode
);
$dsOk = str_contains($dsBody, '"choices"');
echo "响应体含 choices: " . ($dsOk ? '是' : '否') . "\n";

echo "\n---------- 结论 ----------\n";
if ($dsHttpCode === 200 && $dsTotal > 0 && $dsTotal < 30 && $dsOverlap) {
    printf("[PASS] 无阻塞：%s 在 %s 长流式(共%.1fs)进行中并发完成，耗时 %.1fs（正常上游水平）\n", DS_MODEL, GLM_MODEL, $glmTotal, $dsTotal);
} elseif ($dsOverlap && $dsHttpCode === 200 && $dsTotal < DS_TIMEOUT) {
    printf("[PASS] 无阻塞：%s 并发完成（耗时 %.1fs 偏长，属上游慢响应，非排队）\n", DS_MODEL, $dsTotal);
} else {
    printf("[FAIL] 疑似阻塞：%s 耗时 %.1fs, HTTP %s —— 未在 GLM 流式期间独立完成，需排查\n", DS_MODEL, $dsTotal, var_export($dsHttpCode, true));
    exit(1);
}

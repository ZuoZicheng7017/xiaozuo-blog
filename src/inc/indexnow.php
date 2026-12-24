<?php
/* 主动把新地址告诉搜索引擎。
   IndexNow 是 Bing / Yandex / Seznam 共用的协议，一条 POST 就够；
   百度另有一套接口，要站点 token，没填就自动跳过。

   原则：宁可没推成功，也不能拖慢保存。超时 2 秒，失败只写日志。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/** 32 位十六进制的密钥，存在 data/ 里，丢了会自动重新生成（旧的推送记录随之失效） */
function indexnow_key(): string
{
    $f = DATA_DIR . '/indexnow.key';
    $k = is_file($f) ? trim((string) @file_get_contents($f)) : '';
    if (preg_match('/^[a-f0-9]{32}$/', $k)) {
        return $k;
    }
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0755, true);
    }
    try {
        $k = bin2hex(random_bytes(16));
    } catch (Throwable $e) {
        $k = md5((string) microtime(true) . (string) mt_rand());
    }
    @file_put_contents($f, $k, LOCK_EX);
    @chmod($f, 0644);
    return $k;
}

function indexnow_host(): string
{
    return (string) preg_replace('#^https?://#', '', DOMAIN);
}

/** 发一个 POST，返回状态码；0 表示压根没连上。顺手记下耗时，好判断该不该自动推 */
function idx_post(string $url, string $body, string $type): int
{
    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => 'Content-Type: ' . $type . "\r\n",
            'content'       => $body,
            'timeout'       => 2,
            'ignore_errors' => true,
            'user_agent'    => 'xiaozuo-blog/1.0 (+' . DOMAIN . ')',
        ],
    ]);
    $t0   = microtime(true);
    $res  = @file_get_contents($url, false, $ctx);
    $sec  = round(microtime(true) - $t0, 2);
    $GLOBALS['idx_last_sec'] = $sec;

    $code = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $code = (int) $m[1];
        }
    }
    if ($code > 0) {
        $GLOBALS['idx_last_code'] = $code;
    }
    return $code > 0 ? $code : ($res === false ? 0 : 200);
}

function idx_log(string $line): void
{
    $f = DATA_DIR . '/_indexnow.log';
    if (is_file($f) && (int) @filesize($f) > 65536) {
        @unlink($f);
    }
    @file_put_contents($f, date('Y-m-d H:i ') . $line . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * 推 IndexNow。返回 true 表示搜索引擎收下了（200/202）。
 *
 * $force = false 时，24 小时内失败过就直接跳过 —— 国内网络访问
 * api.indexnow.org 常常要等十几秒才超时，不能让每次保存都陪着等。
 * 后台那个「推送收录」按钮传 true，是你主动点的，就真去试。
 */
function indexnow_ping(array $urls, bool $force = false): bool
{
    $urls = array_values(array_unique(array_filter(array_map('strval', $urls))));
    if (!$urls || str_contains(DOMAIN, 'example.com') || !str_starts_with(DOMAIN, 'https://')) {
        return false;
    }

    $down = DATA_DIR . '/_push.down';
    if (!$force && is_file($down) && time() - (int) @filemtime($down) < 86400) {
        idx_log('skip · 24 小时内失败过，等你手动点');
        return false;
    }

    $key  = indexnow_key();
    $body = json_encode([
        'host'        => indexnow_host(),
        'key'         => $key,
        'keyLocation' => DOMAIN . '/' . $key . '.txt',
        'urlList'     => $urls,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $code = idx_post('https://api.indexnow.org/indexnow', (string) $body,
        'application/json; charset=utf-8');
    $sec  = (float) ($GLOBALS['idx_last_sec'] ?? 0);

    idx_log('indexnow ' . $code . ' · ' . count($urls) . ' 条 · ' . $sec . 's');

    if ($code === 200 || $code === 202) {
        @unlink($down);
        return true;
    }
    @touch($down);
    return false;
}

/**
 * 保存文章后的异步推送：先让浏览器拿到跳转，再在 PHP 收尾阶段安静地推。
 * FPM 下 fastcgi_finish_request() 会立刻结束 HTTP 响应，保存几乎零等待；
 * 非 FPM 下退回 shutdown 回调，失败仍有 24 小时熔断，不会拖慢下一次保存。
 */
function indexnow_async(array $urls, bool $force = false): void
{
    register_shutdown_function(static function () use ($urls, $force) {
        if (function_exists('fastcgi_finish_request')) {
            @ignore_user_abort(true);
            @fastcgi_finish_request();
        }
        indexnow_ping($urls, $force);
    });
}

/** 上一次请求花了多久 / 拿了什么码，用来在后台说人话 */
function indexnow_last(): array
{
    return [
        'sec'  => (float) ($GLOBALS['idx_last_sec'] ?? 0),
        'code' => (int) ($GLOBALS['idx_last_code'] ?? 0),
    ];
}

/** 百度普通收录。BAIDU_TOKEN 留空就什么都不做。 */
function baidu_push(array $urls): bool
{
    if (!defined('BAIDU_TOKEN') || BAIDU_TOKEN === '' || !$urls) {
        return false;
    }
    $body = implode("\n", array_values(array_unique($urls)));
    $code = idx_post('http://data.zz.baidu.com/urls?site=' . rawurlencode(DOMAIN)
        . '&token=' . rawurlencode(BAIDU_TOKEN), $body, 'text/plain');
    idx_log('baidu ' . $code . ' · ' . count($urls) . ' 条');
    return $code === 200;
}

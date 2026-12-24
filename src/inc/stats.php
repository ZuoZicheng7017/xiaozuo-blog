<?php
/* 阅读数与点赞：一个 JSON 文件，加锁写入。
   只存「每篇文章一个总数」，不存 IP、不存 UA、不设追踪 cookie。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

function stats_file(): string
{
    return DATA_DIR . '/stats.json';
}

function stats_all(): array
{
    static $memo = null;
    if ($memo !== null) {
        return $memo;
    }
    $f = stats_file();
    if (!is_file($f)) {
        return $memo = [];
    }
    $raw = @file_get_contents($f);
    $data = json_decode((string)$raw, true);
    return $memo = is_array($data) ? $data : [];
}

function stats_of(string $slug): array
{
    $all = stats_all();
    return [
        'v' => (int)($all[$slug]['v'] ?? 0),
        'l' => (int)($all[$slug]['l'] ?? 0),
        'u' => (int)($all[$slug]['u'] ?? 0),   // 有用
        'n' => (int)($all[$slug]['n'] ?? 0),   // 没用
    ];
}

/** 读-改-写都在独占锁里，避免并发请求把计数覆盖掉 */
function stats_update(string $slug, string $field, int $delta): array
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug) || !in_array($field, ['v', 'l', 'u', 'n'], true)) {
        return ['v' => 0, 'l' => 0];
    }
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0755, true);
    }

    $f = stats_file();
    $fp = @fopen($f, 'c+');
    if (!$fp) {
        return stats_of($slug);
    }

    $out = ['v' => 0, 'l' => 0];
    if (flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            $data = [];
        }
        $cur = $data[$slug] ?? ['v' => 0, 'l' => 0];
        $cur[$field] = max(0, (int)($cur[$field] ?? 0) + $delta);
        $cur['t'] = time();
        $data[$slug] = $cur;

        // 只留最近 500 篇，防止文件无限长
        if (count($data) > 500) {
            uasort($data, fn($a, $b) => ($b['t'] ?? 0) <=> ($a['t'] ?? 0));
            $data = array_slice($data, 0, 500, true);
        }

        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE));
        fflush($fp);
        flock($fp, LOCK_UN);

        $out = [
            'v' => (int)($cur['v'] ?? 0), 'l' => (int)($cur['l'] ?? 0),
            'u' => (int)($cur['u'] ?? 0), 'n' => (int)($cur['n'] ?? 0),
        ];
    }
    fclose($fp);

    return $out;
}

/* ---------------------------------------------------------------- 每日阅读数
   总阅读数只能看出「这篇被看了多少次」，看不出「哪天被看了」。
   这里再按天记一份，用来画趋势。只存日期 + 每篇的次数，仍然不记 IP、不记 UA。 */

function stats_daily_file(): string
{
    return DATA_DIR . '/views-daily.json';
}

function stats_daily_hit(string $slug): void
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return;
    }
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0755, true);
    }
    $fp = @fopen(stats_daily_file(), 'c+');
    if (!$fp) {
        return;
    }
    if (flock($fp, LOCK_EX)) {
        $raw = (string) stream_get_contents($fp);
        $d = json_decode($raw, true);
        if (!is_array($d)) {
            $d = [];
        }
        $day = date('Y-m-d');
        if (!isset($d[$day]) || !is_array($d[$day])) {
            $d[$day] = [];
        }
        $d[$day][$slug] = (int) ($d[$day][$slug] ?? 0) + 1;

        // 半年就够看了，再久文件会长得没必要
        if (count($d) > 190) {
            ksort($d);
            $d = array_slice($d, -190, null, true);
        }

        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($d, JSON_UNESCAPED_UNICODE));
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

/**
 * 最近 N 天的每日总阅读，缺的日期补 0，方便直接画折线。
 * @return array<string,int> 日期 => 次数
 */
function stats_daily(int $days = 30): array
{
    $raw = @file_get_contents(stats_daily_file());
    $d = $raw !== false ? json_decode($raw, true) : [];
    if (!is_array($d)) {
        $d = [];
    }

    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime('-' . $i . ' day'));
        $sum = 0;
        if (isset($d[$day]) && is_array($d[$day])) {
            foreach ($d[$day] as $n) {
                $sum += (int) $n;
            }
        }
        $out[$day] = $sum;
    }
    return $out;
}

/** 最近的原始数据，后台算热门文章用 */
function stats_daily_raw(): array
{
    $raw = @file_get_contents(stats_daily_file());
    $d = $raw !== false ? json_decode($raw, true) : [];
    return is_array($d) ? $d : [];
}

/** 同一次浏览只记一次：靠 session 记住看过的 slug，不落 cookie 追踪 */
function stats_view_once(string $slug): array
{
    require_once __DIR__ . '/session.php';
    site_session_start();
    $seen = $_SESSION['pv'] ?? [];
    if (is_array($seen) && in_array($slug, $seen, true)) {
        return stats_of($slug);
    }
    if (!is_array($seen)) {
        $seen = [];
    }
    $seen[] = $slug;
    if (count($seen) > 300) {
        $seen = array_slice($seen, -300);
    }
    $_SESSION['pv'] = $seen;

    stats_daily_hit($slug);
    return stats_update($slug, 'v', 1);
}

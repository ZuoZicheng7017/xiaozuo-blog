<?php
/**
 * 搜索词记录。目的只有一个：知道读者在找什么、哪类词搜不到东西，
 * 好决定下一篇写什么。所以「搜了没结果」的权重比「搜了有结果」更高。
 *
 * 只存词、次数、命中次数、最后时间。不存是谁搜的，也不存 IP。
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

function qlog_file(): string
{
    return DATA_DIR . '/queries.json';
}

/** @return array<string,array{n:int,h:int,t:int}> */
function qlog_all(): array
{
    static $memo = null;
    if ($memo !== null) {
        return $memo;
    }
    $raw = @file_get_contents(qlog_file());
    $d = json_decode((string) $raw, true);
    return $memo = is_array($d) ? $d : [];
}

function qlog_add(string $q, int $hits): void
{
    $q = trim((string) preg_replace('/\s+/u', ' ', $q));
    if ($q === '' || mb_strlen($q, 'UTF-8') > 40) {
        return;   // 太长基本是误粘贴，记下来也没参考价值
    }
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0755, true);
    }

    $fp = @fopen(qlog_file(), 'c+');
    if (!$fp) {
        return;
    }
    if (flock($fp, LOCK_EX)) {
        $raw = (string) stream_get_contents($fp);
        $d = json_decode($raw, true);
        if (!is_array($d)) {
            $d = [];
        }

        $cur = isset($d[$q]) && is_array($d[$q]) ? $d[$q] : [];
        $cur['n'] = (int) ($cur['n'] ?? 0) + 1;
        $cur['h'] = (int) ($cur['h'] ?? 0) + ($hits > 0 ? 1 : 0);
        $cur['t'] = time();
        $d[$q] = $cur;

        // 上限 600 条，超了就丢最久没出现的
        if (count($d) > 600) {
            uasort($d, static function ($a, $b) {
                return ((int) ($a['t'] ?? 0)) <=> ((int) ($b['t'] ?? 0));
            });
            $d = array_slice($d, -600, null, true);
        }

        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($d, JSON_UNESCAPED_UNICODE));
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

/** 按「搜了没结果」优先排序，后台直接拿来列表 */
function qlog_report(int $limit = 24): array
{
    $out = [];
    foreach (qlog_all() as $q => $v) {
        $n = (int) ($v['n'] ?? 0);
        $h = (int) ($v['h'] ?? 0);
        $out[] = [
            'q'    => (string) $q,
            'n'    => $n,
            'h'    => $h,
            'miss' => max(0, $n - $h),      // 搜了但没命中
            't'    => (int) ($v['t'] ?? 0),
        ];
    }
    usort($out, static function ($a, $b) {
        return [$b['miss'], $b['n'], $b['t']] <=> [$a['miss'], $a['n'], $a['t']];
    });
    return array_slice($out, 0, $limit);
}

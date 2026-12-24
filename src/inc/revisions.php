<?php
/* 文章修订历史：每次保存前的旧版本留一份在 data/revisions/<slug>/，
   误改、误删片段都能找回来，不用整包备份回滚。只保留最近 10 份。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

const REV_KEEP = 10;

function rev_dir(string $slug): string
{
    return DATA_DIR . '/revisions/' . $slug;
}

function rev_name(): string
{
    return date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.md';
}

function rev_valid(string $name): bool
{
    return preg_match('/^\d{8}-\d{6}-[a-f0-9]{4}\.md$/', $name) === 1;
}

/** 把改动前的正文存一份（$raw 是 content/*.md 的完整原文） */
function rev_push(string $slug, string $raw): void
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug) || $raw === '') {
        return;
    }
    $dir = rev_dir($slug);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return;
    }
    $f = $dir . '/' . rev_name();
    if (@file_put_contents($f, $raw, LOCK_EX) === false) {
        return;
    }
    $all = glob($dir . '/*.md') ?: [];
    if (count($all) > REV_KEEP) {
        sort($all);   // 文件名以时间开头，旧的在前
        foreach (array_slice($all, 0, count($all) - REV_KEEP) as $old) {
            @unlink($old);
        }
    }
}

/** @return array<int,array{name:string,at:int,title:string,size:int}> 新的在前 */
function rev_list(string $slug): array
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return [];
    }
    $all = glob(rev_dir($slug) . '/*.md') ?: [];
    $out = [];
    foreach ($all as $f) {
        $name = basename($f);
        if (!rev_valid($name)) {
            continue;
        }
        $raw = (string) @file_get_contents($f);
        $title = '';
        if (preg_match('/^title:\s*(.+)$/m', $raw, $m)) {
            $title = trim($m[1]);
        }
        $ts = strtotime(substr($name, 0, 8) . ' ' . implode(':', str_split(substr($name, 8, 6), 2)));
        $out[] = [
            'name'  => $name,
            'at'    => $ts === false ? (int)@filemtime($f) : $ts,
            'title' => $title,
            'size'  => (int)@filesize($f),
        ];
    }
    usort($out, static fn($a, $b) => $b['at'] <=> $a['at']);
    return $out;
}

function rev_read(string $slug, string $name): ?string
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug) || !rev_valid($name)) {
        return null;
    }
    $f = rev_dir($slug) . '/' . $name;
    return is_file($f) ? ((string) @file_get_contents($f)) : null;
}

/** 恢复某个历史版本；返回 true 表示已写回 content/<slug>.md */
function rev_restore(string $slug, string $name): bool
{
    $raw = rev_read($slug, $name);
    if ($raw === null || !is_writable(CONTENT_DIR)) {
        return false;
    }
    $cur = CONTENT_DIR . '/' . $slug . '.md';
    if (is_file($cur)) {
        rev_push($slug, (string)@file_get_contents($cur));   // 恢复前也把当前版留底
    }
    return @file_put_contents($cur, $raw, LOCK_EX) !== false;
}

/**
 * 行级 diff：返回 array<int, array{0:string,1:string}>，标记为 = / - / +。
 * 先裁掉共同前后缀，中间用 LCS 找出最小改动；超过 36 万格（约 600×600 行）
 * 就退化为整段替换，避免共享主机上一次对比卡住整个后台。
 */
function rev_diff(string $old, string $new): array
{
    $a = preg_split('/\r?\n/', rtrim($old, "\r\n")) ?: [];
    $b = preg_split('/\r?\n/', rtrim($new, "\r\n")) ?: [];
    $na = count($a);
    $nb = count($b);
    $out = [];
    $s = 0;
    while ($s < $na && $s < $nb && $a[$s] === $b[$s]) {
        $out[] = ['=', $a[$s]];
        $s++;
    }
    $ea = $na - 1;
    $eb = $nb - 1;
    $tail = [];
    while ($ea >= $s && $eb >= $s && $a[$ea] === $b[$eb]) {
        $tail[] = ['=', $a[$ea]];
        $ea--;
        $eb--;
    }
    $ma = $ea >= $s ? array_slice($a, $s, $ea - $s + 1) : [];
    $mb = $eb >= $s ? array_slice($b, $s, $eb - $s + 1) : [];
    $ca = count($ma);
    $cb = count($mb);
    if ($ca === 0 || $cb === 0 || $ca * $cb > 360000) {
        foreach ($ma as $l) {
            $out[] = ['-', $l];
        }
        foreach ($mb as $l) {
            $out[] = ['+', $l];
        }
    } else {
        $dp = array_fill(0, $ca + 1, array_fill(0, $cb + 1, 0));
        for ($i = $ca - 1; $i >= 0; $i--) {
            for ($j = $cb - 1; $j >= 0; $j--) {
                $dp[$i][$j] = $ma[$i] === $mb[$j]
                    ? $dp[$i + 1][$j + 1] + 1
                    : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
            }
        }
        $i = 0;
        $j = 0;
        while ($i < $ca && $j < $cb) {
            if ($ma[$i] === $mb[$j]) {
                $out[] = ['=', $ma[$i]];
                $i++;
                $j++;
            } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
                $out[] = ['-', $ma[$i]];
                $i++;
            } else {
                $out[] = ['+', $mb[$j]];
                $j++;
            }
        }
        while ($i < $ca) {
            $out[] = ['-', $ma[$i++]];
        }
        while ($j < $cb) {
            $out[] = ['+', $mb[$j++]];
        }
    }
    return array_merge($out, array_reverse($tail));
}

/** 文章改名时把历史目录一起搬过去 */
function rev_move(string $from, string $to): void
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $from) || !preg_match('/^[A-Za-z0-9_-]+$/', $to)) {
        return;
    }
    $a = rev_dir($from);
    $b = rev_dir($to);
    if (!is_dir($a)) {
        return;
    }
    if (is_dir($b)) {
        foreach (glob($a . '/*.md') ?: [] as $f) {
            @rename($f, $b . '/' . basename($f));
        }
        @rmdir($a);
    } else {
        @rename($a, $b);
    }
}

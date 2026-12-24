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

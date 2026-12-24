<?php
/* 网址名改过之后，旧地址得能跳过去，不然外链全变 404。
   存成 data/redirects.json：{"旧-slug": "新-slug"}，很小，不用索引。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

function rd_file(): string
{
    return DATA_DIR . '/redirects.json';
}

/** @return array<string,string> */
function rd_all(): array
{
    $f = rd_file();
    if (!is_file($f)) {
        return [];
    }
    $j = json_decode((string)@file_get_contents($f), true);
    if (!is_array($j)) {
        return [];
    }
    $out = [];
    foreach ($j as $k => $v) {
        if (is_string($k) && is_string($v) && preg_match('/^[A-Za-z0-9_-]+$/', $k)
            && preg_match('/^[A-Za-z0-9_-]+$/', $v) && $k !== $v) {
            $out[$k] = $v;
        }
    }
    return $out;
}

function rd_get(string $slug): ?string
{
    $all = rd_all();
    return $all[$slug] ?? null;
}

function rd_save(array $map): bool
{
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0755, true);
    }
    $json = json_encode($map, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }
    return @file_put_contents(rd_file(), $json, LOCK_EX) !== false;
}

/**
 * 记一条 from → to，顺带把指向 from 的旧记录改指到 to（避免跳两次），
 * 再清掉以 to 为起点的记录（它现在是真地址了）。
 */
function rd_set(string $from, string $to): bool
{
    if ($from === $to) {
        return true;
    }
    $map = rd_all();
    foreach ($map as $k => $v) {
        if ($v === $from) {
            $map[$k] = $to;
        }
    }
    unset($map[$to]);
    $map[$from] = $to;

    // 防止 A→B→A 这种环：沿链走一圈，撞到自己就丢弃这条
    $seen = [$from => true];
    $cur = $to;
    while (isset($map[$cur])) {
        if (isset($seen[$cur])) {
            unset($map[$from]);
            break;
        }
        $seen[$cur] = true;
        $cur = $map[$cur];
    }
    return rd_save($map);
}

function rd_forget(string $slug): void
{
    $map = rd_all();
    if (isset($map[$slug])) {
        unset($map[$slug]);
        rd_save($map);
    }
}

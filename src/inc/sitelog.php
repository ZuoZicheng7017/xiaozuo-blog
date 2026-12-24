<?php
/* 站点更新日志：读 content/site-log.md
 *
 * 为什么不做成 markdown 正文：更新日志要按条排、要按类型上色、要按月份分组，
 * 拿现成的文章渲染器反而绕。这里只用一种极简格式，站长照着往文件末尾添就行：
 *
 *   ## 2026-12-01 · 视觉 · 标题
 *   - 一条一句
 *
 * 格式坏掉的行直接跳过，页面不会因为一行写错整片空掉。
 */

declare(strict_types=1);

/** 类型 → 颜色类（对应 style.css 第 29 节的 .log__k--*） */
const SITELOG_KIND = [
    '视觉' => 'v',
    '性能' => 'p',
    '功能' => 'f',
    '修复' => 'b',
    '内容' => 'c',
    '基础' => 'c',
];

/**
 * @return list<array{date:string,kind:string,title:string,items:list<string>}>
 */
function sitelog_read(): array
{
    $f = SITE_ROOT . '/content/site-log.md';
    if (!is_file($f)) {
        return [];
    }
    $raw = (string)@file_get_contents($f);
    if ($raw === '') {
        return [];
    }
    $raw = str_replace("\r\n", "\n", $raw);

    $out = [];
    $cur = -1;

    foreach (explode("\n", $raw) as $line) {
        $t = trim($line);

        /* 标题行：## 日期 · 类型 · 标题（分隔符也认 | 和 ·） */
        if (preg_match('/^##\s+(.+)$/u', $t, $m)) {
            $parts = preg_split('/\s*[·|｜]\s*/u', $m[1], -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $date = '';
            if ($parts && preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[0])) {
                $date = $parts[0];
                array_shift($parts);
            }
            $kind = '';
            if ($parts && isset(SITELOG_KIND[$parts[0]])) {
                $kind = $parts[0];
                array_shift($parts);
            }
            $title = trim(implode(' ', $parts));
            if ($date === '' || $title === '') {
                $cur = -1;   /* 日期或标题缺一个，这一块就整个不要 */
                continue;
            }
            $out[] = ['date' => $date, 'kind' => $kind, 'title' => $title, 'items' => []];
            $cur = count($out) - 1;
            continue;
        }

        /* 条目：- 开头 */
        if ($cur >= 0 && preg_match('/^[-*]\s+(.+)$/u', $t, $m)) {
            $out[$cur]['items'][] = trim($m[1]);
            continue;
        }

        /* 空行只隔开段落，不减条目；其它（# 注释、杂行）忽略 */
    }

    /* 日期倒序；同一天的保持文件里的先后 */
    $i = 0;
    foreach ($out as &$e) {
        $e['i'] = $i++;
    }
    unset($e);
    usort($out, static fn($a, $b) => [$b['date'], $a['i']] <=> [$a['date'], $b['i']]);
    foreach ($out as &$e) {
        unset($e['i']);
    }
    unset($e);

    return $out;
}

/** 类型对应的颜色类 */
function sitelog_kc(string $kind): string
{
    return 'log__k--' . (SITELOG_KIND[$kind] ?? 'c');
}

/** 2026-12-01 → 12/01 */
function sitelog_day(string $d): string
{
    return (int)substr($d, 5, 2) . '/' . substr($d, 8, 2);
}

/** 2026-12 → 2026 年 12 月 */
function sitelog_month(string $d): string
{
    return substr($d, 0, 4) . ' 年 ' . (int)substr($d, 5, 2) . ' 月';
}

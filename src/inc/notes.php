<?php
/* 碎碎念：一行一条的短动态，存在 content/notes.md。
   刻意不做成文章 —— 不进首页列表、归档、RSS、站点地图，
   只在左栏露最近三条，另有 /notes.html 看全部。纯文本，不解析标签。 */

declare(strict_types=1);

/** @return array<int,array{date:string,text:string}> 按日期倒序 */
function notes_all(int $limit = 0): array
{
    $f = CONTENT_DIR . '/notes.md';
    if (!is_file($f)) {
        return [];
    }
    $lines = @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return [];
    }

    $out = [];
    foreach ($lines as $ln) {
        $ln = trim($ln);
        if ($ln === '' || $ln[0] === '#' || strpos($ln, '|') === false) {
            continue;
        }
        [$date, $text] = explode('|', $ln, 2);
        $date = trim($date);
        $text = trim($text);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $text === '') {
            continue;
        }
        $out[] = ['date' => $date, 'text' => $text];
    }

    // 同一天可能写好几条：保持文件里的先后顺序（新的写在上面）
    usort($out, fn($a, $b) => strcmp($b['date'], $a['date']));
    return $limit > 0 ? array_slice($out, 0, $limit) : $out;
}

/** 左栏用的短日期：12/03 */
function notes_short(string $d): string
{
    return substr($d, 5, 2) . '/' . substr($d, 8, 2);
}

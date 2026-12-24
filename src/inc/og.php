<?php
/* 分享卡：每篇文章一张 1200×630 的 PNG，给 og:image 用。
   微信、Twitter 这类平台不认 SVG，而全站共用一张图等于每篇都没有门面。
   这里用 GD 现画，颜色规则和封面同源（COVER_ACCENT），生成一次就落盘。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/cover.php';

const OG_W = 1200;
const OG_H = 630;

function og_dir(): string
{
    return SITE_ROOT . '/assets/og';
}

function og_path(string $slug): string
{
    return og_dir() . '/' . $slug . '.png';
}

/** 字体是 Noto Sans SC 的子集（GB2312 + ASCII），OFL 1.1，见同目录 OFL.txt */
function og_font(): string
{
    $f = SITE_ROOT . '/assets/fonts/NotoSansSC-Regular.ttf';
    return is_file($f) ? $f : '';
}

/** 没有 GD 或没有字体时，调用方回退到通用分享图，不报错 */
function og_ready(): bool
{
    return function_exists('imagecreatetruecolor') && function_exists('imagettftext') && og_font() !== '';
}

function og_rgb(string $hex): array
{
    $hex = ltrim($hex, '#');
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}

function og_text_w(string $font, float $size, string $t): float
{
    if ($t === '') {
        return 0.0;
    }
    $b = imagettfbbox($size, 0, $font, $t);
    return (float) abs($b[2] - $b[0]);
}

/** 按宽度折行，最多 $max 行；放不下就在最后一行收尾加省略号。
 *
 *  两行时不用贪心——贪心会把「一个文件夹就是一个站」断成 8 字 + 1 字，
 *  第二行只剩一个孤字。这里遍历所有切点，选「较长那行最短」的那个，
 *  也就是让两行宽度尽量接近；顺带避免把英文单词从中间劈开。
 */
function og_wrap(string $font, float $size, string $text, float $maxw, int $max = 2): array
{
    $text = trim($text);
    if ($text === '') {
        return [];
    }
    if (og_text_w($font, $size, $text) <= $maxw) {
        return [$text];
    }

    $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $n = count($chars);

    if ($max === 2 && $n >= 2) {
        $best = null;
        $bestW = INF;
        for ($k = 1; $k < $n; $k++) {
            $prev = $chars[$k - 1];
            $next = $chars[$k];
            if (preg_match('/[A-Za-z0-9]/', $prev) && preg_match('/[A-Za-z0-9]/', $next)) {
                continue;   // 英文单词和数字不拆
            }
            $l1 = mb_substr($text, 0, $k);
            $l2 = ltrim(mb_substr($text, $k), ' ');
            if ($l2 === '') {
                continue;
            }
            $w1 = og_text_w($font, $size, $l1);
            $w2 = og_text_w($font, $size, $l2);
            if ($w1 > $maxw || $w2 > $maxw) {
                continue;
            }
            $m = max($w1, $w2);
            if ($m < $bestW) {
                $bestW = $m;
                $best = [rtrim($l1), $l2];
            }
        }
        if ($best !== null) {
            return $best;
        }
    }

    $lines = [];
    $cur = '';

    foreach ($chars as $ch) {
        $try = $cur . $ch;
        if ($cur !== '' && og_text_w($font, $size, $try) > $maxw) {
            $lines[] = $cur;
            $cur = $ch === ' ' ? '' : $ch;
            if (count($lines) === $max) {
                $last = $lines[$max - 1];
                while ($last !== '' && og_text_w($font, $size, $last . '…') > $maxw) {
                    $last = mb_substr($last, 0, -1);
                }
                $lines[$max - 1] = rtrim($last) . '…';
                return $lines;
            }
        } else {
            $cur = $try;
        }
    }
    if ($cur !== '') {
        $lines[] = $cur;
    }
    return array_slice($lines, 0, $max);
}

function og_render(string $title, string $cat, string $date, string $read, string $slug): \GdImage
{
    $font = og_font();
    $cat = mb_substr($cat, 0, 8);
    $im = imagecreatetruecolor(OG_W, OG_H);
    imagealphablending($im, true);

    // 背景：竖向渐变，分 64 条带画，比逐行快得多，肉眼看不出接缝
    $bands = 64;
    $top = [10, 39, 51];
    $bot = [5, 22, 29];
    for ($i = 0; $i < $bands; $i++) {
        $k = $i / ($bands - 1);
        $c = imagecolorallocate(
            $im,
            (int) round($top[0] + ($bot[0] - $top[0]) * $k),
            (int) round($top[1] + ($bot[1] - $top[1]) * $k),
            (int) round($top[2] + ($bot[2] - $top[2]) * $k)
        );
        $y1 = (int) round($i * OG_H / $bands);
        $y2 = (int) round(($i + 1) * OG_H / $bands);
        imagefilledrectangle($im, 0, $y1, OG_W, $y2, $c);
    }

    // 网格：和封面同一套 40px 格
    $grid = imagecolorallocatealpha($im, 255, 255, 255, 124);
    for ($x = 0; $x < OG_W; $x += 40) {
        imageline($im, $x, 0, $x, OG_H, $grid);
    }
    for ($y = 0; $y < OG_H; $y += 40) {
        imageline($im, 0, $y, OG_W, $y, $grid);
    }

    $key = CAT_KEY[$cat] ?? 'c1';
    [$ar, $ag, $ab] = og_rgb(COVER_ACCENT[$key] ?? '#7dd3fc');

    // 右侧：刻度环 + 竖条，和封面同一构图。环的左缘要留在文字区右侧，别压到标题
    $cx = 1000;
    $cy = 315;
    $ring1 = imagecolorallocatealpha($im, $ar, $ag, $ab, 98);
    $ring2 = imagecolorallocatealpha($im, $ar, $ag, $ab, 112);
    imagesetthickness($im, 2);
    imageellipse($im, $cx, $cy, 300, 300, $ring1);
    imagesetthickness($im, 1);
    imageellipse($im, $cx, $cy, 380, 380, $ring2);

    $tick = imagecolorallocatealpha($im, $ar, $ag, $ab, 92);
    for ($i = 0; $i < 36; $i++) {
        $ang = deg2rad($i * 10);
        $len = $i % 3 === 0 ? 14 : 7;
        $r1 = 195;
        imageline(
            $im,
            (int) round($cx + cos($ang) * $r1),
            (int) round($cy + sin($ang) * $r1),
            (int) round($cx + cos($ang) * ($r1 + $len)),
            (int) round($cy + sin($ang) * ($r1 + $len)),
            $tick
        );
    }

    $seed = cover_seed($slug);
    $bar = imagecolorallocatealpha($im, $ar, $ag, $ab, 62);
    for ($i = 0; $i < 5; $i++) {
        $h = 100 + (($seed >> ($i * 3)) & 0x7f);
        $x = $cx - 57 + $i * 25;
        imagefilledrectangle($im, $x, $cy - intdiv($h, 2), $x + 14, $cy + intdiv($h, 2), $bar);
    }

    // 左侧文字
    $x = 88;
    $white = imagecolorallocate($im, 240, 246, 248);
    $dim = imagecolorallocate($im, 138, 160, 172);
    $accent = imagecolorallocate($im, $ar, $ag, $ab);

    // 分类：小圆点 + 名称 + 日期
    imagefilledellipse($im, $x + 5, 152, 10, 10, $accent);
    imagettftext($im, 24, 0, $x + 22, 161, $accent, $font, $cat);
    $catw = og_text_w($font, 24, $cat);
    imagettftext($im, 22, 0, (int) ($x + 34 + $catw), 161, $dim, $font, $date . ' · ' . $read . ' 分钟');

    // 标题：优先一行放下（最大字号）；实在放不下才折两行
    $maxw = 700;
    $size = 34;
    $lines = [];
    foreach ([62, 54, 46, 40, 34] as $s) {
        if (og_text_w($font, $s, $title) <= $maxw) {
            $size = $s;
            $lines = [$title];
            break;
        }
    }
    if ($lines === []) {
        foreach ([62, 54, 46, 40, 34] as $s) {
            $ls = og_wrap($font, $s, $title, $maxw, 2);
            $trunc = $ls && mb_substr((string) end($ls), -1) === '…';
            if (!$trunc) {
                $size = $s;
                $lines = $ls;
                break;
            }
        }
        if ($lines === []) {
            $size = 34;
            $lines = og_wrap($font, 34, $title, $maxw, 2);
        }
    }

    $lh = (int) round($size * 1.34);
    $n = count($lines);
    $base = $n === 1 ? 385 : 400;
    for ($i = $n - 1; $i >= 0; $i--) {
        imagettftext($im, $size, 0, $x, (int) ($base - ($n - 1 - $i) * $lh), $white, $font, $lines[$i]);
    }

    // 分隔线
    $line = imagecolorallocatealpha($im, 255, 255, 255, 96);
    imagefilledrectangle($im, $x, 442, $x + 72, 444, $line);

    // 底部：站点名。副标题和顶部分类重复，不画。
    imagettftext($im, 26, 0, $x, 512, $dim, $font, SITE_NAME);

    return $im;
}

/** 生成并落盘；已有文件直接返回 true。失败返回 false，调用方回退通用图。 */
function og_ensure(string $slug, string $title, string $cat, string $date, string $read): bool
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug) || !og_ready()) {
        return false;
    }
    $dst = og_path($slug);
    if (is_file($dst) && @filesize($dst) > 2000) {
        return true;
    }

    $dir = og_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }

    $im = og_render($title, $cat, $date, $read, $slug);
    $tmp = $dst . '.' . bin2hex(random_bytes(4)) . '.tmp.png';
    $ok = imagepng($im, $tmp, 6);
    imagedestroy($im);
    if (!$ok) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $dst)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

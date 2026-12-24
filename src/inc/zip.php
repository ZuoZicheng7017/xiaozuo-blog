<?php
/* ZIP 的读写：本站用的便携 PHP 没装 zip 扩展，所以按文件格式自己拼、自己拆。
   导出（zuocheng/backup.php）和恢复（zuocheng/restore.php）共用这一份，
   顺便把「备份该收哪些文件」也放在这里，两边的口径就不会走岔。 */

declare(strict_types=1);

// 打包时要按缩略图后缀过滤，那个常量在 md.php 里
require_once __DIR__ . '/md.php';

/* ================================================================ 写 */

function zip_dos_time(int $ts): array
{
    $d = getdate($ts);
    if ($d['year'] < 1980) {
        $d = getdate(mktime(0, 0, 0, 1, 1, 1980));
    }
    $time = ($d['hours'] << 11) | ($d['minutes'] << 5) | ($d['seconds'] >> 1);
    $date = (($d['year'] - 1980) << 9) | ($d['mon'] << 5) | $d['mday'];
    return [$time, $date];
}

/**
 * 打一个 zip。只用 zlib 的 gzdeflate，不依赖任何扩展。
 * @param array<int, array{name:string, data:string, mtime:int}> $files
 */
function zip_build(array $files): string
{
    $local = '';
    $central = '';
    $count = 0;

    foreach ($files as $f) {
        $name = $f['name'];
        $raw = $f['data'];
        $crc = crc32($raw);
        $usize = strlen($raw);
        $packed = gzdeflate($raw, 6);
        $method = 8;
        if ($packed === false || strlen($packed) >= $usize) {
            $packed = $raw;
            $method = 0;
        }
        $csize = strlen($packed);
        [$time, $date] = zip_dos_time((int)$f['mtime']);
        $offset = strlen($local);

        $local .= "PK\x03\x04"
            . pack('v', 20)          // version needed
            . pack('v', 0)           // flags
            . pack('v', $method)
            . pack('v', $time)
            . pack('v', $date)
            . pack('V', $crc)
            . pack('V', $csize)
            . pack('V', $usize)
            . pack('v', strlen($name))
            . pack('v', 0)           // extra len
            . $name
            . $packed;

        $central .= "PK\x01\x02"
            . pack('v', 20)          // version made by
            . pack('v', 20)          // version needed
            . pack('v', 0)
            . pack('v', $method)
            . pack('v', $time)
            . pack('v', $date)
            . pack('V', $crc)
            . pack('V', $csize)
            . pack('V', $usize)
            . pack('v', strlen($name))
            . pack('v', 0)           // extra
            . pack('v', 0)           // comment
            . pack('v', 0)           // disk
            . pack('v', 0)           // internal attrs
            . pack('V', 0)           // external attrs
            . pack('V', $offset)
            . $name;

        $count++;
    }

    return $local . $central . "PK\x05\x06"
        . pack('v', 0) . pack('v', 0)
        . pack('v', $count) . pack('v', $count)
        . pack('V', strlen($central))
        . pack('V', strlen($local))
        . pack('v', 0);
}

/* ================================================================ 读 */

function zip_u16(string $b, int $o): int
{
    if ($o < 0 || $o + 2 > strlen($b)) {
        return 0;
    }
    $v = unpack('v', substr($b, $o, 2));
    return $v === false ? 0 : $v[1];
}

function zip_u32(string $b, int $o): int
{
    if ($o < 0 || $o + 4 > strlen($b)) {
        return 0;
    }
    $v = unpack('V', substr($b, $o, 4));
    return $v === false ? 0 : $v[1];
}

/** Windows 资源管理器重打包的文件名常常是 GBK 且没打 UTF-8 标记，这里补一下 */
function zip_name_fix(string $n, int $flag): string
{
    if (($flag & 0x800) !== 0 || preg_match('//u', $n) === 1) {
        return $n;
    }
    $t = @iconv('GB18030', 'UTF-8', $n);
    return $t === false ? $n : $t;
}

/**
 * 解一个 zip。失败时整包拒绝，不做半个。
 * 名字不叫 zip_read：PHP 的 zip 扩展正好占着这个函数名，
 * 主机一旦开了 ext-zip，备份页一打开就会 Cannot redeclare 直接 500。
 * @return array{ok:bool, err:string, files:array<int, array{name:string, data:string, size:int}>}
 */
function bk_unzip(string $bin, int $maxEach = 8388608, int $maxTotal = 50331648): array
{
    $bad = static fn(string $m): array => ['ok' => false, 'err' => $m, 'files' => []];
    $good = static fn(array $f): array => ['ok' => true, 'err' => '', 'files' => $f];

    $len = strlen($bin);
    if ($len < 22) {
        return $bad('文件太小，不像一个 zip。');
    }

    // 尾标记可能被注释挡着，从末尾往回找
    $tailAt = max(0, $len - 65557);
    $hit = strrpos(substr($bin, $tailAt), "PK\x05\x06");
    if ($hit === false) {
        return $bad('找不到 zip 尾标记，文件可能没传完整，或者根本不是 zip。');
    }
    $e = $tailAt + $hit;

    $total  = zip_u16($bin, $e + 10);
    $cdSize = zip_u32($bin, $e + 12);
    $cdOff  = zip_u32($bin, $e + 16);

    if ($total === 0xFFFF || $cdOff === 0xFFFFFFFF || $cdSize === 0xFFFFFFFF) {
        return $bad('这是 ZIP64 格式（超大包），这里解不了。');
    }
    if ($total === 0) {
        return $good([]);
    }
    if ($total > 4000) {
        return $bad('包里条目太多（' . $total . ' 个），不像本站的备份。');
    }
    if ($cdOff + $cdSize > $len) {
        return $bad('zip 目录位置越界，包可能损坏。');
    }

    $files = [];
    $p = $cdOff;
    $sum = 0;

    for ($i = 0; $i < $total; $i++) {
        if ($p + 46 > $len || substr($bin, $p, 4) !== "PK\x01\x02") {
            return $bad('第 ' . ($i + 1) . ' 个条目读不下去，包坏了。');
        }

        $flag  = zip_u16($bin, $p + 8);
        $meth  = zip_u16($bin, $p + 10);
        $crc   = zip_u32($bin, $p + 16);
        $csize = zip_u32($bin, $p + 20);
        $usize = zip_u32($bin, $p + 24);
        $nlen  = zip_u16($bin, $p + 28);
        $elen  = zip_u16($bin, $p + 30);
        $clen  = zip_u16($bin, $p + 32);
        $loff  = zip_u32($bin, $p + 42);
        $name  = zip_name_fix(substr($bin, $p + 46, $nlen), $flag);
        $p += 46 + $nlen + $elen + $clen;

        // 目录条目只是占位，跳过
        if ($name === '' || substr($name, -1) === '/') {
            continue;
        }
        if (($flag & 1) !== 0) {
            return $bad('包里有加密文件，解不开。');
        }
        if ($usize > $maxEach) {
            return $bad($name . ' 解压后有 ' . round($usize / 1048576, 1) . ' MB，太大了。');
        }
        $sum += $usize;
        if ($sum > $maxTotal) {
            return $bad('整包解压后超过 ' . round($maxTotal / 1048576) . ' MB，太大了。');
        }

        // 中央目录里有正确的大小，数据要从本地头后面算起（本地头可能带 data descriptor）
        if ($loff + 30 > $len || substr($bin, $loff, 4) !== "PK\x03\x04") {
            return $bad('条目 ' . $name . ' 的数据头找不到。');
        }
        $start = $loff + 30 + zip_u16($bin, $loff + 26) + zip_u16($bin, $loff + 28);
        if ($start + $csize > $len) {
            return $bad('条目 ' . $name . ' 的数据越界，包可能没传完。');
        }
        $raw = substr($bin, $start, $csize);

        if ($meth === 8) {
            if (!function_exists('gzinflate')) {
                return $bad('服务器没开 zlib，解不开压缩过的包。');
            }
            $out = @gzinflate($raw);
            if ($out === false) {
                return $bad('条目 ' . $name . ' 解压失败，包可能损坏。');
            }
        } elseif ($meth === 0) {
            $out = $raw;
        } else {
            return $bad('条目 ' . $name . ' 用了不认识的压缩方式（' . $meth . '）。');
        }

        if (strlen($out) !== $usize) {
            return $bad('条目 ' . $name . ' 解出来的大小对不上。');
        }
        if (sprintf('%u', crc32($out)) !== sprintf('%u', $crc)) {
            return $bad('条目 ' . $name . ' 校验没通过，包可能损坏了。');
        }

        $files[] = ['name' => $name, 'data' => $out, 'size' => strlen($out)];
    }

    return $good($files);
}

/* ================================================================ 备份收哪些东西 */

/**
 * 把该备份的文件收集成 zip_build 的输入。
 * 正文里插的图片按修改时间从新到旧收，超过 $imgCap 的先放弃最旧的。
 * @param int|null $imgSkipped 回传被放弃的图片数
 * @return array<int, array{name:string, data:string, mtime:int}>
 */
function bk_collect(int $imgCap = 25165824, ?int &$imgSkipped = null): array
{
    $out = [];
    $imgSkipped = 0;

    $add = function (string $abs, string $zipName) use (&$out): void {
        if (is_file($abs)) {
            $out[] = [
                'name'  => $zipName,
                'data'  => (string)file_get_contents($abs),
                'mtime' => (int)filemtime($abs),
            ];
        }
    };

    // 文章（草稿一起备份，这才叫备份）
    foreach (glob(CONTENT_DIR . '/*.md') ?: [] as $f) {
        $add($f, 'content/' . basename($f));
    }
    // 封面：后台保存文章时自动生成，丢了会重新长出来；自己换的 jpg/png 得带上
    foreach (glob(SITE_ROOT . '/assets/covers/*.*') ?: [] as $f) {
        if (preg_match('/\.(svg|jpe?g|png|webp)$/i', $f) === 1) {
            $add($f, 'assets/covers/' . basename($f));
        }
    }

    // 正文里插的图：丢了文章就是一堆坏图，所以必须带上
    $imgs = array_merge(
        glob(SITE_ROOT . '/assets/img/*.*') ?: [],
        glob(SITE_ROOT . '/assets/img/*/*.*') ?: []
    );
    $imgs = array_values(array_filter($imgs, fn(string $f): bool => is_file($f)
        && preg_match('/\.(jpe?g|png|webp|gif|svg)$/i', $f) === 1
        // 缩略图能重新生成，别占备份体积
        && preg_match('/-' . MD_THUMB_W . '\.webp$/i', $f) !== 1));
    // 新的优先，装不下就丢最旧的
    usort($imgs, fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));

    $got = 0;
    // 注意：SITE_ROOT 里带着 ".."，glob 回来的路径也带着，两边都先转成 / 再比前缀，
    // 否则 Windows 上反斜杠和斜杠混着会拼出绝对路径进包里
    $imgRoot = str_replace('\\', '/', SITE_ROOT) . '/assets/img/';
    foreach ($imgs as $f) {
        $size = (int)filesize($f);
        if ($got + $size > $imgCap) {
            $imgSkipped++;
            continue;
        }
        $got += $size;
        $flat = str_replace('\\', '/', $f);
        $rel = str_starts_with($flat, $imgRoot)
            ? substr($flat, strlen($imgRoot))
            : basename($f);
        $add($f, 'assets/img/' . $rel);
    }

    // 评论与阅读数
    $add(SITE_ROOT . '/comments/data.json', 'comments/data.json');
    $add(DATA_DIR . '/stats.json', 'data/stats.json');

    return $out;
}

/** 备份包里那张说明 */
function bk_readme(int $imgSkipped = 0): string
{
    $n = count(glob(CONTENT_DIR . '/*.md') ?: []);
    $s = "小左爱装机 · 备份\n"
        . '导出时间：' . date('Y-m-d H:i:s') . "\n"
        . '文章：' . $n . " 篇（含草稿）\n";
    if ($imgSkipped > 0) {
        $s .= "注意：图片太多，有 {$imgSkipped} 张没装进去（总量上限 24MB）。\n";
    }
    return $s . "\n"
        . "包里有什么：\n"
        . "  content/*.md         文章源码，文件名就是网址（/posts/文件名.html）\n"
        . "  assets/covers/*      封面图（svg / jpg / png / webp）\n"
        . "  assets/img/**        正文里插的图片\n"
        . "  comments/data.json   评论（含待审和垃圾）\n"
        . "  data/stats.json      阅读数与点赞\n\n"
        . "怎么恢复（推荐）：\n"
        . "  登录后台 → 文章 → 备份与恢复 → 选这个 zip → 先看一眼清单 → 确认。\n"
        . "  覆盖前系统会自动留一份当次的回滚包，点错了还能退回去。\n\n"
        . "怎么恢复（手动）：\n"
        . "  把 content/、assets/、comments/、data/ 按原路径传回服务器即可。\n\n"
        . "两点提醒：\n"
        . "  1. data/auth.php 不在备份里（那是密码哈希），换机器要重新设密码。\n"
        . "  2. 这是纯文本 + 图片，用记事本或 VS Code 都能直接看，不怕哪天我不在了。\n";
}

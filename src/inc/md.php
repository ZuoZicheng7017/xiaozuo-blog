<?php
/* Markdown → HTML：与原来的 Python 转换器逐条对齐，输出结构完全一致。
   只支持本站用到的那一套标签，规则少、结果可预测。 */

declare(strict_types=1);

function md_esc(string $s): string
{
    // 引号也要转：这段结果会拼进 alt="…" / href="…" 里，
    // 只挡 & < > 的话，![a" onerror="x](y.jpg) 能从属性里逃出来
    return str_replace(['&', '<', '>', '"', "'"],
        ['&amp;', '&lt;', '&gt;', '&quot;', '&#39;'], $s);
}

/**
 * 给正文图片补 width/height 属性。
 * 不补的话，图没加载完时浏览器不知道它多高，一张张蹦出来会把下面的字往下推。
 * 只读站内 assets/ 下的文件；外链图、不存在的文件一律返回空串，不添乱。
 */
function md_img_attr(string $src): string
{
    if ($src === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//#i', $src)) {
        return '';
    }
    // md 里的路径是相对文章页 /posts/ 写的：../assets/img/2026-11/xxx.jpg
    $rel = ltrim((string) preg_replace('#^(?:\.\./)+#', '', $src), '/');
    if (!str_starts_with($rel, 'assets/')) {
        return '';
    }
    $root = defined('SITE_ROOT') ? SITE_ROOT : dirname(__DIR__);
    $f = $root . '/' . $rel;
    if (!is_file($f)) {
        return '';
    }
    $d = @getimagesize($f);
    if ($d === false || empty($d[0]) || empty($d[1])) {
        return '';
    }
    return ' width="' . (int) $d[0] . '" height="' . (int) $d[1] . '"';
}

/* 正文最宽 720px。窄屏只显示三四百像素，没必要为它下 1200px 的原图。 */
const MD_THUMB_W = 640;

/**
 * 把一张正文图缩成 640px 宽的 WebP，存在原图旁边（xxx-640.webp）。
 * 只做一次，下次直接复用；失败就当没这回事，页面照常用原图。
 */
function md_thumb_make(string $from, string $to): bool
{
    if (!function_exists('imagewebp') || !is_writable(dirname($to))) {
        return false;
    }
    $info = @getimagesize($from);
    if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
        return false;
    }
    $src = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($from),
        IMAGETYPE_PNG  => @imagecreatefrompng($from),
        IMAGETYPE_WEBP => @imagecreatefromwebp($from),
        default        => false,
    };
    if (!$src) {
        return false;
    }

    $w  = (int) $info[0];
    $h  = (int) $info[1];
    $nw = MD_THUMB_W;
    $nh = max(1, (int) round($h * $nw / $w));

    $dst = imagecreatetruecolor($nw, $nh);
    // 截图多是白底不透明，但 png 也可能带透明：留着 alpha，别糊成黑块
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagefilledrectangle($dst, 0, 0, $nw, $nh,
        imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $ok = @imagewebp($dst, $to, 78);
    imagedestroy($src);
    imagedestroy($dst);
    if ($ok) {
        @chmod($to, 0644);
    }
    return (bool) $ok;
}

/**
 * 给正文图补 srcset：窄屏拿 640 的 WebP，宽屏和 2× 屏仍回原图。
 * 灯箱点开永远是原图（app.js 取的是 src 属性，不是 currentSrc）。
 * 只处理站内 assets/ 下的位图；svg、gif、外链图、小图一律不掺和。
 */
function md_img_srcset(string $src): string
{
    if ($src === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//#i', $src)) {
        return '';
    }
    $rel = ltrim((string) preg_replace('#^(?:\.\./)+#', '', $src), '/');
    if (!str_starts_with($rel, 'assets/') || preg_match('/\.(svg|gif)$/i', $rel)) {
        return '';
    }
    $root = defined('SITE_ROOT') ? SITE_ROOT : dirname(__DIR__);
    $abs  = $root . '/' . $rel;
    if (!is_file($abs)) {
        return '';
    }
    $d = @getimagesize($abs);
    if ($d === false || empty($d[0])) {
        return '';
    }
    $wide = (int) $d[0];
    // 本来就不比缩略图宽多少，多存一份纯属浪费
    if ($wide < MD_THUMB_W + 120) {
        return '';
    }

    $thumbRel = (string) preg_replace('/\.[a-z0-9]+$/i', '-' . MD_THUMB_W . '.webp', $rel);
    $thumbAbs = $root . '/' . $thumbRel;
    // srcset 里的地址必须和 src 同一种写法：md 里常写 ../assets/…（相对 /posts/ 页面），
    // 若这里把 ../ 抹掉，浏览器会解析成 /posts/assets/… 而 404，只剩下 alt 文字。
    $dir      = (string) preg_replace('#[^/]*$#', '', $src);
    $thumbUrl = $dir . (string) preg_replace('/\.[a-z0-9]+$/i', '-' . MD_THUMB_W . '.webp', basename($rel));
    // 没做过，或者原图比缩略图新（同名换图）都要重做，否则会一直用旧的那张
    if (!is_file($thumbAbs) || (int) @filemtime($thumbAbs) < (int) @filemtime($abs)) {
        if (!md_thumb_make($abs, $thumbAbs)) {
            return '';
        }
    }

    // 缩略图原地重生，但浏览器会按 30 天缓存它 —— 带个版本号，换图后立刻生效
    $ver = substr((string) dechex((int) @filemtime($thumbAbs)), -6);

    return ' srcset="' . md_esc($thumbUrl) . '?v=' . $ver . ' ' . MD_THUMB_W . 'w, '
        . md_esc($src) . ' ' . $wide . 'w"'
        . ' sizes="(min-width: 780px) 720px, calc(100vw - 48px)"';
}

/** 站内链接不走新窗口，站外链一律 target=_blank 并断掉 referrer */
function md_link(string $text, string $href): string
{
    $href = trim($href);
    $own  = defined('DOMAIN') ? DOMAIN : '';
    if (preg_match('#^https?://#i', $href) && ($own === '' || !str_starts_with($href, $own))) {
        return '<a href="' . $href . '" target="_blank" rel="noopener noreferrer">'
            . $text . '</a>';
    }
    return '<a href="' . $href . '">' . $text . '</a>';
}

function md_inline(string $s): string
{
    $spans = [];
    // 行内代码先抽出来，否则 **加粗** 跨过代码片段时会被切碎
    $s = preg_replace_callback('/`([^`]+)`/u', function ($m) use (&$spans) {
        $spans[] = $m[1];
        return "\x02" . (count($spans) - 1) . "\x02";
    }, $s);

    $t = md_esc($s);
    $t = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/u',
        fn($m) => '<img src="' . $m[2] . '" alt="' . $m[1] . '"' . md_img_attr($m[2])
            . md_img_srcset($m[2])
            . ' loading="lazy" decoding="async">', $t);
    $t = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/u',
        fn($m) => md_link($m[1], $m[2]), $t);
    // 裸地址自动成链。前面紧跟 ( " > = 的一律跳过：那多半是上一行生成的
    // href="https://…"，再包一层就成了嵌套的 a 标签。
    $t = preg_replace('#(?<![\w"\'=/>])(https?://[^\s<>"\'）)，。、]+)#u',
        '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $t);
    $t = preg_replace('/~~([^~]+)~~/u', '<del>$1</del>', $t);
    $t = preg_replace('/\*\*([^*]+)\*\*/u', '<b>$1</b>', $t);
    $t = preg_replace('/\*([^*]+)\*/u', '<em>$1</em>', $t);
    $t = preg_replace_callback('/\x02(\d+)\x02/', function ($m) use (&$spans) {
        return '<code>' . md_esc($spans[(int)$m[1]]) . '</code>';
    }, $t);

    return trim((string)$t);
}

function md_code_bar(string $lang, string $title): string
{
    return '<div class="code__bar"><span>' . md_esc($lang) . '</span><span>'
        . ($title !== '' ? md_esc($title) : '代码') . '</span>'
        . '<button class="code__cp" type="button">复制</button></div>';
}

function md_table(array $rows): string
{
    $cells = [];
    foreach ($rows as $r) {
        $cells[] = array_map('trim', explode('|', trim(trim($r), '|')));
    }
    $head = $cells[0];
    $body = array_slice($cells, 2);

    $th = '';
    foreach ($head as $c) {
        $th .= '<th>' . md_inline($c) . '</th>';
    }
    $trs = '';
    foreach ($body as $r) {
        $trs .= '<tr>';
        foreach ($r as $c) {
            $trs .= '<td>' . md_inline($c) . '</td>';
        }
        $trs .= '</tr>';
    }

    $tbl = "<table>\n        <thead><tr>" . $th . "</tr></thead>\n        <tbody>\n          "
        . $trs . "\n        </tbody>\n      </table>";

    // 外面套一层容器：窄屏时表格整体横向滚动，而不是把每列压成竖排单字
    return "<div class=\"tblwrap\">\n      " . $tbl . "\n    </div>";
}

/** 超过这个行数就先收起一半，长配置摆满整屏会把后面的正文顶到很远 */
const CODE_FOLD_LINES = 24;

/**
 * @return array{0:string,1:array<int,array{0:string,1:string,2:int}>}
 */
function md_to_html(string $md, string $prefix = 'sec'): array
{
    $heads = [];
    $store = [];

    // 先把代码围栏换成占位，避免里面的 # - > | 被当成标记
    $md = preg_replace_callback('/^```([^\n]*)\n(.*?)\n?^```/usm', function ($m) use (&$store) {
        $info = trim($m[1]);
        $lang = 'text';
        $title = '';
        if ($info !== '') {
            $bits = preg_split('/\s+/', $info, 2);
            $lang = $bits[0];
            if (isset($bits[1])) {
                $title = trim($bits[1]);
            }
        }
        $code = $m[2];
        $nlines = $code === '' ? 0 : substr_count($code, "\n") + 1;
        $long = $nlines > CODE_FOLD_LINES;
        // 折叠只是「少看几行」：默认就是展开的，靠 JS 加 is-open 反过来。
        // 没 JS 时 html 上没有 .js 类，CSS 那条折叠规则不生效，代码照样完整可读。
        $more = $long
            ? "\n      <div class=\"code__fold\"><button class=\"code__more\" type=\"button\""
              . " data-more=\"展开全部（" . $nlines . " 行）\">展开全部（" . $nlines . " 行）</button></div>"
            : '';
        // 语言角标给前端语法高亮用；只留安全的类名字符，别让 fence 信息混进属性
        $lang_cls = preg_match('/^[A-Za-z0-9+#-]{1,24}$/', $lang) ? ' class="lang-' . md_esc(strtolower($lang)) . '"' : '';
        $html = "<div class=\"code" . ($long ? ' code--cut' : '') . '"'
            . ($long ? ' data-lines="' . $nlines . '"' : '') . ">\n      " . md_code_bar($lang, $title)
            . "\n      <pre><code" . $lang_cls . ">" . md_esc($code) . "</code></pre>" . $more . "\n    </div>";
        $store[] = $html;
        return "\x00CODE" . (count($store) - 1) . "\x00";
    }, $md);

    $out = [];
    $lines = explode("\n", (string)$md);
    $n = count($lines);
    $i = 0;
    $para = [];
    $h2i = 0;
    $h3i = 0;

    $flush = function () use (&$para, &$out) {
        if ($para) {
            $t = trim(implode(' ', array_map('trim', $para)));
            if ($t !== '') {
                $out[] = '<p>' . md_inline($t) . '</p>';
            }
            $para = [];
        }
    };

    while ($i < $n) {
        $raw = $lines[$i];
        $s = trim($raw);

        if ($s === '') {
            $flush();
            $i++;
            continue;
        }

        // 代码块占位符是 "\x00CODE0\x00"，而 trim() 的默认字符表里就有 \0，
        // 直接看 $s 永远匹配不上（会漏成一行 "CODE0"，代码整段丢失）。
        // 所以这里拿原始行判断，只去掉空格和换行。
        if (preg_match('/^\x00CODE([0-9]+)\x00$/', trim($raw, " \t\r\n"), $cm)) {
            $flush();
            $out[] = $store[(int)$cm[1]];
            $i++;
            continue;
        }

        // 独占一行的 ![说明](地址)：渲染成 figure，说明文字当图注
        if (preg_match('/^!\[([^\]]*)\]\(([^)\s]+)\)$/u', $s, $m)) {
            $flush();
            $alt = $m[1];
            $src = $m[2];
            $cap = $alt !== '' ? '<figcaption>' . md_inline($alt) . '</figcaption>' : '';
            $out[] = '<figure class="fig">' . "\n      <img src=\"" . md_esc($src)
                . '" alt="' . md_esc($alt) . '"' . md_img_attr($src) . md_img_srcset($src)
                . " loading=\"lazy\" decoding=\"async\">\n      "
                . $cap . "\n    </figure>";
            $i++;
            continue;
        }

        if (str_starts_with($s, '### ')) {
            $flush();
            $h3i++;
            $hid = $prefix . '-' . $h2i . '-' . $h3i;
            $txt = md_inline(substr($s, 4));
            $heads[] = [$hid, html_entity_decode(strip_tags($txt), ENT_QUOTES, 'UTF-8'), 3];
            $out[] = '<h3 id="' . $hid . '">' . $txt . '</h3>';
            $i++;
            continue;
        }

        if (str_starts_with($s, '## ')) {
            $flush();
            $h2i++;
            $h3i = 0;
            $hid = $prefix . '-' . $h2i;
            $txt = md_inline(substr($s, 3));
            $heads[] = [$hid, html_entity_decode(strip_tags($txt), ENT_QUOTES, 'UTF-8'), 2];
            $out[] = '<h2 id="' . $hid . '">' . $txt . '</h2>';
            $i++;
            continue;
        }

        if ($s === '---') {
            $flush();
            $out[] = '<hr>';
            $i++;
            continue;
        }

        // <details> 折叠块：正文支持段落与行内格式，标题不进 TOC
        if (str_starts_with($s, '<details>')) {
            $flush();
            $i++;
            $sum = '';
            if ($i < $n && preg_match('/^<summary>(.*?)<\/summary>$/i', trim($lines[$i]), $sm)) {
                $sum = $sm[1];
                $i++;
            }
            $buf = [];
            while ($i < $n && !preg_match('/^<\/details>/i', trim($lines[$i]))) {
                $buf[] = trim($lines[$i]);
                $i++;
            }
            if ($i < $n) {
                $i++;
            }
            $parts = [];
            foreach (array_filter($buf, fn($x) => $x !== '') as $ln) {
                $parts[] = '<p>' . md_inline($ln) . '</p>';
            }
            $out[] = '<details class="fold"><summary>' . md_inline($sum !== '' ? $sum : '展开查看')
                . '</summary>' . implode('', $parts) . '</details>';
            continue;
        }

        if (str_starts_with($s, '>')) {
            $flush();
            $buf = [];
            while ($i < $n && str_starts_with(trim($lines[$i]), '>')) {
                $buf[] = trim(substr(trim($lines[$i]), 1));
                $i++;
            }
            // GitHub 风格提示块：> [!NOTE] / [!TIP] / [!WARNING] / [!IMPORTANT] / [!CAUTION]
            if (preg_match('/^\[!(NOTE|TIP|WARNING|IMPORTANT|CAUTION)\]\s*(.*)$/i', $buf[0] ?? '', $cm)) {
                $kind = strtolower($cm[1]);
                $labels = ['note' => '说明', 'tip' => '提示', 'warning' => '注意',
                           'important' => '重要', 'caution' => '警告'];
                $rest = array_filter(array_merge([trim($cm[2])], array_slice($buf, 1)), fn($x) => $x !== '');
                $out[] = '<aside class="callout callout--' . $kind . '">'
                    . '<p class="callout__h">' . $labels[$kind] . '</p>'
                    . '<p>' . md_inline(implode(' ', $rest)) . '</p></aside>';
                continue;
            }
            $body = implode(' ', array_filter($buf, fn($x) => $x !== ''));
            $out[] = "<blockquote>\n      <p>" . md_inline($body) . "</p>\n    </blockquote>";
            continue;
        }

        if (str_starts_with($s, '|')) {
            $flush();
            $rows = [];
            while ($i < $n && str_starts_with(trim($lines[$i]), '|')) {
                $rows[] = trim($lines[$i]);
                $i++;
            }
            if (count($rows) >= 2) {
                $out[] = md_table($rows);
            }
            continue;
        }

        // 任务清单：- [ ] 待办 / - [x] 已完成。只读复选框，不提供保存不了的假交互
        if (preg_match('/^-\s+\[([ xX])\]\s+/u', $s)) {
            $flush();
            $items = [];
            while ($i < $n) {
                $cur = trim($lines[$i]);
                if (!preg_match('/^-\s+\[([ xX])\]\s*(.*)$/u', $cur, $mm)) {
                    break;
                }
                $done = strtolower($mm[1]) === 'x';
                $items[] = '        <li class="task' . ($done ? ' is-done' : '') . '">'
                    . md_inline($mm[2]) . '</li>';
                $i++;
            }
            $out[] = "<ul class=\"tasklist\">\n" . implode("\n", $items) . "\n      </ul>";
            continue;
        }

        if (preg_match('/^(-\s+|\d+\.\s+)/u', $s)) {
            $flush();
            $ordered = (bool)preg_match('/^\d+\./', $s);
            $items = [];
            while ($i < $n) {
                $cur = trim($lines[$i]);
                if (!preg_match('/^(-\s+|\d+\.\s+)(.*)$/us', $cur, $mm)) {
                    break;
                }
                $items[] = md_inline($mm[2]);
                $i++;
            }
            $tag = $ordered ? 'ol' : 'ul';
            $lis = implode("\n", array_map(fn($x) => '        <li>' . $x . '</li>', $items));
            $out[] = '<' . $tag . ">\n" . $lis . "\n      </" . $tag . '>';
            continue;
        }

        $para[] = $lines[$i];
        $i++;
    }

    $flush();

    $html = implode("\n\n    ", $out);
    $html = preg_replace_callback('/\x00CODE(\d+)\x00/', function ($m) use (&$store) {
        return $store[(int)$m[1]];
    }, $html);

    return [(string)$html, $heads];
}

/** 拆 front matter，返回 [meta, body] */
function md_parse(string $raw): array
{
    $meta = [];
    $body = $raw;
    if (str_starts_with($raw, '---')) {
        $end = strpos($raw, "\n---", 3);
        if ($end !== false && $end > 0) {
            $fm = substr($raw, 3, $end - 3);
            foreach (explode("\n", $fm) as $line) {
                $pos = strpos($line, ':');
                if ($pos !== false) {
                    $meta[trim(substr($line, 0, $pos))] = trim(substr($line, $pos + 1));
                }
            }
            $body = substr($raw, $end + 4);
        }
    }
    return [$meta, ltrim($body, "\n")];
}

function md_dump(array $meta, string $body): string
{
    $order = ['title', 'date', 'updated', 'cat', 'tags', 'lead', 'read', 'publish',
              'pin', 'draft', 'series', 'series_no'];
    $lines = ['---'];
    foreach ($order as $k) {
        if (isset($meta[$k]) && $meta[$k] !== '') {
            $lines[] = $k . ': ' . $meta[$k];
        }
    }
    $lines[] = "---\n";
    return implode("\n", $lines) . $body;
}

<?php
/* sitemap.xml：每次请求按当前文章现算，发新文章不用手动更新。
   同时输出 image:image，帮搜索引擎图片索引发现教程里的截图与封面。 */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';

$sum = posts_summary();
$posts = $sum['posts'];

// 「改过」也算动过：后台保存时写进 updated，没改过就是空串。
// 只认发布日期的话，改一篇文章搜索引擎那边等于什么都没发生。
$last_of = static fn(array $x): string => ($x['updated'] ?? '') !== '' ? $x['updated'] : $x['date'];

$newest = $posts ? $last_of($posts[0]) : date('Y-m-d');
foreach ($posts as $x) {
    $newest = max($newest, $last_of($x));
}

$real_domain = !str_contains(DOMAIN, 'example.com');
$img_budget = 500;   // 单文件上限，避免文章多了以后 sitemap 过重

/** 从文章正文与封面收集图片，返回 [[绝对地址, 图注], ...] */
function sm_images(string $slug, string $title): array
{
    global $real_domain;
    if (!$real_domain || $GLOBALS['img_budget'] <= 0) {
        return [];
    }
    $out = [];
    $seen = [];
    $add = static function (string $abs, string $cap) use (&$out, &$seen): void {
        if ($GLOBALS['img_budget'] <= 0 || isset($seen[$abs]) || count($out) >= 10) {
            return;
        }
        $seen[$abs] = true;
        $GLOBALS['img_budget']--;
        $out[] = [$abs, $cap];
    };

    // 封面（干净的绝对地址，不带 ?v= 版本参数）
    $cover = SITE_ROOT . '/assets/covers/' . $slug . '.jpg';
    if (is_file($cover)) {
        $add(DOMAIN . '/assets/covers/' . $slug . '.jpg', $title);
    }

    $mdfile = CONTENT_DIR . '/' . $slug . '.md';
    if (!is_file($mdfile)) {
        return $out;
    }
    $lines = file($mdfile, FILE_IGNORE_NEW_LINES) ?: [];
    $fence = false;
    foreach ($lines as $line) {
        $trim = trim($line);
        if (str_starts_with($trim, '```') || str_starts_with($trim, '~~~')) {
            $fence = !$fence;
            continue;
        }
        if ($fence || !preg_match_all('/!\[([^\]]*)\]\(([^)\s]+)\)/u', $line, $m, PREG_SET_ORDER)) {
            continue;
        }
        foreach ($m as $hit) {
            $src = rawurldecode(explode('#', explode('?', $hit[2], 2)[0], 2)[0]);
            if ($src === '' || preg_match('#^(?:https?:|//|data:)#i', $src)) {
                continue;
            }
            $src = str_replace('\\', '/', $src);
            $rel = str_starts_with($src, '/')
                ? ltrim($src, '/')
                : ltrim(preg_replace('#^(?:\.\./)+#', '', $src) ?? '', '/');
            if ($rel === '' || !is_file(SITE_ROOT . '/' . $rel)) {
                continue;
            }
            $add(DOMAIN . '/' . $rel, trim($hit[1]) !== '' ? $hit[1] : $title);
        }
    }
    return $out;
}

$urls = [[DOMAIN . '/', $newest, 'weekly', '1.0', []]];
foreach ([['categories.html', '0.7'], ['tags.html', '0.6'], ['archive.html', '0.6'],
          ['updates.html', '0.5'], ['about.html', '0.5'], ['links.html', '0.4'],
          ['guestbook.html', '0.4'], ['notes.html', '0.4']] as [$f, $pr]) {
    $urls[] = [DOMAIN . '/' . $f, $newest, 'monthly', $pr, []];
}
foreach ($posts as $x) {
    $urls[] = [
        DOMAIN . '/posts/' . $x['slug'] . '.html',
        $last_of($x), 'monthly', '0.8',
        sm_images((string) $x['slug'], (string) $x['title']),
    ];
}

$body = '';
$has_img = false;
foreach ($urls as [$u, $d, $cf, $pr, $imgs]) {
    $body .= "  <url>\n    <loc>" . htmlspecialchars($u, ENT_XML1) . "</loc>\n"
        . "    <lastmod>" . $d . "</lastmod>\n"
        . "    <changefreq>" . $cf . "</changefreq>\n"
        . "    <priority>" . $pr . "</priority>\n";
    foreach ($imgs as [$iu, $cap]) {
        $has_img = true;
        $body .= "    <image:image>\n      <image:loc>" . htmlspecialchars($iu, ENT_XML1) . "</image:loc>\n"
            . "      <image:caption>" . htmlspecialchars($cap, ENT_XML1) . "</image:caption>\n"
            . "    </image:image>\n";
    }
    $body .= "  </url>\n";
}

header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
    . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"'
    . ($has_img ? ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"' : '')
    . ">\n"
    . $body . "</urlset>\n";

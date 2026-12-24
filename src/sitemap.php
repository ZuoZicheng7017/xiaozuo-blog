<?php
/* sitemap.xml：每次请求按当前文章现算，发新文章不用手动更新 */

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

$urls = [[DOMAIN . '/', $newest, 'weekly', '1.0']];
foreach ([['categories.html', '0.7'], ['tags.html', '0.6'], ['archive.html', '0.6'],
          ['updates.html', '0.5'], ['about.html', '0.5'], ['notes.html', '0.4']] as [$f, $pr]) {
    $urls[] = [DOMAIN . '/' . $f, $newest, 'monthly', $pr];
}
foreach ($posts as $x) {
    $urls[] = [DOMAIN . '/posts/' . $x['slug'] . '.html', $last_of($x), 'monthly', '0.8'];
}

$body = '';
foreach ($urls as [$u, $d, $cf, $pr]) {
    $body .= "  <url>\n    <loc>" . htmlspecialchars($u, ENT_XML1) . "</loc>\n"
        . "    <lastmod>" . $d . "</lastmod>\n"
        . "    <changefreq>" . $cf . "</changefreq>\n"
        . "    <priority>" . $pr . "</priority>\n  </url>\n";
}

header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
    . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
    . $body . "</urlset>\n";

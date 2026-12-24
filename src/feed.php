<?php
/* RSS 2.0：/feed.xml
   只出现已发布的文章，草稿不会漏进来。每次请求现算，发新文章不用改任何东西。 */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';

const FEED_MAX = 20;

function rss_date(string $d): string
{
    $ts = strtotime($d . ' 08:00:00');
    return date(DATE_RSS, $ts === false ? time() : $ts);
}

function rss_cdata(string $s): string
{
    return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $s) . ']]>';
}

$sum = posts_summary();
$posts = array_slice($sum['posts'], 0, FEED_MAX);
// 只给要输出的这几篇按需加载正文，不为了 20 条 RSS 把全站正文都读一遍
foreach ($posts as &$x) {
    [$html, ] = post_body($x['slug'], (string)($x['bsig'] ?? ''));
    $x['body'] = $html;
}
unset($x);

// 有「改于」就用改于：只给 pubDate 的话，订阅器无法判断这篇是不是更新过
$upd_of = static fn(array $x): string => ($x['updated'] ?? '') !== '' ? $x['updated'] : '';

// 发布时间：写到分钟的文章用真实时间；只写了日期的老文章按当天早上 8 点算，
// 免得订阅器里一片 00:00。
$pub_ts = static function (array $x): int {
    $at = (int)($x['at'] ?? strtotime((string)$x['date']));
    return !empty($x['has_time']) ? $at : $at + 8 * 3600;
};

$build_ts = 0;
foreach ($posts as $x) {
    $build_ts = max($build_ts, $pub_ts($x),
        $upd_of($x) !== '' ? (strtotime($upd_of($x) . ' 08:00:00') ?: 0) : 0);
}
$build = $posts ? date(DATE_RSS, $build_ts ?: time()) : rss_date(date('Y-m-d'));

$items = '';
foreach ($posts as $x) {
    $link = DOMAIN . '/posts/' . $x['slug'] . '.html';
    // 正文里的图片是相对路径（../assets/img/...），订阅器里没有 base 会裂图，
    // 所以换成绝对地址。域名还是占位符时不换，免得指向 example.com。
    $html = (string)$x['body'];
    if (!str_contains(DOMAIN, 'example.com')) {
        $html = preg_replace('/(src|href)="\.\.\//', '$1="' . DOMAIN . '/', $html) ?? $html;
    }
    $upd = $upd_of($x);
    $items .= "  <item>\n"
        . '    <title>' . htmlspecialchars($x['title'], ENT_XML1) . "</title>\n"
        . '    <link>' . htmlspecialchars($link, ENT_XML1) . "</link>\n"
        . '    <guid isPermaLink="true">' . htmlspecialchars($link, ENT_XML1) . "</guid>\n"
        . '    <pubDate>' . date(DATE_RSS, $pub_ts($x)) . "</pubDate>\n"
        . ($upd !== ''
            ? '    <atom:updated>' . date(DATE_RSS, strtotime($upd . ' 08:00:00') ?: time())
              . "</atom:updated>\n"
            : '')
        . '    <category>' . htmlspecialchars($x['cat'], ENT_XML1) . "</category>\n"
        . '    <description>' . rss_cdata((string)$x['lead']) . "</description>\n"
        . '    <content:encoded>' . rss_cdata($html) . "</content:encoded>\n"
        . "  </item>\n";
}

header('Content-Type: application/rss+xml; charset=utf-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
    . '<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/"'
    . ' xmlns:atom="http://www.w3.org/2005/Atom">' . "\n"
    . "  <channel>\n"
    . '    <title>' . htmlspecialchars(SITE_NAME, ENT_XML1) . "</title>\n"
    . '    <link>' . htmlspecialchars(DOMAIN . '/', ENT_XML1) . "</link>\n"
    . '    <description>' . htmlspecialchars(SITE_SUB, ENT_XML1) . "</description>\n"
    . "    <language>zh-CN</language>\n"
    . '    <lastBuildDate>' . $build . "</lastBuildDate>\n"
    . '    <atom:link href="' . htmlspecialchars(DOMAIN . '/feed.xml', ENT_XML1)
    . '" rel="self" type="application/rss+xml"/>' . "\n"
    . $items
    . "  </channel>\n</rss>\n";

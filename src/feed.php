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

$format = (string) ($_GET['format'] ?? 'rss');
if (!in_array($format, ['rss', 'json', 'atom'], true)) {
    $format = 'rss';
}

$sum = posts_summary();
$posts = array_slice($sum['posts'], 0, FEED_MAX);
// 只给要输出的这几篇按需加载正文，不为了 20 条订阅把全站正文都读一遍
foreach ($posts as &$x) {
    [$html, ] = post_body($x['slug'], (string)($x['bsig'] ?? ''));
    // 正文里的图片是相对路径（../assets/img/...），订阅器里没有 base 会裂图，
    // 所以换成绝对地址。域名还是占位符时不换，免得指向 example.com。
    if (!str_contains(DOMAIN, 'example.com')) {
        $html = preg_replace('/(src|href)="\.\.\//', '$1="' . DOMAIN . '/', $html) ?? $html;
    }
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

/* ---------------------------------------------------------------- JSON Feed 1.1 */
if ($format === 'json') {
    $jitems = [];
    foreach ($posts as $x) {
        $link = DOMAIN . '/posts/' . $x['slug'] . '.html';
        $pub  = gmdate('c', $pub_ts($x));
        $upd  = $upd_of($x);
        $mod  = $upd !== '' ? (gmdate('c', strtotime($upd . ' 08:00:00') ?: $pub_ts($x))) : $pub;
        $jitems[] = [
            'id' => $link,
            'url' => $link,
            'title' => $x['title'],
            'summary' => (string) $x['lead'],
            'content_html' => (string) $x['body'],
            'date_published' => $pub,
            'date_modified' => $mod,
            'authors' => [['name' => SITE_NAME]],
            'tags' => $x['tags'],
        ];
    }
    header('Content-Type: application/feed+json; charset=utf-8');
    echo json_encode([
        'version' => 'https://jsonfeed.org/version/1.1',
        'title' => SITE_NAME,
        'home_page_url' => DOMAIN . '/',
        'feed_url' => DOMAIN . '/feed.json',
        'description' => SITE_SUB,
        'language' => 'zh-CN',
        'items' => $jitems,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

/* ---------------------------------------------------------------- Atom 1.0 */
if ($format === 'atom') {
    $ax = static fn(string $s): string => htmlspecialchars($s, ENT_XML1);
    $entries = '';
    foreach ($posts as $x) {
        $link = DOMAIN . '/posts/' . $x['slug'] . '.html';
        $pub  = gmdate('c', $pub_ts($x));
        $upd  = $upd_of($x);
        $mod  = $upd !== '' ? gmdate('c', strtotime($upd . ' 08:00:00') ?: $pub_ts($x)) : $pub;
        $cats = '';
        foreach ($x['tags'] as $t) {
            $cats .= '    <category term="' . $ax((string) $t) . '"/>' . "\n";
        }
        $entries .= "  <entry>\n"
            . '    <title>' . $ax($x['title']) . "</title>\n"
            . '    <link href="' . $ax($link) . '" rel="alternate" type="text/html"/>' . "\n"
            . '    <id>' . $ax($link) . "</id>\n"
            . '    <published>' . $pub . "</published>\n"
            . '    <updated>' . $mod . "</updated>\n"
            . '    <summary type="html">' . rss_cdata((string) $x['lead']) . "</summary>\n"
            . '    <content type="html">' . rss_cdata((string) $x['body']) . "</content>\n"
            . $cats
            . "  </entry>\n";
    }
    header('Content-Type: application/atom+xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<feed xmlns="http://www.w3.org/2005/Atom">' . "\n"
        . '  <title>' . $ax(SITE_NAME) . "</title>\n"
        . '  <subtitle>' . $ax(SITE_SUB) . "</subtitle>\n"
        . '  <id>' . $ax(DOMAIN . '/') . "</id>\n"
        . '  <updated>' . gmdate('c', $build_ts ?: time()) . "</updated>\n"
        . '  <link href="' . $ax(DOMAIN . '/atom.xml') . '" rel="self" type="application/atom+xml"/>' . "\n"
        . '  <link href="' . $ax(DOMAIN . '/') . '" rel="alternate" type="text/html"/>' . "\n"
        . $entries
        . "</feed>\n";
    exit;
}

$items = '';
foreach ($posts as $x) {
    $link = DOMAIN . '/posts/' . $x['slug'] . '.html';
    $html = (string)$x['body'];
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

<?php
/* 评论 RSS：/comments/feed.xml?k=密钥
 *
 * 为什么要有它：有人留了评论，站长得主动开后台才看得见。站点所在的免费主机
 * 禁了 mail()，发不了通知邮件，所以改用阅读器订阅 —— 零依赖、不占额度。
 *
 * 和公开的 /feed.xml 不一样：这里带「待审」的评论（标出来），所以必须要密钥。
 * 密钥存在 data/cmt-key.txt，后台「评论」页能看到完整订阅地址。
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/tpl.php';
require_once __DIR__ . '/../inc/comments.php';

const CM_RSS_MAX = 40;

function cm_rss_date(int $ts): string
{
    return date(DATE_RSS, $ts);
}

function cm_rss_cdata(string $s): string
{
    return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $s) . ']]>';
}

$k = (string) ($_GET['k'] ?? '');
if (!hash_equals(cmt_key(), $k)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "这条订阅地址需要密钥。\n后台「评论」页里有完整的一条，复制过来就行。";
    exit;
}

$all = cmt_load(SITE_ROOT . '/comments/data.json');

// slug → 标题：文章可能已经删了，那就退回用 slug
$titles = [];
foreach (posts_summary()['posts'] as $x) {
    $titles[$x['slug']] = $x['title'];
}

$rows = [];
foreach ($all['items'] as $slug => $list) {
    if (!is_array($list)) {
        continue;
    }
    foreach ($list as $c) {
        $st = cmt_state($c);
        if ($st === 'spam') {
            continue;   // 垃圾不用推，后台批量清就行
        }
        $rows[] = [(string) $slug, $c, $st];
    }
}
usort($rows, static fn($a, $b) => ((int) $b[1]['t']) <=> ((int) $a[1]['t']));
$rows = array_slice($rows, 0, CM_RSS_MAX);

$items = '';
$build = 0;
foreach ($rows as [$slug, $c, $st]) {
    $ts = (int) ($c['t'] ?? 0);
    $build = max($build, $ts);
    $wa = $st === 'pend' ? '（待审）' : '';
    $title = (string) ($c['n'] ?? '匿名') . ' 评论了《' . ($titles[$slug] ?? $slug) . '》' . $wa;
    $link = DOMAIN . '/posts/' . $slug . '.html#comments';

    $body = (string) ($c['b'] ?? '');
    $meta = '状态：' . (CMT_STATES[$st] ?? $st) . ' · ' . date('Y-m-d H:i', $ts);
    if (isset($c['re']['n'])) {
        $meta .= ' · 回复 ' . (string) $c['re']['n'];
    }
    if (isset($c['geo']) && $c['geo'] !== '') {
        $meta .= ' · ' . (string) $c['geo'];
    }

    $items .= "  <item>\n"
        . '    <title>' . htmlspecialchars($title, ENT_XML1) . "</title>\n"
        . '    <link>' . htmlspecialchars($link, ENT_XML1) . "</link>\n"
        . '    <guid isPermaLink="false">cmt-' . (int) ($c['id'] ?? 0) . '</guid>' . "\n"
        . '    <pubDate>' . cm_rss_date($ts) . "</pubDate>\n"
        . '    <description>' . cm_rss_cdata($body . "\n\n—— " . $meta) . "</description>\n"
        . "  </item>\n";
}

$build = $build > 0 ? $build : time();
$self = DOMAIN . '/comments/feed.xml?k=' . rawurlencode($k);

header('Content-Type: application/rss+xml; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
    . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n"
    . "  <channel>\n"
    . '    <title>' . htmlspecialchars(SITE_NAME . ' · 评论', ENT_XML1) . "</title>\n"
    . '    <link>' . htmlspecialchars(DOMAIN . '/', ENT_XML1) . "</link>\n"
    . '    <description>站内评论，含待审。只有拿到密钥的人能读。</description>' . "\n"
    . "    <language>zh-CN</language>\n"
    . '    <lastBuildDate>' . cm_rss_date($build) . "</lastBuildDate>\n"
    . '    <atom:link href="' . htmlspecialchars($self, ENT_XML1) . '" rel="self" type="application/rss+xml"/>' . "\n"
    . $items
    . "  </channel>\n</rss>\n";

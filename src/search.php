<?php
/* 服务端搜索：/search.html?q=关键词
   标题、摘要、标签、正文一起搜，命中的词在片段里标出来。 */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';
require_once __DIR__ . '/inc/queries.php';

$sum = posts_summary();
$all_posts = posts_all();   // 全文搜索需要正文，其余页面只读索引
$q = trim((string)($_GET['q'] ?? ''));
$q = mb_substr($q, 0, 60);
$has = $q !== '';

function s_text(string $s): string
{
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/<[^>]+>/u', ' ', $s) ?? ''));
}

function s_hit(string $hay, string $q): bool
{
    return $hay !== '' && mb_stripos($hay, $q) !== false;
}

function s_snip(string $text, string $q, int $len = 110): string
{
    $pos = mb_stripos($text, $q);
    if ($pos === false) {
        $head = mb_substr($text, 0, $len);
        return e($head) . (mb_strlen($text) > $len ? '…' : '');
    }
    $start = max(0, $pos - 40);
    $piece = mb_substr($text, $start, $len);
    $out = e(($start > 0 ? '…' : '') . $piece . (mb_strlen($text) > $start + $len ? '…' : ''));
    $needle = preg_quote(e($q), '/');
    return preg_replace('/' . $needle . '/iu', '<mark>$0</mark>', $out) ?? $out;
}

/** 一个词在文本里出现几次（封顶 5 次，避免长文靠重复堆分） */
/** 从真实搜索记录里取高频词：同次数时「没搜到」的优先露出 */
function s_hot_terms(int $limit = 8, string $exclude = ''): array
{
    $rows = [];
    foreach (qlog_all() as $term => $r) {
        $term = trim((string) $term);
        $len = mb_strlen($term, 'UTF-8');
        if ($len < 2 || $len > 20 || str_contains($term, ' ')
            || !preg_match('/[\p{Han}\p{L}\p{N}]/u', $term)) {
            continue;
        }
        if ($exclude !== '' && mb_strtolower($term, 'UTF-8') === mb_strtolower($exclude, 'UTF-8')) {
            continue;
        }
        $rows[] = [$term, (int)($r['n'] ?? 0), (int)($r['h'] ?? 0)];
    }
    usort($rows, fn($a, $b) => [$b[1], $a[2], $a[0]] <=> [$a[1], $b[2], $b[0]]);
    return array_slice(array_column($rows, 0), 0, $limit);
}

function s_count(string $hay, string $needle): int
{
    if ($hay === '' || $needle === '') {
        return 0;
    }
    $n = 0;
    $off = 0;
    $len = mb_strlen($needle, 'UTF-8');
    while (($pos = mb_stripos($hay, $needle, $off)) !== false && $n < 5) {
        $n++;
        $off = $pos + $len;
    }
    return $n;
}

$results = [];
if ($has) {
    $lq = mb_strtolower($q, 'UTF-8');
    $terms = preg_split('/\s+/u', $lq, -1, PREG_SPLIT_NO_EMPTY) ?: [$lq];

    foreach ($all_posts as $x) {
        $title = mb_strtolower($x['title'], 'UTF-8');
        // 评分用小写，展示片段保留原文大小写（否则 Windows / PowerShell 会被显示成小写）
        $lead_raw = s_text($x['lead']);
        $body_raw = s_text($x['body']);
        $lead  = mb_strtolower($lead_raw, 'UTF-8');
        $body  = mb_strtolower($body_raw, 'UTF-8');
        $tags  = array_map(static fn($t) => mb_strtolower((string)$t, 'UTF-8'), $x['tags']);
        $cat   = mb_strtolower((string)$x['cat'], 'UTF-8');

        // 权重：标题 > 标签精确 > 标签包含 > 分类 > 摘要 > 正文命中次数。
        // 空格分隔的多个词必须全部命中，避免「windows 激活」被只含其中一个词的长文淹没。
        $score = 0;
        foreach ($terms as $t) {
            $hit = false;
            if (s_hit($title, $t)) { $score += 12; $hit = true; }
            foreach ($tags as $tg) {
                if ($tg === $t) { $score += 10; $hit = true; }
                elseif (s_hit($tg, $t)) { $score += 6; $hit = true; }
            }
            if (s_hit($cat, $t)) { $score += 5; $hit = true; }
            if (s_hit($lead, $t)) { $score += 4; $hit = true; }
            $cnt = s_count($body, $t);
            if ($cnt > 0) { $score += min(3, $cnt); $hit = true; }
            if (!$hit) { $score = 0; break; }
        }
        if ($score === 0) {
            continue;
        }
        // 标题完全命中额外加权；标题越短越精准，给一点微弱加成
        if ($lq === $title) {
            $score += 20;
        }
        $score += max(0, 4 - (int)floor(mb_strlen($title, 'UTF-8') / 12));
        $results[] = ['p' => $x, 'score' => $score, 'body' => $body_raw, 'lead' => $lead_raw];
    }
    usort($results, fn($a, $b) => [$b['score'], $b['p']['at'], $b['p']['slug']]
        <=> [$a['score'], $a['p']['at'], $a['p']['slug']]);

    // 记一笔读者搜了什么。同一次会话里同一个词只记一次 —— 反复刷新不该灌水。
    require_once __DIR__ . '/inc/session.php';
    site_session_start();
    $sq = isset($_SESSION['sq']) && is_array($_SESSION['sq']) ? $_SESSION['sq'] : [];
    if (!isset($sq[$q])) {
        qlog_add($q, count($results));
        $sq[$q] = 1;
        if (count($sq) > 100) {
            $sq = array_slice($sq, -100, null, true);
        }
        $_SESSION['sq'] = $sq;
    }
}

$list = '';
$none = '';
$more = '';
if ($has && !$results) {
    $none = '<p class="sres__none">没有找到「' . e($q) . '」。换个词试试，或者去<a href="archive.html">归档</a>里翻。</p>';
}
// 结果多的时候截断：一个宽泛的词可能命中全部文章，全渲染出来页面会很长
$total = count($results);
if ($total > 30) {
    $results = array_slice($results, 0, 30);
    $more = '<p class="sres__hint">命中 ' . $total . ' 篇，这里只列最相关的 30 篇。'
        . '换个更具体的词能找到剩下的。</p>';
}
foreach ($results as $r) {
    $x = $r['p'];
    $snip = s_hit($r['lead'], $q) ? s_snip($r['lead'], $q) : s_snip($r['body'], $q);
    $list .= '
        <li class="sres__i">
          <a href="posts/' . e($x['slug']) . '.html">
            <span class="sres__top">' . chip($x['cat']) . '<time datetime="' . e($x['date']) . '">'
        . d_cn($x['date']) . '</time><em>' . e($x['read']) . ' 分钟</em></span>
            <strong class="sres__t">' . s_snip($x['title'], $q, 80) . '</strong>
            <span class="sres__d">' . $snip . '</span>
          </a>
        </li>';
}

$hot = '';
if (!$has || !$results) {
    $terms = s_hot_terms(8, $q);
    if (!$terms) {
        $terms = ['装机', '样式', '表格', 'Windows'];
    }
    $hot = '<div class="shot"><p class="shot__h">' . ($has ? '试试这些词' : '大家都在搜')
        . '</p><div class="shot__list">';
    foreach ($terms as $t) {
        $hot .= '<a href="search.html?q=' . rawurlencode($t) . '">' . e($t) . '</a>';
    }
    $hot .= '</div></div>';
}

$msg = '';
if (!$has) {
    $msg = '<p class="sres__hint">输入关键词回车。标题、摘要、标签和正文会一起搜。</p>' . $hot;
} elseif (!$results) {
    $none .= $hot;
}

echo head(
    ($has ? '搜索「' . e($q) . '」 - ' : '搜索 - ') . e(SITE_NAME),
    $has ? '站内搜索「' . e($q) . '」的结果。' : '站内全文搜索。',
    '',
    'website',
    null,
    $has ? 'search.html?q=' . rawurlencode($q) : 'search.html',
    true   // 搜索结果页不进索引
)
    . topbar('', '') . aside('', '', $sum) . drawer('', '', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <header class="phead">
        <h1>站内搜索</h1>
        <p class="phead__d">' . ($has
            ? '「' . e($q) . '」找到 <b>' . count($results) . '</b> 篇。'
            : '标题、摘要、标签、正文一起搜，不依赖脚本。') . '</p>
      </header>

      <form class="sform" action="search.html" method="get" role="search">
        ' . icon('search', 16) . '
        <input type="search" name="q" value="' . e($q) . '" placeholder="输入关键词…" aria-label="搜索关键词" autofocus>
        <button type="submit">搜索</button>
      </form>
' . $msg . $none . '
      <ul class="sres">' . $list . '
      </ul>
' . $more . '
      <p class="pageend"><span>' . ($has ? '共 ' . $total . ' 条结果' : '全文搜索 · PHP 现场匹配')
    . '</span><a href="archive.html">按时间翻一遍' . icon('arrow', 12) . '</a></p>
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box() . footer('', $sum) . scripts('', $sum);

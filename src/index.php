<?php
/* 首页 + 分页：/index.html、/page-2.html 都落到这里 */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';
require_once __DIR__ . '/inc/stats.php';

$sum = posts_summary();
$posts = $sum['posts'];
$total = $sum['total'];

// 置顶的文章提到最前（Hero 第一位、列表也靠前）。
// usort 不稳定，所以先记下原始次序再比，其余文章保持按日期倒序不动。
if ($posts) {
    foreach ($posts as $i => $one) {
        $posts[$i]['_ord'] = $i;
    }
    usort($posts, function ($a, $b) {
        if ($a['pin'] !== $b['pin']) {
            return $a['pin'] ? -1 : 1;
        }
        return $a['_ord'] <=> $b['_ord'];
    });
    $sum['posts'] = $posts;
}

// 「最近写的」列全部文章（完整时间线）：首屏 Hero 是精选/置顶推荐，不再占用列表名额。
// 以前从第四篇起，文章少时列表只剩一两篇，和「共 N 篇」的提示对不上，看着像漏了。
$list_all = $posts;
$pages = max(1, (int)ceil(count($list_all) / PER_PAGE));

$no = max(1, (int)($_GET['p'] ?? 1));
if ($no > $pages) {
    $no = $pages;
}

$chunk = array_slice($list_all, ($no - 1) * PER_PAGE, PER_PAGE);
$views = stats_all();

$cards = '';
foreach ($chunk as $i => $x) {
    $cards .= post_card($x, $i, $views);
}

if ($no === 1) {
    $intro = ticker($sum) . hero($sum) . stats_block($sum);
    // Hero 是精选位，列表另起一段完整时间线；一篇文章都没有时不摆空的列表头
    if ($list_all) {
        $pg = $pages > 1 ? '<em class="ph__pg">第 1 / ' . $pages . ' 页</em>' : '';
        $intro .= '

      <div class="ph">
        <h2>最近写的' . $pg . '</h2>
        <a href="archive.html">共 ' . $total . ' 篇' . icon('arrow', 12) . '</a>
      </div>';
    }
    $title = SITE_NAME . ' - ' . SITE_SUB;
    $desc = '教程、分享与记录：把做过的事写下来，步骤能照抄，判断有依据。';
    $path = '';
} else {
    $intro = '

      <header class="phead phead--pg">
        <h1>更早的文章</h1>
        <p class="phead__d">第 ' . $no . ' 页，共 ' . $pages . ' 页 · 从这里往回还有 '
        . (count($list_all) - ($no - 1) * PER_PAGE) . ' 篇。</p>
      </header>';
    $title = '第 ' . $no . ' 页 - ' . SITE_NAME;
    $desc = SITE_NAME . '的第 ' . $no . ' 页，收录更早的文章。';
    $path = 'page-' . $no . '.html';
}

$list_html = $cards !== ''
    ? '

      <div class="post-list" data-stagger>' . $cards . '
      </div>'
    : '';

if ($pages === 1) {
    if ($cards !== '') {
        $tail = '<p class="pageend"><span>这就是全部 · 共 ' . $total . ' 篇</span>'
            . '<a href="archive.html">按时间翻一遍' . icon('arrow', 12) . '</a></p>';
    } elseif ($total > 0) {
        $tail = '<p class="pageend"><span>共 ' . $total . ' 篇，还在写</span>'
            . '<a href="archive.html">按时间翻一遍' . icon('arrow', 12) . '</a></p>';
    } else {
        $tail = '<p class="pageend"><span>还没有文章</span></p>';
    }
} elseif ($no < $pages) {
    $tail = '';
} else {
    $tail = '<p class="pageend"><span>已经翻到最后了 · 共 ' . $total . ' 篇</span>'
        . '<a href="index.html">回首页看最新' . icon('arrow', 12) . '</a></p>';
}

echo head(e($title), e($desc), '', 'website', null, $path)
    . topbar('', 'home')
    . aside('', 'home', $sum)
    . drawer('', 'home', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">' . $intro . $list_html . '
' . pager($no, $pages) . $tail . '
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box() . footer('', $sum) . scripts('', $sum);

<?php
/* 分类页：/categories.html */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';
require_once __DIR__ . '/inc/stats.php';

$sum = posts_summary();
$views = stats_all();

$blocks = '';
$i = 0;
foreach (CATS as $c => $desc) {
    $rows = '';
    foreach ($sum['posts'] as $x) {
        if ($x['cat'] !== $c) {
            continue;
        }
        $v = $views[$x['slug']]['v'] ?? 0;
        $rows .= '<li><a href="posts/' . e($x['slug']) . '.html"><time datetime="' . e($x['date']) . '">'
            . d_short($x['date']) . '</time><span>' . e($x['title']) . '</span>'
            . ($v ? '<em class="clist__v">' . $v . '</em>' : '') . icon('arrow', 12) . '</a></li>';
    }
    if ($rows === '') {   // 分类还没文章：给一行占位说明，别留空白块
        $rows = '<li class="clist__empty"><span>这个分类还空着。等有合适的东西写，'
            . '第一篇会出现在这里。</span></li>';
    }
    $cnt = $sum['cats'][$c] ?? 0;
    $blocks .= '
      <section class="catblk rv" id="' . e($c) . '" style="--i:' . $i . '" data-cat="'
        . (CAT_KEY[$c] ?? 'c1') . '">
        <div class="catblk__h">
          <h2>' . e($c) . '</h2><span>CATEGORY</span><b>' . ($cnt ? $cnt . ' 篇' : '待填') . '</b>
        </div>
        <p class="catblk__d">' . e($desc) . '</p>
        <ul class="clist">' . $rows . '
        </ul>
      </section>';
    $i++;
}

$tags = '';
foreach ($sum['tags'] as $t => $n) {
    $tags .= '<a href="tags.html#' . rawurlencode(tag_id($t)) . '" title="看「' . e($t) . '」下的全部文章">'
        . e($t) . '</a>';
}

echo head(
    '分类 - ' . e(SITE_NAME),
    '按主题翻：教程、分享、记录，各自归各自的。',
    '',
    'website',
    null,
    'categories.html'
)
    . topbar('', 'cat') . aside('', 'cat', $sum) . drawer('', 'cat', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <header class="phead">
        <h1>按主题翻</h1>
        <p class="phead__d">三个分类先都开着，目前 ' . $sum['total'] . ' 篇。按时间看就去<a href="archive.html">归档</a>。</p>
      </header>' . $blocks . '
      <section class="catblk rv">
        <div class="catblk__h"><h2>全部标签</h2><span>TAGS</span><b>' . count($sum['tags']) . ' 个</b></div>
        <div class="tags tags--big">' . $tags . '</div>
      </section>

      <p class="pageend"><span>' . $sum['total'] . ' 篇 · ' . count(CATS) . ' 个分类 · '
    . count($sum['tags']) . ' 个标签</span>
        <a href="archive.html">按时间翻一遍' . icon('arrow', 12) . '</a></p>
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box() . footer('', $sum) . scripts('', $sum);

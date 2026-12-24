<?php
/* 标签页：/tags.html
   标签是跨分类的，一篇文章可以既属「教程」又挂「装机」。
   这里按标签分组列文章，锚点可以直接分享，比如 /tags.html#t-装机。 */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';
require_once __DIR__ . '/inc/stats.php';

$sum   = posts_summary();
$views = stats_all();

$cloud = '';
foreach ($sum['tags'] as $t => $n) {
    $cloud .= '<a href="#' . rawurlencode(tag_id($t)) . '" class="tagcloud__i"'
        . ' style="--n:' . max(0, $n) . '">' . e($t)
        . '<b>' . $n . '</b></a>';
}

$blocks = '';
$i = 0;
foreach ($sum['tags'] as $t => $n) {
    $rows = '';
    foreach ($sum['posts'] as $x) {
        if (!in_array($t, $x['tags'], true)) {
            continue;
        }
        $v = (int) ($views[$x['slug']]['v'] ?? 0);
        $rows .= '<li><a href="posts/' . e($x['slug']) . '.html">'
            . '<time datetime="' . e($x['date']) . '">' . d_short($x['date']) . '</time>'
            . '<span>' . e($x['title']) . '</span>'
            . ($v ? '<em class="clist__v">' . $v . '</em>' : '')
            . icon('arrow', 12) . '</a></li>';
    }
    if ($rows === '') {
        continue;
    }
    $blocks .= '
      <section class="catblk rv" id="' . e(tag_id($t)) . '" style="--i:' . $i . '">
        <div class="catblk__h">
          <h2>#' . e($t) . '</h2><span>TAG</span><b>' . $n . ' 篇</b>
        </div>
        <ul class="clist">' . $rows . '
        </ul>
      </section>';
    $i++;
}

$empty = $blocks === '' ? '<p class="cmt__empty">还没有任何标签。写文章时在「标签」里填几个词，'
    . '它们会自动出现在这里。</p>' : '';

echo head(
    '标签 - ' . e(SITE_NAME),
    '按标签翻：同一个词底下，往往是同一类问题。',
    '',
    'website',
    null,
    'tags.html'
)
    . topbar('', 'tag') . aside('', 'tag', $sum) . drawer('', 'tag', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <header class="phead">
        <h1>按标签翻</h1>
        <p class="phead__d">' . count($sum['tags']) . ' 个标签，' . $sum['total']
    . ' 篇。分类是一级目录，标签是横着串的线。</p>
      </header>

      <section class="catblk rv">
        <div class="catblk__h"><h2>全部标签</h2><span>TAGS</span><b>'
    . count($sum['tags']) . ' 个</b></div>
        <div class="tagcloud" data-stagger>' . $cloud . '</div>
      </section>' . $blocks . $empty . '

      <p class="pageend"><span>' . $sum['total'] . ' 篇 · ' . count($sum['tags']) . ' 个标签</span>
        <a href="archive.html">按时间翻一遍' . icon('arrow', 12) . '</a></p>
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box('') . footer('', $sum) . scripts('', $sum);

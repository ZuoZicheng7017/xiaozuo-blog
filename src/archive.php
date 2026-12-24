<?php
/* 归档页：/archive.html */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';

$sum = posts_summary();

$cat_rows = '';
foreach (CATS as $c => $desc) {
    $n = $sum['cats'][$c] ?? 0;
    $cat_rows .= '<li data-cat="' . (CAT_KEY[$c] ?? 'c1') . '"><a href="categories.html#'
        . rawurlencode($c) . '"><time>' . ($n ? sprintf('%02d', $n) : '—') . '</time>'
        . '<span><em class="catdot"></em>' . e($c) . ' · ' . e($desc) . '</span>'
        . icon('arrow', 12) . '</a></li>';
}

$years = [];
foreach ($sum['posts'] as $x) {
    $years[substr($x['date'], 0, 4)][] = $x;
}

$blocks = '';
foreach ($years as $y => $items) {
    $rows = '';
    foreach ($items as $x) {
        $rows .= '<li><a href="posts/' . e($x['slug']) . '.html"><time datetime="' . e($x['date']) . '">'
            . str_replace('-', '/', substr($x['date'], 5)) . '</time><span>' . e($x['title']) . '</span>'
            . icon('arrow', 12) . '</a></li>';
    }
    $blocks .= '
      <section class="arch rv">
        <div class="arch__y"><b>' . e($y) . '</b><span>' . count($items) . ' 篇</span></div>
        <ul class="clist">' . $rows . '
        </ul>
      </section>';
}

/* ---------- 写作热力图：过去一年，一列一周、一格一天 ----------
   只数 content/ 里文章的发布日期，纯 PHP 算，不查库、不引第三方库。
   文章少的时候看着会稀，但格子会随内容一起长起来。 */
$by_day = [];
foreach ($sum['posts'] as $x) {
    $d = substr($x['date'], 0, 10);
    $by_day[$d] = ($by_day[$d] ?? 0) + 1;
}
$today_ts = strtotime(date('Y-m-d'));
$first_ts = strtotime('-363 days', $today_ts);
$first_ts = strtotime('-' . ((int)date('N', $first_ts) - 1) . ' days', $first_ts); // 对齐到周一
$last_ts  = strtotime('+' . (7 - (int)date('N', $today_ts)) . ' days', $today_ts); // 到本周周日

$year_posts = 0;
foreach ($sum['posts'] as $x) {
    $ts = strtotime(substr($x['date'], 0, 10));
    if ($ts >= $first_ts && $ts <= $today_ts) {
        $year_posts++;
    }
}

$weeks = '';
$months = '';
$active = 0;
for ($w = $first_ts; $w <= $last_ts; $w = strtotime('+7 days', $w)) {
    $label = '';
    $cells = '';
    for ($i = 0; $i < 7; $i++) {
        $ts = strtotime('+' . $i . ' days', $w);
        $day = date('Y-m-d', $ts);
        if (date('j', $ts) === '1') {
            $label = (int)date('n', $ts) . '月';
        }
        if ($ts > $today_ts) {
            $cells .= '<i data-lv="f" aria-hidden="true"></i>';   // 未来还没到，留空格子
            continue;
        }
        $n = $by_day[$day] ?? 0;
        if ($n > 0) {
            $active++;
        }
        $cells .= '<i data-lv="' . min(4, $n) . '" title="'
            . e($day . ' · ' . $n . ' 篇') . '"></i>';
    }
    $months .= '<span>' . $label . '</span>';
    $weeks  .= '<div class="heat__w">' . $cells . '</div>';
}
$heat_html = '
      <section class="heat rv">
        <div class="heat__h"><h2>写作热力图</h2><span>WRITING</span>
          <b>过去一年 ' . $year_posts . ' 篇 · ' . $active . ' 天有更新</b></div>
        <div class="heat__scroll">
          <div class="heat__months">' . $months . '</div>
          <div class="heat__grid">' . $weeks . '</div>
        </div>
        <div class="heat__lg"><span>少</span>
          <i data-lv="0"></i><i data-lv="1"></i><i data-lv="2"></i><i data-lv="3"></i><i data-lv="4"></i>
          <span>多</span><em>一格是一天，颜色越深那天写得越多</em>
        </div>
      </section>';

echo head(
    '归档 - ' . e(SITE_NAME),
    '按时间倒序排列的全部 ' . $sum['total'] . ' 篇文章。',
    '',
    'website',
    null,
    'archive.html'
)
    . topbar('', 'arch') . aside('', 'arch', $sum) . drawer('', 'arch', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <header class="phead">
        <h1>时间倒着走</h1>
        <p class="phead__d">从最近一篇往回排，一共 ' . $sum['total'] . ' 篇。按主题看就去<a href="categories.html">分类</a>。</p>
      </header>' . $heat_html . $blocks . '
      <section class="catblk rv">
        <div class="catblk__h"><h2>分类索引</h2><span>CATEGORIES</span><b>' . count(CATS) . ' 个</b></div>
        <ul class="clist">
' . $cat_rows . '
        </ul>
      </section>

      <p class="pageend"><span>按时间从近到远，一共 ' . $sum['total'] . ' 篇</span>
        <a href="index.html">回首页' . icon('arrow', 12) . '</a></p>
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box() . footer('', $sum) . scripts('', $sum);

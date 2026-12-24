<?php
/* 数据：近 30 天阅读趋势、热门文章、读者搜了什么。
   数字全部来自 data/views-daily.json 和 data/queries.json，两个文件都只记次数，不记人。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/queries.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$days   = 30;
$series = stats_daily($days);
$today  = (int) ($series[date('Y-m-d')] ?? 0);
$sum30  = array_sum($series);

$all     = stats_all();
$total_v = 0;
foreach ($all as $one) {
    $total_v += (int) ($one['v'] ?? 0);
}

// 近 30 天每篇的阅读，用来排热门
$since = date('Y-m-d', strtotime('-' . ($days - 1) . ' day'));
$hot = [];
foreach (stats_daily_raw() as $day => $rows) {
    if ($day < $since || !is_array($rows)) {
        continue;
    }
    foreach ($rows as $slug => $n) {
        $hot[$slug] = ($hot[$slug] ?? 0) + (int) $n;
    }
}
arsort($hot);
$hot = array_slice($hot, 0, 8, true);

// 只把已发布的文章算进「热门」：草稿和定时稿的阅读数是站主自己预览出来的，
// 排进去会让人以为那篇已经在线上了。
$live = [];
$titles = [];
foreach (posts_index() as $p) {
    $live[$p['slug']] = true;
    $titles[$p['slug']] = $p['title'];
}
foreach (posts_index(true) as $p) {
    $titles[$p['slug']] = $titles[$p['slug']] ?? $p['title'];
}

$rep = qlog_report(20);
$q_total = 0;
foreach (qlog_all() as $v) {
    $q_total += (int) ($v['n'] ?? 0);
}

/**
 * 把一串数字画成折线。手写 SVG 是为了不引任何图表库 ——
 * 站点到现在没加载过一行外部 JS，不该为了一个后台页面破例。
 */
function tr_svg(array $s): string
{
    $vals = array_values($s);
    $n    = count($vals);
    if ($n < 2) {
        return '<p class="trnone">数据还不够，过两天再来。</p>';
    }

    $w   = 720;
    $h   = 190;
    $pad = 24;
    $max = max(1, max($vals));
    // y 轴取好看的上限：1/2/5 × 10^n，再拆成 5 段，
    // 这样刻度永远是 10/8/6/4/2/0 这种整数，不会出现 5 和 3 夹一个 8。
    $mag = pow(10, floor(log10($max)));
    foreach ([1, 2, 5, 10] as $m) {
        if ($max <= $mag * $m) {
            $max = $mag * $m;
            break;
        }
    }
    $max = max(5, (int) ceil($max));

    $iw   = $w - $pad * 2;
    $ih   = $h - $pad * 2;
    $step = $iw / ($n - 1);

    $pts = [];
    foreach ($vals as $i => $v) {
        $pts[] = [$pad + $i * $step, $h - $pad - ($v / $max) * $ih];
    }

    $line = 'M' . round($pts[0][0], 1) . ' ' . round($pts[0][1], 1);
    for ($i = 1; $i < $n; $i++) {
        $line .= ' L' . round($pts[$i][0], 1) . ' ' . round($pts[$i][1], 1);
    }
    $area = $line . ' L' . round($pts[$n - 1][0], 1) . ' ' . ($h - $pad)
        . ' L' . round($pts[0][0], 1) . ' ' . ($h - $pad) . ' Z';

    $grid = '';
    for ($i = 0; $i <= 5; $i++) {
        $y = $pad + $ih * $i / 5;
        $grid .= '<line x1="' . $pad . '" y1="' . round($y, 1) . '" x2="' . ($w - $pad)
            . '" y2="' . round($y, 1) . '" class="trgrid-line"/>'
            . '<text x="' . ($pad - 8) . '" y="' . round($y + 4, 1)
            . '" class="trtick" text-anchor="end">' . round($max * (1 - $i / 5)) . '</text>';
    }

    $keys = array_keys($s);
    $xl = '';
    foreach ([0, (int) floor(($n - 1) / 2), $n - 1] as $i) {
        $anchor = $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle');
        $xl .= '<text x="' . round($pts[$i][0], 1) . '" y="' . ($h - 4)
            . '" class="trtick" text-anchor="' . $anchor . '">'
            . date('n.j', strtotime($keys[$i])) . '</text>';
    }

    $dots = '';
    foreach ($pts as $i => $p) {
        // 点太多会糊，隔一个画一个；最后一天一定画
        if ($i % 2 !== 0 && $i !== $n - 1) {
            continue;
        }
        $dots .= '<circle cx="' . round($p[0], 1) . '" cy="' . round($p[1], 1)
            . '" r="2.4" class="trdot"><title>' . date('n 月 j 日', strtotime($keys[$i]))
            . '：' . $vals[$i] . ' 次</title></circle>';
    }

    return '<svg class="trsvg" viewBox="0 0 ' . $w . ' ' . $h . '" role="img"'
        . ' aria-label="近 ' . $n . ' 天每天的阅读次数">'
        . '<defs><linearGradient id="trfill" x1="0" y1="0" x2="0" y2="1">'
        . '<stop offset="0" stop-color="currentColor" stop-opacity=".22"/>'
        . '<stop offset="1" stop-color="currentColor" stop-opacity="0"/></linearGradient></defs>'
        . $grid
        . '<path d="' . $area . '" fill="url(#trfill)" stroke="none"/>'
        . '<path d="' . $line . '" fill="none" stroke="currentColor" stroke-width="1.8"'
        . ' stroke-linejoin="round" stroke-linecap="round"/>'
        . $dots . $xl
        . '</svg>';
}

$hot_rows = '';
if ($hot) {
    $rank = 0;
    foreach ($hot as $slug => $n) {
        if (!isset($live[$slug])) {
            continue;
        }
        $rank++;
        $t = $titles[$slug] ?? ('《' . $slug . '》');
        $hot_rows .= '<li><span class="trrank">' . $rank . '</span>'
            . '<a href="edit.php?slug=' . rawurlencode((string) $slug) . '">' . e($t) . '</a>'
            . '<b>' . $n . '</b></li>';
    }
} else {
    $hot_rows = '<li class="trnone">这一个月还没有阅读记录。</li>';
}

$q_rows = '';
foreach ($rep as $r) {
    $q_rows .= '<li><span class="trq">' . e($r['q']) . '</span>'
        . ($r['miss'] > 0 ? '<em class="trmiss">' . $r['miss'] . ' 次没结果</em>' : '')
        . '<b>' . $r['n'] . '</b></li>';
}
if ($q_rows === '') {
    $q_rows = '<li class="trnone">还没有人用站内搜索。读者一般从搜索引擎直接进文章，
      这里空着很正常。</li>';
}

echo adm_top('数据', 'data')
    . '<div class="ahead">
    <div>
      <h1>数据</h1>
      <p>阅读数按天存在 <code>data/views-daily.json</code>，搜索词存在 <code>data/queries.json</code>。
         两个文件都只记次数，不记 IP、不记是谁。</p>
    </div>
  </div>'
    . '<div class="trgrid">
    <div class="trnum"><b>' . $today . '</b><span>今天阅读</span></div>
    <div class="trnum"><b>' . $sum30 . '</b><span>近 30 天</span></div>
    <div class="trnum"><b>' . $total_v . '</b><span>累计阅读</span></div>
    <div class="trnum"><b>' . $q_total . '</b><span>站内搜索次数</span></div>
  </div>'

    . '<div class="rzcard">
    <h2 class="rzcard__h">每天读了多少</h2>
    <p class="rzcard__d">近 ' . $days . ' 天。同一台设备浏览同一篇只记一次，所以这个数偏「人」而不是「次」。</p>'
    . tr_svg($series) . '
  </div>'

    . '<div class="rzgrid">
    <div class="rzcard">
      <h2 class="rzcard__h">近 30 天读得最多的</h2>
      <p class="rzcard__d">点标题直接进编辑页。</p>
      <ol class="trlist">' . $hot_rows . '</ol>
    </div>
    <div class="rzcard">
      <h2 class="rzcard__h">读者在找什么</h2>
      <p class="rzcard__d">「没结果」排在前面 —— 那些词就是下一批该写的题目。</p>
      <ol class="trlist trlist--q">' . $q_rows . '</ol>
    </div>
  </div>'
    . adm_bottom();

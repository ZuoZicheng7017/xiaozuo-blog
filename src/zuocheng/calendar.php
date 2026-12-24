<?php
/* 发布日历：按月查看已发布、草稿与定时排期，点标题直接进编辑。只读，不改数据。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$y = (int) ($_GET['y'] ?? date('Y'));
$m = (int) ($_GET['m'] ?? date('n'));
if ($y < 2000 || $y > 2100) {
    $y = (int) date('Y');
}
if ($m < 1 || $m > 12) {
    $m = (int) date('n');
}

$ym = sprintf('%04d-%02d', $y, $m);
$first = $ym . '-01';
$days = (int) date('t', strtotime($first));
$blanks = ((int) date('w', strtotime($first)) + 6) % 7;   // 周一开头
$today = date('Y-m-d');

$by_day = [];
$n_future = 0;
$n_draft = 0;
$n_pub = 0;
foreach (posts_all(true) as $p) {
    $day = (!empty($p['future']) && !empty($p['pub_at']))
        ? date('Y-m-d', (int) $p['pub_at'])
        : (string) $p['date'];
    if (substr($day, 0, 7) !== $ym) {
        continue;
    }
    $by_day[$day][] = $p;
    if (!empty($p['future'])) {
        $n_future++;
    } elseif (!empty($p['draft'])) {
        $n_draft++;
    } else {
        $n_pub++;
    }
}

$prev = date('Y-m', strtotime($first . ' -1 month'));
$next = date('Y-m', strtotime($first . ' +1 month'));
[$py, $pm] = explode('-', $prev);
[$ny, $nm] = explode('-', $next);

$cells = str_repeat('<div class="cal__cell cal__cell--blank" aria-hidden="true"></div>', $blanks);
for ($d = 1; $d <= $days; $d++) {
    $day = sprintf('%04d-%02d-%02d', $y, $m, $d);
    $items = $by_day[$day] ?? [];
    usort($items, fn($a, $b) => [$a['at'], $a['slug']] <=> [$b['at'], $b['slug']]);
    $inner = '';
    foreach ($items as $p) {
        if (!empty($p['future'])) {
            $st = '定时';
            $cls = ' is-future';
        } elseif (!empty($p['draft'])) {
            $st = '草稿';
            $cls = ' is-draft';
        } elseif (!empty($p['hidden'])) {
            $st = '隐藏';
            $cls = ' is-hidden';
        } else {
            $st = '已发';
            $cls = '';
        }
        $when = !empty($p['future']) && !empty($p['pub_at'])
            ? date('H:i', (int) $p['pub_at']) : '';
        $inner .= '<a class="cal__item' . $cls . '" href="edit.php?slug=' . rawurlencode($p['slug']) . '"'
            . ' title="' . e($st . ' · ' . $p['title']) . '">'
            . '<em>' . $st . ($when !== '' ? ' ' . $when : '') . '</em>'
            . '<span>' . e($p['title']) . '</span></a>';
    }
    $cells .= '<div class="cal__cell' . ($day === $today ? ' is-today' : '')
        . ($items ? ' has-posts' : '') . '">'
        . '<p class="cal__d">' . $d . ($day === $today ? '<i>今天</i>' : '') . '</p>'
        . '<div class="cal__items">' . $inner . '</div></div>';
}

echo adm_top('发布日历', 'index.php')
    . '<div class="ahead"><div><h1>发布日历</h1><p>' . $y . ' 年 ' . $m
    . ' 月：已发布 ' . $n_pub . ' 篇，定时排期 ' . $n_future . ' 篇，草稿 ' . $n_draft
    . ' 篇。定时文章按设定的公开日期落格，草稿按文章日期落格。</p></div>'
    . '<div class="ahead__act">'
    . '<a class="abtn abtn--ghost" href="calendar.php?y=' . $py . '&m=' . $pm . '">← 上个月</a>'
    . '<a class="abtn abtn--ghost" href="calendar.php">本月</a>'
    . '<a class="abtn abtn--ghost" href="calendar.php?y=' . $ny . '&m=' . $nm . '">下个月 →</a>'
    . '<a class="abtn abtn--ghost" href="index.php">回文章列表</a>'
    . '</div></div>'
    . adm_flash_html()
    . '<div class="cal"><div class="cal__hd">'
    . '<span>一</span><span>二</span><span>三</span><span>四</span><span>五</span><span>六</span><span>日</span>'
    . '</div><div class="cal__grid">' . $cells . '</div></div>'
    . adm_bottom();

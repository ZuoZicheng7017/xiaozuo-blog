<?php
/* 站点更新日志：/updates.html
 *
 * 内容在 content/site-log.md，格式见那个文件的开头几行。
 * 这个页面只负责排：按月份分组、按日期倒序、按类型上色。
 */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';
require_once __DIR__ . '/inc/sitelog.php';

$sum = posts_summary();
$log = sitelog_read();
$n = count($log);
$last = $log[0]['date'] ?? '';
$first = $n ? $log[$n - 1]['date'] : '';

$rows = '';
$month = '';
foreach ($log as $e) {
    $m = substr($e['date'], 0, 7);
    if ($m !== $month) {
        $rows .= '
        <p class="log__m">' . e(sitelog_month($e['date'])) . '</p>';
        $month = $m;
    }

    $items = '';
    foreach ($e['items'] as $it) {
        $items .= '<li>' . e($it) . '</li>';
    }

    $rows .= '
        <article class="log__i" id="log-' . e($e['date']) . '">
          <time datetime="' . e($e['date']) . '">' . e(sitelog_day($e['date'])) . '</time>
          <span class="log__dot" aria-hidden="true"></span>
          <div class="log__b">
            <h3>' . e($e['title'])
        . ($e['kind'] !== ''
            ? '<span class="log__k ' . sitelog_kc($e['kind']) . '">' . e($e['kind']) . '</span>'
            : '')
        . '</h3>'
        . ($items !== '' ? '
            <ul class="log__ul">' . $items . '
            </ul>' : '') . '
          </div>
        </article>';
}

$intro = $n
    ? '文章记内容，这里记站本身。从 ' . e(str_replace('-', '.', $first)) . ' 到现在记了 '
        . $n . ' 条，最近一次在 ' . e(str_replace('-', '.', $last)) . '。'
    : '还没有记录。';

echo head(
    '站点更新日志 - ' . e(SITE_NAME),
    '文章之外，站自己也在改。这里记每一次上线的改动：改了什么、为什么改、改完快了多少。',
    '',
    'website',
    ['@context' => 'https://schema.org', '@type' => 'CollectionPage',
     'name' => '站点更新日志', 'url' => DOMAIN . '/updates.html'],
    'updates.html'
)
    . topbar('', 'log') . aside('', 'log', $sum) . drawer('', 'log', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <header class="phead">
        <h1>这个站也在改</h1>
        <p class="phead__d">' . $intro . '技术细节不搬上来，只写看得见的部分。</p>
      </header>

      <section class="log rv">' . ($rows !== '' ? $rows : '
        <p class="log__empty">还没有记录。</p>') . '
      </section>

      <p class="pageend"><span>只记看得见的改动，从新到旧</span>
        <a href="index.html">回首页' . icon('arrow', 12) . '</a></p>
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box() . footer('', $sum) . scripts('', $sum);

<?php
/* 碎碎念页：/notes.html —— 短动态全量时间线 */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';

$sum = posts_summary();
$notes = notes_all();
$n = count($notes);

$rows = '';
foreach ($notes as $x) {
    $rows .= '<li class="npage__i"><time datetime="' . e($x['date']) . '">'
        . e(d_cn($x['date'])) . '</time><p>' . e($x['text']) . '</p></li>';
}
if ($rows === '') {
    $rows = '<li class="npage__i"><p>还没有写。</p></li>';
}

echo head(
    '碎碎念 - ' . e(SITE_NAME),
    '短到不值得写成文章的折腾记录，按日期倒着排，一共 ' . $n . ' 条。',
    '',
    'website',
    null,
    'notes.html'
)
    . topbar('', 'notes', $sum) . aside('', 'notes', $sum) . drawer('', 'notes', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <header class="phead">
        <h1>碎碎念</h1>
        <p class="phead__d">短到不值得单独写一篇的，就放这儿。按日期倒着排，一共 ' . $n . ' 条。</p>
      </header>
      <section class="npage rv">
        <ol class="npage__l">
' . $rows . '
        </ol>
      </section>
      <p class="pageend"><span>想到就折腾，折腾完就记</span>
        <a href="index.html">回首页' . icon('arrow', 12) . '</a></p>
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box() . footer('', $sum) . scripts('', $sum);

<?php
/* 友链页：/links.html，只读 data/links.json，由后台 /zuocheng/links.php 维护 */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';
require_once __DIR__ . '/inc/links.php';

$sum = posts_summary();
$items = links_read();

$cards = '';
foreach ($items as $x) {
    $name = (string) $x['name'];
    $url  = (string) $x['url'];
    $desc = trim((string) ($x['desc'] ?? ''));
    $initial = mb_substr($name, 0, 1);
    $cards .= '<a class="lkcard" href="' . e($url) . '" target="_blank" rel="noopener noreferrer">'
        . '<span class="lkcard__mark" aria-hidden="true">' . e($initial) . '</span>'
        . '<span class="lkcard__tx"><b>' . e($name) . '</b>'
        . '<em>' . e($desc !== '' ? $desc : $url) . '</em></span>'
        . icon('arrow', 13) . '</a>';
}
if ($cards === '') {
    $cards = '<p class="lkempty">还没有收录友链。想交换的话，去<a href="guestbook.html">留言板</a>留个地址。</p>';
}

echo head(
    '友链 - ' . e(SITE_NAME),
    '小左爱装机的友情链接。',
    '',
    'website',
    null,
    'links.html'
)
    . topbar('', 'links') . aside('', 'links', $sum) . drawer('', 'links', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <section class="about-card rv">
        <span class="about__eyebrow">' . icon('link', 12) . 'LINKS</span>
        <h1>友链<em>与同路人</em>。</h1>
        <p>收一些自己会常翻的站点：写得实在、步骤能照做、不堆广告。互相挂链接不是交换流量，是给读者多留一条能走的路。</p>
        <div class="lkgrid">' . $cards . '</div>
        <p class="lkfoot">想互加友链，在<a href="guestbook.html">留言板</a>留站名、地址和一句话介绍就行。</p>
      </section>
    </div>
' . rail_index('', $sum) . '
  </div>
</main>
' . search_box() . footer('', $sum) . scripts('', $sum);

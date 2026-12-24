<?php
/* 404 页：用根绝对路径，因为它可能在任意层级被触发（/posts/xxx.html 之类） */

declare(strict_types=1);

require_once __DIR__ . '/tpl.php';

function not_found(array $sum): void
{
    http_response_code(404);
    $p = '/';

    $tips = '';
    foreach (array_slice($sum['posts'], 0, 3) as $x) {
        $tips .= '<li><a href="' . post_url($x['slug'], $p) . '"><time>' . d_short($x['date'])
            . '</time><span>' . e($x['title']) . '</span>' . icon('arrow', 12) . '</a></li>';
    }

    echo head(
        '页面不存在 - ' . e(SITE_NAME),
        '这个地址没有对应的页面，附几个入口。',
        $p,
        'website',
        null,
        null,
        true
    )
        . topbar($p, '')
        . aside($p, '', $sum)
        . drawer($p, '', $sum)
        . '<main class="main" id="main">
  <div class="shell">
    <div class="content">
      <section class="nf rv">
        <span class="nf__n" aria-hidden="true">404</span>
        <h1>这个地址没有页面</h1>
        <p>链接可能写错了一个字，也可能是这篇已经被我删掉。下面几个入口能带你回去。</p>
        <div class="nf__acts">
          <a class="nf__go" href="' . $p . 'index.html">' . icon('arrow', 13) . '回首页</a>
          <a class="nf__sub" href="' . $p . 'archive.html">按时间翻</a>
          <a class="nf__sub" href="' . $p . 'categories.html">按主题找</a>
        </div>
        <div class="catblk__h nf__h"><h2>最近写的</h2><span>RECENT</span><b>' . $sum['total'] . ' 篇</b></div>
        <ul class="clist">' . $tips . '
        </ul>
      </section>
    </div>
' . rail_index($p, $sum) . '
  </div>
</main>
' . search_box($p) . footer($p, $sum) . scripts($p, $sum);
}

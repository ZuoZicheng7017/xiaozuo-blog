<?php
/* 404 页：用根绝对路径，因为它可能在任意层级被触发（/posts/xxx.html 之类） */

declare(strict_types=1);

require_once __DIR__ . '/tpl.php';

function not_found(array $sum): void
{
    http_response_code(404);
    $p = '/';

    // 按失败路径里的词给候选：/posts/win11-activate.html 之类能命中标题、标签或网址名
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $path = parse_url($uri, PHP_URL_PATH);
    $raw = rawurldecode(basename((string) ($path === false ? '' : $path)));
    $key = mb_strtolower((string) preg_replace('/\.html?$/i', '', $raw));
    $words = array_values(array_filter(
        preg_split('/[-_.\s]+/u', $key) ?: [],
        static fn($w) => mb_strlen($w) >= 2
    ));
    $scored = [];
    foreach ($sum['posts'] as $x) {
        $hay = mb_strtolower($x['slug'] . ' ' . $x['title'] . ' '
            . implode(' ', $x['tags']) . ' ' . (string) ($x['lead'] ?? ''));
        $score = 0;
        if ($key !== '' && mb_strpos($hay, $key) !== false) {
            $score += 10;
        }
        foreach ($words as $w) {
            if (mb_strpos($hay, $w) !== false) {
                $score += 3;
            }
        }
        if ($score > 0) {
            $scored[] = [$score, $x];
        }
    }
    usort($scored, static fn($a, $b) => $b[0] <=> $a[0]);
    $rec = array_slice(array_map(static fn($x) => $x[1], $scored), 0, 5);
    $tips_posts = $rec ?: array_slice($sum['posts'], 0, 3);
    $tips_h = $rec ? '你可能想找' : '最近写的';

    $tips = '';
    foreach ($tips_posts as $x) {
        $tips .= '<li><a href="' . post_url($x['slug'], $p) . '"><time>' . d_short($x['date'])
            . '</time><span>' . e($x['title']) . '</span>' . icon('arrow', 12) . '</a></li>';
    }
    $search_hint = $key !== '' && mb_strlen($key) >= 2
        ? '<a class="nf__sub" href="' . $p . 'search.html?q=' . rawurlencode($key) . '">搜「'
            . e(mb_substr($key, 0, 20)) . '」</a>'
        : '';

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
          ' . $search_hint . '
        </div>
        <div class="catblk__h nf__h"><h2>' . $tips_h . '</h2><span>' . ($rec ? 'MATCH' : 'RECENT') . '</span><b>' . $sum['total'] . ' 篇</b></div>
        <ul class="clist">' . $tips . '
        </ul>
      </section>
    </div>
' . rail_index($p, $sum) . '
  </div>
</main>
' . search_box($p) . footer($p, $sum) . scripts($p, $sum);
}

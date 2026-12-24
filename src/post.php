<?php
/* 文章页：/posts/<slug>.html */

declare(strict_types=1);

require_once __DIR__ . '/inc/tpl.php';
require_once __DIR__ . '/inc/stats.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/redirects.php';
require_once __DIR__ . '/inc/og.php';

$sum = posts_summary();
$slug = (string)($_GET['slug'] ?? '');
$post = post_get($slug);

// 地址改过名：旧链接 301 到新地址，不让外链和搜索结果变死链
if ($post === null) {
    $to = rd_get($slug);
    if ($to !== null && post_get($to) !== null) {
        // DOMAIN 还是占位符时别拿它拼跳转地址，否则会把人送到 example.com
        $base = str_contains(DOMAIN, 'example.com') ? '' : DOMAIN;
        header('Location: ' . $base . '/posts/' . rawurlencode($to) . '.html', true, 301);
        exit;
    }
}

if ($post === null || (($post['draft'] || $post['future']) && !auth_logged())) {
    require_once __DIR__ . '/inc/notfound.php';
    not_found($sum);
    exit;
}

$is_draft = $post['draft'];
$st = $is_draft ? stats_of($slug) : stats_view_once($slug);

// 上一篇 / 下一篇按发布时间走
$pub = $sum['posts'];
$idx = -1;
foreach ($pub as $i => $x) {
    if ($x['slug'] === $slug) {
        $idx = $i;
        break;
    }
}
$newer = $idx > 0 ? $pub[$idx - 1] : null;
$older = ($idx >= 0 && $idx + 1 < count($pub)) ? $pub[$idx + 1] : null;

$p = '../';

// ---------------------------------------------------------------- 目录
$rows = [];
$n2 = 0;
foreach ($post['heads'] as [$hid, $txt, $lv]) {
    if ($lv === 2) {
        $n2++;
        $rows[] = '<a class="toc__h" href="#' . e($hid) . '"><i>' . sprintf('%02d', $n2)
            . '</i><span>' . e($txt) . '</span></a>';
    } else {
        $rows[] = '<a class="toc__s" href="#' . e($hid) . '"><i></i><span>' . e($txt) . '</span></a>';
    }
}
$toc = implode("\n          ", $rows);

$toc_card = $post['heads'] ? '
      <div class="rcard rcard--toc">
        <p class="rcard__h">' . icon('grid', 14) . '目录<span class="rcard__sub">' . $n2 . ' 节</span></p>
        <nav class="toc" aria-label="本文目录">' . $toc . '</nav>
      </div>' : '';

$toc_m = $post['heads'] ? '
        <details class="tocm">
          <summary>' . icon('grid', 13) . '本文目录<span>' . $n2 . ' 节</span></summary>
          <nav class="toc toc--m" aria-label="本文目录">' . $toc . '</nav>
        </details>' : '';

$tags = '';
foreach ($post['tags'] as $t) {
    $tags .= '<a href="../tags.html#' . rawurlencode(tag_id($t)) . '">' . e($t) . '</a>';
}

if ($sum['total'] > 1) {
    $more = '          <button class="rand" type="button" data-random>
            <span class="rand__ic">' . icon('shuffle', 15) . '</span>
            <span class="rand__tx">换一篇<em>随机读点别的</em></span>
          </button>';
} else {
    $more = '          <a class="rand" href="../index.html">
            <span class="rand__ic">' . icon('home', 15) . '</span>
            <span class="rand__tx">回首页<em>站里目前只有这一篇</em></span>
          </a>';
}

$pn = function (?array $q, string $label) {
    if (!$q) {
        return '<div><span>' . $label . '</span><span>已经到头了</span></div>';
    }
    return '<a href="' . e($q['slug']) . '.html"><span>' . $label . '</span><span>'
        . e($q['title']) . '</span></a>';
};

if ($sum['total'] === 1) {
    $flip = '<nav class="pn pn--solo" aria-label="翻页">'
        . '<p class="pn__solo">站里目前只有这一篇。以后写的会按时间排在这里。</p></nav>';
} else {
    $flip = '<nav class="pn" aria-label="翻页">' . $pn($older, '上一篇') . $pn($newer, '下一篇') . '</nav>';
}

// 系列：同名 series 的文章按 series_no（没写就按发布时间）串成一条阅读路径
$series_html = '';
$series_name = (string) ($post['series'] ?? '');
if ($series_name !== '') {
    $sib = array_filter($sum['posts'], function ($x) use ($series_name) {
        return ($x['series'] ?? '') === $series_name;
    });
    if (count($sib) > 1) {
        // 有 series_no 就按号排（想让先读的那篇排前面），都没写就按发布时间老→新
        usort($sib, function ($a, $b) {
            $na = (int) ($a['series_no'] ?? 0);
            $nb = (int) ($b['series_no'] ?? 0);
            if ($na && $nb && $na !== $nb) {
                return $na <=> $nb;
            }
            return ((int) ($a['at'] ?? 0)) <=> ((int) ($b['at'] ?? 0));
        });
        $n = count($sib);
        $pos = 0;
        $items = '';
        foreach ($sib as $i => $x) {
            $on = $x['slug'] === $slug;
            if ($on) {
                $pos = $i + 1;
            }
            $items .= '<li' . ($on ? ' class="is-on"' : '') . '><a href="' . e($x['slug']) . '.html"'
                . ($on ? ' aria-current="page"' : '') . '><i>' . ($i + 1) . '</i>'
                . '<span>' . e($x['title']) . '</span></a></li>';
        }
        $series_html = '
      <nav class="series" aria-label="本系列：' . e($series_name) . '">
        <p class="series__h">' . icon('stack', 13) . '系列 · ' . e($series_name)
            . '<b>第 ' . $pos . ' / ' . $n . ' 篇</b></p>
        <ol class="series__list">' . $items . '</ol>
      </nav>';
    }
}

// 相关文章：标签重合的排前面。凑不满三篇就少放几张，不硬凑。
$rel_html = '';
$rel_list = posts_related($post);
if ($rel_list) {
    $rel_items = '';
    foreach ($rel_list as $r) {
        $rel_items .= '<a class="rel__i" href="' . e($r['slug']) . '.html">
          <span class="rel__pic">' . cover_img($r['slug'], '../', '(max-width: 760px) 92vw, 300px',
            ' width="400" height="225" loading="lazy"') . '
            <span class="rel__go" aria-hidden="true">读这篇' . icon('arrow', 12) . '</span>
          </span>
          <span class="rel__body">' . chip($r['cat']) . '<strong>' . e($r['title']) . '</strong>
            <span class="rel__meta"><em>' . d_short($r['date']) . ' · ' . e($r['read']) . ' 分钟</em><i class="rel__arr" aria-hidden="true">' . icon('arrow', 13) . '</i></span>
          </span>
        </a>';
    }
    $rel_html = '
      <section class="rel" aria-label="相关文章">
        <h2 class="rel__h">接着看</h2>
        <div class="rel__list" data-stagger>' . $rel_items . '</div>
      </section>';
}

// 改过的文章才标「改于」：后台保存时写进文件头的 updated，比发布日晚才显示
$upd = (string)($post['updated'] ?? '');
$upd_html = '';
if ($upd !== '' && $upd !== $post['date'] && strtotime($upd) !== false) {
    $upd_txt = substr($upd, 0, 4) === substr($post['date'], 0, 4) ? d_short($upd) : $upd;
    $upd_html = '
          <span class="article__upd">改于 <time datetime="' . e($upd) . '" title="'
        . e(d_cn($upd)) . '">' . e($upd_txt) . '</time></span>';
}

$ld_post = [[
    '@context' => 'https://schema.org',
    '@type' => 'BlogPosting',
    'headline' => $post['title'],
    'description' => preg_replace('/<[^>]+>/u', '', $post['lead']),
    'datePublished' => $post['date'],
    'dateModified' => $upd !== '' ? $upd : $post['date'],
    'inLanguage' => 'zh-CN',
    'articleSection' => $post['cat'],
    'image' => DOMAIN . '/' . cover_url($post['slug'], false),
    'author' => ['@type' => 'Person', 'name' => SITE_NAME],
    'mainEntityOfPage' => DOMAIN . '/posts/' . $post['slug'] . '.html',
]];
// 面包屑结构化数据：首页 > 分类 > 本文，搜索引擎结果里能带出层级路径
$ld_post[] = [
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => '首页', 'item' => DOMAIN . '/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => $post['cat'],
         'item' => DOMAIN . '/categories.html#' . rawurlencode($post['cat'])],
        ['@type' => 'ListItem', 'position' => 3, 'name' => $post['title'],
         'item' => DOMAIN . '/posts/' . $post['slug'] . '.html'],
    ],
];

$draftbar = '';
if ($post['draft']) {
    $draftbar = '
      <div class="draftbar">' . icon('pen', 13) . '草稿预览 · 只有登录后能看到 ·
        <a href="../zuocheng/edit.php?slug=' . rawurlencode($slug) . '">继续编辑</a>
        <a href="../zuocheng/">回后台</a></div>';
} elseif (!empty($post['future'])) {
    $draftbar = '
      <div class="draftbar">' . icon('clock', 13) . '定时发布预览 · 约在 '
        . date('Y-m-d H:i', (int) $post['pub_at']) . ' 公开，现在只有登录后能看到 ·
        <a href="../zuocheng/edit.php?slug=' . rawurlencode($slug) . '">改时间</a>
        <a href="../zuocheng/">回后台</a></div>';
}

// 分享卡：第一次访问这页时现画一张，之后命中文件；没有 GD 就回退通用图
og_ensure($post['slug'], $post['title'], $post['cat'], $post['date'], $post['read']);
$og_img = is_file(og_path($post['slug'])) ? '/assets/og/' . $post['slug'] . '.png' : null;
$post_url = DOMAIN . '/posts/' . $slug . '.html';
$cite = '《' . $post['title'] . '》— ' . SITE_NAME . '，' . $post['date'] . '，' . $post_url;

echo head(
    e($post['title'] . ' - ' . SITE_NAME),
    e(preg_replace('/<[^>]+>/u', '', $post['lead'])),
    $p,
    'article',
    $ld_post,
    'posts/' . $post['slug'] . '.html',
    false,
    $og_img,
    ['published_at' => $post['at'], 'modified_at' => strtotime($upd !== '' ? $upd : $post['date']) ?: $post['at']]
)
    . topbar($p, 'home')
    . '<div class="readbar" aria-hidden="true"><span>0%</span></div>'
    . aside($p, 'home', $sum) . drawer($p, 'home', $sum)
    . '<main class="main" id="main">
  <div class="shell">
    <div class="content">' . $draftbar . '
      <nav class="crumb" aria-label="位置">
        <a href="../index.html">' . icon('home', 13) . '首页</a><i class="crumb__sep" aria-hidden="true"></i><a href="../categories.html#' . rawurlencode($post['cat']) . '">'
    . e($post['cat']) . '</a><i class="crumb__sep" aria-hidden="true"></i><span class="crumb__cur">' . e($post['title']) . '</span>
      </nav>' . $series_html . '

      <article class="article">
        <div class="article__hero">' . cover_img($post['slug'], '../',
            '(max-width: 900px) 96vw, 780px',
            ' width="1200" height="675" fetchpriority="high" decoding="async"') . '
          <span class="article__veil" aria-hidden="true"></span>
          <span class="article__heroin">' . chip($post['cat']) . '
            <h1 class="article__t">' . title_html($post['title']) . '</h1>
          </span>
        </div>
        <p class="article__lead">' . plain($post['lead']) . '</p>
        <div class="article__meta">
          <span>' . icon('user', 12) . SITE_NAME . '</span>
          <span>' . icon('clock', 12) . '<time datetime="' . e($post['date']) . '">'
    . d_cn($post['date']) . '</time></span>' . $upd_html . '
          <span>' . icon('book', 12) . e($post['read']) . ' 分钟读完</span>
          <span>' . icon('pen', 12) . number_format($post['words'] / 1000, 1) . 'k 字</span>
          <span>' . icon('eye', 12) . '<b data-views>' . $st['v'] . '</b> 阅读</span>
          <button class="likebtn" type="button" data-like="' . e($post['slug']) . '" aria-pressed="false" aria-label="点赞">'
    . icon('heart', 12) . '<b data-likes>' . $st['l'] . '</b></button>
          <button class="metabtn" type="button" data-copy-link title="复制这篇的地址">'
    . icon('link', 12) . '<span>复制链接</span></button>
          <span class="fsz" role="group" aria-label="正文字号">
            <button type="button" data-fsz="s" aria-label="小字号" title="小一点">A−</button>
            <button type="button" data-fsz="m" aria-label="标准字号" title="恢复标准" aria-pressed="true">A</button>
            <button type="button" data-fsz="l" aria-label="大字号" title="大一点">A+</button>
          </span>
        </div>
' . $toc_m . '
        <div class="prose">
' . $post['body'] . '
        </div>

        <div class="afoot">
          <div class="afoot__tags">' . $tags . '
            <button type="button" class="afoot__md afoot__later" data-later-toggle="' . e($post['slug']) . '"'
    . ' data-later-title="' . e($post['title']) . '"'
    . ' data-later-url="' . e($post_url) . '"'
    . ' aria-pressed="false" title="收藏到本机浏览器的稍后读清单">'
    . icon('bookmark', 12) . '<span>稍后读</span></button>
            <a class="afoot__md" href="../md/' . e($post['slug']) . '.md" download title="下载这篇的 Markdown 源文件">'
    . icon('pen', 12) . 'MD 源文</a>'
    . (auth_logged() ? '<a class="afoot__md" href="../zuocheng/edit.php?slug=' . rawurlencode($post['slug']) . '">'
        . icon('pen', 12) . '编辑这篇</a>' : '') . '
          </div>
        ' . $flip . '
        </div>
        <div class="pulse" data-fb data-slug="' . e($slug) . '">
          <p class="pulse__q" data-fb-q>这篇对你有用吗？</p>
          <div class="pulse__bs">
            <button type="button" data-fb-vote="u" aria-pressed="false" aria-label="这篇有用">'
            . icon('heart', 13) . '有用 <b data-fb-u>' . $st['u'] . '</b></button>
            <button type="button" data-fb-vote="n" aria-pressed="false" aria-label="这篇没用">'
            . icon('arrow', 13) . '没用 <b data-fb-n>' . $st['n'] . '</b></button>
          </div>
          <p class="pulse__tip">只记一个总数，不记你是谁</p>
        </div>
        <div class="sharebox" data-share>
          <div class="sharebox__qr" data-share-qr>
            <a class="sharebox__url" href="' . e(DOMAIN . '/posts/' . $slug . '.html') . '">'
            . e(DOMAIN . '/posts/' . $slug . '.html') . '</a>
          </div>
          <div class="sharebox__tx">
            <p class="sharebox__k">分享这篇 · SHARE</p>
            <h3 class="sharebox__t">' . e($post['title']) . '</h3>
            <p class="sharebox__d">' . e(plain($post['lead'])) . '</p>
            <div class="sharebox__act">
              <button type="button" data-copy-link title="复制这篇的地址">'
            . icon('link', 12) . '<span>复制链接</span></button>
              <span class="sharebox__hint">扫码在手机上打开</span>
            </div>
          </div>
        </div>
        <div class="ccbox">
          <p class="ccbox__h">版权与引用 · CITE</p>
          <p class="ccbox__t">本文由 <b>' . e(SITE_NAME) . '</b> 发表于 ' . e($post['date']) . '，转载请注明出处。</p>
          <p class="ccbox__cite">' . e($cite) . '</p>
          <button type="button" class="ccbox__cp" data-copy-text="' . e($cite) . '">'
    . icon('link', 12) . '<span>复制引用</span></button>
        </div>
      </article>
' . $rel_html . '

      <section class="cmt" id="comments" data-cmt data-slug="' . e($post['slug']) . '" data-api="../comments/api.php" data-avatar="../assets/avatar.jpg" data-avdir="../assets/avatars/">
        <div class="cmt__h">
          <h2>评论</h2>
          <span class="cmt__n" data-cmt-count>—</span>
          <em class="cmt__tip">说点什么，或者只是路过</em>
        </div>

        <form class="cmt__form" data-cmt-form novalidate>
          <p class="cmt__replying" data-cmt-reply hidden>
            <span>正在回复 <b data-cmt-reply-name></b></span>
            <button class="cmt__repx" type="button" data-cmt-reply-x>取消</button>
          </p>
          <div class="cmt__row">
            <label class="cmt__field">
              <span>昵称</span>
              <input type="text" name="name" maxlength="24" autocomplete="nickname"
                     placeholder="怎么称呼你" required>
            </label>
            <span class="cmt__hp" aria-hidden="true">
              <input type="text" name="hp" tabindex="-1" autocomplete="off">
            </span>
          </div>
          <label class="cmt__field cmt__field--body">
            <span>内容</span>
            <textarea name="body" rows="4" maxlength="800" required
                      placeholder="写得挺清楚。不过第三节那个判断，如果文档比屏幕矮会怎样？"></textarea>
          </label>
          <div class="cmt__tools">
            <button class="cmt__emo" type="button" data-cmt-emo aria-expanded="false" aria-label="插入表情">表情</button>
            <div class="cmt__emop" data-cmt-emop hidden>
              <button type="button" data-em="😀" aria-label="开心">😀</button>
              <button type="button" data-em="😄" aria-label="大笑">😄</button>
              <button type="button" data-em="😂" aria-label="笑哭">😂</button>
              <button type="button" data-em="😍" aria-label="喜欢">😍</button>
              <button type="button" data-em="🤔" aria-label="思考">🤔</button>
              <button type="button" data-em="😅" aria-label="尴尬">😅</button>
              <button type="button" data-em="👍" aria-label="点赞">👍</button>
              <button type="button" data-em="👏" aria-label="鼓掌">👏</button>
              <button type="button" data-em="🙏" aria-label="感谢">🙏</button>
              <button type="button" data-em="❤️" aria-label="喜欢">❤️</button>
              <button type="button" data-em="🎉" aria-label="庆祝">🎉</button>
              <button type="button" data-em="🚀" aria-label="很棒">🚀</button>
              <button type="button" data-em="💡" aria-label="灵感">💡</button>
              <button type="button" data-em="🔧" aria-label="动手">🔧</button>
              <button type="button" data-em="✅" aria-label="搞定">✅</button>
            </div>
          </div>
          <div class="cmt__act">
            <span class="cmt__cnt" data-cmt-cnt>0 / 800</span>
            <button class="cmt__send" type="submit" data-cmt-send>发表评论</button>
          </div>
          <p class="cmt__msg" data-cmt-msg role="status" aria-live="polite"></p>
        </form>

        <ol class="cmt__list" data-cmt-list></ol>
        <p class="cmt__empty" data-cmt-empty>还没有评论。第一条可以是你的。</p>
        <button class="cmt__more" type="button" data-cmt-more hidden>加载更多评论</button>
        <p class="cmt__note">昵称旁会显示评论时用的浏览器和大致所在地（按 IP 判断，国内只到省）。完整地址不公开显示，不做行为追踪，也不设 cookie。</p>
      </section>
    </div>

    <aside class="rail">' . $toc_card . '
      <div class="rcard">
        <p class="rcard__h">' . icon('tag', 14) . '标签</p>
        <div class="tags">' . $tags . '</div>
      </div>
      <div class="rcard rcard--do">
' . $more . '
      </div>
    </aside>
  </div>
</main>
' . search_box($p) . footer($p, $sum)
    . scripts($p, $sum, ['__LIKE_API' => $p . 'api/stat.php'], true);

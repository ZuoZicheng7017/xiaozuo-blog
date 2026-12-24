<?php
/* 页面模板：从原来生成静态页的那套模板逐块搬过来，标记结构保持不变，
   所以 assets/style.css 一行都不用改。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/posts.php';
require_once __DIR__ . '/cover.php';
require_once __DIR__ . '/notes.php';

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function plain($s): string
{
    return e(preg_replace('/<[^>]+>/u', '', (string)$s) ?? '');
}

const ICONS = [
    'home'   => '<path d="M3 10.4 12 3.3l9 7.1"/><path d="M5.5 9.4V20h13V9.4"/><path d="M9.8 20v-5.6h4.4V20"/>',
    'grid'   => '<rect x="3.2" y="3.2" width="7.2" height="7.2" rx="1.6"/><rect x="13.6" y="3.2" width="7.2" height="7.2" rx="1.6"/><rect x="3.2" y="13.6" width="7.2" height="7.2" rx="1.6"/><rect x="13.6" y="13.6" width="7.2" height="7.2" rx="1.6"/>',
    'arch'   => '<rect x="3" y="4.4" width="18" height="4" rx="1.2"/><path d="M5 8.4V19a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8.4"/><path d="M10 12.4h4"/>',
    'user'   => '<circle cx="12" cy="8" r="3.5"/><path d="M4.9 20.2c.9-3.5 3.7-5.5 7.1-5.5s6.2 2 7.1 5.5"/>',
    'search' => '<circle cx="10.8" cy="10.8" r="6.6"/><path d="m16 16 4.4 4.4"/>',
    'sun'    => '<circle cx="12" cy="12" r="4"/><path d="M12 2.8v2M12 19.2v2M2.8 12h2M19.2 12h2M5.2 5.2l1.4 1.4M17.4 17.4l1.4 1.4M18.8 5.2l-1.4 1.4M6.6 17.4l-1.4 1.4"/>',
    'moon'   => '<path d="M20 14.4A8.4 8.4 0 1 1 9.6 4 6.8 6.8 0 0 0 20 14.4Z"/>',
    'menu'   => '<path d="M3.6 6.6h16.8M3.6 12h16.8M3.6 17.4h16.8"/>',
    'x'      => '<path d="M6 6l12 12M18 6 6 18"/>',
    'up'     => '<path d="M12 19.4V5M5.6 11.4 12 5l6.4 6.4"/>',
    'clock'  => '<circle cx="12" cy="12" r="8.6"/><path d="M12 7.4V12l3 1.8"/>',
    'tag'    => '<path d="M11.6 3.6H20v8.4l-8.6 8.6-8.4-8.4z"/><circle cx="16.4" cy="7.6" r="1.3"/>',
    'fire'   => '<path d="M12 21c3.6 0 6.2-2.4 6.2-5.6 0-4.6-4.8-6-4.2-11.4-2.4 1.2-4.6 4-4.6 6.6 0 1.4.5 2.4 1.2 3.2-1.6-.2-2.6-1.4-3-2.6-.8 1.2-1.4 2.8-1.4 4.4C6.2 18.8 8.6 21 12 21Z"/>',
    'shuffle' => '<path d="M3.6 6.6h3.2l9.6 10.8h3.2"/><path d="M3.6 17.4h3.2l9.6-10.8h3.2"/><path d="m17.4 4.4 2.4 2.2-2.4 2.2M17.4 15.2l2.4 2.2-2.4 2.2"/>',
    'award'  => '<circle cx="12" cy="9.2" r="5.2"/><path d="m8.6 13.6-1.2 6.8 4.6-2.4 4.6 2.4-1.2-6.8"/>',
    'folder' => '<path d="M3.4 7.4a1.6 1.6 0 0 1 1.6-1.6h4l1.8 2.2h7.2a1.6 1.6 0 0 1 1.6 1.6v8.4a1.6 1.6 0 0 1-1.6 1.6H5a1.6 1.6 0 0 1-1.6-1.6z"/>',
    'pen'    => '<path d="m15.6 4.6 3.8 3.8-9.8 9.8-4.4.6.6-4.4z"/><path d="m13.8 6.4 3.8 3.8"/>',
    'arrow'  => '<path d="M4.5 12h14"/><path d="m13 6.4 5.6 5.6L13 17.6"/>',
    'book'   => '<path d="M4 5.2a1.6 1.6 0 0 1 1.6-1.6H12v16.8H5.6A1.6 1.6 0 0 1 4 18.8z"/><path d="M12 3.6h6.4A1.6 1.6 0 0 1 20 5.2v13.6a1.6 1.6 0 0 1-1.6 1.6H12"/>',
    'spark'  => '<path d="M12 3.2l1.9 5.2 5.2 1.9-5.2 1.9L12 17.4l-1.9-5.2L4.9 10.3l5.2-1.9z"/>',
    'eye'    => '<path d="M2.6 12S6 5.8 12 5.8 21.4 12 21.4 12 18 18.2 12 18.2 2.6 12 2.6 12Z"/><circle cx="12" cy="12" r="2.8"/>',
    'bolt'   => '<path d="M13.4 2.8 5.6 13.6h5.2l-1.2 7.6 7.8-10.8h-5.2z"/>',
    'stack'  => '<path d="m12 3.2 8.4 4.2L12 11.6 3.6 7.4z"/><path d="m3.6 12 8.4 4.2 8.4-4.2"/><path d="m3.6 16.6 8.4 4.2 8.4-4.2"/>',
    'heart'  => '<path d="M12 20.3s-7.6-4.7-7.6-9.6A3.9 3.9 0 0 1 12 8.2a3.9 3.9 0 0 1 7.6 2.5c0 4.9-7.6 9.6-7.6 9.6Z"/>',
    'plus'   => '<circle cx="12" cy="12" r="8.6"/><path d="M12 8.2v7.6M8.2 12h7.6"/>',
    'link'   => '<path d="M10.2 13.8a3.8 3.8 0 0 0 5.4 0l3-3a3.8 3.8 0 0 0-5.4-5.4L11.8 6.8"/><path d="M13.8 10.2a3.8 3.8 0 0 0-5.4 0l-3 3a3.8 3.8 0 0 0 5.4 5.4l1.4-1.4"/>',
    'img'    => '<rect x="3.4" y="4.6" width="17.2" height="14.8" rx="2"/><circle cx="8.6" cy="9.8" r="1.7"/><path d="m4 17.6 4.6-4.6 3.2 3.2 3.2-3.2 4.8 4.8"/>',
    'bookmark' => '<path d="M6.4 4h11.2a1 1 0 0 1 1 1v15.2L12 16l-6.6 4.2V5a1 1 0 0 1 1-1Z"/>',
];

function icon(string $n, int $sz = 16, string $cls = ''): string
{
    $c = $cls !== '' ? ' class="' . $cls . '"' : '';
    return '<svg' . $c . ' viewBox="0 0 24 24" width="' . $sz . '" height="' . $sz
        . '" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"'
        . ' stroke-linejoin="round" aria-hidden="true">' . (ICONS[$n] ?? '') . '</svg>';
}

function avatar(string $p): string
{
    // 头像显示 64px，原图 420×420 有 29KB。缩过的那张在就用它，不在退回原图
    $f = is_file(SITE_ROOT . '/assets/avatar-160.webp') ? 'avatar-160.webp' : 'avatar.jpg';
    return '<img class="aside__img" src="' . $p . 'assets/' . $f . '" alt=""'
        . ' width="64" height="64" decoding="async">';
}

function mark(int $sz = 30): string
{
    return '<svg viewBox="0 0 24 24" width="' . $sz . '" height="' . $sz . '" fill="currentColor"'
        . ' fill-rule="evenodd" aria-hidden="true">'
        . '<path d="M2.6 11.35A2.3 2.3 0 0 1 4.9 9.05H8.2V7.1a1.15 1.15 0 0 1 '
        . '1.15-1.15h5.3a1.15 1.15 0 0 1 1.15 1.15v1.95h3.3a2.3 2.3 0 0 1 2.3 2.3v7.3a2.3 '
        . '2.3 0 0 1-2.3 2.3H4.9a2.3 2.3 0 0 1-2.3-2.3Z'
        . 'M12 9.4a4.6 4.6 0 1 0 0 9.2 4.6 4.6 0 0 0 0-9.2Z"/>'
        . '</svg>';
}

/** 静态资源带内容指纹：文件改过地址就变，浏览器不会拿旧的。
    用修改时间 + 大小代替 md5_file，省掉每次请求读一遍 CSS/JS 的磁盘 IO。 */
function asset(string $p, string $name): string
{
    $f = SITE_ROOT . '/assets/' . $name;
    if (is_file($f)) {
        $v = substr((string) (int) @filemtime($f), -6) . '-' . (int) @filesize($f);
    } else {
        $v = '0';
    }
    return $p . 'assets/' . $name . '?v=' . $v;
}

/**
 * 页面内容签名：给前台动态页生成准确的 ETag。
 *
 * 以前为了避免「删了刷新又有了」，所有动态页都强制 no-cache 并抹掉 ETag，
 * 代价是每次点开页面都要完整重传一遍 HTML —— 在境外共享主机上，这一步
 * 往往比 PHP 渲染本身慢得多。现在改由站点自己按「真正影响 HTML 的文件」
 * 算签名：内容一变签名就变，不会端出旧页；内容没变就回 304，只传几十字节。
 *
 * 故意不把 stats.json 算进来：阅读数每访问一篇就 +1，算进来会让文章页永远
 * 304 不了。阅读数/点赞数本来就是次要信息，前端交互时会自行更新。
 */
function page_etag_sig(): string
{
    $parts = [
        $_SERVER['SCRIPT_NAME'] ?? '',
        $_SERVER['REQUEST_URI'] ?? '',
        posts_sig(),   // 文章、站点日志、碎碎念、隐藏名单，复用 posts6 的签名
        // 定时发布到点后 posts6 缓存最多晚 10 分钟失效，跟它的 TTL 对齐
        (string) intdiv(time(), 600),
        // 只读已有会话，不为了算签名额外启动 session、给访客发 cookie
        (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['ok'])) ? 'login' : 'guest',
    ];
    $files = array_merge(
        [
            DATA_DIR . '/links.json',
            DATA_DIR . '/queries.json',
            SITE_ROOT . '/comments/data.json',
            SITE_ROOT . '/assets/style.css',
            SITE_ROOT . '/assets/app.js',
            SITE_ROOT . '/assets/player.js',
            SITE_ROOT . '/assets/fx.js',
            SITE_ROOT . '/assets/qrcode.min.js',
            SITE_ROOT . '/sw.js',
        ],
        glob(SITE_ROOT . '/assets/covers/*') ?: []
    );
    foreach ($files as $f) {
        if (is_file($f)) {
            $parts[] = basename(dirname($f)) . '/' . basename($f) . ':'
                . (int) @filemtime($f) . ':' . (int) @filesize($f);
        }
    }
    sort($parts);
    return md5(implode('|', $parts));
}

function title_html(string $t): string
{
    $parts = preg_split('/(?<=[，：、；。！？])/u', $t, -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts || count($parts) === 1) {
        return e($t);
    }
    $out = '';
    foreach ($parts as $x) {
        $out .= '<span class="nw">' . e($x) . '</span>';
    }
    return $out;
}

function chip(?string $cat): string
{
    $cat = (string)$cat;
    $k = CAT_KEY[$cat] ?? 'c1';
    return '<span class="chip chip--' . $k . '">' . e($cat) . '</span>';
}

function is_on(string $key, string $cur): string
{
    return $key === $cur ? ' class="is-on" aria-current="page"' : '';
}

/**
 * 标签转成锚点 id：中文、字母、数字留着，其余换成短横线。
 * 中文 id 在浏览器里是合法的，也能直接出现在分享链接里。
 */
function tag_id(string $t): string
{
    $s = (string) preg_replace('/[^A-Za-z0-9\x{4e00}-\x{9fa5}]+/u', '-', $t);
    $s = trim($s, '-');
    return 't-' . ($s === '' ? substr(md5($t), 0, 6) : $s);
}

function post_url(string $slug, string $p = ''): string
{
    return $p . 'posts/' . $slug . '.html';
}

// ---------------------------------------------------------------- 公共块
function head(string $title, string $desc, string $p = '', string $ogtype = 'website',
              ?array $ld = null, ?string $path = '', bool $noindex = false,
              ?string $ogimg = null, ?array $ogextra = null): string
{
    // 用自己算的内容签名 ETag 替代共享主机自动挂的验证器：
    // 改文章、删文章、改友链/评论/日志都会让签名变化，不会出现「删了刷新又有了」；
    // 内容没变时直接 304，跨境访问省下整页 HTML 的重传。
    if (!headers_sent()) {
        $etag = '"' . page_etag_sig() . '"';
        $logged = session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['ok']);
        // 登录态页面可能带「编辑这篇」，只允许浏览器自己缓存，不进共享代理
        $cc = ($logged ? 'private' : 'public') . ', max-age=0, must-revalidate';
        $inm = (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
        if ($inm !== '' && str_contains($inm, $etag)) {
            http_response_code(304);
            header('ETag: ' . $etag);
            header('Cache-Control: ' . $cc);
            exit;
        }
        header('ETag: ' . $etag);
        header('Cache-Control: ' . $cc);
        header_remove('Last-Modified');
    }

    $robots = $noindex ? "<meta name=\"robots\" content=\"noindex\">\n" : '';
    // 分享图：文章页传自己的那张（/assets/og/<slug>.png），其余页面用通用图
    $og_image = DOMAIN . ($ogimg ?? '/assets/og.png');
    // 文章页补 OG 的时间标签：date 只有日期，'at' 里有时间戳，输出完整 ISO 8601
    $og_art = '';
    if ($ogtype === 'article' && $ogextra) {
        if (!empty($ogextra['published_at'])) {
            $og_art .= '<meta property="article:published_time" content="'
                . e(gmdate('c', (int) $ogextra['published_at'])) . '">' . "\n";
        }
        if (!empty($ogextra['modified_at'])) {
            $og_art .= '<meta property="article:modified_time" content="'
                . e(gmdate('c', (int) $ogextra['modified_at'])) . '">' . "\n";
        }
    }
    // 订阅地址写在 head 里，浏览器和阅读器会自动发现；搜索页也挂，无害
    $feed = '<link rel="alternate" type="application/rss+xml" title="'
        . SITE_NAME . '" href="' . DOMAIN . '/feed.xml">' . "\n"
        . '<link rel="alternate" type="application/atom+xml" title="'
        . SITE_NAME . ' Atom" href="' . DOMAIN . '/atom.xml">' . "\n"
        . '<link rel="alternate" type="application/json" title="'
        . SITE_NAME . ' JSON Feed" href="' . DOMAIN . '/feed.json">' . "\n";
    $canon = '';
    if ($path !== null) {
        $url = DOMAIN . '/' . $path;
        $canon = '<link rel="canonical" href="' . $url . '">' . "\n"
            . '<meta property="og:url" content="' . $url . '">' . "\n";
    }

    $base = [
        ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => SITE_NAME,
         'description' => SITE_SUB, 'url' => DOMAIN . '/', 'inLanguage' => 'zh-CN',
         // 让搜索引擎在站名旁显示站内搜索框（SearchAction 的目标就是本站搜索页）
         'potentialAction' => [
             '@type' => 'SearchAction',
             'target' => DOMAIN . '/search.html?q={search_term_string}',
             'query-input' => 'required name=search_term_string',
         ]],
        ['@context' => 'https://schema.org', '@type' => 'Person', 'name' => SITE_NAME,
         'url' => DOMAIN . '/about.html', 'image' => DOMAIN . '/assets/avatar.jpg'],
    ];
    $ld_html = '<script type="application/ld+json">'
        . json_encode(array_merge($base, $ld ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "</script>\n";

    $css = asset($p, 'style.css');

    $site_name = SITE_NAME;

    return <<<HTML
<!DOCTYPE html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$title}</title>
{$robots}<meta name="description" content="{$desc}">
<meta name="author" content="{$site_name}">
<meta name="theme-color" content="#1199c4">
{$canon}{$feed}<meta property="og:type" content="{$ogtype}">
<meta property="og:locale" content="zh_CN">
<meta property="og:site_name" content="
HTML
        . SITE_NAME . <<<HTML
">
<meta property="og:title" content="{$title}">
<meta property="og:description" content="{$desc}">
<meta property="og:image" content="{$og_image}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="675">
{$og_art}<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{$title}">
<meta name="twitter:description" content="{$desc}">
<meta name="twitter:image" content="{$og_image}">
<link rel="icon" type="image/svg+xml" href="{$p}favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="{$p}favicon-32.png">
<link rel="apple-touch-icon" href="{$p}apple-touch-icon.png">
<link rel="manifest" href="{$p}site.webmanifest">
<link rel="stylesheet" href="{$css}">
<script>
(function(){
  var t = window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
  var f = "";
  try{ var s=localStorage.getItem("yb-theme"); if(s) t=s; f=localStorage.getItem("xz-fsz")||""; }catch(e){}
  document.documentElement.setAttribute("data-theme",t);
  /* 字号偏好放在这里跟主题一起恢复：等到 JS 加载完再改，正文会先按标准尺寸画一遍再跳一下 */
  if(f==="s"||f==="l") document.documentElement.setAttribute("data-fsz",f);
  document.documentElement.classList.add("js");
})();
</script>
{$ld_html}</head>
<body>
<a class="skip" href="#main">跳到正文</a>
<noscript><p class="nojs">当前浏览器关闭了 JavaScript：正文、目录、文章列表照常可读，搜索、明暗切换、动效不可用。</p></noscript>
HTML;
}

function topbar(string $p = '', string $cur = ''): string
{
    $nav = [['index.html', '首页', 'home'], ['categories.html', '分类', 'cat'],
            ['tags.html', '标签', 'tag'], ['archive.html', '归档', 'arch'],
            ['updates.html', '更新', 'log'], ['links.html', '友链', 'links'],
            ['guestbook.html', '留言', 'guestbook'], ['about.html', '关于', 'about']];
    $links = [];
    foreach ($nav as [$h, $t, $k]) {
        $links[] = '<a href="' . $p . $h . '"' . is_on($k, $cur) . '>' . $t . '</a>';
    }
    $links = implode("\n      ", $links);

    return <<<HTML

<header class="topbar" data-topbar>
  <div class="topbar__in">
    <button class="tbtn tbtn--burger" type="button" data-drawer aria-label="打开菜单"
            aria-expanded="false" aria-controls="drawer">
HTML
        . icon('menu', 18) . '</button>
    <a class="brand" href="' . $p . 'index.html"><span class="brand__mark">' . mark(24) . '</span><span>'
        . SITE_NAME . '</span>
      <span class="brand__sub">' . SITE_SUB . '</span></a>
    <nav class="topbar__nav" aria-label="主导航">
      ' . $links . '
    </nav>
    <div class="topbar__acts">
      <button class="tbtn tbtn--find" type="button" data-search aria-label="搜索">
        ' . icon('search', 16) . '<kbd>Ctrl K</kbd>
      </button>
      <button class="tbtn" type="button" data-theme-toggle aria-label="切换深浅色">
        <span class="icon-moon">' . icon('moon', 17) . '</span>
        <span class="icon-sun">' . icon('sun', 17) . '</span>
      </button>
    </div>
  </div>
</header>';
}

function nav_items(string $p, string $cur, array $sum): string
{
    $nav = [['index.html', '首页', 'home', '', 'home'],
            ['categories.html', '分类', 'grid', (string)count(CATS), 'cat'],
            ['tags.html', '标签', 'tag', (string)count($sum['tags']), 'tag'],
            ['archive.html', '归档', 'arch', (string)$sum['total'], 'arch'],
            ['updates.html', '站点更新', 'spark', '', 'log'],
            ['links.html', '友链', 'link', '', 'links'],
            ['guestbook.html', '留言板', 'pen', '', 'guestbook'],
            ['about.html', '关于本站', 'user', '', 'about']];
    $out = [];
    foreach ($nav as [$h, $t, $ic, $n, $k]) {
        $out[] = '<a href="' . $p . $h . '"' . is_on($k, $cur) . '>' . icon($ic, 15)
            . '<span>' . $t . '</span>' . ($n !== '' ? '<b>' . $n . '</b>' : '') . '</a>';
    }
    return implode("\n      ", $out);
}

function cat_items(string $p, array $sum): string
{
    $out = [];
    foreach (CATS as $c => $desc) {
        $n = $sum['cats'][$c] ?? 0;
        $out[] = '<a href="' . $p . 'categories.html#' . rawurlencode($c) . '">' . icon('folder', 14)
            . '<span>' . e($c) . '</span>' . ($n ? '<b>' . $n . '</b>' : '') . '</a>';
    }
    return implode("\n      ", $out);
}

/**
 * 左栏「归档速览」：按月聚合最近 3 个月，链到归档页。
 * 分工：顶栏管导航，右栏管内容发现（最新/长文/标签云/统计），
 * 左栏只放两边都没有的——时间维度、分类链接、站点状态。
 * posts 按日期降序，按首次出现顺序聚合出来的月份自然也是新的在前。
 */
function archive_items(string $p, array $sum, int $n = 3): string
{
    $months = [];
    foreach ($sum['posts'] as $x) {
        $m = substr($x['date'], 0, 7);                       // YYYY-MM
        $months[$m] = ($months[$m] ?? 0) + 1;
    }
    $out = [];
    $i = 0;
    foreach ($months as $m => $c) {
        if ($i >= $n) {
            break;
        }
        [$y, $mm] = explode('-', $m);
        $out[] = '<a href="' . $p . 'archive.html"><i>' . icon('arch', 13) . '</i>'
            . '<span>' . (int)$y . ' 年 ' . (int)$mm . ' 月</span><b>' . $c . ' 篇</b></a>';
        $i++;
    }
    return implode("\n      ", $out);
}

/**
 * 左栏「最近动态」：站里的真实文章下面有已发布的新评论，就显示评论（昵称 + 一句话，
 * 点进去落在评论区）；还没有可展示的评论时，退回最近 3 篇文章。
 * 注意只认真实文章 slug —— 演示数据挂在 sample 上，不能把假评论放出来。
 * 返回 [标题, 英文角标, 列表 HTML, 是否评论模式]。
 */
function recent_feed(string $p, array $sum): array
{
    $bySlug = [];
    foreach ($sum['posts'] as $x) {
        $bySlug[$x['slug']] = $x;
    }

    $f = SITE_ROOT . '/comments/data.json';
    $j = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    $cmts = [];
    if (is_array($j)) {
        foreach (($j['items'] ?? []) as $slug => $list) {
            if (!isset($bySlug[$slug]) || !is_array($list)) {
                continue;
            }
            foreach ($list as $c) {
                if (($c['st'] ?? 'pub') !== 'pub') {
                    continue;
                }
                $cmts[] = ['t' => (int) ($c['t'] ?? 0), 'n' => (string) ($c['n'] ?? ''),
                           'b' => (string) ($c['b'] ?? ''), 'slug' => (string) $slug];
            }
        }
    }
    usort($cmts, static fn($a, $b) => $b['t'] <=> $a['t']);
    $cmts = array_slice($cmts, 0, 3);

    if ($cmts) {
        $out = [];
        foreach ($cmts as $c) {
            $out[] = '<a href="' . post_url($c['slug'], $p) . '#comments">'
                . '<b>' . e(mb_substr(trim($c['n']) !== '' ? $c['n'] : '匿名', 0, 12, 'UTF-8')) . '</b>'
                . '<span>' . e(mb_substr(trim($c['b']), 0, 42, 'UTF-8')) . '</span></a>';
        }
        return ['最近留言', 'TALK', implode("\n      ", $out), true];
    }

    $out = [];
    foreach (array_slice($sum['posts'], 0, 3) as $x) {
        $out[] = '<a href="' . post_url($x['slug'], $p) . '">'
            . '<span class="arecent__t">' . e($x['title']) . '</span>'
            . '<em>' . d_short($x['date']) . '</em></a>';
    }
    return ['最近文章', 'NEW', implode("\n      ", $out), false];
}

function aside(string $p, string $cur, array $sum): string
{
    // 左栏 = 个人名片（封面 + 头像 + 名称 + 口头禅/简介）+ 内容入口（最近动态、
    // 按月归档、分类）+ 站点状态。顶栏管导航，右栏管内容发现（最新/长文/标签云/统计）。
    // $cur 只给抽屉用，左栏自身不再需要导航高亮。
    [$ft, $fk, $fi, $ftalk] = recent_feed($p, $sum);
    $ai = archive_items($p, $sum);
    $ci = cat_items($p, $sum);
    $wk = now_week();
    $ava = avatar($p);
    $since = SINCE;
    $mon = $ai !== ''
        ? '<p class="aside__sep">归档<span>LOG</span></p>
  <nav class="amonths" aria-label="按月归档">
      ' . $ai . '
  </nav>' : '';
    $fmode = $ftalk ? ' arecent--talk' : '';
    $site_name = SITE_NAME;

    // 碎碎念：左栏只露最近三条，全部在 /notes.html。跟文章完全分开，不进列表和 RSS。
    $notes = notes_all(3);
    $notes_total = count(notes_all());
    $nl = '';
    foreach ($notes as $nx) {
        $nl .= '<li><time datetime="' . e($nx['date']) . '">' . e(notes_short($nx['date']))
            . '</time><p>' . e($nx['text']) . '</p></li>';
    }
    $notes_link = $nl !== ''
        ? '<a class="notes__all" href="' . $p . 'notes.html">全部 ' . $notes_total . ' 条'
            . icon('arrow', 11) . '</a>'
        : '';

    return <<<HTML

<aside class="aside" id="aside" aria-label="站点信息">
  <div class="aside__me">
    <div class="aside__cover" aria-hidden="true"></div>
    <div class="aside__id">
      <div class="aside__ava">{$ava}<i class="aside__dot" aria-hidden="true"></i></div>
      <p class="aside__n">{$site_name}</p>
      <p class="aside__motto">想到就折腾，折腾完就记。</p>
      <p class="aside__bio">建站、工具、AI，想到什么折腾什么，写下来给同路人留个底。</p>
    </div>
  </div>
  <p class="aside__sep">{$ft}<span>{$fk}</span></p>
  <nav class="arecent{$fmode}" aria-label="{$ft}">
      {$fi}
  </nav>
  {$mon}
  <p class="aside__sep">分类<span>CAT</span></p>
  <nav class="anav" aria-label="分类">
      {$ci}
  </nav>
  <div class="notes">
    <p class="notes__h"><span class="dot"></span>碎碎念<span>NOTES</span></p>
    <ul class="notes__l">
      {$nl}
    </ul>
    <p class="notes__d" data-now-week>{$wk}</p>
    {$notes_link}
  </div>
  <div class="upcard" data-since="{$since}">
    <span class="upcard__k">本站已运行</span>
    <div class="upcard__r">
      <b data-up-days>0</b><i>天</i>
      <span data-up-clock>00:00:00</span>
    </div>
    <span class="upcard__s">since 2026.11.20</span>
  </div>
</aside>
HTML;
}

function drawer(string $p, string $cur, array $sum): string
{
    return <<<HTML

<div class="drawer" id="drawer" aria-hidden="true">
  <div class="drawer__bg" data-drawer-close></div>
  <div class="drawer__in">
    <div class="aside__user">
      <div class="aside__ava">
HTML
        . avatar($p) . '</div>
      <p class="aside__n">' . SITE_NAME . '</p>
      <p class="aside__d">' . SITE_SUB . '</p>
    </div>
    <nav class="anav">
      ' . nav_items($p, $cur, $sum) . '
    </nav>
    <p class="aside__sep">分类<span>CAT</span></p>
    <nav class="anav">
      ' . cat_items($p, $sum) . '
    </nav>
    <section class="later" data-later hidden>
      <p class="aside__sep">稍后读<span>LATER</span></p>
      <ul class="later__list" data-later-list></ul>
      <button type="button" class="later__clear" data-later-clear>清空清单</button>
    </section>
  </div>
</div>';
}

function ticker(array $sum): string
{
    $posts = $sum['posts'];
    $first = $posts[0] ?? null;
    $items = [
        '最新更新 · ' . ($first['title'] ?? '还没有文章'),
        $sum['total'] . ' 篇文章 · ' . count(CATS) . ' 个分类 · ' . count($sum['tags']) . ' 个标签',
        '零广告、零弹窗、不收邮箱',
        '更新于 ' . d_cn($first['date'] ?? date('Y-m-d')),
    ];
    $one = '';
    foreach ($items as $x) {
        $one .= '<span>' . icon('spark', 11) . $x . '</span>';
    }

    return <<<HTML

<div class="ticker">
  <span class="ticker__tag">
HTML
        . icon('bolt', 11) . '更新</span>
  <div class="ticker__vp" aria-hidden="true"><div class="ticker__track">' . $one . $one . '</div></div>
</div>';
}

function hero(array $sum): string
{
    $posts = $sum['posts'];
    // 一篇文章都没有时直接不渲染：原来这里直接取 $posts[0]，
    // 空站点（刚搭好、文章全删了）访问首页会抛 TypeError 变 500
    if (!$posts) {
        return '';
    }
    $p = '';
    $f = $posts[0];
    $sides_posts = array_slice($posts, 1, 2);

    if ($sides_posts) {
        // 精选区三张一律「整卡封面」：图铺满整张卡，分类胶囊在左上，
        // 标题与元信息压在底部渐深蒙版上。列表区才换成正常比例的缩略图。
        $sides = '';
        foreach ($sides_posts as $i => $x) {
            $sides .= '<a class="mini" href="' . post_url($x['slug'], $p) . '" style="--i:' . $i . '">
        ' . cover_img($x['slug'], $p, '(max-width: 760px) 94vw, 260px',
                    ' width="1200" height="675" loading="lazy"') . '
        <span class="mini__veil" aria-hidden="true"></span>
        <span class="mini__k">' . e($x['cat']) . '</span>
        <span class="mini__body"><strong>' . e($x['title']) . '</strong>'
                . '<em>' . d_short($x['date']) . ' · ' . e($x['read']) . ' 分钟</em></span>
        <span class="mini__go">' . icon('arrow', 13) . '</span>
      </a>';
        }
    } else {
        // 只有一篇文章时，侧栏两张小卡改成站点入口，别留空位
        $notes = [['关于', 'c3', '谁在写，为什么写', 'ABOUT', 'about.html', 'pen'],
                  ['分类', 'c2', '教程 · 分享 · 记录', 'CATEGORIES', 'categories.html', 'folder']];
        $sides = '';
        foreach ($notes as $i => [$t, $key, $s, $en, $u, $ic]) {
            $sides .= '<a class="mini mini--note mini--note-' . $key . '" href="' . $p . $u . '" style="--i:' . $i . '">
        <span class="mini__note-ic" aria-hidden="true">' . icon($ic, 30) . '</span>
        <span class="mini__k">' . $t . '</span>
        <span class="mini__body"><strong>' . $s . '</strong><em>' . $en . '</em></span>
        <span class="mini__go">' . icon('arrow', 13) . '</span>
      </a>';
        }
    }

    return <<<HTML

  <section class="hero" aria-label="精选">
    <a class="hero__main" href="
HTML
        . post_url($f['slug']) . '" data-tilt>
      ' . cover_img($f['slug'], $p, '(max-width: 700px) 94vw, (max-width: 1180px) 62vw, 560px',
            ' width="1200" height="675" fetchpriority="high" decoding="async"') . '
      <span class="hero__veil" aria-hidden="true"></span>
      <div class="hero__txt">
        <div class="hero__tops">
          <span class="hero__k">' . icon('spark', 10)
        . (!empty($f['pin']) ? '置顶 · ' : '') . e($f['cat']) . '</span>
          <span class="hero__meta">' . icon('clock', 12) . d_cn($f['date']) . '<i>·</i>'
        . icon('book', 12) . e($f['read']) . ' 分钟</span>
        </div>
        <h1 class="hero__t">' . title_html($f['title']) . '</h1>
        <span class="hero__d">' . plain($f['lead']) . '</span>
        <span class="hero__more">读这篇' . icon('arrow', 14) . '</span>
      </div>
    </a>
    <div class="hero__side">' . $sides . '
    </div>
  </section>';
}

function stats_block(array $sum): string
{
    // 一行内联：中文读「文章 4」比读「4 篇文章」顺，所以标签在前、数字在后
    $rows = [
        [$sum['total'], '文章', ''],
        [count(CATS), '分类', ''],
        [count($sum['tags']), '标签', ''],
        [round($sum['words'] / 1000, 1), '字数', 'k'],
    ];
    $cells = '';
    foreach ($rows as [$v, $t, $u]) {
        $cells .= '<div class="stat"><span class="stat__l">' . $t . '</span>'
            . '<span class="stat__n"><b data-num="' . $v . '">' . $v . '</b>'
            . ($u !== '' ? '<i>' . $u . '</i>' : '') . '</span></div>';
    }
    return "\n  <div class=\"stats\" data-stagger>" . $cells . "\n  </div>";
}

function post_card(array $x, int $i, array $views = []): string
{
    $v = $views[$x['slug']]['v'] ?? 0;
    $vp = $v > 0 ? '<span>' . icon('eye', 12) . $v . ' 阅读</span>' : '';
    // 列表卡不把封面撑成半张卡：文字占主位，只在一侧放一块 16:9 的
    // 正常比例缩略图，图完整显示、不裁不变形。位置左右交替，一排看过去不呆板。
    $flip = ($i % 2 === 1) ? ' post--flip' : '';
    return '<article class="post rv' . $flip . '" style="--i:' . $i . '" data-cat="'
        . (CAT_KEY[$x['cat']] ?? 'c1') . '">
        <div class="post__body">
          <div class="post__top">' . chip($x['cat']) . '<span class="post__tags">'
        . e(implode(' · ', $x['tags'])) . '</span></div>
          <h2 class="post__t"><a href="' . post_url($x['slug']) . '">' . e($x['title']) . '</a></h2>
          <p class="post__d">' . plain($x['lead']) . '</p>
          <div class="post__meta"><span>' . icon('clock', 12) . '<time datetime="' . e($x['date']) . '">'
        . d_cn($x['date']) . '</time></span><span>' . icon('book', 12) . e($x['read']) . ' 分钟</span>'
        . ($x['tags'] ? '<span>' . icon('tag', 12) . e($x['tags'][0]) . '</span>' : '') . $vp
        . '</div>
        </div>
        <a class="post__pic" href="' . post_url($x['slug']) . '" tabindex="-1" aria-hidden="true">
          ' . cover_img($x['slug'], '', '(max-width: 680px) 94vw, 230px',
            ' width="1200" height="675" loading="lazy"') . '
          <span class="post__read">' . e($x['read']) . '<i>min</i></span>
          <span class="post__arrow">' . icon('arrow', 15) . '</span>
        </a>
      </article>';
}

function search_box(string $p = ''): string
{
    $all = $p . 'search.html';
    return '
<div class="search" role="dialog" aria-modal="true" aria-label="搜索" aria-hidden="true" data-search-url="' . $all . '">
  <div class="search__box">
    <div class="search__in">' . icon('search', 17) . '
      <input type="search" placeholder="搜索标题、摘要或分类…" data-search-input aria-label="搜索关键词">
      <kbd>Esc</kbd>
    </div>
    <div class="search__res" data-search-res></div>
    <div class="search__foot"><span>↑ ↓ 选择</span><span>Enter 打开</span><span>Esc 关闭</span></div>
  </div>
</div>';
}

function footer(string $p, array $sum): string
{
    $n = $sum['total'];
    return '
<footer class="foot">
  <div class="foot__in">
    <span class="badge"><span>版权所有</span><span>©<span data-year>2026</span> '
        . SITE_NAME . '</span></span>
    <i>|</i>
    <span class="badge"><span>文章</span><span>' . $n . ' 篇</span></span>
    <i>|</i>
    <a href="' . $p . 'updates.html">站点更新</a>
    <i>|</i>
    <a href="' . $p . 'about.html">关于本站</a>
    <i>|</i>
    <a href="' . $p . 'notes.html">碎碎念</a>
    <i>|</i>
    <a href="' . $p . 'links.html">友链</a>
    <i>|</i>
    <a href="' . $p . 'guestbook.html">留言板</a>
    <i>|</i>
    <a href="' . $p . 'feed.xml" type="application/rss+xml">RSS 订阅</a>
    <i>|</i>
    <span>Build by hand</span>
  </div>
</footer>';
}

function rail_index(string $p, array $sum): string
{
    $posts = $sum['posts'];

    $rows = function (array $lst) use ($p) {
        $s = '';
        foreach ($lst as $i => $x) {
            $s .= '<a href="' . post_url($x['slug'], $p) . '"><i>' . ($i + 1) . '</i><span>'
                . e($x['title']) . '</span></a>';
        }
        return $s;
    };

    $news = $rows(array_slice($posts, 0, 4));
    $by_len = $posts;
    usort($by_len, fn($a, $b) => $b['words'] <=> $a['words']);
    $hots = $rows(array_slice($by_len, 0, 4));
    $by_slug = $posts;
    usort($by_slug, fn($a, $b) => strcmp($a['slug'], $b['slug']));
    $rand = $rows(array_slice($by_slug, 0, 4));

    $tags = '';
    foreach ($sum['tags'] as $t => $n) {
        // 直接落到搜索结果页：不依赖 JS，右键新标签页打开也不会丢参数
        $tags .= '<a href="' . $p . 'search.html?q=' . rawurlencode($t) . '">' . e($t) . '</a>';
    }

    $dist = '';
    foreach (CATS as $c => $desc) {
        $n = $sum['cats'][$c] ?? 0;
        if ($n) {
            $dist .= '<span style="flex:' . $n . ';background:var(--' . CAT_KEY[$c] . ')"></span>';
        }
    }
    if ($dist === '') {
        $dist = '<span style="flex:1;background:var(--line-2)"></span>';
    }
    $legend = '';
    foreach (CATS as $c => $desc) {
        // 一篇都没有的分类不挂在图上：一个 0 摆在那儿，看着像站还没建完
        if (($sum['cats'][$c] ?? 0) === 0) {
            continue;
        }
        $legend .= '<i><em style="background:var(--' . CAT_KEY[$c] . ')"></em>' . e($c) . '<b>'
            . ($sum['cats'][$c] ?? 0) . '</b></i>';
    }

    if ($sum['total'] > 2) {
        $top = '<div class="tabs" role="tablist">
      <button type="button" class="is-on" data-tab="new" role="tab">' . icon('clock', 14) . '最新</button>
      <button type="button" data-tab="hot" role="tab">' . icon('fire', 14) . '长文</button>
      <button type="button" data-tab="rand" role="tab">' . icon('shuffle', 14) . '随机</button>
    </div>
    <div class="tabpane is-on rlist" data-pane="new">' . $news . '</div>
    <div class="tabpane rlist" data-pane="hot">' . $hots . '</div>
    <div class="tabpane rlist" data-pane="rand">' . $rand . '</div>';
    } else {
        $top = '<p class="rcard__h">' . icon('clock', 14) . '最新</p>
    <div class="tabpane is-on rlist" data-pane="new">' . $news . '</div>';
    }

    $rand_tip = $sum['total'] > 1
        ? '从 ' . $sum['total'] . ' 篇里随机抽一篇'
        : '站里目前只有这一篇';

    return <<<HTML

<aside class="rail" aria-label="阅读辅助">
  <div class="rcard rcard--tabs">{$top}
  </div>

  <div class="rcard">
    <p class="rcard__h">
HTML
        . icon('award', 14) . '站点信息</p>
    <ul class="info">
      <li>' . icon('pen', 13) . '文章<b>' . $sum['total'] . '</b></li>
      <li>' . icon('grid', 13) . '分类<b>' . count(CATS) . '</b></li>
      <li>' . icon('tag', 13) . '标签<b>' . count($sum['tags']) . '</b></li>
      <li>' . icon('stack', 13) . '字数<b>' . intdiv($sum['words'], 1000) . 'k</b></li>
    </ul>
    <div class="dist">' . $dist . '</div>
    <div class="dist__lg">' . $legend . '</div>
  </div>

  <div class="rcard">
    <p class="rcard__h">' . icon('tag', 14) . '标签云</p>
    <div class="tags">' . $tags . '</div>
  </div>

  <div class="rcard rcard--do">
    <button class="rand" type="button" data-random>
      <span class="rand__ic">' . icon('shuffle', 15) . '</span>
      <span class="rand__tx">随便看看<em>' . $rand_tip . '</em></span>
    </button>
  </div>
</aside>';
}

function pager(int $no, int $pages, string $p = ''): string
{
    if ($pages <= 1) {
        return '';   // 只有一页时不画分页条，免得摆一个点不动的「1」
    }
    $url = fn(int $n) => $n === 1 ? $p . 'index.html' : $p . 'page-' . $n . '.html';

    $prev = $no > 1
        ? '<a class="pg__nav is-prev" href="' . $url($no - 1) . '">' . icon('arrow', 12) . '上一页</a>'
        : '<span class="pg__nav is-prev is-off">上一页</span>';
    $nxt = $no < $pages
        ? '<a class="pg__nav" href="' . $url($no + 1) . '">下一页' . icon('arrow', 12) . '</a>'
        : '<span class="pg__nav is-off">下一页</span>';

    $nums = '';
    for ($i = 1; $i <= $pages; $i++) {
        $cur = $i === $no ? ' is-cur' : '';
        $aria = $i === $no ? ' aria-current="page"' : '';
        $nums .= '<a class="pg__n' . $cur . '" href="' . $url($i) . '"' . $aria . '>' . $i . '</a>';
    }

    return <<<HTML

      <nav class="pager" aria-label="分页">
        {$prev}
        <span class="pg__nums">{$nums}</span>
        {$nxt}
      </nav>
HTML;
}

/**
 * 回到顶部的圆钮。样式和滚动逻辑本来就有（.totop / [data-top]），
 * 但一直没往页面里输出 —— 按钮等于不存在，这里补上。
 * 外圈那条环表示读到哪儿了，和顶部细进度条是同一份数据。
 */
function totop(): string
{
    return '<button class="totop" type="button" data-top aria-label="回到顶部" title="回到顶部">'
        . '<svg class="totop__ring" viewBox="0 0 44 44" width="44" height="44" aria-hidden="true">'
        . '<circle cx="22" cy="22" r="17.4" fill="none" stroke="currentColor" stroke-opacity=".16" stroke-width="2"/>'
        . '<circle class="totop__bar" cx="22" cy="22" r="17.4" fill="none" stroke="currentColor" stroke-width="2"'
        . ' stroke-linecap="round" transform="rotate(-90 22 22)"/>'
        . '</svg>'
        . icon('up', 15)
        . '</button>';
}

function scripts(string $p, array $sum, array $extra = [], bool $qr = false): string
{
    $idx = [];
    foreach ($sum['posts'] as $x) {
        $idx[] = [
            't' => $x['title'],
            'd' => mb_substr(preg_replace('/<[^>]+>/u', '', $x['lead']) ?? '', 0, 70),
            'c' => $x['cat'],
            'g' => $x['tags'],   // 标签参与本地快速搜索的权重排序
            'u' => post_url($x['slug'], $p),
        ];
    }
    $data = json_encode($idx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $s = '<script>window.__IDX=' . $data . ';'
        . 'window.__SW=' . json_encode($p . 'sw.js', JSON_UNESCAPED_SLASHES) . ';';
    foreach ($extra as $k => $v) {
        $s .= 'window.' . $k . '=' . json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';';
    }
    $s .= "</script>\n"
        . totop() . "\n"
        . ($qr ? '<script src="' . asset($p, 'qrcode.min.js') . '" defer></script>' . "\n" : '')
        . '<script src="' . asset($p, 'app.js') . '" defer></script>' . "\n"
        // 播放器与落叶装饰不是首屏内容，等浏览器空闲或读者第一次交互再加载，
        // 省下 40KB 的首屏脚本解析；两者挂掉都不影响阅读。
        . '<script>(function(){'
        . 'var q=[' . json_encode(asset($p, 'player.js'), JSON_UNESCAPED_SLASHES) . ','
        . json_encode(asset($p, 'fx.js'), JSON_UNESCAPED_SLASHES) . '];'
        . 'var done=false;'
        . 'function go(){if(done)return;done=true;'
        . 'for(var i=0;i<q.length;i++){var s=document.createElement("script");'
        . 's.src=q[i];s.async=true;document.body.appendChild(s);}}'
        . '["scroll","pointerdown","keydown"].forEach(function(k){'
        . 'window.addEventListener(k,go,{once:true,passive:true});});'
        . 'if(window.requestIdleCallback)requestIdleCallback(go,{timeout:2500});'
        . 'else window.addEventListener("load",function(){setTimeout(go,400);});'
        . '})();</script>' . "\n</body>\n</html>";

    return $s;
}

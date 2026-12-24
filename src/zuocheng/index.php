<?php
/* 后台首页：首次设置密码 → 登录 → 文章列表 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';

$ready = auth_ready();
$err = '';
$mode = '';

// ---------------------------------------------------------------- 提交
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $act = (string)($_POST['act'] ?? '');

    if ($act === 'setup' && !$ready) {
        $p1 = (string)($_POST['pass'] ?? '');
        $p2 = (string)($_POST['pass2'] ?? '');
        if (mb_strlen($p1) < 6) {
            $err = '密码至少 6 位。';
        } elseif ($p1 !== $p2) {
            $err = '两次输入不一样。';
        } elseif (!auth_setup($p1)) {
            $err = '写不进 data/auth.php，检查 data/ 目录权限（755 或 775）。';
        } else {
            auth_login($p1);
            adm_redirect('index.php');
        }
    } elseif ($act === 'login') {
        $wait = auth_throttle();
        if ($wait > 0) {
            $err = '连续输错太多次，等 ' . $wait . ' 秒再试。';
        } elseif (auth_login((string)($_POST['pass'] ?? ''))) {
            adm_redirect('index.php');
        } else {
            auth_throttle_hit(false);
            $err = '密码不对。';
        }
    } elseif ($act === 'indexnow' && auth_logged() && csrf_ok()) {
        require_once __DIR__ . '/../inc/indexnow.php';
        $push = [DOMAIN . '/', DOMAIN . '/sitemap.xml'];
        foreach (posts_summary()['posts'] as $p) {
            $push[] = DOMAIN . '/posts/' . $p['slug'] . '.html';
        }
        $ok   = indexnow_ping($push, true);
        $last = indexnow_last();
        baidu_push($push);
        adm_flash([
            'ok'  => true,
            'msg' => $ok
                ? '已把 ' . count($push) . ' 个地址推给 Bing / Yandex'
                    . (defined('BAIDU_TOKEN') && BAIDU_TOKEN !== '' ? '，百度接口也调了' : '（百度没配 token，跳过）')
                    . '，用了 ' . $last['sec'] . ' 秒。收录情况去 bing.com/webmasters 看。'
                : '没推成功（' . $last['sec'] . ' 秒后放弃，返回码 ' . $last['code'] . '）。'
                    . '多半是主机连不上 api.indexnow.org，或密钥文件还没生效。站点本身没事，收录仍可靠爬虫慢慢来。',
        ]);
        adm_redirect('index.php');
    } elseif ($act === 'del' && auth_logged() && csrf_ok()) {
        $slug = (string)($_POST['slug'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
            // 以前这里静默放过：网址名带空格/括号（FTP 传重了会生成 "xxx (1).md"）
            // 就永远删不掉，页面刷新还是那行，看着像「删了又回来」。
            adm_flash(['ok' => false, 'msg' => '网址名不合法（' . $slug . '），没删。文件名只能是字母、数字、- 和 _。']);
            adm_redirect('index.php');
        }
        $f = CONTENT_DIR . '/' . $slug . '.md';
        if (!is_file($f)) {
            posts_hide($slug, false);
            posts_flush();
            adm_flash(['ok' => false, 'msg' => '服务器上已经找不到 ' . $slug . '.md 了，可能之前就删掉了。已把它从隐藏名单里去掉。']);
            adm_redirect('index.php');
        }

        // unlink 失败以前被 @ 吞掉，还照样提示「已删除」——这是最坑的地方：
        // 共享主机上 PHP 常常不是 content/ 的属主，删不动但界面说删了。
        $gone = @unlink($f);
        if ($gone) {
            posts_hide($slug, false);
            posts_flush();
            @unlink(cover_path($slug));
            @unlink(SITE_ROOT . '/assets/og/' . $slug . '.png');
            adm_flash(['ok' => true, 'msg' => '已删除《' . $slug . '》：文件、封面、分享图都清掉了。']);
        } else {
            $why = is_writable(dirname($f))
                ? '文件被占用或只读'
                : 'content/ 目录对 PHP 不可写（常见于 FTP 传上去的文件，属主不是 PHP 用户）';
            // 删不动就从站点层面摘掉：写进 data/hidden.json，前台各页立刻看不到
            if (posts_hide($slug, true)) {
                posts_flush();
                adm_flash(['ok' => true, 'msg' => '文件没删掉（' . $why . '），已先从站点隐藏：首页、归档、标签、搜索都不再出现，原来的链接会 404。要用 FTP 彻底删 content/' . $slug . '.md 也行；想放回来点「恢复」。']);
            } else {
                adm_flash(['ok' => false, 'msg' => '删不掉也隐藏不了：' . $why . '，data/ 目录也写不进去。只能上 FTP 删 content/' . $slug . '.md。']);
            }
        }
        adm_redirect('index.php');
    } elseif ($act === 'unhide' && auth_logged() && csrf_ok()) {
        $slug = (string)($_POST['slug'] ?? '');
        if (preg_match('/^[A-Za-z0-9_-]+$/', $slug) && posts_hide($slug, false)) {
            posts_flush();
            adm_flash(['ok' => true, 'msg' => '《' . $slug . '》已恢复显示。']);
        } else {
            adm_flash(['ok' => false, 'msg' => '没恢复成功，data/ 目录可能不可写。']);
        }
        adm_redirect('index.php');
    }
}

// ---------------------------------------------------------------- 未登录
if (!auth_logged()) {
    $is_setup = !$ready;
    echo '<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>' . ($is_setup ? '设置密码' : '登录') . ' - 后台</title>
<link rel="icon" type="image/svg+xml" href="../favicon.svg">
<link rel="stylesheet" href="admin.css?v=' . (is_file(__DIR__ . '/admin.css') ? substr(md5_file(__DIR__ . '/admin.css'), 0, 8) : '0') . '">
</head>
<body class="authbody">
  <div class="authcard">
    <p class="authcard__k">' . e(SITE_NAME) . ' · 后台</p>
    <h1>' . ($is_setup ? '第一次来，先设个密码' : '登录') . '</h1>
    <p class="authcard__d">' . ($is_setup
        ? '这个密码只存在服务器上的 <code>data/auth.php</code> 里，是哈希，忘了就删掉那个文件重设。'
        : '站长专用，输密码进入。没有注册，也没有别的入口。') . '</p>'
        . ($err !== '' ? '<div class="flash flash--err">' . e($err) . '</div>' : '')
        . '<form method="post" action="index.php" autocomplete="off">
      <input type="hidden" name="act" value="' . ($is_setup ? 'setup' : 'login') . '">
      <label class="afield"><span>' . ($is_setup ? '设置密码' : '密码') . '</span>
        <input type="password" name="pass" ' . ($is_setup ? 'minlength="6"' : '') . ' required autofocus
               autocomplete="' . ($is_setup ? 'new-password' : 'current-password') . '"></label>'
        . ($is_setup ? '<label class="afield"><span>再输一次</span>
        <input type="password" name="pass2" minlength="6" required autocomplete="new-password"></label>' : '')
        . '<button class="abtn abtn--go" type="submit">' . ($is_setup ? '设好，进去' : '进去') . '</button>
    </form>
  </div>
</body>
</html>';
    exit;
}

// ---------------------------------------------------------------- 控制台
$posts = posts_index(true);
$sum = posts_summary();
$views = stats_all();

$warn = [];
if (!is_writable(CONTENT_DIR)) {
    $warn[] = 'content/ 目录不可写，发布文章会失败。在文件管理器里把权限改成 755（或 775）。';
}
if (!is_writable(DATA_DIR) && is_dir(DATA_DIR)) {
    $warn[] = 'data/ 目录不可写，阅读数和点赞记不下来。权限改成 755（或 775）。';
}
if (DOMAIN === 'https://example.com') {
    $warn[] = 'inc/config.php 里的域名还是 example.com，sitemap、分享图、canonical 都会带着它，上线前改掉。';
}
if (!is_writable(SITE_ROOT . '/assets/covers')) {
    $warn[] = 'assets/covers/ 不可写，新文章会自动生成封面会失败（文章本身不受影响）。';
}

// ---------------------------------------------------------------- 筛选
// 文章多起来以后，列表得能搜。全部在 PHP 里过滤，不依赖 JS。
$fq   = trim((string)($_GET['q'] ?? ''));
$fst  = (string)($_GET['st'] ?? '');
$fcat = (string)($_GET['cat'] ?? '');
$shown = $posts;
if ($fq !== '') {
    $needle = mb_strtolower($fq);
    $shown = array_values(array_filter($shown, function ($p) use ($needle) {
        $hay = mb_strtolower($p['title'] . ' ' . $p['slug'] . ' ' . implode(' ', $p['tags']));
        return mb_strpos($hay, $needle) !== false;
    }));
}
if ($fst === 'pub') {
    $shown = array_values(array_filter($shown, fn($p) => empty($p['draft']) && empty($p['future']) && empty($p['hidden'])));
} elseif ($fst === 'draft') {
    $shown = array_values(array_filter($shown, fn($p) => !empty($p['draft'])));
} elseif ($fst === 'future') {
    $shown = array_values(array_filter($shown, fn($p) => !empty($p['future'])));
} elseif ($fst === 'hide') {
    $shown = array_values(array_filter($shown, fn($p) => !empty($p['hidden'])));
}
if ($fcat !== '' && isset(CATS[$fcat])) {
    $shown = array_values(array_filter($shown, fn($p) => $p['cat'] === $fcat));
}
$filtered = ($fq !== '' || $fst !== '' || $fcat !== '');

$rows = '';
foreach ($shown as $p) {
    $st = $views[$p['slug']] ?? ['v' => 0, 'l' => 0];
    $is_draft  = !empty($p['draft']);
    $is_future = !empty($p['future']);
    $is_hidden = !empty($p['hidden']);
    $st_label  = $is_hidden ? '已隐藏' : ($is_draft ? '草稿' : ($is_future ? '定时' : '已发布'));
    $st_class  = $is_hidden ? 'pill--hide' : ($is_draft ? 'pill--draft' : ($is_future ? 'pill--pend' : 'pill--pub'));

    $rows .= '<tr class="' . (($is_draft || $is_future || $is_hidden) ? 'is-draft' : '') . '">
      <td class="cst"><span class="pill ' . $st_class . '">' . $st_label . '</span></td>
      <td class="cti"><a href="edit.php?slug=' . rawurlencode($p['slug']) . '">' . e($p['title']) . '</a>'
        . (!empty($p['pin']) ? '<span class="cti__pin">置顶</span>' : '')
        . '<em>/posts/' . e($p['slug']) . '.html'
        . ($is_future ? ' · ' . date('Y-m-d H:i', (int) $p['pub_at']) . ' 公开' : '')
        . ($is_hidden ? ' · 文件还在 content/，站点上看不到' : '') . '</em></td>
      <td class="ccat">' . e($p['cat']) . '</td>
      <td class="cdate">' . e($p['date']) . '</td>
      <td class="cnum">' . (int)($st['v'] ?? 0) . '</td>
      <td class="cnum">' . (int)($st['l'] ?? 0) . '</td>
      <td class="cact">
        <a href="edit.php?slug=' . rawurlencode($p['slug']) . '">编辑</a>
        <a href="revisions.php?slug=' . rawurlencode($p['slug']) . '">历史</a>
        <a href="../posts/' . rawurlencode($p['slug']) . '.html" target="_blank" rel="noopener">看</a>'
        . ($is_hidden ? '
        <form method="post" action="index.php">
          <input type="hidden" name="act" value="unhide">
          <input type="hidden" name="slug" value="' . e($p['slug']) . '">
          <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
          <button type="submit" class="clink">恢复</button>
        </form>' : '') . '
        <form method="post" action="index.php" onsubmit="return confirm(\'删除后文件一起删掉，确定？\')">
          <input type="hidden" name="act" value="del">
          <input type="hidden" name="slug" value="' . e($p['slug']) . '">
          <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
          <button type="submit" class="clink">删</button>
        </form>
      </td>
    </tr>';
}

if ($rows === '') {
    $rows = $filtered
        ? '<tr><td colspan="7" class="cempty">没有符合条件的文章。<a href="index.php">看全部</a>。</td></tr>'
        : '<tr><td colspan="7" class="cempty">还没有文章。<a href="edit.php">写第一篇</a>。</td></tr>';
}

$catOpts = '<option value="">全部分类</option>';
foreach (array_keys(CATS) as $c) {
    $catOpts .= '<option value="' . e($c) . '"' . ($fcat === $c ? ' selected' : '') . '>' . e($c) . '</option>';
}
$stOpts = '';
foreach (['' => '全部状态', 'pub' => '只看已发布', 'draft' => '只看草稿', 'future' => '只看定时', 'hide' => '只看已隐藏'] as $v => $t) {
    $stOpts .= '<option value="' . $v . '"' . ($fst === $v ? ' selected' : '') . '>' . $t . '</option>';
}
$filterBar = '<form class="afilter" method="get" action="index.php">
    <input type="search" name="q" value="' . e($fq) . '" placeholder="搜标题、网址名、标签" aria-label="搜索文章">
    <select name="st" aria-label="状态">' . $stOpts . '</select>
    <select name="cat" aria-label="分类">' . $catOpts . '</select>
    <button class="abtn abtn--ghost" type="submit">筛选</button>'
    . ($filtered ? '<a class="afilter__clear" href="index.php">清除</a>' : '')
    . '<span class="afilter__n">' . ($filtered
        ? '筛出 ' . count($shown) . ' / ' . count($posts) . ' 篇'
        : '共 ' . count($posts) . ' 篇') . '</span>
  </form>';

echo adm_top('文章', 'list')
    . '<div class="ahead">
    <div>
      <h1>文章</h1>
      <p>共 ' . $sum['total'] . ' 篇已发布，' . (count($posts) - $sum['total']) . ' 篇草稿。'
      . '写完保存就出现在站点上，不用重新上传。</p>
    </div>
    <div class="ahead__act">
      <a class="abtn abtn--ghost" href="restore.php" title="导出备份，或把以前导出的 zip 传回来恢复">备份与恢复</a>
      <form method="post" action="index.php" class="ainline"
            title="把首页和所有文章地址推给 Bing / Yandex / 百度，新站第一次值得点一次">
        <input type="hidden" name="act" value="indexnow">
        <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
        <button class="abtn abtn--ghost" type="submit">推送收录</button>
      </form>
      <a class="abtn abtn--go" href="edit.php">' . icon('plus', 15) . '写新的</a>
    </div>
  </div>'
    . adm_flash_html();

foreach ($warn as $w) {
    echo '<div class="flash flash--warn">' . e($w) . '</div>';
}

echo $filterBar;

echo '<div class="atablewrap"><table class="atable">
  <thead><tr><th>状态</th><th>标题</th><th>分类</th><th>日期</th><th>阅读</th><th>赞</th><th>操作</th></tr></thead>
  <tbody>' . $rows . '</tbody>
</table></div>'
    . adm_bottom();

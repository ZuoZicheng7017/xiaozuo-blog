<?php
/* 后台首页：首次设置密码 → 登录 → 文章列表 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/revisions.php';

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
            audit_log('login', '后台登录成功');
            adm_redirect('index.php');
        } else {
            auth_throttle_hit(false);
            audit_log('login_fail', '后台密码输错');
            $err = '密码不对。';
        }
    } elseif ($act === 'indexnow' && auth_logged() && csrf_ok()) {
        require_once __DIR__ . '/../inc/indexnow.php';
        $push = [DOMAIN . '/', DOMAIN . '/sitemap.xml'];
        foreach (posts_summary()['posts'] as $p) {
            $push[] = DOMAIN . '/posts/' . $p['slug'] . '.html';
        }
        audit_log('indexnow', '手动推送收录 ' . count($push) . ' 个地址');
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
            audit_log('delete', '删除文章 ' . $slug);
            adm_flash(['ok' => true, 'msg' => '已删除《' . $slug . '》：文件、封面、分享图都清掉了。']);
        } else {
            $why = is_writable(dirname($f))
                ? '文件被占用或只读'
                : 'content/ 目录对 PHP 不可写（常见于 FTP 传上去的文件，属主不是 PHP 用户）';
            // 删不动就从站点层面摘掉：写进 data/hidden.json，前台各页立刻看不到
            if (posts_hide($slug, true)) {
                posts_flush();
                audit_log('delete', '隐藏文章 ' . $slug . '（' . $why . '）');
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
            audit_log('unhide', '恢复显示 ' . $slug);
            adm_flash(['ok' => true, 'msg' => '《' . $slug . '》已恢复显示。']);
        } else {
            adm_flash(['ok' => false, 'msg' => '没恢复成功，data/ 目录可能不可写。']);
        }
        adm_redirect('index.php');
    } elseif ($act === 'bulk' && auth_logged() && csrf_ok()) {
        $pick = [];
        foreach ((array) ($_POST['pick'] ?? []) as $s) {
            $s = (string) $s;
            if (preg_match('/^[A-Za-z0-9_-]+$/', $s) && !in_array($s, $pick, true)) {
                $pick[] = $s;
            }
        }
        $op = (string) ($_POST['bulk'] ?? '');
        if (!$pick) {
            adm_flash(['ok' => false, 'msg' => '先勾上要操作的文章。']);
            adm_redirect('index.php');
        }
        if ($op === 'export') {
            require_once __DIR__ . '/../inc/zip.php';
            $files = [];
            foreach ($pick as $s) {
                $f = CONTENT_DIR . '/' . $s . '.md';
                if (is_file($f)) {
                    $files[] = ['name' => $s . '.md', 'data' => (string) @file_get_contents($f),
                                'mtime' => (int) @filemtime($f)];
                }
            }
            if (!$files) {
                adm_flash(['ok' => false, 'msg' => '选中的文章文件都不在了。']);
                adm_redirect('index.php');
            }
            audit_log('bulk', '导出 ' . count($files) . ' 篇 Markdown');
            $zip = zip_build($files);
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="xiaozuo-posts-' . date('Ymd-Hi') . '.zip"');
            header('Content-Length: ' . strlen($zip));
            header('Cache-Control: no-store');
            echo $zip;
            exit;
        }
        $done = 0;
        $note = '';
        if ($op === 'cat' && isset(CATS[(string) ($_POST['cat'] ?? '')])) {
            $to = (string) $_POST['cat'];
            foreach ($pick as $s) {
                $f = CONTENT_DIR . '/' . $s . '.md';
                if (!is_file($f) || !is_writable($f)) {
                    continue;
                }
                $raw = (string) @file_get_contents($f);
                $new = preg_replace('/^cat:\s*.*$/m', 'cat: ' . $to, $raw, 1);
                if ($new !== null && $new !== $raw && @file_put_contents($f, $new, LOCK_EX) !== false) {
                    rev_push($s, $raw);
                    $done++;
                }
            }
            posts_flush();
            $note = '已把 ' . $done . ' 篇改到「' . $to . '」分类。';
        } elseif ($op === 'tag') {
            $tag = trim(preg_replace('/\s*[,，、;；]+\s*/u', ' ', (string) ($_POST['tag'] ?? '')) ?? '');
            if ($tag !== '') {
                foreach ($pick as $s) {
                    $f = CONTENT_DIR . '/' . $s . '.md';
                    if (!is_file($f) || !is_writable($f)) {
                        continue;
                    }
                    $raw = (string) @file_get_contents($f);
                    $old = '';
                    if (preg_match('/^tags:\s*(.*)$/m', $raw, $m)) {
                        $old = trim($m[1]);
                    }
                    $tags = array_values(array_filter(array_map('trim',
                        preg_split('/[,，、;；]+/u', $old) ?: []), fn($x) => $x !== ''));
                    if (in_array($tag, $tags, true)) {
                        continue;
                    }
                    $tags[] = $tag;
                    $line = 'tags: ' . implode(', ', $tags);
                    $new = $old !== ''
                        ? preg_replace('/^tags:\s*.*$/m', $line, $raw, 1)
                        : preg_replace('/^---\r?\n/', "---\n" . $line . "\n", $raw, 1);
                    if ($new !== null && $new !== $raw && @file_put_contents($f, $new, LOCK_EX) !== false) {
                        rev_push($s, $raw);
                        $done++;
                    }
                }
                posts_flush();
                $note = '已给 ' . $done . ' 篇追加标签「' . $tag . '」（已有的自动跳过）。';
            } else {
                $note = '标签不能空。';
            }
        } elseif ($op === 'del') {
            $hidden = 0;
            foreach ($pick as $s) {
                $f = CONTENT_DIR . '/' . $s . '.md';
                if (is_file($f) && @unlink($f)) {
                    $done++;
                    posts_hide($s, false);
                } elseif (posts_hide($s, true)) {
                    $hidden++;
                }
                @unlink(cover_path($s));
                @unlink(SITE_ROOT . '/assets/og/' . $s . '.png');
            }
            posts_flush();
            $note = '删掉 ' . $done . ' 篇'
                . ($hidden > 0 ? '，另有 ' . $hidden . ' 篇文件删不动、已从站点隐藏' : '')
                . '。封面和分享图也一起清了。';
        } else {
            $note = '不认识的批量操作。';
        }
        audit_log('bulk', $op . ' · ' . count($pick) . ' 篇 · ' . $note);
        adm_flash(['ok' => $done > 0, 'msg' => $note]);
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
$fq    = trim((string)($_GET['q'] ?? ''));
$fst   = (string)($_GET['st'] ?? '');
$fcat  = (string)($_GET['cat'] ?? '');
$fsort = (string)($_GET['sort'] ?? 'date');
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
$filtered = ($fq !== '' || $fst !== '' || $fcat !== '' || $fsort !== 'date');

if ($fsort === 'views' || $fsort === 'likes') {
    $key = $fsort === 'views' ? 'v' : 'l';
    usort($shown, static function ($a, $b) use ($views, $key) {
        $va = (int) ($views[$a['slug']][$key] ?? 0);
        $vb = (int) ($views[$b['slug']][$key] ?? 0);
        return $vb !== $va ? $vb <=> $va : ($b['at'] <=> $a['at']);
    });
}

// 分页：每页 20 篇，批量操作只作用于当前页勾中的行
$per   = 20;
$total = count($shown);
$pages = max(1, (int) ceil($total / $per));
$page  = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$shown = array_slice($shown, ($page - 1) * $per, $per);

$rows = '';
foreach ($shown as $p) {
    $st = $views[$p['slug']] ?? ['v' => 0, 'l' => 0];
    $is_draft  = !empty($p['draft']);
    $is_future = !empty($p['future']);
    $is_hidden = !empty($p['hidden']);
    $st_label  = $is_hidden ? '已隐藏' : ($is_draft ? '草稿' : ($is_future ? '定时' : '已发布'));
    $st_class  = $is_hidden ? 'pill--hide' : ($is_draft ? 'pill--draft' : ($is_future ? 'pill--pend' : 'pill--pub'));

    $rows .= '<tr class="' . (($is_draft || $is_future || $is_hidden) ? 'is-draft' : '') . '">
      <td class="cpick"><input type="checkbox" class="abulk-pick" value="' . e($p['slug'])
        . '" aria-label="选中 ' . e($p['title']) . '"></td>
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
        ? '<tr><td colspan="8" class="cempty">没有符合条件的文章。<a href="index.php">看全部</a>。</td></tr>'
        : '<tr><td colspan="8" class="cempty">还没有文章。<a href="edit.php">写第一篇</a>。</td></tr>';
}

$catOpts = '<option value="">全部分类</option>';
foreach (array_keys(CATS) as $c) {
    $catOpts .= '<option value="' . e($c) . '"' . ($fcat === $c ? ' selected' : '') . '>' . e($c) . '</option>';
}
$stOpts = '';
foreach (['' => '全部状态', 'pub' => '只看已发布', 'draft' => '只看草稿', 'future' => '只看定时', 'hide' => '只看已隐藏'] as $v => $t) {
    $stOpts .= '<option value="' . $v . '"' . ($fst === $v ? ' selected' : '') . '>' . $t . '</option>';
}
$bulkCatOpts = '';
foreach (array_keys(CATS) as $c) {
    $bulkCatOpts .= '<option value="' . e($c) . '">' . e($c) . '</option>';
}
$sortOpts = '';
foreach (['date' => '按日期', 'views' => '按阅读', 'likes' => '按点赞'] as $v => $t) {
    $sortOpts .= '<option value="' . $v . '"' . ($fsort === $v ? ' selected' : '') . '>' . $t . '</option>';
}
$filterBar = '<form class="afilter" method="get" action="index.php">
    <input type="search" name="q" value="' . e($fq) . '" placeholder="搜标题、网址名、标签" aria-label="搜索文章">
    <select name="st" aria-label="状态">' . $stOpts . '</select>
    <select name="cat" aria-label="分类">' . $catOpts . '</select>
    <select name="sort" aria-label="排序">' . $sortOpts . '</select>
    <button class="abtn abtn--ghost" type="submit">筛选</button>'
    . ($filtered ? '<a class="afilter__clear" href="index.php">清除</a>' : '')
    . '<span class="afilter__n">' . ($filtered
        ? '筛出 ' . $total . ' / ' . count($posts) . ' 篇'
        : '共 ' . count($posts) . ' 篇') . '</span>
  </form>';

$qs = http_build_query(array_filter([
    'q' => $fq, 'st' => $fst, 'cat' => $fcat, 'sort' => $fsort === 'date' ? '' : $fsort,
], static fn($v) => $v !== ''));
$pager = '';
if ($pages > 1) {
    $pager = '<nav class="apager" aria-label="文章分页">';
    if ($page > 1) {
        $pager .= '<a href="index.php?' . ($qs !== '' ? $qs . '&' : '') . 'page=' . ($page - 1) . '">上一页</a>';
    }
    for ($p = 1; $p <= $pages; $p++) {
        $pager .= $p === $page
            ? '<span class="is-on">' . $p . '</span>'
            : '<a href="index.php?' . ($qs !== '' ? $qs . '&' : '') . 'page=' . $p . '">' . $p . '</a>';
    }
    if ($page < $pages) {
        $pager .= '<a href="index.php?' . ($qs !== '' ? $qs . '&' : '') . 'page=' . ($page + 1) . '">下一页</a>';
    }
    $pager .= '<span class="apager__n">第 ' . $page . ' / ' . $pages . ' 页</span></nav>';
}

echo adm_top('文章', 'list')
    . '<div class="ahead">
    <div>
      <h1>文章</h1>
      <p>共 ' . $sum['total'] . ' 篇已发布，' . (count($posts) - $sum['total']) . ' 篇草稿。'
      . '写完保存就出现在站点上，不用重新上传。</p>
    </div>
    <div class="ahead__act">
      <a class="abtn abtn--ghost" href="import.php" title="批量上传 Markdown 或 zip 导入文章">导入 MD</a>
      <a class="abtn abtn--ghost" href="calendar.php" title="按月查看发布与定时排期">发布日历</a>
      <a class="abtn abtn--ghost" href="health.php" title="只读检查目录权限、备份、登录失败记录等">站点体检</a>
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

echo adm_comment_hint();

foreach ($warn as $w) {
    echo '<div class="flash flash--warn">' . e($w) . '</div>';
}

echo $filterBar;

echo '<div class="atablewrap"><table class="atable atable--posts">
  <thead><tr><th class="cpick"><input type="checkbox" data-pick-all aria-label="全选"></th><th>状态</th><th>标题</th><th>分类</th><th>日期</th><th>阅读</th><th>赞</th><th>操作</th></tr></thead>
  <tbody>' . $rows . '</tbody>
</table></div>'
    . $pager
    . '<form class="abulk abulk--foot" method="post" action="index.php" data-bulk-form>
  <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
  <label class="abulk__all"><input type="checkbox" data-pick-all> 全选</label>
  <select name="cat" aria-label="批量改分类">' . $bulkCatOpts . '</select>
  <button class="abtn abtn--ghost" type="submit" name="bulk" value="cat">改分类</button>
  <input type="text" name="tag" placeholder="追加标签" aria-label="追加标签">
  <button class="abtn abtn--ghost" type="submit" name="bulk" value="tag">加标签</button>
  <button class="abtn abtn--ghost" type="submit" name="bulk" value="export">导出 MD</button>
  <button class="abtn abtn--danger" type="submit" name="bulk" value="del"
          onclick="return confirm(\'选中的文章会连文件一起删除，确定？\')">批量删除</button>
  <span class="abulk__n" data-bulk-n>已选 0 篇</span>
</form>
<script>
(function () {
  var picks = Array.prototype.slice.call(document.querySelectorAll(".abulk-pick"));
  var alls = Array.prototype.slice.call(document.querySelectorAll("[data-pick-all]"));
  var form = document.querySelector("[data-bulk-form]");
  var nEl = document.querySelector("[data-bulk-n]");
  function sync() {
    var on = picks.filter(function (c) { return c.checked; }).length;
    alls.forEach(function (a) {
      a.checked = picks.length > 0 && on === picks.length;
      a.indeterminate = on > 0 && on < picks.length;
    });
    if (nEl) nEl.textContent = "已选 " + on + " 篇";
  }
  alls.forEach(function (a) {
    a.addEventListener("change", function () {
      picks.forEach(function (c) { c.checked = a.checked; });
      sync();
    });
  });
  picks.forEach(function (c) { c.addEventListener("change", sync); });
  if (form) form.addEventListener("submit", function (e) {
    var on = picks.filter(function (c) { return c.checked; });
    if (!on.length) { e.preventDefault(); alert("先勾上要操作的文章。"); return; }
    Array.prototype.slice.call(form.querySelectorAll(\'input[name="pick[]"]\'))
      .forEach(function (i) { i.remove(); });
    on.forEach(function (c) {
      var i = document.createElement("input");
      i.type = "hidden"; i.name = "pick[]"; i.value = c.value;
      form.appendChild(i);
    });
  });
  sync();
})();
</script>'
    . adm_bottom();

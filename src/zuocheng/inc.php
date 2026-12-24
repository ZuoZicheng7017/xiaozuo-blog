<?php
/* 后台公共部分：登录校验、布局、提示语 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/tpl.php';
require_once __DIR__ . '/../inc/auth.php';
require_once __DIR__ . '/../inc/stats.php';
require_once __DIR__ . '/../inc/cover.php';
require_once __DIR__ . '/../inc/redirects.php';
require_once __DIR__ . '/../inc/comments.php';
require_once __DIR__ . '/../inc/audit.php';

function adm_flash($set = null): ?array
{
    auth_start();
    if ($set !== null) {
        $_SESSION['flash'] = $set;
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($f) ? $f : null;
}

function adm_redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

/**
 * 备份提醒：两周没导出就提一句，满 30 天换成红条。
 * 判断依据是 data/_last-backup.zip 的时间 —— backup.php 每次导出都会留一份。
 * 从来没导过的话，从站点运行那天算起。
 *
 * 为什么反复提：服务器上那份 zip 和被备份的东西在同一块盘上，主机一停就一起没了。
 * 只有下载到自己电脑里的才算备份。
 */
function adm_backup_hint(): string
{
    $f    = DATA_DIR . '/_last-backup.zip';
    $last = is_file($f) ? (int) filemtime($f) : 0;
    $ever = $last > 0;
    if (!$ever) {
        $since = strtotime(str_replace('.', '-', SINCE));
        $last  = $since !== false ? $since : time();
    }
    $days = (int) floor((time() - $last) / 86400);
    if ($days < 14) {
        return '';
    }

    $lead = $ever
        ? '上次导出备份是 ' . date('Y-m-d', $last) . '，已经 ' . $days . ' 天'
        : '站点建好到现在还没导出过备份（按建站日算已经 ' . $days . ' 天）';
    $red = $days >= 30 || !$ever;

    return '<div class="' . ($red ? 'flash flash--warn' : 'abnote') . '">
    <span>' . e($lead) . '。留在服务器上的那份不算，要下载到自己电脑里。</span>
    <a href="backup.php">现在导一份</a>
  </div>';
}

/**
 * 自动留底：距上一次超过 7 天，就在 data/_auto/ 打一份，只留最近 2 份。
 *
 * 和「导出备份」不是一回事：那份是下载到本地、防主机跑路；这份留在服务器上，
 * 防的是「忘了点」——比如误删文章、改坏了想找回上周的样子。
 * 全程静默：备份失败绝不能连累后台打不开。
 */
function adm_auto_backup(): void
{
    $dir = DATA_DIR . '/_auto';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return;
    }

    $newest = 0;
    foreach (glob($dir . '/auto-*.zip') ?: [] as $f) {
        $newest = max($newest, (int) @filemtime($f));
    }
    if ($newest > 0 && time() - $newest < 7 * 86400) {
        return;
    }

    // 上回试过没成功：24 小时内不再试，免得每次进后台都白等一次打包
    $try = $dir . '/.lasttry';
    if (is_file($try) && time() - (int) @filemtime($try) < 86400) {
        return;
    }
    @touch($try);

    require_once __DIR__ . '/../inc/zip.php';
    $files = bk_collect(25165824, $skipped);
    if (!$files) {
        return;
    }
    $files[] = ['name' => 'README.txt', 'data' => bk_readme((int) $skipped), 'mtime' => time()];
    $zip = zip_build($files);
    if ($zip === '') {
        return;
    }
    if (@file_put_contents($dir . '/auto-' . date('Ymd-Hi') . '.zip', $zip, LOCK_EX) === false) {
        return;
    }

    // 只留最近 2 份
    $all = glob($dir . '/auto-*.zip') ?: [];
    if (count($all) > 2) {
        usort($all, static fn($a, $b) => (int) @filemtime($b) <=> (int) @filemtime($a));
        foreach (array_slice($all, 2) as $old) {
            @unlink($old);
        }
    }
}

function adm_top(string $title, string $cur = ''): string
{
    // 后台列表是「刚删完就要看到结果」的地方，不能让浏览器或主机拿缓存糊弄：
    // 有些共享主机给动态页面挂 ETag + Last-Modified，刷新时直接 304 返回旧页面，
    // 看上去就是「删了又回来」。
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    adm_auto_backup();

    $tabs = [
        ['index.php', '文章', 'list'],
        ['comments.php', '评论', 'cmt'],
        ['media.php', '素材', 'img'],
        ['trends.php', '数据', 'data'],
        ['edit.php', '写新的', 'new'],
    ];
    // 待审条数直接挂在导航上，免得每次都要点进去看
    $wait = cmt_counts(cmt_load(SITE_ROOT . '/comments/data.json'))['pend'];

    $nav = '';
    foreach ($tabs as [$h, $t, $k]) {
        $cls = $k === $cur ? ' class="is-on"' : '';
        $badge = ($k === 'cmt' && $wait > 0) ? '<span class="abadge">' . $wait . '</span>' : '';
        $nav .= '<a href="' . $h . '"' . $cls . '>' . $t . $badge . '</a>';
    }

    return '<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>' . e($title) . ' - 后台</title>
<link rel="icon" type="image/svg+xml" href="../favicon.svg">
<link rel="stylesheet" href="admin.css?v=' . (is_file(__DIR__ . '/admin.css') ? substr(md5_file(__DIR__ . '/admin.css'), 0, 8) : '0') . '">
<script>
/* 站点和后台共用 yb-theme；先设再画，避免从文章页点进来闪一下白 */
try {
  var t = localStorage.getItem("yb-theme");
  if (!t) t = matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
  if (t === "dark") document.documentElement.setAttribute("data-theme", "dark");
} catch (e) {}
</script>
</head>
<body>
<header class="abar">
  <div class="abar__in">
    <a class="abar__logo" href="index.php">' . icon('pen', 15) . '<span>' . e(SITE_NAME) . ' · 后台</span></a>
    <nav class="abar__nav">' . $nav . '</nav>
    <div class="abar__right">
      <a href="links.php" title="维护前台友链与留言板入口">友链</a>
      <a href="audit.php" title="登录、保存、删除等关键操作记录">操作记录</a>
      <a href="password.php" title="修改后台密码">改密码</a>
      <a href="../index.html" target="_blank" rel="noopener">看站点</a>
      <a href="logout.php">退出</a>
    </div>
  </div>
</header>
<main class="amain">' . adm_backup_hint();
}

function adm_bottom(): string
{
    return '</main>
<footer class="afoot">写完点保存就上线，不用再跑生成器，也不用 FTP。</footer>
</body>
</html>';
}

/**
 * 今日新评论摘要：后台首页一眼看到今天多了几条、其中几条待审。
 * 只读 comments/data.json，不联网、不写文件，读不到就安静跳过。
 */
function adm_comment_hint(): string
{
    $f = SITE_ROOT . '/comments/data.json';
    if (!is_file($f)) {
        return '';
    }
    $all = cmt_load($f);
    $today = date('Y-m-d');
    $n = 0;
    $pend = 0;
    foreach ($all['items'] as $list) {
        foreach ($list as $c) {
            if (!isset($c['t']) || date('Y-m-d', (int) $c['t']) !== $today) {
                continue;
            }
            $n++;
            if (cmt_state($c) === 'pend') {
                $pend++;
            }
        }
    }
    if ($n === 0) {
        return '';
    }
    return '<div class="abnote"><span>今天有 ' . $n . ' 条新评论'
        . ($pend > 0 ? '，其中 ' . $pend . ' 条待审' : '')
        . '。</span><a href="comments.php?tab=' . ($pend > 0 ? 'pend' : 'pub') . '">去看看</a></div>';
}

function adm_flash_html(): string
{
    $f = adm_flash();
    if (!$f) {
        return '';
    }
    $ok = !empty($f['ok']);
    return '<div class="flash ' . ($ok ? 'flash--ok' : 'flash--err') . '">' . e((string)($f['msg'] ?? ''))
        . '</div>';
}

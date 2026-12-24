<?php
/* 文章修订历史：查看旧版本，一键恢复 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/revisions.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$slug = trim((string)($_GET['slug'] ?? $_POST['slug'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
    adm_flash(['ok' => false, 'msg' => '网址名不合法。']);
    adm_redirect('index.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok()) {
        adm_flash(['ok' => false, 'msg' => '页面过期了，刷新再试。']);
    } else {
        $f = (string)($_POST['f'] ?? '');
        if (rev_restore($slug, $f)) {
            posts_flush();
            @unlink(SITE_ROOT . '/assets/og/' . $slug . '.png');
            adm_flash(['ok' => true, 'msg' => '已把《' . $slug . '》恢复到 ' . substr($f, 0, 15) . ' 的版本。当前内容也留了一份历史，可以随时再切回来。']);
            adm_redirect('edit.php?slug=' . rawurlencode($slug));
        } else {
            adm_flash(['ok' => false, 'msg' => '恢复失败：版本不存在，或 content/ 目录不可写。']);
        }
    }
    adm_redirect('revisions.php?slug=' . rawurlencode($slug));
}

$list  = rev_list($slug);
$view  = (string)($_GET['view'] ?? '');
$diff  = (string)($_GET['diff'] ?? '');
$raw   = $view !== '' ? rev_read($slug, $view) : null;
$posts = posts_index(true);
$title = $slug;
foreach ($posts as $p) {
    if ($p['slug'] === $slug) {
        $title = $p['title'];
        break;
    }
}

echo adm_top('修订历史 · ' . $title, 'list')
    . '<div class="ahead"><div><h1>修订历史</h1><p>《' . e($title) . '》· /posts/' . e($slug)
    . '.html —— 每次保存前的旧版本会自动留底，最多保留 ' . REV_KEEP . ' 份。</p></div>'
    . '<div class="ahead__act"><a class="abtn abtn--ghost" href="edit.php?slug=' . rawurlencode($slug)
    . '">回到编辑</a><a class="abtn abtn--ghost" href="index.php">回列表</a></div></div>'
    . adm_flash_html();

if ($diff !== '' && rev_valid($diff)) {
    $old = rev_read($slug, $diff);
    $cur = CONTENT_DIR . '/' . $slug . '.md';
    $new = is_file($cur) ? (string) @file_get_contents($cur) : '';
    if ($old === null) {
        adm_flash(['ok' => false, 'msg' => '找不到这个历史版本。']);
        adm_redirect('revisions.php?slug=' . rawurlencode($slug));
    }
    $lines = rev_diff($old, $new);
    $add = 0;
    $del = 0;
    $body = '';
    $no = 0;
    foreach ($lines as [$mark, $text]) {
        if ($mark === '=') {
            $no++;
            $body .= '<div class="diff__l"><i>' . $no . '</i><u></u><span>' . e($text) . '</span></div>';
        } elseif ($mark === '-') {
            $del++;
            $body .= '<div class="diff__l is-del"><i></i><u>−</u><span>' . e($text) . '</span></div>';
        } else {
            $add++;
            $no++;
            $body .= '<div class="diff__l is-add"><i>' . $no . '</i><u>+</u><span>' . e($text) . '</span></div>';
        }
    }
    echo '<div class="ahead"><div><h2>对比 · ' . e($diff) . ' → 当前版本</h2>'
        . '<p>红色是这一版里有、现在删掉的；绿色是后来新增的。共 <b class="diff__add">+' . $add
        . '</b> / <b class="diff__del">−' . $del . '</b> 行。</p></div>'
        . '<div class="ahead__act"><a class="abtn abtn--ghost" href="revisions.php?slug='
        . rawurlencode($slug) . '">返回列表</a></div></div>'
        . '<div class="diff">' . $body . '</div>';
} elseif ($raw !== null) {
    echo '<div class="ahead"><div><h2>' . e($view) . '</h2><p>下面是这一版的完整 Markdown 原文，可直接全选复制。</p></div>'
        . '<div class="ahead__act"><a class="abtn abtn--ghost" href="revisions.php?slug='
        . rawurlencode($slug) . '">返回列表</a></div></div>'
        . '<pre class="revraw">' . e($raw) . '</pre>';
} elseif (!$list) {
    echo '<div class="flash flash--warn">还没有历史版本。下次改动并保存这篇文章后，改动前的那一版就会出现在这里。</div>';
} else {
    $rows = '';
    foreach ($list as $i => $r) {
        $rows .= '<tr>
      <td class="cdate">' . date('Y-m-d H:i', $r['at']) . '</td>
      <td class="cti">' . e($r['title'] !== '' ? $r['title'] : '（无标题）')
        . '<em>' . e($r['name']) . ' · ' . round($r['size'] / 1024, 1) . ' KB</em></td>
      <td class="cact">
        <a href="revisions.php?slug=' . rawurlencode($slug) . '&diff=' . rawurlencode($r['name']) . '">对比当前</a>
        <a href="revisions.php?slug=' . rawurlencode($slug) . '&view=' . rawurlencode($r['name']) . '">查看原文</a>
        <form method="post" action="revisions.php?slug=' . rawurlencode($slug) . '" class="ainline"
              onsubmit="return confirm(\'把这一版恢复成当前文章？当前内容会先存进历史。\')">
          <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
          <input type="hidden" name="slug" value="' . e($slug) . '">
          <input type="hidden" name="f" value="' . e($r['name']) . '">
          <button type="submit" class="clink">恢复此版</button>
        </form>
      </td>
    </tr>';
    }
    echo '<div class="atablewrap"><table class="atable">
  <thead><tr><th>留底时间</th><th>当时的标题 / 版本文件</th><th>操作</th></tr></thead>
  <tbody>' . $rows . '</tbody>
</table></div>';
}

echo adm_bottom();

<?php
/* 后台友链管理：增删 data/links.json，最多 30 条 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/links.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$err = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_ok()) {
        $err = '表单过期了，刷新页面再试。';
    } else {
        $list = links_read();
        $act = (string) ($_POST['act'] ?? '');
        if ($act === 'add') {
            $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 30);
            $url  = trim((string) ($_POST['url'] ?? ''));
            $desc = mb_substr(trim((string) ($_POST['desc'] ?? '')), 0, 120);
            if ($name === '' || $url === '') {
                $err = '站名和地址都要填。';
            } elseif (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                $err = '地址要写完整的 http:// 或 https:// 开头。';
            } elseif (count($list) >= 30) {
                $err = '友链最多 30 条，先删几条再加。';
            } else {
                foreach ($list as $x) {
                    if ($x['url'] === $url || $x['name'] === $name) {
                        $err = '这条友链已经加过了。';
                        break;
                    }
                }
                if ($err === '') {
                    $list[] = ['name' => $name, 'url' => $url, 'desc' => $desc, 'at' => time()];
                    if (links_save($list)) {
                        audit_log('links', '添加友链 ' . $name . ' ' . $url);
                        adm_flash(['ok' => true, 'msg' => '已加上「' . $name . '」，前台 /links.html 可见。']);
                        adm_redirect('links.php');
                    }
                    $err = '写不进 data/links.json，检查 data/ 目录权限。';
                }
            }
        } elseif ($act === 'del') {
            $url = trim((string) ($_POST['url'] ?? ''));
            $before = count($list);
            $list = array_values(array_filter($list, static fn($x) => $x['url'] !== $url));
            if (count($list) !== $before) {
                links_save($list);
                audit_log('links', '删除友链 ' . $url);
                adm_flash(['ok' => true, 'msg' => '已删掉这条友链。']);
                adm_redirect('links.php');
            }
            $err = '没找到这条友链。';
        }
    }
}

$items = links_read();
$rows = '';
foreach ($items as $x) {
    $rows .= '<tr>'
        . '<td class="cti"><b>' . e($x['name']) . '</b><em>' . e($x['desc']) . '</em></td>'
        . '<td class="cti"><a href="' . e($x['url']) . '" target="_blank" rel="noopener noreferrer">'
        . e($x['url']) . '</a></td>'
        . '<td class="cdate">' . ($x['at'] ? date('Y-m-d', $x['at']) : '—') . '</td>'
        . '<td class="cact"><form method="post" action="links.php"'
        . ' onsubmit="return confirm(\'确定删掉这条友链？\')">'
        . '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'
        . '<input type="hidden" name="act" value="del">'
        . '<input type="hidden" name="url" value="' . e($x['url']) . '">'
        . '<button type="submit" class="clink clink--del">删</button></form></td>'
        . '</tr>';
}
if ($rows === '') {
    $rows = '<tr><td colspan="4" class="cempty">还没有友链，在下面加第一条。</td></tr>';
}

echo adm_top('友链管理', 'links')
    . '<div class="ahead"><div><h1>友链管理</h1>'
    . '<p>前台 <a href="../links.html" target="_blank" rel="noopener">/links.html</a> 读取这里的列表，'
    . '访客留言板在 <a href="../guestbook.html" target="_blank" rel="noopener">/guestbook.html</a>。</p></div>'
    . '<div class="ahead__act"><a class="abtn abtn--ghost" href="comments.php?tab=all">看留言</a></div></div>'
    . adm_flash_html()
    . ($err !== '' ? '<div class="flash flash--err">' . e($err) . '</div>' : '')
    . '<div class="atablewrap"><table class="atable">'
    . '<thead><tr><th>站名</th><th>地址</th><th>添加日期</th><th>操作</th></tr></thead>'
    . '<tbody>' . $rows . '</tbody></table></div>'
    . '<div class="acard"><form method="post" action="links.php" class="apwd">'
    . '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'
    . '<input type="hidden" name="act" value="add">'
    . '<label class="afield"><span>站名</span><input type="text" name="name" maxlength="30" required placeholder="对方博客名字"></label>'
    . '<label class="afield"><span>地址</span><input type="url" name="url" required placeholder="https://example.com/"></label>'
    . '<label class="afield"><span>一句话介绍（可留空）</span><input type="text" name="desc" maxlength="120" placeholder="写点什么"></label>'
    . '<button class="abtn abtn--go" type="submit">添加友链</button>'
    . '</form></div>'
    . adm_bottom();

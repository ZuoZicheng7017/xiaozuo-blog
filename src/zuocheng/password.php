<?php
/* 后台修改密码：需旧密码，新密码至少 8 位，成功后重建会话并记审计。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/audit.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$err = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_ok()) {
        $err = '表单过期了，刷新页面再试。';
    } else {
        $r = auth_change_password(
            (string) ($_POST['old'] ?? ''),
            (string) ($_POST['new'] ?? ''),
            (string) ($_POST['new2'] ?? '')
        );
        if ($r['ok']) {
            audit_log('password', '后台密码已更新');
            adm_flash(['ok' => true, 'msg' => '密码已改好，当前登录仍然有效。']);
            adm_redirect('index.php');
        }
        $err = $r['err'];
    }
}

echo adm_top('修改密码', 'pwd')
    . '<div class="ahead"><div><h1>修改密码</h1>'
    . '<p>密码以哈希形式存在 <code>data/auth.php</code>，改完立即生效，不用重启。</p></div></div>'
    . adm_flash_html()
    . ($err !== '' ? '<div class="flash flash--err">' . e($err) . '</div>' : '')
    . '<div class="acard">'
    . '<form method="post" action="password.php" autocomplete="off" class="apwd">'
    . '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'
    . '<label class="afield"><span>当前密码</span>'
    . '<input type="password" name="old" required autofocus autocomplete="current-password"></label>'
    . '<label class="afield"><span>新密码（至少 8 位）</span>'
    . '<input type="password" name="new" minlength="8" required autocomplete="new-password"></label>'
    . '<label class="afield"><span>再输一次新密码</span>'
    . '<input type="password" name="new2" minlength="8" required autocomplete="new-password"></label>'
    . '<button class="abtn abtn--go" type="submit">改密码</button>'
    . '</form>'
    . '<p class="apwd__tip">忘了密码就在文件管理器里删掉 <code>data/auth.php</code>，下次进后台会重新让你设置。</p>'
    . '</div>'
    . adm_bottom();

<?php
/* 会话统一从这里开。
   之前后台和阅读数各开各的：后台用 xz_sid，统计那边直接 session_start() 用了默认
   的 PHPSESSID，结果同一次访问里有两个会话——登录态在 xz_sid 里，统计读不到，
   文章页也判断不出"作者已登录"。所以只留这一个入口。 */

declare(strict_types=1);

function site_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    @session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $secure,
    ]);
    @session_name('xz_sid');
    @session_start();
}

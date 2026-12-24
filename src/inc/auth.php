<?php
/* 后台登录态：密码哈希存在 data/auth.php 里。
   那个文件是 PHP，直接访问只会执行并输出空，不会把哈希漏出去。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/session.php';

function auth_start(): void
{
    site_session_start();
}

function auth_file(): string
{
    return DATA_DIR . '/auth.php';
}

function auth_config(): ?array
{
    $f = auth_file();
    if (!is_file($f)) {
        return null;
    }
    $data = @include $f;
    return is_array($data) ? $data : null;
}

function auth_ready(): bool
{
    $c = auth_config();
    return $c !== null && !empty($c['hash']);
}

/** 首次设置密码：只在还没有 auth.php 时可用 */
function auth_setup(string $pass): bool
{
    if (auth_ready() || mb_strlen($pass) < 6) {
        return false;
    }
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0755, true);
    }
    $hash = password_hash($pass, PASSWORD_DEFAULT);
    $php = "<?php\n// 后台密码哈希，删掉这个文件就能重新设置密码\nreturn "
        . var_export(['hash' => $hash, 'at' => date('c')], true) . ";\n";
    return @file_put_contents(auth_file(), $php) !== false;
}

function auth_login(string $pass): bool
{
    $c = auth_config();
    if (!$c || empty($c['hash'])) {
        return false;
    }
    if (!password_verify($pass, $c['hash'])) {
        return false;
    }
    auth_start();
    session_regenerate_id(true);
    $_SESSION['ok'] = true;
    $_SESSION['t'] = time();
    return true;
}

/** 登录后修改密码：校验旧密码，原子写回哈希并重建会话 */
function auth_change_password(string $old, string $new, string $new2): array
{
    $c = auth_config();
    if (!$c || empty($c['hash'])) {
        return ['ok' => false, 'err' => '还没有设置密码。'];
    }
    if (!password_verify($old, (string) $c['hash'])) {
        return ['ok' => false, 'err' => '旧密码不对。'];
    }
    if (mb_strlen($new) < 8) {
        return ['ok' => false, 'err' => '新密码至少 8 位。'];
    }
    if ($new !== $new2) {
        return ['ok' => false, 'err' => '两次输入的新密码不一样。'];
    }
    if (password_verify($new, (string) $c['hash'])) {
        return ['ok' => false, 'err' => '新密码和旧密码一样，换一个吧。'];
    }
    $hash = password_hash($new, PASSWORD_DEFAULT);
    $php = "<?php\n// 后台密码哈希，删掉这个文件就能重新设置密码\nreturn "
        . var_export(['hash' => $hash, 'at' => date('c')], true) . ";\n";
    $tmp = auth_file() . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $php, LOCK_EX) === false || !@rename($tmp, auth_file())) {
        @unlink($tmp);
        return ['ok' => false, 'err' => '写不进 data/auth.php，检查 data/ 目录权限（755 或 775）。'];
    }
    auth_start();
    session_regenerate_id(true);
    $_SESSION['ok'] = true;
    $_SESSION['t'] = time();
    return ['ok' => true, 'err' => ''];
}

function auth_logged(): bool
{
    auth_start();
    return !empty($_SESSION['ok']);
}

function auth_logout(): void
{
    auth_start();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '',
            (bool)$p['secure'], (bool)$p['httponly']);
    }
    @session_destroy();
}

function csrf_token(): string
{
    auth_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_ok(): bool
{
    auth_start();
    $t = (string)($_POST['csrf'] ?? '');
    return $t !== '' && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

/** 登录失败节流：按来源 IP 分开记，谁试错锁谁；已登录会话永远豁免 */
function auth_throttle_file(): string
{
    return DATA_DIR . '/throttle.json';
}

/** 只取 REMOTE_ADDR，不看可伪造的 X-Forwarded-For */
function auth_throttle_key(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    return substr(hash('sha256', $ip . '|xz-login-throttle'), 0, 16);
}

function auth_throttle_load(): array
{
    $f = auth_throttle_file();
    if (!is_file($f)) {
        return [];
    }
    $d = json_decode((string)@file_get_contents($f), true);
    return is_array($d) ? $d : [];
}

function auth_throttle(): int
{
    if (auth_logged()) {
        return 0;   // 站长已经登录，别人乱试不能把他锁在外面
    }
    $d = auth_throttle_load();
    $k = auth_throttle_key();
    if (!isset($d[$k]) || !is_array($d[$k])) {
        return 0;
    }
    $r = $d[$k];
    if ((int)($r['n'] ?? 0) >= 5) {
        return max(0, 60 - (time() - (int)($r['t'] ?? 0)));
    }
    return 0;
}

function auth_throttle_hit(bool $ok): void
{
    $f = auth_throttle_file();
    $k = auth_throttle_key();
    $d = auth_throttle_load();

    if ($ok) {
        // 只清这个 IP 的失败记录，不影响别人
        unset($d[$k]);
    } else {
        if (!auth_logged()) {
            if (!is_dir(DATA_DIR)) {
                @mkdir(DATA_DIR, 0755, true);
            }
            $r = isset($d[$k]) && is_array($d[$k]) ? $d[$k] : ['n' => 0, 't' => 0];
            if (time() - (int)$r['t'] > 60) {
                $r = ['n' => 0, 't' => time()];
            }
            $r['n'] = (int)$r['n'] + 1;
            $r['t'] = time();
            $d[$k] = $r;
        }
    }

    // 顺手清掉过期（24 小时前）的条目，文件不会无限长大
    $now = time();
    foreach ($d as $kk => $vv) {
        if (!is_array($vv) || $now - (int)($vv['t'] ?? 0) > 86400) {
            unset($d[$kk]);
        }
    }
    if (count($d) > 200) {
        uasort($d, static fn($a, $b) => ((int)($a['t'] ?? 0)) <=> ((int)($b['t'] ?? 0)));
        $d = array_slice($d, -200, null, true);
    }
    if ($d) {
        @file_put_contents($f, json_encode($d), LOCK_EX);
    } else {
        @unlink($f);
    }
}

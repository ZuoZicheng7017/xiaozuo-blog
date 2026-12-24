<?php
/* 后台操作审计：只追加，不提供删除入口。
   每行一条 JSON：时间、动作、摘要、来源 IP 哈希前 10 位（不存明文 IP）。
   写不进去时静默跳过，绝不能连累正常保存、删除或登录。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

function audit_file(): string
{
    return DATA_DIR . '/audit.jsonl';
}

function audit_log(string $act, string $detail = ''): void
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $row = [
        't' => time(),
        'a' => substr(preg_replace('/[^a-z0-9_-]/i', '', $act) ?? '', 0, 32),
        'd' => mb_substr(str_replace(["\r", "\n"], ' ', $detail), 0, 200),
        'k' => substr(hash('sha256', $ip . '|xz-audit'), 0, 10),
    ];
    $dir = dirname(audit_file());
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return;
    }
    $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($line === false) {
        return;
    }
    @file_put_contents(audit_file(), $line . "\n", FILE_APPEND | LOCK_EX);

    // 只留最近 400 条：后台是单机工具，不用无限攒日志
    $lines = @file(audit_file(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines) && count($lines) > 400) {
        @file_put_contents(audit_file(), implode("\n", array_slice($lines, -400)) . "\n", LOCK_EX);
    }
}

/** 倒序读取最近 $limit 条，返回 [['t'=>int,'a'=>string,'d'=>string,'k'=>string], ...] */
function audit_read(int $limit = 120): array
{
    $lines = @file(audit_file(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines) || !$lines) {
        return [];
    }
    $out = [];
    foreach (array_reverse($lines) as $ln) {
        $d = json_decode($ln, true);
        if (is_array($d) && isset($d['t'], $d['a'])) {
            $out[] = $d;
        }
        if (count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

function audit_label(string $act): string
{
    $map = [
        'login'      => '登录成功',
        'login_fail' => '登录失败',
        'password'   => '修改密码',
        'save'       => '保存文章',
        'delete'     => '删除文章',
        'unhide'     => '恢复显示',
        'bulk'       => '批量操作',
        'import'     => '导入文章',
        'comment'    => '评论审核',
        'media'      => '素材清理',
        'backup'     => '备份恢复',
        'links'      => '友链管理',
        'indexnow'   => '推送收录',
    ];
    return $map[$act] ?? $act;
}

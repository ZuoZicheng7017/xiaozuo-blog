<?php
/* 后台操作审计：只读列表，按时间倒序展示最近 120 条关键操作。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/audit.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$rows = audit_read(120);
$body = '';
foreach ($rows as $r) {
    $body .= '<tr>'
        . '<td class="cdate">' . date('Y-m-d H:i', (int) $r['t']) . '</td>'
        . '<td class="cst"><span class="pill pill--pub">' . e(audit_label((string) $r['a'])) . '</span></td>'
        . '<td class="cti">' . e((string)($r['d'] ?? '')) . '</td>'
        . '<td class="cnum"><code>' . e((string)($r['k'] ?? '')) . '</code></td>'
        . '</tr>';
}
if ($body === '') {
    $body = '<tr><td colspan="4" class="cempty">还没有操作记录。从下一次保存文章、删除或登录开始记。</td></tr>';
}

echo adm_top('操作记录', 'audit')
    . '<div class="ahead"><div><h1>操作记录</h1>'
    . '<p>只追加，最近 120 条。记录登录、保存、删除、批量操作、导入、备份恢复、改密码、友链与评论审核。</p></div>'
    . '<div class="ahead__act"><a class="abtn abtn--ghost" href="health.php">站点体检</a></div></div>'
    . adm_flash_html()
    . '<div class="atablewrap"><table class="atable">'
    . '<thead><tr><th>时间</th><th>动作</th><th>详情</th><th>来源</th></tr></thead>'
    . '<tbody>' . $body . '</tbody></table></div>'
    . adm_bottom();

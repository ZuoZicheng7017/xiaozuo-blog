<?php
/* 后台 Markdown 实时预览：复用前台同一个解析器，保证预览与站点显示一致 */
declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/md.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

function prev_out(array $d): void
{
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!auth_logged()) {
    prev_out(['ok' => false, 'err' => '登录已过期，刷新后台重新登录。']);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_ok()) {
    prev_out(['ok' => false, 'err' => '页面过期了，刷新一下再试。']);
}
$md = (string)($_POST['md'] ?? '');
if (strlen($md) > 500000) {
    prev_out(['ok' => false, 'err' => '正文太长了，超出预览上限。']);
}

[$html] = md_to_html($md);
prev_out(['ok' => true, 'html' => $html]);

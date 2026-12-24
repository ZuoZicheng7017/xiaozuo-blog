<?php
/* 服务端草稿接口：登录 + CSRF 后读写 data/drafts/*.json */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/drafts.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function d_json(array $a, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!auth_logged()) {
    d_json(['ok' => false, 'err' => '登录过期了。'], 401);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_ok()) {
    d_json(['ok' => false, 'err' => '页面过期了，刷新再试。'], 403);
}

$act  = (string)($_POST['act'] ?? '');
$slug = trim((string)($_POST['slug'] ?? ''));
if ($slug !== '' && !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $slug)) {
    d_json(['ok' => false, 'err' => '网址名不合法。'], 400);
}

if ($act === 'load') {
    $d = draft_load($slug);
    d_json(['ok' => true, 'draft' => $d]);
}
if ($act === 'clear') {
    draft_clear($slug);
    d_json(['ok' => true]);
}
if ($act === 'save') {
    $data = [
        'title'   => (string)($_POST['title'] ?? ''),
        'date'    => (string)($_POST['date'] ?? ''),
        'cat'     => (string)($_POST['cat'] ?? ''),
        'tags'    => trim(preg_replace('/\s*[,，、;；]+\s*/u', ', ', trim((string)($_POST['tags'] ?? ''))) ?? ''),
        'lead'    => (string)($_POST['lead'] ?? ''),
        'read'    => (string)($_POST['read'] ?? ''),
        'publish' => (string)($_POST['publish'] ?? ''),
        'draft'   => !empty($_POST['draft']),
        'pin'     => !empty($_POST['pin']),
        'body'    => (string)($_POST['body'] ?? ''),
    ];
    if (!draft_save($slug, $data)) {
        d_json(['ok' => false, 'err' => '草稿写不进去，检查 data/ 权限或正文是否过大。'], 500);
    }
    d_json(['ok' => true, 'at' => time()]);
}
d_json(['ok' => false, 'err' => '不支持的操作。'], 400);

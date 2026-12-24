<?php
/* 单篇 Markdown 源文下载：/md/<slug>.md
   为什么不让它直接指到 content/ 目录：那个目录被 .htaccess 整个 Deny 掉了——
   里面躺着草稿，能直接下载就等于泄稿。所以公开下载走这个脚本，
   已发布的给，草稿只有登录后才给。 */

declare(strict_types=1);

require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/posts.php';

$slug = (string)($_GET['slug'] ?? '');
$post = post_get($slug);

if ($post === null || (!empty($post['draft']) && !auth_logged())) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "这篇没有可下载的源文。\n";
    exit;
}

$file = CONTENT_DIR . '/' . $slug . '.md';
if (!is_file($file)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "源文文件不在了。\n";
    exit;
}

header('Content-Type: text/markdown; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $slug . '.md"');
header('Content-Length: ' . (string)filesize($file));
header('X-Content-Type-Options: nosniff');
readfile($file);

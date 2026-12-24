<?php
/* 点赞接口：POST {slug}，返回最新数字。
   同一个浏览器对同一篇只算一次，靠 session 记，不写 cookie 追踪。 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/stats.php';
require_once __DIR__ . '/../inc/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => '只接受 POST']);
    exit;
}

$slug = '';
if (!empty($_POST['slug'])) {
    $slug = (string)$_POST['slug'];
} else {
    $raw = file_get_contents('php://input');
    $j = json_decode((string)$raw, true);
    if (is_array($j) && !empty($j['slug'])) {
        $slug = (string)$j['slug'];
    }
}

if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'msg' => '参数不对']);
    exit;
}

/* 有用 / 没用：和点赞共用一份计数文件，但各自独立防重复。
   同一篇只能投一次，两个按钮互斥；后端只存总数，不存 IP / UA。 */
$kind = (string)($_POST['kind'] ?? '');
if ($kind === 'u' || $kind === 'n') {
    auth_start();
    $fb = $_SESSION['fb'] ?? [];
    if (!is_array($fb)) {
        $fb = [];
    }
    if (isset($fb[$slug])) {
        echo json_encode(['ok' => true, 'voted' => (string)$fb[$slug]] + stats_of($slug));
        exit;
    }
    $fb[$slug] = $kind;
    if (count($fb) > 300) {
        $fb = array_slice($fb, -300, null, true);
    }
    $_SESSION['fb'] = $fb;
    echo json_encode(['ok' => true, 'voted' => $kind] + stats_update($slug, $kind, 1));
    exit;
}

auth_start();
$liked = $_SESSION['liked'] ?? [];
if (!is_array($liked)) {
    $liked = [];
}

if (in_array($slug, $liked, true)) {
    echo json_encode(['ok' => true, 'liked' => true] + stats_of($slug));
    exit;
}

$liked[] = $slug;
if (count($liked) > 300) {
    $liked = array_slice($liked, -300);
}
$_SESSION['liked'] = $liked;

$st = stats_update($slug, 'l', 1);
echo json_encode(['ok' => true, 'liked' => true, 'v' => $st['v'], 'l' => $st['l']]);

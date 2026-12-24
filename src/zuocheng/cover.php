<?php
/* 写作页的「封面图」那一栏走后端。三个动作：
     upload  传一张自己的图，裁成 1200×1200 存进 assets/covers/
     random  从 picsum 抓一张随机图（贴题图源作为备用）
     reset   删掉图片，回到自动生成的 SVG 占位封面
   统一返回 JSON：{ok, url, kind, msg}
   url 是相对 /zuocheng/ 的，写作页直接拿来换 <img>。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

const COV_CAP = 8388608;   // 8MB，实际还会被 upload_max_filesize 卡

function cv_json(array $a, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
}

function cv_err(string $msg, int $code = 400): void
{
    cv_json(['ok' => false, 'err' => $msg], $code);
}

if (!auth_logged()) {
    cv_err('登录过期了，重新登录一次。', 401);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    cv_err('只接受 POST。', 405);
}
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    cv_err('文件太大，服务器这一关就没过（上限 ' . ini_get('post_max_size') . '）。', 413);
}
if (!csrf_ok()) {
    cv_err('页面过期了，刷新再试。', 403);
}

$slug = trim((string)($_POST['slug'] ?? ''));
if (!preg_match('/^[a-z0-9][a-z0-9-]{1,60}$/', $slug)) {
    cv_err('先把网址名填好（英文小写、数字、短横线），封面要跟它一起存。');
}
$act = (string)($_POST['act'] ?? '');

$dir = SITE_ROOT . '/assets/covers';
if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    cv_err('建不了 assets/covers 目录，检查 assets 的权限。', 500);
}
if (!is_writable($dir)) {
    cv_err('assets/covers 不可写，把权限改成 755。', 500);
}

/** 统一回话：文件时间带上，免得浏览器拿缓存里的旧图 */
function cv_done(string $slug, string $msg): void
{
    $f = cover_file($slug);
    cv_json([
        'ok'   => true,
        'url'  => '../' . cover_url($slug),
        'kind' => $f !== '' ? strtolower(pathinfo($f, PATHINFO_EXTENSION)) : 'none',
        'msg'  => $msg,
    ]);
}

if ($act === 'random') {
    if (cover_random($slug, true)) {
        cv_done($slug, '换好了。这张是随机抓的，不满意再点一次。');
    }
    cv_err('没抓到图。可能是主机不允许连外网，或者这会儿网络不通 —— 直接传一张本地图也一样。', 502);
}

if ($act === 'reset') {
    $cat = (string)($_POST['cat'] ?? '');
    if (!cover_reset($slug, isset(CATS[$cat]) ? ['cat' => $cat] : [])) {
        cv_err('删是删了，但占位封面没画出来，检查 assets/covers 的权限。', 500);
    }
    cv_done($slug, '已回到自动生成的占位封面。以后保存这篇也不会再自动抓图。');
}

if ($act !== 'upload') {
    cv_err('不认识这个操作。');
}

$f = $_FILES['file'] ?? null;
if (!is_array($f)) {
    cv_err('没有收到文件。');
}
if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $map = [
        UPLOAD_ERR_INI_SIZE   => '超过服务器限制（upload_max_filesize = ' . ini_get('upload_max_filesize') . '）',
        UPLOAD_ERR_FORM_SIZE  => '超过表单限制',
        UPLOAD_ERR_PARTIAL    => '只传了一半，重试一次',
        UPLOAD_ERR_NO_FILE    => '没有选择文件',
        UPLOAD_ERR_NO_TMP_DIR => '服务器没有临时目录',
        UPLOAD_ERR_CANT_WRITE => '临时目录不可写',
        UPLOAD_ERR_EXTENSION  => '被 PHP 扩展拦下了',
    ];
    cv_err($map[$f['error']] ?? '上传失败（错误码 ' . $f['error'] . '）');
}

$tmp  = (string)$f['tmp_name'];
$size = (int)$f['size'];
if ($size <= 0) {
    cv_err('空文件。');
}
if ($size > COV_CAP) {
    cv_err('封面不用太大，' . round(COV_CAP / 1048576) . ' MB 以内就行。');
}
if (!is_uploaded_file($tmp)) {
    cv_err('上传来源不对。');
}

$info = @getimagesize($tmp);
$allow = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
if ($info === false || !isset($allow[$info[2]])) {
    cv_err('只支持 JPG / PNG / WebP / GIF。');
}

if (!cover_store($slug, $tmp)) {
    cv_err('处理失败了。如果这张图特别大或特别怪，换一张再试。', 500);
}
// 顺手把三档 WebP 缩略图备好，别等访客第一次打开时再现场算。
// 生成前先清旧的：变体按文件名复用，不清就会拿新图配旧缩略图。
cover_drop_thumbs($slug);
cover_srcset($slug);
cv_done($slug, '封面换好了，' . COVER_SIZE . '×' . COVER_SIZE . '、'
    . round(filesize($dir . '/' . $slug . '.jpg') / 1024) . ' KB。');

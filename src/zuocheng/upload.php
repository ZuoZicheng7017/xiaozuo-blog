<?php
/* 后台图片上传：编辑器里点「插入图片」或直接把图拖进正文框，走这里。
   返回 JSON：{ok, url, md, w, h, kb}
   url 是相对 /posts/ 的路径（文章页在 posts/ 下面，所以是 ../assets/img/...） */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

const IMG_MAX_W = 1600;      // 超过这个宽度就缩一下，手机截图动辄 2400px
const IMG_CAP   = 4194304;   // 硬上限 4MB，实际还会被服务器 upload_max_filesize 卡住

function u_json(array $a, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
}

function u_err(string $msg, int $code = 400): void
{
    u_json(['ok' => false, 'err' => $msg], $code);
}

/** 把 php.ini 里的 "2M" 换算成字节，好把限制说清楚 */
function u_ini_bytes(string $v): int
{
    $v = trim($v);
    if ($v === '') {
        return 0;
    }
    $n = (int)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;
        // no break
        case 'm': $n *= 1024;
        // no break
        case 'k': $n *= 1024;
    }
    return $n;
}

if (!auth_logged()) {
    u_err('登录过期了，重新登录一次。', 401);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    u_err('只接受 POST。', 405);
}

// POST 超过 post_max_size 时 PHP 会把 $_POST/$_FILES 全部清空，先认出来
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    u_err('文件太大，服务器这一关就没过（上限 ' . ini_get('post_max_size') . '）。', 413);
}
if (!csrf_ok()) {
    u_err('页面过期了，刷新再试。', 403);
}

$f = $_FILES['file'] ?? null;
if (!is_array($f)) {
    u_err('没有收到文件。');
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
    u_err($map[$f['error']] ?? '上传失败（错误码 ' . $f['error'] . '）');
}

$tmp  = (string)$f['tmp_name'];
$size = (int)$f['size'];
$ini  = u_ini_bytes((string)ini_get('upload_max_filesize'));
$cap  = $ini > 0 ? min($ini, IMG_CAP) : IMG_CAP;
if ($size <= 0) {
    u_err('空文件。');
}
if ($size > $cap) {
    u_err('图片不能超过 ' . round($cap / 1048576, 1) . ' MB。');
}
if (!is_uploaded_file($tmp)) {
    u_err('上传来源不对。');
}

// 只认这四种：SVG 能带脚本，站内不需要它（封面本来就会自动生成）
$allow = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];
$mime = '';
if (class_exists('finfo')) {
    $fi = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$fi->file($tmp);
}
$info = @getimagesize($tmp);
if ($info === false || empty($info[0]) || empty($info[1])) {
    u_err('这不是一张能识别的图片。');
}
$ext = $allow[$mime] ?? '';
if ($ext === '') {
    // finfo 不可用时退回 getimagesize 的判断
    $byType = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    $ext = $byType[$info[2]] ?? '';
}
if ($ext === '') {
    u_err('只支持 JPG / PNG / WebP / GIF。');
}

$dirRel = 'assets/img/' . date('Y-m');
$dirAbs = SITE_ROOT . '/' . $dirRel;
if (!is_dir($dirAbs) && !@mkdir($dirAbs, 0755, true)) {
    u_err('建不了 ' . $dirRel . ' 目录，检查 assets/img 的权限。', 500);
}
if (!is_writable($dirAbs)) {
    u_err($dirRel . ' 不可写，把权限改成 755。', 500);
}

$name = 'u-' . date('Ymd') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
$dest = $dirAbs . '/' . $name;
if (!@move_uploaded_file($tmp, $dest)) {
    u_err('存不下来，检查目录权限。', 500);
}
/**
 * 从 JPEG 的 APP1 段里读旋转标记（Exif Orientation）。
 *
 * 为什么不用 exif_read_data：那需要 exif 扩展，很多精简过的 PHP 没编进去
 * （本地这个就没有）。这里只认 APP1 里那 8 个字节的 TIFF 头，够用且必然可用。
 * 返回值 1~8，读不到或解析失败一律给 1（不转）。
 */
function u_jpeg_orientation(string $file): int
{
    $h = @fopen($file, 'rb');
    if (!$h) {
        return 1;
    }
    if (fread($h, 2) !== "\xFF\xD8") {   // 不是 SOI，不是 JPEG
        fclose($h);
        return 1;
    }

    $o = 1;
    $guard = 0;
    while (!feof($h) && $guard++ < 64) {
        $b = fread($h, 2);
        if (strlen($b) < 2 || $b[0] !== "\xFF") {
            break;
        }
        $m = ord($b[1]);
        if ($m === 0xD8 || $m === 0x01 || ($m >= 0xD0 && $m <= 0xD7)) {
            continue;                        // 这些 marker 后面不带长度
        }
        if ($m === 0xD9 || $m === 0xDA) {
            break;                           // 图像数据开始了，再往后没有 EXIF
        }
        $lb = fread($h, 2);
        if (strlen($lb) < 2) {
            break;
        }
        $len = (int) unpack('n', $lb)[1];
        if ($len < 2) {
            break;
        }

        $body = '';
        if ($m === 0xE1) {
            $body = (string) fread($h, $len - 2);
        } else {
            fseek($h, $len - 2, SEEK_CUR);
            continue;
        }

        if (!str_starts_with($body, "Exif\0\0")) {
            continue;                        // 不是 EXIF 的 APP1（比如 XMP），接着找
        }
        $tiff = substr($body, 6);
        if (strlen($tiff) < 8) {
            break;
        }
        $le  = substr($tiff, 0, 2) === 'II';
        $u16 = fn(int $p): int => $le
            ? (int) unpack('v', substr($tiff, $p, 2))[1]
            : (int) unpack('n', substr($tiff, $p, 2))[1];
        $u32 = fn(int $p): int => $le
            ? (int) unpack('V', substr($tiff, $p, 4))[1]
            : (int) unpack('N', substr($tiff, $p, 4))[1];

        $ifd = $u32(4);
        if ($ifd < 8 || $ifd + 2 > strlen($tiff)) {
            break;
        }
        $cnt = $u16($ifd);
        for ($k = 0; $k < $cnt; $k++) {
            $p = $ifd + 2 + $k * 12;
            if ($p + 12 > strlen($tiff)) {
                break;
            }
            if ($u16($p) === 0x0112) {        // Orientation
                $o = $u16($p + 8);
                break 2;
            }
        }
        break;
    }

    fclose($h);
    return ($o >= 1 && $o <= 8) ? $o : 1;
}

@chmod($dest, 0644);

/*
 * 手机竖拍的照片存的是「横向像素 + 一个旋转标记」：浏览器会自己转正，
 * 但缩图是按原始像素重采样的，不先转过来，图就躺下了。
 * imagerotate 的角度是逆时针，所以 Orientation 6（顺时针 90）要补 270。
 */
$fix = 0;
if ($ext === 'jpg' && function_exists('imagerotate')) {
    $fix = [3 => 180, 6 => 270, 8 => 90][u_jpeg_orientation($dest)] ?? 0;
    if ($fix > 0) {
        $im = @imagecreatefromjpeg($dest);
        if ($im) {
            $bg = imagecolorallocatealpha($im, 0, 0, 0, 127);
            $rt = @imagerotate($im, $fix, $bg);
            imagedestroy($im);
            $ok = false;
            if ($rt) {
                imagealphablending($rt, false);
                imagesavealpha($rt, true);
                $ok = @imagejpeg($rt, $dest, 92);
                imagedestroy($rt);
            }
            if ($ok) {
                $again = @getimagesize($dest);   // 宽高互换了，重新读一遍
                if ($again !== false && !empty($again[0])) {
                    $info = $again;
                }
            } else {
                $fix = 0;
            }
        } else {
            $fix = 0;
        }
    }
}

// 太宽的图缩一下：省体积，也避免正文被撑破
$w = (int)$info[0];
$h = (int)$info[1];
$scaled = false;
if ($w > IMG_MAX_W && in_array($ext, ['jpg', 'png', 'webp'], true) && function_exists('imagecreatetruecolor')) {
    $nw = IMG_MAX_W;
    $nh = (int)round($h * IMG_MAX_W / $w);
    $src = match ($ext) {
        'jpg'  => @imagecreatefromjpeg($dest),
        'png'  => @imagecreatefrompng($dest),
        'webp' => @imagecreatefromwebp($dest),
        default => false,
    };
    if ($src) {
        $dst = imagecreatetruecolor($nw, $nh);
        if ($ext === 'png') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $ok = match ($ext) {
            'jpg'  => imagejpeg($dst, $dest, 86),
            'png'  => imagepng($dst, $dest, 6),
            'webp' => imagewebp($dst, $dest, 84),
            default => false,
        };
        imagedestroy($src);
        imagedestroy($dst);
        if ($ok) {
            $scaled = true;
            $w = $nw;
            $h = $nh;
        }
    }
}

$url = '../' . $dirRel . '/' . $name;
u_json([
    'ok'     => true,
    'url'    => $url,
    'md'     => '![](' . $url . ')',
    'w'      => $w,
    'h'      => $h,
    'kb'     => (int)round(filesize($dest) / 1024),
    'scaled' => $scaled,
    'rot'    => $fix,
]);

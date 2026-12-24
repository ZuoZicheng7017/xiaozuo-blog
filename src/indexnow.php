<?php
/* IndexNow 的密钥文件：/<32 位十六进制>.txt 由这里现算输出。
   不落地成真实文件，是因为整包覆盖上传会把它冲掉，密钥一换，之前的推送记录就白费了。 */

declare(strict_types=1);

require_once __DIR__ . '/inc/indexnow.php';

$k      = (string) ($_GET['key'] ?? '');
$stored = indexnow_key();

if ($k === '' || !hash_equals($stored, $k)) {
    http_response_code(404);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: public, max-age=86400');
echo $stored;

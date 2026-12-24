<?php
/* 一键备份：把文章、封面、正文图片、评论、阅读数打成一个 zip 下载。
   打包和「该收哪些文件」都在 inc/zip.php 里，恢复端读的是同一套口径。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/zip.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$files = bk_collect(25165824, $imgSkipped);
$files[] = ['name' => 'README.txt', 'data' => bk_readme((int)$imgSkipped), 'mtime' => time()];

$zip = zip_build($files);
$name = 'xiaozuo-backup-' . date('Ymd-Hi') . '.zip';

// 顺手在 data/ 留一份，换机器或误删时后台能直接传回去（data/ 目录已被 .htaccess 挡住）
@file_put_contents(DATA_DIR . '/_last-backup.zip', $zip);

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . strlen($zip));
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
echo $zip;

<?php
/* 服务端草稿：浏览器 localStorage 之外的第二层保险。
   换设备、清缓存、换浏览器，未保存的稿子都还能找回来。
   只给登录后的后台读写，落在 data/drafts/（.htaccess 已封禁整个 data/）。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

const DRAFT_MAX_BODY = 524288;   // 单篇正文上限 512KB
const DRAFT_TTL      = 604800;   // 7 天没再动过就当过期

function draft_dir(): string
{
    return DATA_DIR . '/drafts';
}

function draft_key(string $slug): string
{
    $slug = trim($slug);
    return $slug === '' ? '__new__' : $slug;
}

function draft_file(string $slug): string
{
    return draft_dir() . '/' . draft_key($slug) . '.json';
}

function draft_save(string $slug, array $data): bool
{
    $body = (string)($data['body'] ?? '');
    if (strlen($body) > DRAFT_MAX_BODY) {
        return false;
    }
    $dir = draft_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }
    $rec = [
        'at'      => time(),
        'title'   => mb_substr((string)($data['title'] ?? ''), 0, 80),
        'date'    => mb_substr((string)($data['date'] ?? ''), 0, 30),
        'cat'     => mb_substr((string)($data['cat'] ?? ''), 0, 30),
        'tags'    => mb_substr((string)($data['tags'] ?? ''), 0, 200),
        'lead'    => mb_substr((string)($data['lead'] ?? ''), 0, 400),
        'read'    => mb_substr((string)($data['read'] ?? ''), 0, 20),
        'publish' => mb_substr((string)($data['publish'] ?? ''), 0, 30),
        'draft'   => !empty($data['draft']) ? 1 : 0,
        'pin'     => !empty($data['pin']) ? 1 : 0,
        'body'    => $body,
    ];
    $json = json_encode($rec, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $tmp = draft_file($slug) . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, draft_file($slug))) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function draft_load(string $slug): ?array
{
    $f = draft_file($slug);
    if (!is_file($f)) {
        return null;
    }
    $d = json_decode((string)@file_get_contents($f), true);
    if (!is_array($d) || !isset($d['at'])) {
        return null;
    }
    if (time() - (int)$d['at'] > DRAFT_TTL) {
        return null;
    }
    return $d;
}

function draft_clear(string $slug): void
{
    @unlink(draft_file($slug));
}

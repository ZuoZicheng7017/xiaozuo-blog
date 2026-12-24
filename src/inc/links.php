<?php
/* 友链数据：data/links.json，前后台共用这一份读写 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

function links_file(): string
{
    return DATA_DIR . '/links.json';
}

function links_read(): array
{
    $j = json_decode((string) @file_get_contents(links_file()), true);
    if (!is_array($j)) {
        return [];
    }
    $out = [];
    foreach ($j as $x) {
        if (is_array($x) && !empty($x['name']) && !empty($x['url'])
            && filter_var((string) $x['url'], FILTER_VALIDATE_URL)) {
            $out[] = [
                'name' => (string) $x['name'],
                'url'  => (string) $x['url'],
                'desc' => (string) ($x['desc'] ?? ''),
                'at'   => (int) ($x['at'] ?? 0),
            ];
        }
    }
    return $out;
}

function links_save(array $list): bool
{
    $dir = dirname(links_file());
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }
    $json = json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    return $json !== false && @file_put_contents(links_file(), $json . "\n", LOCK_EX) !== false;
}

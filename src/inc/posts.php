<?php
/* 文章读取：content/*.md 是唯一内容源，每次请求现读现渲染。
   文章量在几十篇这个级别，读文件比维护缓存更省事、也不会出现缓存不一致。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/md.php';

/** 内容签名：文件名 + 修改时间 + 大小。改一个字就失效，比逐篇解析便宜得多。 */
function posts_sig(): string
{
    $parts = [];
    foreach (glob(CONTENT_DIR . '/*.md') ?: [] as $f) {
        $parts[] = basename($f) . ':' . (int) @filemtime($f) . ':' . (int) @filesize($f);
    }
    // 隐藏名单也要算进去：不然「隐藏一篇」后文件没动，签名不变，缓存里的旧列表又被端出来了
    $hf = DATA_DIR . '/hidden.json';
    if (is_file($hf)) {
        $parts[] = 'hidden:' . (int) @filemtime($hf) . ':' . (int) @filesize($hf);
    }
    sort($parts);
    return md5(implode('|', $parts));
}

/* ---------------------------------------------------------------- 隐藏名单

   有些共享主机上 PHP 不是 content/ 的属主，unlink 会被拒，文章删不掉。
   这时候把网址名记进 data/hidden.json：站点各页都当它不存在，但文件还在。
   后台列表里会标「已隐藏」，可以恢复，也可以再试一次真删。

   为什么不干脆改了权限：FTP 传上去的文件属主是 FTP 账号，目录写权限
   改不改得动取决于主机；能在站点层面绕过去，就不折腾用户去敲 chmod。 */

function posts_hidden_file(): string
{
    return DATA_DIR . '/hidden.json';
}

/** @return array<string,true> */
function posts_hidden(): array
{
    $f = posts_hidden_file();
    if (!is_file($f)) {
        return [];
    }
    $j = json_decode((string) @file_get_contents($f), true);
    if (!is_array($j)) {
        return [];
    }
    $out = [];
    foreach ($j as $s) {
        if (is_string($s) && preg_match('/^[A-Za-z0-9_-]+$/', $s)) {
            $out[$s] = true;
        }
    }
    return $out;
}

/** 加/取消隐藏。返回 false 说明 data/ 也写不进去，那就真没辙了。 */
function posts_hide(string $slug, bool $on = true): bool
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return false;
    }
    $h = posts_hidden();
    if ($on === isset($h[$slug])) {
        return true;   // 状态没变就不写盘，免得每存一次文章都动一遍这个文件
    }
    if ($on) {
        $h[$slug] = true;
    } else {
        unset($h[$slug]);
    }
    $dir = dirname(posts_hidden_file());
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }
    $json = json_encode(array_keys($h), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return @file_put_contents(posts_hidden_file(), (string) $json, LOCK_EX) !== false;
}

/** 删完文章把解析缓存清掉。签名本来就会失效，这一步是防止「同长度同秒改」这种极端情况 */
function posts_flush(): void
{
    foreach (array_merge(
        glob(DATA_DIR . '/cache/posts*-*.bin') ?: [],
        glob(DATA_DIR . '/cache/pb6-*.bin') ?: []
    ) as $f) {
        @unlink($f);
    }
}

function posts_cache_file(string $key): string
{
    // 前缀里带版本：缓存的数组结构一改，旧文件就对不上了，
    // 换前缀比在文件里塞版本号省事，也不用担心老文件缺字段报警告。
    // posts5 → posts6：索引与正文拆分，索引里不再存 body / heads，改由 pb6-* 按需读取。
    return DATA_DIR . '/cache/posts6-' . $key . '.bin';
}

/** 单篇正文缓存：文件名带文件签名，改一篇只失效一篇 */
function posts_body_cache_file(string $slug, string $sig): string
{
    return DATA_DIR . '/cache/pb6-' . $slug . '-' . substr(md5($sig), 0, 12) . '.bin';
}

/** null = 缓存不可用（不存在 / 签名不符 / 过期 / 损坏），调用方重新解析 */
function posts_cache_get(string $file, string $sig): ?array
{
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || strlen($raw) < 40) {
        return null;
    }
    $p1 = strpos($raw, "\n");
    $p2 = $p1 === false ? false : strpos($raw, "\n", $p1 + 1);
    if ($p1 === false || $p2 === false) {
        return null;
    }
    if (substr($raw, 0, $p1) !== $sig) {
        return null;
    }
    // 定时发布的文章到点才出现，而文件本身没被动过、mtime 不会变。
    // 所以再挂一个时间上限：最多晚 10 分钟，比每分钟全量重算划算。
    if (time() - (int) substr($raw, $p1 + 1, $p2 - $p1 - 1) > 600) {
        return null;
    }
    $d = @unserialize(substr($raw, $p2 + 1), ['allowed_classes' => false]);
    return is_array($d) ? $d : null;
}

function posts_cache_put(string $file, string $sig, array $data): void
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return;
    }
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $sig . "\n" . time() . "\n" . serialize($data), LOCK_EX) === false) {
        @unlink($tmp);
        return;
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);   // 写不进去（只读主机、磁盘满）就当作没缓存，不影响出页面
    }
}

/**
 * 文章索引：只含元数据 + 字数 + 正文签名，不加载正文 HTML。
 * 首页、分类、归档、标签、侧栏等绝大多数页面只读这一份，文章多起来也轻。
 */
function posts_index(bool $with_drafts = false): array
{
    static $cache = [];
    $key = $with_drafts ? 'all' : 'pub';
    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $sig = posts_sig();
    $bin = posts_cache_file($key);
    $hit = posts_cache_get($bin, $sig);
    if ($hit !== null) {
        return $cache[$key] = $hit;
    }

    $out = [];
    $hidden = posts_hidden();
    foreach (glob(CONTENT_DIR . '/*.md') ?: [] as $file) {
        $slug = basename($file, '.md');
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
            continue;
        }
        // 隐藏的只在后台列表里出现（with_drafts = true），前台当它不存在
        if (!$with_drafts && isset($hidden[$slug])) {
            continue;
        }
        $raw = @file_get_contents($file);
        if ($raw === false) {
            continue;
        }
        [$meta, $body_md] = md_parse($raw);
        if (empty($meta['title'])) {
            continue;
        }
        $draft = !empty($meta['draft']) && $meta['draft'] !== '0';

        // 定时发布：publish 写成 2026-12-01 或 2026-12-01 09:00。
        // 没到点的文章和草稿一样不出现在列表、RSS、站点地图里，只有登录后能预览。
        $pub_raw = trim((string) ($meta['publish'] ?? ''));
        $pub_at  = $pub_raw !== '' ? strtotime($pub_raw) : false;
        $future  = $pub_at !== false && $pub_at > time();

        if (($draft || $future) && !$with_drafts) {
            continue;
        }

        // 重建索引时才需要解析一次正文来算字数；平时读缓存不会走到这里
        [$html, ] = md_to_html($body_md);
        $words = mb_strlen(preg_replace('/<[^>]+>/u', '', $html) ?? '');

        $tags = [];
        // 兼容以前手写中文逗号 / 顿号的老文章
        foreach (preg_split('/[,，、;；]+/u', (string)($meta['tags'] ?? '')) ?: [] as $t) {
            $t = trim($t);
            if ($t !== '') {
                $tags[] = $t;
            }
        }

        $read = trim((string)($meta['read'] ?? ''));
        if ($read === '' || !ctype_digit($read)) {
            $read = (string)max(1, (int)round($words / WORDS_PER_MIN));
        }

        // date 允许写到分钟：2026-11-30 13:20。
        // 显示只用前 10 位（所有模板都按 YYYY-MM-DD 排版），
        // 完整值换算成时间戳，专门给「同一天里谁更晚」排序用。
        // 只写日期的老文章按当天 00:00 算，同时间再按 slug 兜底，结果仍然稳定。
        $date_raw = trim((string)($meta['date'] ?? date('Y-m-d')));
        $date_day = substr($date_raw, 0, 10);
        $date_at  = strtotime($date_raw);
        if ($date_at === false) {
            $date_at = strtotime($date_day) ?: 0;
        }

        $out[] = [
            'slug'  => $slug,
            'title' => $meta['title'],
            'date'  => $date_day,
            'at'    => $date_at,
            'has_time' => strlen($date_raw) > 10,
            'cat'   => $meta['cat'] ?? '记录',
            'read'  => $read,
            'lead'  => $meta['lead'] ?? '',
            'tags'  => $tags,
            'words' => $words,
            'bsig'  => (int)@filemtime($file) . ':' . (int)@filesize($file),
            'draft' => $draft,
            'hidden' => isset($hidden[$slug]),
            'pin'   => !empty($meta['pin']) && (string) $meta['pin'] !== '0',
            // 系列：同一个 series 名字的文章自动串成一条阅读路径。
            // 顺序默认按发布时间，写 series_no 就按这个号排 —— 有时候想先读的那篇
            // 反而是后写的（先讲结论再讲过程）。不写 series 就是空串，文章页不出现系列条
            'series' => trim((string) ($meta['series'] ?? '')),
            'series_no' => (int) ($meta['series_no'] ?? 0),
            'future' => $future,
            'pub_at' => $pub_at === false ? 0 : (int) $pub_at,
            // 改过之后的时间，由后台保存时写进文件头；没改过就是空串。
            // 不拿文件 mtime 顶替：整包 FTP 覆盖上传会让所有文章都「今天改过」。
            'updated' => trim((string) ($meta['updated'] ?? '')),
        ];
    }

    // 按发布时间倒序。以前只比日期字符串，同一天发的几篇会退化成 slug 字母序 ——
    // 明明后写的却排在后面。现在比时间戳，写到分钟就能分出先后。
    usort($out, function ($a, $b) {
        return [$b['at'], $b['slug']] <=> [$a['at'], $a['slug']];
    });

    posts_cache_put($bin, $sig, $out);
    $cache[$key] = $out;

    // 顺手收一下过期的单篇正文缓存，避免 data/cache 越积越多
    $pb = glob(DATA_DIR . '/cache/pb6-*.bin') ?: [];
    if (count($pb) > 300) {
        usort($pb, static fn($a, $b) => (int)@filemtime($b) <=> (int)@filemtime($a));
        foreach (array_slice($pb, 120) as $old) {
            @unlink($old);
        }
    }
    return $out;
}

/** 按需读单篇正文 HTML 与目录：返回 [html, heads] */
function post_body(string $slug, string $bsig = ''): array
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return ['', []];
    }
    $file = CONTENT_DIR . '/' . $slug . '.md';
    if (!is_file($file)) {
        return ['', []];
    }
    $sig = $bsig !== '' ? $bsig : ((int)@filemtime($file) . ':' . (int)@filesize($file));
    $bin = posts_body_cache_file($slug, $sig);
    $hit = posts_cache_get($bin, $sig);
    if ($hit !== null && isset($hit[0], $hit[1]) && is_array($hit[1])) {
        return [$hit[0], $hit[1]];
    }
    $raw = @file_get_contents($file);
    if ($raw === false) {
        return ['', []];
    }
    [, $body_md] = md_parse($raw);
    [$html, $heads] = md_to_html($body_md);
    posts_cache_put($bin, $sig, [$html, $heads]);
    return [$html, $heads];
}

/** 完整文章数组（含 body / heads）。只给 RSS、全文搜索这类确实要正文的地方用 */
function posts_all(bool $with_drafts = false): array
{
    static $full = [];
    $key = $with_drafts ? 'all' : 'pub';
    if (isset($full[$key])) {
        return $full[$key];
    }
    $out = [];
    foreach (posts_index($with_drafts) as $p) {
        [$html, $heads] = post_body($p['slug'], (string)($p['bsig'] ?? ''));
        $p['body'] = $html;
        $p['heads'] = $heads;
        $out[] = $p;
    }
    return $full[$key] = $out;
}

/**
 * 相关文章：标签重合优先，同分类算半个。
 * 不用「随机推荐」也不用外部服务 —— 站里文章少的时候，标签是最诚实的信号。
 */
function posts_related(array $post, int $n = 3): array
{
    $mine = $post['tags'];
    $scored = [];
    foreach (posts_index() as $p) {
        if ($p['slug'] === $post['slug']) {
            continue;
        }
        $score = 0;
        foreach ($p['tags'] as $t) {
            if (in_array($t, $mine, true)) {
                $score += 2;
            }
        }
        if ($p['cat'] === $post['cat']) {
            $score += 1;
        }
        if ($score > 0) {
            $scored[] = [$score, $p['date'], $p];
        }
    }
    usort($scored, function ($a, $b) {
        return [$b[0], $b[1]] <=> [$a[0], $a[1]];
    });
    return array_map(fn($x) => $x[2], array_slice($scored, 0, $n));
}

function post_get(string $slug): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return null;
    }
    $logged = function_exists('auth_logged') && auth_logged();
    foreach (posts_index(true) as $p) {
        if ($p['slug'] !== $slug) {
            continue;
        }
        // 被隐藏的只有登录后能看（后台点「看」还能预览），访客一律 404
        if (!empty($p['hidden']) && !$logged) {
            return null;
        }
        [$html, $heads] = post_body($slug, (string)($p['bsig'] ?? ''));
        $p['body'] = $html;
        $p['heads'] = $heads;
        return $p;
    }
    return null;
}

/** 首页 / 分类 / 归档 / 侧栏都要的汇总数字（只读索引，不加载正文） */
function posts_summary(): array
{
    $posts = posts_index();
    $cats = [];
    foreach (array_keys(CATS) as $c) {
        $cats[$c] = 0;
    }
    $tags = [];
    $words = 0;

    foreach ($posts as $p) {
        $c = $p['cat'];
        $cats[$c] = ($cats[$c] ?? 0) + 1;
        foreach ($p['tags'] as $t) {
            $tags[$t] = ($tags[$t] ?? 0) + 1;
        }
        $words += $p['words'];
    }
    arsort($tags);

    return [
        'posts' => $posts,
        'total' => count($posts),
        'cats'  => $cats,
        'tags'  => $tags,
        'words' => $words,
    ];
}

// ---------------------------------------------------------------- 日期
function d_short(string $d): string
{
    [$y, $m, $dd] = array_pad(explode('-', $d), 3, '01');
    return sprintf('%02d.%02d', (int)$m, (int)$dd);
}

function d_cn(string $d): string
{
    [$y, $m, $dd] = array_pad(explode('-', $d), 3, '01');
    return sprintf('%d 年 %02d 月 %02d 日', (int)$y, (int)$m, (int)$dd);
}

function now_week(): string
{
    // 页面里再由 JS 校正一次，跨月不会停在旧值
    return date('n') . ' 月 · 第 ' . (intdiv((int)date('j') - 1, 7) + 1) . ' 周';
}

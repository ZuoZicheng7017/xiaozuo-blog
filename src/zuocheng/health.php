<?php
/* 站点体检：只读检查目录权限、关键配置、备份与登录失败记录。
   不改任何文件，也不需要额外扩展；发现问题时给出具体该改哪里的提示。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

/** 目录占用（字节），只读一层，不追究深层性能 */
function hz_dir_size(string $dir): int
{
    if (!is_dir($dir)) {
        return 0;
    }
    $n = 0;
    try {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if ($f->isFile()) {
                $n += (int) $f->getSize();
            }
        }
    } catch (Throwable $e) {
        return 0;
    }
    return $n;
}

function hz_size(int $b): string
{
    if ($b >= 1048576) {
        return round($b / 1048576, 2) . ' MB';
    }
    if ($b >= 1024) {
        return round($b / 1024, 1) . ' KB';
    }
    return $b . ' B';
}

/**
 * 反向巡检：文章正文里引用的图片与站内链接是否真实存在。
 * 文章页位于 /posts/{slug}.html，所以 ../xxx 要相对 /posts/ 解析到站点根。
 * 只读，遇到代码围栏直接跳过，最多返回 30 条明细避免撑爆页面。
 */
function hz_ref_check(): array
{
    $files = glob(CONTENT_DIR . '/*.md') ?: [];
    $broken = [];
    $total = 0;

    foreach ($files as $file) {
        $slug = basename($file, '.md');
        if ($slug === 'site-log') {
            continue;
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
        $fence = false;
        foreach ($lines as $line) {
            $trim = trim($line);
            if (str_starts_with($trim, '```') || str_starts_with($trim, '~~~')) {
                $fence = !$fence;
                continue;
            }
            if ($fence) {
                continue;
            }
            // 先抽图片，再把图片语法剥掉，避免同一段被当成普通链接重复扫
            if (preg_match_all('/!\[[^\]]*\]\(([^)\s]+)\)/u', $line, $im)) {
                foreach ($im[1] as $href) {
                    $why = hz_ref_missing($href);
                    if ($why !== null) {
                        $total++;
                        if (count($broken) < 30) {
                            $broken[] = $slug . '.md → 图片 ' . $href . '（' . $why . '）';
                        }
                    }
                }
                $line = preg_replace('/!\[[^\]]*\]\([^)\s]+\)/u', '', $line) ?? $line;
            }
            if (preg_match_all('/(?<!!)\[[^\]]+\]\(([^)\s]+)\)/u', $line, $lk)) {
                foreach ($lk[1] as $href) {
                    $why = hz_ref_missing($href);
                    if ($why !== null) {
                        $total++;
                        if (count($broken) < 30) {
                            $broken[] = $slug . '.md → 链接 ' . $href . '（' . $why . '）';
                        }
                    }
                }
            }
        }
    }
    return [$total, $broken];
}

/** 返回缺失原因，或 null 表示目标存在 / 无需检查 */
function hz_ref_missing(string $href): ?string
{
    $href = trim($href, '<>');
    if ($href === '' || str_starts_with($href, '#')
        || preg_match('#^(?:https?:|//|mailto:|tel:|data:)#i', $href)) {
        return null;
    }
    $href = rawurldecode(explode('#', explode('?', $href, 2)[0], 2)[0]);
    $href = str_replace('\\', '/', $href);
    if ($href === '') {
        return null;
    }

    if (str_starts_with($href, '/')) {
        $path = SITE_ROOT . $href;
    } elseif (preg_match('#^(?:\.\./)+#', $href)) {
        $path = SITE_ROOT . '/' . ltrim(preg_replace('#^(?:\.\./)+#', '', $href) ?? '', '/');
    } else {
        $path = SITE_ROOT . '/posts/' . $href;
    }

    // 伪静态文章地址 /posts/xxx.html 对应的是 content/xxx.md
    if (preg_match('#^' . preg_quote(SITE_ROOT . '/posts/', '#') . '([^/]+)\.html$#', $path, $m)) {
        return is_file(CONTENT_DIR . '/' . $m[1] . '.md') ? null : '找不到对应文章';
    }
    // 下载源文 /md/xxx.md 同样来自 content/
    if (preg_match('#^' . preg_quote(SITE_ROOT . '/md/', '#') . '([^/]+)\.md$#', $path, $m)) {
        return is_file(CONTENT_DIR . '/' . $m[1] . '.md') ? null : '找不到对应 MD 源文';
    }

    return is_file($path) ? null : '文件不存在';
}

$rows = [];
$add = static function (string $name, string $state, string $detail, string $fix = '') use (&$rows): void {
    $rows[] = ['name' => $name, 'state' => $state, 'detail' => $detail, 'fix' => $fix];
};

// ---------------------------------------------------------------- 目录权限
$dirs = [
    'content/'          => CONTENT_DIR,
    'data/'             => DATA_DIR,
    'comments/'         => SITE_ROOT . '/comments',
    'assets/covers/'    => SITE_ROOT . '/assets/covers',
    'assets/img/'       => SITE_ROOT . '/assets/img',
    'assets/og/'        => SITE_ROOT . '/assets/og',
    'data/cache/'       => DATA_DIR . '/cache',
];
$bad_dirs = [];
foreach ($dirs as $label => $path) {
    if (!is_dir($path)) {
        $bad_dirs[] = $label . ' 不存在';
    } elseif (!is_writable($path)) {
        $bad_dirs[] = $label . ' 不可写';
    }
}
$add('目录可写', $bad_dirs ? 'warn' : 'ok',
    $bad_dirs ? implode('；', $bad_dirs) : '以上 ' . count($dirs) . ' 个目录都可写，发布、评论、缓存都能正常落盘。',
    $bad_dirs ? '在主机文件管理器里把对应目录权限改成 755（或 775）。' : '');

// ---------------------------------------------------------------- 关键配置
$cfg = [];
if (!is_file(DATA_DIR . '/auth.php')) {
    $cfg[] = '后台密码文件 data/auth.php 不存在';
}
if (DOMAIN === 'https://example.com' || str_contains(DOMAIN, 'example.com')) {
    $cfg[] = 'inc/config.php 里的 DOMAIN 还是占位符';
}
if (!is_file(SITE_ROOT . '/inc/config.php')) {
    $cfg[] = 'inc/config.php 缺失';
}
$add('关键配置', $cfg ? 'err' : 'ok',
    $cfg ? implode('；', $cfg) : '域名 ' . DOMAIN . '，密码哈希与配置文件都在。',
    $cfg ? '补全 inc/config.php，并回到后台首页设置一次密码。' : '');

// ---------------------------------------------------------------- HTTPS
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$add('HTTPS', $https ? 'ok' : 'warn',
    $https ? '当前后台走的是 HTTPS，传输已加密。' : '当前请求不是 HTTPS。',
    $https ? '' : '确认主机已开 SSL，且 .htaccess 里的强制 HTTPS 规则生效。');

// ---------------------------------------------------------------- 备份
$bf = DATA_DIR . '/_last-backup.zip';
$last = is_file($bf) ? (int) @filemtime($bf) : 0;
if ($last === 0) {
    $add('导出备份', 'warn', '还没导出过备份到本机。',
        '点「备份与恢复」导一份 zip 存到自己电脑；服务器上的自动留底不算异地备份。');
} else {
    $days = (int) floor((time() - $last) / 86400);
    $add('导出备份', $days >= 30 ? 'warn' : 'ok',
        '上次导出是 ' . date('Y-m-d', $last) . '（' . $days . ' 天前，' . hz_size((int) @filesize($bf)) . '）。',
        $days >= 14 ? '超过两周了，建议重新导一份存到本地。' : '');
}
$auto = glob(DATA_DIR . '/_auto/auto-*.zip') ?: [];
$add('服务器自动留底', $auto ? 'ok' : 'warn',
    $auto ? '留了 ' . count($auto) . ' 份，最近一份 ' . date('Y-m-d', (int) @filemtime(end($auto))) . '。'
          : '还没有自动留底，进一次后台满 7 天会自动生成。',
    '');

// ---------------------------------------------------------------- 登录失败
$th = auth_throttle_load();
$recent = 0;
$locked = 0;
$fails = 0;
foreach ($th as $r) {
    if (!is_array($r)) {
        continue;
    }
    $t = (int) ($r['t'] ?? 0);
    if (time() - $t <= 86400) {
        $recent++;
        $fails += (int) ($r['n'] ?? 0);
        if ((int) ($r['n'] ?? 0) >= 5 && time() - $t < 60) {
            $locked++;
        }
    }
}
$add('登录失败记录', $locked > 0 ? 'warn' : 'ok',
    $recent === 0
        ? '近 24 小时没有后台登录失败。'
        : '近 24 小时有 ' . $recent . ' 个来源试错共 ' . $fails . ' 次'
          . ($locked > 0 ? '，其中 ' . $locked . ' 个正在 60 秒锁定中' : '')
          . '（按 IP 哈希分桶，不记录明文 IP）。',
    $locked > 0 ? '若不是自己输错，建议把后台密码换得更长一些。' : '');

// ---------------------------------------------------------------- 内容与评论
$posts = posts_index(true);
$sum = posts_summary();
$n_draft = 0;
$n_future = 0;
$n_hide = 0;
foreach ($posts as $p) {
    $n_draft += !empty($p['draft']) ? 1 : 0;
    $n_future += !empty($p['future']) ? 1 : 0;
    $n_hide += !empty($p['hidden']) ? 1 : 0;
}
$add('文章与排期', 'ok',
    '已发布 ' . $sum['total'] . ' 篇，草稿 ' . $n_draft . ' 篇，定时排期 ' . $n_future
    . ' 篇，隐藏 ' . $n_hide . ' 篇。');

$cmt = cmt_counts(cmt_load(SITE_ROOT . '/comments/data.json'));
$add('评论状态', $cmt['pend'] >= 10 ? 'warn' : 'ok',
    '已发布 ' . $cmt['pub'] . ' 条，待审 ' . $cmt['pend'] . ' 条，垃圾 ' . $cmt['spam'] . ' 条。',
    $cmt['pend'] >= 10 ? '待审堆积了，去评论页过一遍。' : '');

// ---------------------------------------------------------------- 文章引用完整性
[$ref_total, $ref_broken] = hz_ref_check();
$add('文章引用完整性', $ref_total > 0 ? 'warn' : 'ok',
    $ref_total === 0
        ? '已扫完全部文章正文里的图片与站内链接，没有失效引用。'
        : '发现 ' . $ref_total . ' 处失效引用：' . implode('；', $ref_broken)
          . ($ref_total > count($ref_broken) ? '（还有 ' . ($ref_total - count($ref_broken)) . ' 处略）' : ''),
    $ref_total > 0 ? '按上面的文章与路径核对：补回图片、改正链接，或在 inc/redirects.php 里为改过名的文章补 301。' : '');

// ---------------------------------------------------------------- 运行环境
$exts = [];
foreach (['gd', 'zlib', 'mbstring'] as $e) {
    if (!extension_loaded($e)) {
        $exts[] = $e;
    }
}
$add('PHP 环境', $exts ? 'warn' : 'ok',
    'PHP ' . PHP_VERSION . '；'
    . ($exts ? '缺少扩展：' . implode('、', $exts) : 'GD / zlib / mbstring 都在（封面生成、压缩打包、中文处理正常）。'),
    $exts ? '封面与备份会退到简化模式，不影响文章发布，但建议在主机面板开启这些扩展。' : '');

$total_size = hz_dir_size(CONTENT_DIR) + hz_dir_size(DATA_DIR)
    + hz_dir_size(SITE_ROOT . '/assets') + hz_dir_size(SITE_ROOT . '/comments');
$add('站点体积', 'ok', 'content + data + assets + comments 合计 ' . hz_size($total_size)
    . '（含图片、封面和分享图）。');

$html = '';
foreach ($rows as $r) {
    $cls = $r['state'] === 'ok' ? 'is-ok' : ($r['state'] === 'err' ? 'is-err' : 'is-warn');
    $tag = $r['state'] === 'ok' ? '正常' : ($r['state'] === 'err' ? '需处理' : '提醒');
    $html .= '<div class="hzcard ' . $cls . '">
      <p class="hzcard__h"><span class="hzcard__tag">' . $tag . '</span>' . e($r['name']) . '</p>
      <p class="hzcard__d">' . e($r['detail']) . '</p>'
      . ($r['fix'] !== '' ? '<p class="hzcard__fix">建议：' . e($r['fix']) . '</p>' : '')
      . '</div>';
}
$warns = count(array_filter($rows, fn($r) => $r['state'] !== 'ok'));

echo adm_top('站点体检', '')
    . '<div class="ahead"><div><h1>站点体检</h1><p>只读检查，不改任何文件。'
    . ($warns === 0 ? '所有项目都正常。' : '有 ' . $warns . ' 项需要留意。')
    . '</p></div><div class="ahead__act">'
    . '<a class="abtn abtn--ghost" href="backup.php">备份与恢复</a>'
    . '<a class="abtn abtn--ghost" href="index.php">回文章列表</a></div></div>'
    . adm_flash_html()
    . '<div class="hzgrid">' . $html . '</div>'
    . adm_bottom();

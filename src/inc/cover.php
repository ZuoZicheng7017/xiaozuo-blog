<?php
/* 封面。三种来源，优先级从高到低：
     1. 自己传的图        assets/covers/<slug>.jpg|jpeg|png|webp
     2. 自动抓的随机图     也存成 <slug>.jpg（来源 picsum，只在后台触发，前台从不联网）
     3. 画出来的占位图     assets/covers/<slug>.svg
   换封面走后台写作页的「封面图」那一栏，不用再碰 FTP。

   尺寸一律 1200×1200 方图。文章头图容器只有 268px 高，会横向裁成中间一条，
   所以主体放中间、别贴着上下边。 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/http.php';

const COVER_ACCENT = ['c1' => '#7dd3fc', 'c2' => '#b8b0ff', 'c3' => '#ffc48f'];

/** 认的封面后缀，按优先级排（自己放的图优先于自动生成） */
const COVER_EXTS = ['jpg', 'jpeg', 'png', 'webp', 'svg'];

/** 成图边长 */
const COVER_SIZE = 1200;

/** 抓图失败后的冷却时间：这段时间内不再试，免得每次保存都卡几秒 */
const COVER_RETRY = 21600;   // 6 小时

/**
 * 候选池：都是实测过内容的图，主题统一在「工位、设备、桌面」这一带，
 * 抽哪张都不会冒出风景照或人像。编号后面是画面内容，加图前先自己看一眼
 * （picsum 的 id 和内容是固定的，加进来就一直稳定）。
 *
 *   0   笔电俯拍          2   笔电加咖啡       6   笔电与笔记
 *   8   笔电加平板        9   深色桌面笔电    20   设计桌面俯拍
 *   26  桌面杂物平铺     48   MacBook 背面    60   暗调工位
 *   96  游戏手柄        119  白桌面双屏     145   相机背面
 *   180 笔电配手写       201  键盘与眼镜     250   胶片相机
 *   366 键盘加杯子       367  手持阅读器     370   白桌面笔电
 *   445 桌面全貌         486  打字机         526   工位俯拍
 *   529 显示器与音箱     533  文具桌面
 *
 * 只有 20 多张是因为只收设备类：picsum 一千多张里绝大多数是风景和人像，
 * 抽到一张雪山当封面，读者会以为走错站。
 */
const COVER_POOL = [
    0, 2, 6, 8, 9, 20, 26, 48, 60, 96, 119, 145, 180,
    201, 250, 366, 367, 370, 445, 486, 526, 529, 533,
];

/** 自动生成的那张 SVG 的写入路径 */
function cover_path(string $slug): string
{
    return SITE_ROOT . '/assets/covers/' . $slug . '.svg';
}

/** 已经存在的封面文件名（不含目录），没有就返回空串 */
function cover_file(string $slug): string
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return '';
    }
    foreach (COVER_EXTS as $ext) {
        if (is_file(SITE_ROOT . '/assets/covers/' . $slug . '.' . $ext)) {
            return $slug . '.' . $ext;
        }
    }
    return '';
}

/** 只会是「真图」（上传或抓来的），不含自动生成的 svg */
function cover_photo(string $slug): string
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return '';
    }
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        if (is_file(SITE_ROOT . '/assets/covers/' . $slug . '.' . $ext)) {
            return $slug . '.' . $ext;
        }
    }
    return '';
}

/**
 * 封面地址，相对站点根目录：assets/covers/<slug>.<ext>
 * 带 ?v= 文件时间，换过封面后浏览器立刻拿新的；og:image 那种要干净地址的传 false。
 */
function cover_url(string $slug, bool $ver = true): string
{
    static $memo = [];
    $key = $slug . '|' . ($ver ? '1' : '0');
    if (isset($memo[$key])) {
        return $memo[$key];
    }
    $f = cover_file($slug);
    if ($f === '') {
        $f = $slug . '.svg';
    }
    $url = 'assets/covers/' . $f;
    if ($ver) {
        $t = (int)@filemtime(SITE_ROOT . '/' . $url);
        if ($t > 0) {
            $url .= '?v=' . substr((string)$t, -6);
        }
    }
    return $memo[$key] = $url;
}

/* ---------------------------------------------------------------- 缩略档位

   1200×1200 的封面在页面上最小只显示 46px（相关文章那排小图），最宽的 Hero
   也就 550px 上下。每个位置都下 1200 的原图，首页首屏四张就是 570KB，
   是整站最贵的一笔开销。

   这里给每张封面生成 400 / 800 / 1200 三档 WebP，页面用 srcset 让浏览器按
   实际显示宽度挑。只在第一次用到时生成，之后复用；生成不了（没装 GD、目录
   不可写）就返回空串，调用方退回原来的单图写法，页面照常能看。 */

const COVER_W = [400, 800, 1200];

/** 把 $from 缩成宽 $w 的方图写成 WebP。成功返回 true。 */
function cover_thumb_make(string $from, string $to, int $w): bool
{
    if (!function_exists('imagewebp') || !is_writable(dirname($to))) {
        return false;
    }
    $info = @getimagesize($from);
    if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
        return false;
    }
    $src = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($from),
        IMAGETYPE_PNG  => @imagecreatefrompng($from),
        IMAGETYPE_WEBP => @imagecreatefromwebp($from),
        default        => false,
    };
    if (!$src) {
        return false;
    }

    $ow = (int) $info[0];
    $oh = (int) $info[1];
    // 原图比目标档还小就不放大：放大只会更糊更占地方
    $w  = min($w, $ow);
    $h  = max(1, (int) round($oh * $w / $ow));

    $dst = imagecreatetruecolor($w, $h);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $ow, $oh);
    // 封面是照片，不透明；1200 档给 Hero 用，质量压到 82 就肉眼无差
    $q  = $w >= 1200 ? 82 : 80;
    $ok = @imagewebp($dst, $to, $q);
    imagedestroy($src);
    imagedestroy($dst);
    if ($ok) {
        @chmod($to, 0644);
    }
    return (bool) $ok;
}

/**
 * 换掉封面时先把旧的三档删掉。不删的话新图会顶着旧缩略图显示 ——
 * 变体是按文件名复用的，只看文件在不在，不看内容变没变。
 */
function cover_drop_thumbs(string $slug): void
{
    foreach (COVER_W as $w) {
        @unlink(SITE_ROOT . '/assets/covers/' . $slug . '-' . $w . '.webp');
    }
}

/**
 * 封面的 srcset 字符串（三档 WebP，带 ?v= 文件时间）。
 * 没有位图封面（自动画的 SVG 占位）时返回空串。
 */
function cover_srcset(string $slug, string $p = ''): string
{
    static $memo = [];
    $key = $slug . '|' . $p;
    if (isset($memo[$key])) {
        return $memo[$key];
    }
    $photo = cover_photo($slug);
    if ($photo === '') {
        return '';
    }
    $base = pathinfo($photo, PATHINFO_FILENAME);
    $dir  = SITE_ROOT . '/assets/covers/';
    $out  = [];
    foreach (COVER_W as $w) {
        $name = $base . '-' . $w . '.webp';
        $abs  = $dir . $name;
        if (!is_file($abs)) {
            cover_thumb_make($dir . $photo, $abs, $w);
        }
        if (!is_file($abs)) {
            continue;
        }
        $v = (int) @filemtime($abs);
        $out[] = $p . 'assets/covers/' . $name . ($v > 0 ? '?v=' . substr((string) $v, -6) : '')
            . ' ' . $w . 'w';
    }
    return $memo[$key] = implode(', ', $out);
}

/**
 * 封面 <img>。src 仍指原图（不支持 srcset/WebP 的老浏览器有东西可看），
 * srcset 给三档 WebP，让浏览器按 sizes 挑最小的够用那张。
 * $attr 里写 width/height、loading、fetchpriority 等，原样拼在后面。
 */
function cover_img(string $slug, string $p, string $sizes, string $attr = ''): string
{
    $set = cover_srcset($slug, $p);
    $ss  = $set === '' ? '' : ' srcset="' . e($set) . '" sizes="' . $sizes . '"';
    return '<img src="' . e($p . cover_url($slug)) . '"' . $ss . ' alt=""' . $attr . '>';
}

/** 稳定伪随机：同一个 slug 每次画出来都一样 */
function cover_seed(string $s): int
{
    return (int)(crc32($s) & 0x7fffffff);
}

function cover_svg(string $slug, string $cat, string $date): string
{
    $key = CAT_KEY[$cat] ?? 'c1';
    $a = COVER_ACCENT[$key] ?? '#7dd3fc';
    $seed = cover_seed($slug);

    // 右侧刻度环。图形整体压在 y 280~900 之间：
    // 封面是方图，首页/列表里放在横向容器里按 cover 裁切，纵向只剩中间约 640px 可见，
    // 画到画布顶部会被裁掉，看着像失误。
    $ticks = '';
    for ($deg = 0; $deg < 360; $deg += 6) {
        $len = $deg % 30 === 0 ? 15 : 7;
        $ticks .= '<path d="M0 -300 V-' . (300 - $len) . '" transform="rotate(' . $deg . ')"/>';
    }

    // 竖条：高度由 slug 决定，所以每篇长得都不一样
    $bars = '';
    $n = 5;
    $gap = 42;
    $x0 = 700 - (int)round(($n - 1) * $gap / 2);
    for ($i = 0; $i < $n; $i++) {
        $h = 80 + (($seed >> ($i * 3)) & 0x7f) * 2;   // 80 ~ 334
        $y = 560 - intdiv($h, 2);
        $bars .= '<rect x="' . ($x0 + $i * $gap - 12) . '" y="' . $y . '" width="24" height="' . $h
            . '" rx="12" fill="' . $a . '" fill-opacity="' . (0.42 + ($i % 3) * 0.14) . '"/>';
    }

    $cat_x = htmlspecialchars($cat, ENT_XML1);
    $date_x = htmlspecialchars($date, ENT_XML1);
    $name_x = htmlspecialchars(SITE_NAME, ENT_XML1);
    $num = strtoupper(substr(md5($slug), 0, 4));

    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 1200" width="1200" height="1200"'
        . ' role="img" aria-label="' . $name_x . ' 封面">' . "\n"
        . '  <defs><pattern id="g" width="40" height="40" patternUnits="userSpaceOnUse">'
        . '<path d="M0 0 V40" stroke="#fff" stroke-opacity=".035" stroke-width="1"/>'
        . '<path d="M0 0 H40" stroke="#fff" stroke-opacity=".028" stroke-width="1"/>'
        . '</pattern></defs>' . "\n"
        . '  <rect width="1200" height="1200" fill="#0a2733"/>' . "\n"
        . '  <rect width="1200" height="1200" fill="url(#g)"/>' . "\n"
        . '  <g transform="translate(700 560)" stroke="' . $a
        . '" stroke-opacity=".18" stroke-width="2" stroke-linecap="round">' . $ticks . '</g>' . "\n"
        . '  <circle cx="700" cy="560" r="254" fill="none" stroke="' . $a
        . '" stroke-opacity=".14" stroke-width="1.5"/>' . "\n"
        . '  <circle cx="700" cy="560" r="300" fill="none" stroke="' . $a
        . '" stroke-opacity=".08" stroke-width="1.5"/>' . "\n"
        . '  <g>' . $bars . '</g>' . "\n"
        . '  <circle cx="700" cy="560" r="170" fill="none" stroke="' . $a
        . '" stroke-opacity=".2" stroke-width="1.5" stroke-dasharray="1 11"/>' . "\n"
        . '  <g font-family="ui-monospace,SFMono-Regular,Consolas,monospace" fill="' . $a
        . '" fill-opacity=".6">' . "\n"
        . '    <text x="86" y="352" font-size="22" letter-spacing="6">' . $cat_x . '</text>' . "\n"
        . '    <path d="M86 374 H250" stroke="' . $a . '" stroke-opacity=".26" stroke-width="1.5"/>' . "\n"
        . '    <text x="1114" y="1120" font-size="18" letter-spacing="3" fill-opacity=".3"'
        . ' text-anchor="end">NO.' . $num . '</text>' . "\n"
        . '  </g>' . "\n"
        . '</svg>' . "\n";
}

/** DATA_DIR 下的一小块自留地：抓图冷却、用户选择 */
function cover_state(string $slug, string $kind): string
{
    return DATA_DIR . '/_cover/' . $slug . '.' . $kind;
}

function cover_state_touch(string $slug, string $kind, bool $on): void
{
    $f = cover_state($slug, $kind);
    if ($on) {
        $d = dirname($f);
        if (!is_dir($d)) {
            @mkdir($d, 0755, true);
        }
        @touch($f);
    } else {
        @unlink($f);
    }
}

/**
 * 把一张图裁成 1200×1200 的 jpg。
 * 顺手压暗、偏青：随机抓来的照片风格差很多，不统一一下，一行图并排会很跳；
 * 而且标题是白字压在图上，亮底图根本看不清。
 */
function cover_process(string $src, string $dest): bool
{
    $info = @getimagesize($src);
    if ($info === false || empty($info[0]) || empty($info[1])) {
        return false;
    }

    if (!function_exists('imagecreatetruecolor')) {
        return @copy($src, $dest);   // 没 GD 就只能原样放
    }

    $im = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
        IMAGETYPE_PNG  => @imagecreatefrompng($src),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
        IMAGETYPE_GIF  => @imagecreatefromgif($src),
        default        => false,
    };
    if (!$im) {
        return false;
    }

    $w = imagesx($im);
    $h = imagesy($im);
    if ($w < 16 || $h < 16) {
        imagedestroy($im);
        return false;
    }

    // 居中裁成正方形，再缩到 1200
    $side = min($w, $h);
    $dst  = imagecreatetruecolor(COVER_SIZE, COVER_SIZE);
    imagecopyresampled(
        $dst, $im,
        0, 0,
        intdiv($w - $side, 2), intdiv($h - $side, 2),
        COVER_SIZE, COVER_SIZE,
        $side, $side
    );
    imagedestroy($im);

    // 压亮度 + 一点对比，然后盖一层深青（站点主色 #092531）
    if (function_exists('imagefilter')) {
        // 先去饱和：拿一份灰度图按比例混回来。GD 没有「降饱和度」这个滤镜，
        // 但混灰度等价，而且只用两次调用。
        $gray = imagecreatetruecolor(COVER_SIZE, COVER_SIZE);
        if ($gray) {
            imagecopy($gray, $dst, 0, 0, 0, 0, COVER_SIZE, COVER_SIZE);
            @imagefilter($gray, IMG_FILTER_GRAYSCALE);
            imagecopymerge($dst, $gray, 0, 0, 0, 0, COVER_SIZE, COVER_SIZE, 34);
            imagedestroy($gray);
        }
        @imagefilter($dst, IMG_FILTER_BRIGHTNESS, -18);
        @imagefilter($dst, IMG_FILTER_CONTRAST, -6);
    }
    $tint = imagecolorallocatealpha($dst, 9, 37, 49, 88);   // 88/127 ≈ 31% 不透明
    imagefilledrectangle($dst, 0, 0, COVER_SIZE - 1, COVER_SIZE - 1, $tint);

    $ok = @imagejpeg($dst, $dest, 80);
    imagedestroy($dst);
    return $ok;
}

/** 存一张封面，顺手清掉别的格式，免得留着重名旧图 */
function cover_store(string $slug, string $src): bool
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return false;
    }
    $dir = SITE_ROOT . '/assets/covers';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    $dest = $dir . '/' . $slug . '.jpg';
    if (!cover_process($src, $dest)) {
        return false;
    }
    @chmod($dest, 0644);

    // 只留 jpg，png/webp 的旧封面删掉，否则 cover_file 还是先挑到它们
    foreach (['jpeg', 'png', 'webp'] as $ext) {
        @unlink($dir . '/' . $slug . '.' . $ext);
    }
    cover_state_touch($slug, 'default', false);   // 有图了，「用生成的封面」那个选择作废
    return true;
}

/** 取一个 url 的二进制内容，空串代表失败。curl 没有就走 fopen。 */
function cover_http(string $url, int $timeout = 4): string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array_merge([
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; xiaozuo-blog)',
        ], net_curl_ssl()));
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return (is_string($body) && $code >= 200 && $code < 300) ? $body : '';
    }

    if (!ini_get('allow_url_fopen')) {
        return '';
    }
    $ctx = stream_context_create([
        'http' => ['timeout' => $timeout, 'user_agent' => 'Mozilla/5.0 (compatible; xiaozuo-blog)'],
        'ssl'  => net_stream_ssl(),
    ]);
    $body = @file_get_contents($url, false, $ctx);
    return is_string($body) ? $body : '';
}

/**
 * 抓一张随机图当封面。
 * 只从后台触发（保存文章、点「换一张」），前台永远读本地文件，不受网络影响。
 * 失败会记 6 小时冷却，避免每次保存都干等超时。
 */
function cover_random(string $slug, bool $force = false): bool
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return false;
    }
    $try = cover_state($slug, 'try');
    if (!$force && is_file($try) && time() - (int)@filemtime($try) < COVER_RETRY) {
        return false;
    }

    $seed = bin2hex(random_bytes(4));

    // 排除两类 id：这篇上次用的（连点两次还同一张），
    // 以及别的文章正在用的（四篇文章顶着同款封面很出戏）。
    $lastf = cover_state($slug, 'last');
    $last  = is_file($lastf) ? (int)@file_get_contents($lastf) : -1;

    $used = [];
    foreach (glob(DATA_DIR . '/_cover/*.last') ?: [] as $f) {
        if (basename($f) === $slug . '.last') {
            continue;
        }
        $v = (int)@file_get_contents($f);
        if ($v >= 0) {
            $used[$v] = true;
        }
    }

    $pool = array_values(array_filter(COVER_POOL, static function (int $i) use ($last, $used): bool {
        return $i !== $last && !isset($used[$i]);
    }));
    if (!$pool) {
        // 池子里的图全被占了（文章数比池子大），退一步只保证不跟上一篇撞
        $pool = array_values(array_filter(COVER_POOL, static fn(int $i): bool => $i !== $last)) ?: COVER_POOL;
    }
    $pick = $pool[array_rand($pool)];

    $sources = [
        'https://picsum.photos/id/' . $pick . '/1200/1200',
        'https://picsum.photos/seed/' . $seed . '/1200/1200',   // 池子抽不出来时兜底
        'https://loremflickr.com/1200/1200/computer,technology',
    ];

    foreach ($sources as $url) {
        $bin = cover_http($url, 4);
        if (strlen($bin) < 4096) {
            continue;
        }
        $tmp = @tempnam(sys_get_temp_dir(), 'cov');
        if ($tmp === false) {
            return false;
        }
        $ok = @file_put_contents($tmp, $bin) !== false && cover_store($slug, $tmp);
        @unlink($tmp);
        if ($ok) {
            cover_state_touch($slug, 'try', false);
            @file_put_contents(cover_state($slug, 'last'), (string)$pick);
            return true;
        }
    }

    cover_state_touch($slug, 'try', true);
    return false;
}

/** 用户主动选了「用生成的封面」：删图，并且以后别自动抓 */
function cover_reset(string $slug, array $post = []): bool
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return false;
    }
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        @unlink(SITE_ROOT . '/assets/covers/' . $slug . '.' . $ext);
    }
    cover_state_touch($slug, 'default', true);

    // 已经有占位图就留着（颜色按分类定，重画会变）；没有才现画一张
    $f = cover_path($slug);
    if (!is_file($f)) {
        cover_ensure(['slug' => $slug] + $post, true);
    }
    return is_file($f);
}

/**
 * 保证这篇有封面。保存文章时调用：
 *   已经有图 → 什么都不做
 *   没图、也没被明确要求用占位图 → 抓一张随机图
 *   抓不到（断网、主机不让出站）→ 画一张 SVG 兜底
 */
function cover_ensure(array $post, bool $force = false): bool
{
    $slug = (string)($post['slug'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
        return false;
    }

    if (!$force) {
        if (cover_photo($slug) !== '') {
            return true;
        }
        if (!is_file(cover_state($slug, 'default')) && cover_random($slug)) {
            return true;
        }
    }

    $f = cover_path($slug);
    if (!$force && is_file($f)) {
        return true;
    }
    $dir = dirname($f);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    return @file_put_contents(
        $f,
        cover_svg($slug, (string)($post['cat'] ?? '记录'), (string)($post['date'] ?? date('Y-m-d')))
    ) !== false;
}

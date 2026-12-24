<?php
/* 素材页：assets/img/ 里都有什么、哪些已经没有文章在用、一共占多少。
   删文章只清掉 md、封面和分享卡，正文里插的图会留在目录里，
   所以这里负责把它们找出来 —— 这是全站唯一「只进不出」的地方。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

const MEDIA_EXTS  = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'svg'];
const MEDIA_FRESH = 3600;    // 一小时内传的图不动：文章可能还没保存
const MEDIA_SHOW  = 300;     // 一次最多列这么多张，剩下的下回再说

/** 扫 assets/img，返回相对站点根的路径 => [大小, 修改时间] */
function med_scan(): array
{
    $base = SITE_ROOT . '/assets/img';
    $out  = [];
    if (!is_dir($base)) {
        return $out;
    }
    $flags = FilesystemIterator::SKIP_DOTS;
    try {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, $flags));
    } catch (Throwable $e) {
        return $out;
    }
    $cut = strlen(SITE_ROOT) + 1;
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        if (!in_array(strtolower($f->getExtension()), MEDIA_EXTS, true)) {
            continue;
        }
        // -640.webp 是正文渲染时顺手生成的缩略图，不是素材：不计数、不进列表、也删不得
        if (preg_match('/-' . MD_THUMB_W . '\.webp$/i', $f->getFilename())) {
            continue;
        }
        $abs = str_replace('\\', '/', $f->getPathname());
        $out[substr($abs, $cut)] = [$f->getSize(), $f->getMTime()];
    }
    ksort($out);
    return $out;
}

/** 所有 md 原文拼起来，用来判断某个文件名还有没有被引用 */
function med_text(): string
{
    $t = '';
    foreach (glob(CONTENT_DIR . '/*.md') ?: [] as $f) {
        $t .= (string) @file_get_contents($f) . "\n";
    }
    return $t;
}

/** 每篇文章引用了哪些图片：文件名 => [slug, ...]，用来按文章筛选素材 */
function med_refs(): array
{
    $map = [];
    foreach (glob(CONTENT_DIR . '/*.md') ?: [] as $f) {
        $slug = basename($f, '.md');
        $raw = (string) @file_get_contents($f);
        if (preg_match_all('/!\[[^\]]*\]\(([^)\s]+)\)/u', $raw, $m)) {
            foreach ($m[1] as $src) {
                $name = basename($src);
                if ($name !== '') {
                    $map[$name][] = $slug;
                }
            }
        }
    }
    return $map;
}

function med_size(int $b): string
{
    if ($b >= 1048576) {
        return round($b / 1048576, 1) . ' MB';
    }
    if ($b >= 1024) {
        return round($b / 1024) . ' KB';
    }
    return $b . ' B';
}

// ---------------------------------------------------------------- 删除
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $pick = $_POST['f'] ?? [];
    if (!csrf_ok()) {
        adm_flash(['ok' => false, 'msg' => '页面过期了，刷新再试。']);
        adm_redirect('media.php');
    }
    $all  = med_scan();
    $gone = 0;
    $freed = 0;
    $skip = 0;
    foreach ((array) $pick as $rel) {
        $rel = (string) $rel;
        // 只认这次真的扫到的文件：路径、后缀、存在性都在 $all 里核对过了，
        // 传个 ../../data/auth.php 进来也匹配不上
        if (!isset($all[$rel])) {
            continue;
        }
        if (time() - (int) $all[$rel][1] < MEDIA_FRESH) {
            $skip++;
            continue;
        }
        if (@unlink(SITE_ROOT . '/' . $rel)) {
            $gone++;
            $freed += (int) $all[$rel][0];
        }
    }
    // 删空的月份目录顺手收掉，别在目录树里留一堆空壳
    foreach (glob(SITE_ROOT . '/assets/img/*', GLOB_ONLYDIR) ?: [] as $d) {
        if (preg_match('/\d{4}-\d{2}$/', $d) && count((array) @scandir($d)) === 2) {
            @rmdir($d);
        }
    }
    if ($gone > 0) {
        audit_log('media', '清理素材 ' . $gone . ' 张，空出 ' . med_size($freed));
    }
    $msg = $gone > 0 ? '删掉 ' . $gone . ' 张，空出 ' . med_size($freed) . '。' : '没有删任何文件。';
    if ($skip > 0) {
        $msg .= '另有 ' . $skip . ' 张是一小时内传的，先留着了。';
    }
    adm_flash(['ok' => $gone > 0, 'msg' => $msg]);
    adm_redirect('media.php');
}

// ---------------------------------------------------------------- 统计
$files = med_scan();
$text  = med_text();

$used = 0;
$used_bytes = 0;
$free = [];          // 没被引用的
$total_bytes = 0;
foreach ($files as $rel => [$size, $mtime]) {
    $total_bytes += $size;
    if (str_contains($text, basename($rel))) {
        $used++;
        $used_bytes += $size;
        continue;
    }
    $free[$rel] = [$size, $mtime];
}
// 大的排前面：要腾地方，先看最占的
uasort($free, fn($a, $b) => $b[0] <=> $a[0]);

$free_bytes = $total_bytes - $used_bytes;
$writable = is_dir(SITE_ROOT . '/assets/img') && is_writable(SITE_ROOT . '/assets/img');

// 按文章筛选：看某一篇正文里插了哪些图（都在用，不提供删除）
$refs = med_refs();
$postFilter = (string) ($_GET['post'] ?? '');
if ($postFilter !== '' && !preg_match('/^[A-Za-z0-9_-]+$/', $postFilter)) {
    $postFilter = '';
}
$refCounts = [];
foreach ($refs as $slugs) {
    foreach ($slugs as $s) {
        $refCounts[$s] = ($refCounts[$s] ?? 0) + 1;
    }
}

// ---------------------------------------------------------------- 列表
$cards = '';
$shown = 0;
$locked = 0;
$picked = [];
if ($postFilter !== '') {
    foreach ($files as $rel => [$size, $mtime]) {
        if (in_array($postFilter, $refs[basename($rel)] ?? [], true)) {
            $picked[$rel] = [$size, $mtime];
        }
    }
    foreach ($picked as $rel => [$size, $mtime]) {
        if ($shown >= MEDIA_SHOW) {
            break;
        }
        $shown++;
        $cards .= '<label class="md-card">'
            . '<span class="md-card__pick">在用</span>'
            . '<span class="md-card__pic"><img src="../' . e($rel) . '" alt="" loading="lazy" decoding="async"></span>'
            . '<span class="md-card__meta"><b>' . e(basename($rel)) . '</b>'
            . '<em>' . med_size((int) $size) . ' · ' . count($refs[basename($rel)] ?? []) . ' 篇引用</em></span>'
            . '</label>';
    }
} else {
    foreach ($free as $rel => [$size, $mtime]) {
        if ($shown >= MEDIA_SHOW) {
            break;
        }
        $shown++;
        $fresh = time() - $mtime < MEDIA_FRESH;
        $locked += $fresh ? 1 : 0;
        $cards .= '<label class="md-card' . ($fresh ? ' is-new' : '') . '">'
            . ($fresh
                ? '<span class="md-card__pick">刚传</span>'
                : '<input type="checkbox" name="f[]" value="' . e($rel) . '">')
            . '<span class="md-card__pic"><img src="../' . e($rel) . '" alt="" loading="lazy" decoding="async"></span>'
            . '<span class="md-card__meta"><b>' . e(basename($rel)) . '</b>'
            . '<em>' . med_size((int) $size) . ' · ' . date('n/j', (int) $mtime) . '</em></span>'
            . '</label>';
    }
}

$rest = ($postFilter !== '' ? count($picked) : count($free)) - $shown;
$note = $rest > 0 ? '<p class="md-note">还有 ' . $rest . ' 张没列出来，换一下筛选或删完这批再刷新看看。</p>' : '';

$postOpts = '<option value="">未引用的图片</option>';
foreach (posts_index(true) as $p) {
    $cnt = (int) ($refCounts[$p['slug']] ?? 0);
    if ($cnt === 0) {
        continue;
    }
    $postOpts .= '<option value="' . e($p['slug']) . '"'
        . ($postFilter === $p['slug'] ? ' selected' : '') . '>'
        . e($p['title']) . '（' . $cnt . ' 张）</option>';
}
$filterBar = '<form class="afilter" method="get" action="media.php">
  <label for="medpost">查看某篇文章用到的图</label>
  <select id="medpost" name="post" onchange="this.form.submit()">' . $postOpts . '</select>
  <button class="abtn abtn--ghost" type="submit">筛选</button>
</form>';

$body = '';
if (!$writable) {
    $body .= '<div class="flash flash--warn">assets/img/ 不可写，删不掉文件。把权限改成 755 再回来。</div>';
}
if ($cards === '') {
    $body .= '<div class="md-empty">'
        . ($postFilter !== ''
            ? '这篇文章的正文里还没有插入图片。'
            : ($files === []
                ? 'assets/img/ 里还没有图片。在编辑器里插一张，就会出现在这里。'
                : '所有图片都有文章在用，没有多余的东西。'))
        . '</div>';
} elseif ($postFilter !== '') {
    $body .= '<div class="abnote">正在看《' . e($postFilter)
        . '》正文里用到的图片；这些图还有文章在引用，所以不提供删除。</div>'
        . '<div class="md-grid">' . $cards . '</div>' . $note;
} else {
    $body .= '<form method="post" action="media.php" id="mdform">
  <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
  <div class="md-bar">
    <button class="abtn abtn--ghost" type="button" data-md-all data-on="0">全选没在用的</button>
    <button class="abtn abtn--danger" type="submit" data-md-del>删除选中</button>
    <span class="md-bar__n">没在用的 ' . count($free) . ' 张 · ' . med_size(max(0, $free_bytes)) . '</span>
  </div>
  <div class="md-grid">' . $cards . '</div>'
        . $note . '
</form>
<script>
(function () {
  var all = document.querySelector("[data-md-all]");
  var del = document.querySelector("[data-md-del]");
  if (all) {
    all.addEventListener("click", function () {
      var on = all.getAttribute("data-on") !== "1";
      Array.prototype.forEach.call(document.querySelectorAll(\'input[name="f[]"]\'), function (c) {
        c.checked = on;
      });
      all.setAttribute("data-on", on ? "1" : "0");
      all.textContent = on ? "取消全选" : "全选没在用的";
    });
  }
  if (del) {
    del.addEventListener("click", function (e) {
      var n = document.querySelectorAll(\'input[name="f[]"]:checked\').length;
      if (!n) { e.preventDefault(); alert("先勾上要删的图。"); return; }
      if (!confirm("删掉 " + n + " 张图？文件没了就找不回来，文章里如果还在引用会显示空白。")) {
        e.preventDefault();
      }
    });
  }
})();
</script>';
}

echo adm_top('素材', 'img')
    . '<div class="ahead">
    <div>
      <h1>素材</h1>
      <p>正文里插的图都存在 <code>assets/img/</code>，按月份分目录。删文章不会连带删图，
        这里列出已经没有文章引用的那些。</p>
    </div>
    <div class="ahead__act"><a class="abtn abtn--ghost" href="index.php">回文章列表</a></div>
  </div>'
    . adm_flash_html()
    . $filterBar
    . '<div class="trgrid md-nums">
    <div class="trnum"><b>' . count($files) . '</b><span>图片总数</span></div>
    <div class="trnum"><b>' . med_size($total_bytes) . '</b><span>占用空间</span></div>
    <div class="trnum"><b>' . $used . '</b><span>有文章在用</span></div>
    <div class="trnum"><b>' . count($free) . '</b><span>没在用</span></div>
  </div>'
    . $body
    . '<p class="md-note">怎么判断「在用」：把 <code>content/</code> 里所有 md 读一遍，
      看这个文件名还出现不出现。所以只要正文里写着这张图，它就不在列表里。
      一小时内上传的图先留着 —— 文章可能还没点保存。</p>'
    . adm_bottom();

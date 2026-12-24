<?php
/* 批量导入 Markdown：上传多篇 .md 或一个含 .md 的 zip，自动补 front matter 发布。
   默认不覆盖已有文章；勾选覆盖时会先给旧版留修订历史。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/zip.php';
require_once __DIR__ . '/../inc/revisions.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$MAX_N = 20;
$MAX_ONE = 524288;      // 单篇 512 KB
$MAX_ALL = 2097152;     // 整批 2 MB

$done = [];
$skip = [];
$fail = [];
$err = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_ok()) {
        $err = '表单过期了，刷新页面再试。';
    } elseif (!isset($_FILES['files']) || !is_array($_FILES['files']['name'] ?? null)) {
        $err = '先选要导入的 .md 文件或 zip 包。';
    } else {
        $overwrite = !empty($_POST['overwrite']);
        $batch = [];
        $names = $_FILES['files']['name'];
        $tmps  = $_FILES['files']['tmp_name'];
        $sizes = $_FILES['files']['size'];
        $errs  = $_FILES['files']['error'];

        foreach ($names as $idx => $name) {
            $name = (string) $name;
            $tmp  = (string) ($tmps[$idx] ?? '');
            $size = (int) ($sizes[$idx] ?? 0);
            if ((int) ($errs[$idx] ?? 0) !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
                $fail[] = $name . '：没传成功（错误码 ' . (int) ($errs[$idx] ?? -1) . '）';
                continue;
            }
            if ($size > $MAX_ALL) {
                $fail[] = $name . '：文件超过 2 MB';
                continue;
            }
            $raw = @file_get_contents($tmp);
            if ($raw === false) {
                $fail[] = $name . '：读不出来';
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($ext === 'zip') {
                $z = bk_unzip($raw, $MAX_ONE, $MAX_ALL);
                if (!$z['ok']) {
                    $fail[] = $name . '：' . $z['err'];
                    continue;
                }
                foreach ($z['files'] as $f) {
                    $fe = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
                    if (in_array($fe, ['md', 'markdown', 'txt'], true)) {
                        $batch[] = ['name' => basename((string) $f['name']), 'data' => (string) $f['data']];
                    }
                }
            } elseif (in_array($ext, ['md', 'markdown', 'txt'], true)) {
                $batch[] = ['name' => $name, 'data' => $raw];
            } else {
                $fail[] = $name . '：只支持 .md / .markdown / .txt / .zip';
            }
        }

        if (count($batch) > $MAX_N) {
            $fail[] = '一次最多导入 ' . $MAX_N . ' 篇，这次挑出了 ' . count($batch) . ' 篇，先分批传。';
            $batch = array_slice($batch, 0, $MAX_N);
        }

        foreach ($batch as $b) {
            $raw = $b['data'];
            if (strlen($raw) > $MAX_ONE) {
                $fail[] = $b['name'] . '：超过 512 KB';
                continue;
            }
            $raw = str_replace(["\r\n", "\r"], "\n", $raw);
            $base = pathinfo($b['name'], PATHINFO_FILENAME);
            $slug = strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '-', $base) ?? '');
            $slug = trim((string) preg_replace('/-+/', '-', $slug), '-');
            if ($slug === '') {
                $slug = 'import-' . date('Ymd-His') . '-' . substr(md5($b['name']), 0, 4);
            }
            if (strlen($slug) > 64) {
                $slug = substr($slug, 0, 64);
            }

            [$origMeta, $body] = md_parse($raw);
            $meta = $origMeta;
            $title = trim((string) ($meta['title'] ?? ''));
            if ($title === '' && preg_match('/^#\s+(.+)$/m', $body, $m)) {
                $title = trim($m[1]);
                $body  = trim((string) preg_replace('/^#\s+.+\r?\n?/m', '', $body, 1));
            }
            if ($title === '') {
                $title = $base;
            }
            $title = mb_substr($title, 0, 120);

            $cat = trim((string) ($meta['cat'] ?? ''));
            if (!isset(CATS[$cat])) {
                $cat = '记录';
            }
            $tags = trim(preg_replace('/[，、;；]+/u', ', ', (string) ($meta['tags'] ?? '')) ?? '');
            $date = trim((string) ($meta['date'] ?? ''));
            if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}/', $date)) {
                $date = date('Y-m-d');
            }
            $lead = trim((string) ($meta['lead'] ?? ''));
            if ($lead === '') {
                $plain = trim(preg_replace('/<[^>]+>|\s+/u', ' ', mb_substr($body, 0, 300)) ?? '');
                $lead = mb_substr($plain, 0, 110);
            }

            $f = CONTENT_DIR . '/' . $slug . '.md';
            if (is_file($f) && !$overwrite) {
                $skip[] = $slug . '：已存在，未覆盖';
                continue;
            }
            $meta = [
                'title' => $title,
                'date'  => $date,
                'cat'   => $cat,
                'tags'  => $tags,
                'lead'  => str_replace(["\n", "\r"], ' ', $lead),
            ];
            foreach (['read', 'publish', 'pin', 'draft', 'series', 'series_no'] as $k) {
                $meta[$k] = trim((string) ($origMeta[$k] ?? ''));
            }
            if (is_file($f) && $overwrite) {
                rev_push($slug, (string) @file_get_contents($f));
            }
            $out = md_dump($meta, ltrim($body, "\n"));
            if (@file_put_contents($f, $out, LOCK_EX) === false) {
                $fail[] = $slug . '：content/ 不可写，没存进去';
                continue;
            }
            $done[] = $slug . ' · ' . $title;
        }

        if ($done) {
            posts_flush();
            audit_log('import', '导入 ' . count($done) . ' 篇 Markdown'
                . ($skip ? '，跳过 ' . count($skip) . ' 篇' : '')
                . ($fail ? '，失败 ' . count($fail) . ' 篇' : ''));
        }
    }
}

$result = '';
if ($done) {
    $result .= '<div class="flash flash--ok">成功导入 ' . count($done) . ' 篇：'
        . e(implode('；', $done)) . '</div>';
}
if ($skip) {
    $result .= '<div class="abnote">跳过了 ' . count($skip) . ' 篇：'
        . e(implode('；', $skip)) . '</div>';
}
if ($fail) {
    $result .= '<div class="flash flash--warn">以下问题没导入：'
        . e(implode('；', $fail)) . '</div>';
}
if ($err !== '') {
    $result .= '<div class="flash flash--err">' . e($err) . '</div>';
}

echo adm_top('导入文章', 'import')
    . '<div class="ahead"><div><h1>批量导入 Markdown</h1>'
    . '<p>从别的平台搬文章时，一次选多份 <code>.md</code>，或传一个装着 <code>.md</code> 的 zip。'
    . '没有 front matter 也会自动补标题、日期、分类和摘要。</p></div>'
    . '<div class="ahead__act"><a class="abtn abtn--ghost" href="index.php">回文章列表</a></div></div>'
    . $result
    . '<div class="acard">'
    . '<form method="post" action="import.php" enctype="multipart/form-data" class="apwd">'
    . '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'
    . '<label class="afield"><span>选文件（最多 20 篇，单篇 ≤ 512 KB，整批 ≤ 2 MB）</span>'
    . '<input type="file" name="files[]" multiple accept=".md,.markdown,.txt,.zip" required></label>'
    . '<label class="acheck"><input type="checkbox" name="overwrite" value="1">'
    . '<span>网址名相同时覆盖旧文（覆盖前会自动留一份修订历史）</span></label>'
    . '<button class="abtn abtn--go" type="submit">开始导入</button>'
    . '</form>'
    . '<p class="apwd__tip">网址名取文件名（只留字母、数字、- 和 _），分类默认「记录」。'
    . '也可在每篇开头写 <code>---\ntitle: 标题\ndate: 2026-12-24\ncat: 教程\ntags: 装机, Windows\n---</code> 指定。</p>'
    . '</div>'
    . adm_bottom();

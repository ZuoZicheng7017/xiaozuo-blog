<?php
/* 备份恢复：把 backup.php 导出的 zip 传回来，覆盖回站点。
   分两步走 —— 先看一眼清单，确认了才动文件；动之前自动打一份当次的回滚包。

   安全上有三道：
   1. 只认备份范围里的路径（文章 slug、封面、assets/img 下的图片、两个 json），
      其余一律跳过，路径穿越的构造直接被正则筛掉；
   2. 每个文件都过一遍体检（md 得是 UTF-8 带 front matter、SVG 不能带脚本、
      图片要对得上文件头、json 得能解析），不合格的整条跳过；
   3. 写入前先打回滚包，点错了还能退。 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/zip.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

function rz_stage(): string { return DATA_DIR . '/_restore.zip'; }
function rz_roll(): string  { return DATA_DIR . '/_rollback.zip'; }
function rz_last(): string  { return DATA_DIR . '/_last-backup.zip'; }

const RZ_CAP = 67108864;   // 上传包硬上限 64MB，实际还会被 PHP 的 post_max_size 卡住

/* ---------------------------------------------------------------- 下载 */

if (($_GET['dl'] ?? '') === 'roll') {
    $f = rz_roll();
    if (!is_file($f)) {
        http_response_code(404);
        exit('没有回滚包。');
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="xiaozuo-rollback-' . date('Ymd-Hi', (int)filemtime($f)) . '.zip"');
    header('Content-Length: ' . filesize($f));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($f);
    exit;
}

if (($_GET['dl'] ?? '') === 'last') {
    $f = rz_last();
    if (!is_file($f)) {
        http_response_code(404);
        exit('还没有自动留底。回文章列表点一次「导出备份」就会出现。');
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="xiaozuo-backup-' . date('Ymd-Hi', (int)filemtime($f)) . '.zip"');
    header('Content-Length: ' . filesize($f));
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($f);
    exit;
}

/* ---------------------------------------------------------------- 路径映射 */

/**
 * 包里的路径 → 站内目标。只认白名单，别的给个理由跳过。
 * @return array{abs?:string, kind?:string, quiet?:bool, skip?:string}
 */
function rz_map(string $name): array
{
    $name = ltrim(str_replace('\\', '/', $name), '/');
    if ($name === '' || str_contains($name, "\0")) {
        return ['skip' => '路径不合法'];
    }
    if (in_array($name, ['README.txt', 'readme.txt'], true)) {
        return ['quiet' => true, 'skip' => ''];
    }

    // 两个数据文件，路径是死的
    if ($name === 'comments/data.json') {
        return ['abs' => SITE_ROOT . '/comments/data.json', 'kind' => 'comments'];
    }
    if ($name === 'data/stats.json') {
        return ['abs' => DATA_DIR . '/stats.json', 'kind' => 'stats'];
    }

    // 文章：文件名必须和站点的网址规则一致（后台也就是这么存的）
    if (preg_match('#^content/([a-z0-9][a-z0-9-]{1,60})\.md$#', $name, $m) === 1) {
        return ['abs' => CONTENT_DIR . '/' . $m[1] . '.md', 'kind' => 'md', 'slug' => $m[1]];
    }

    // 封面：自动生成的 svg，或自己换的 jpg/png/webp
    $re_cover = '#^assets/covers/([a-z0-9][a-z0-9-]{1,60})\.(svg|jpe?g|png|webp)$#';
    if (preg_match($re_cover, $name, $m) === 1) {
        $ext = strtolower($m[2]);
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        return ['abs' => SITE_ROOT . '/assets/covers/' . $m[1] . '.' . $ext,
                'kind' => $ext === 'svg' ? 'svg' : 'img'];
    }

    // 正文图片：assets/img/ 下，可以有一层 YYYY-MM 子目录，文件名不许带斜杠
    $re = '#^assets/img/(?:(\d{4}-\d{2})/)?([A-Za-z0-9_-][A-Za-z0-9._-]{0,60})\.(jpe?g|png|webp|gif|svg)$#i';
    if (preg_match($re, $name, $m) === 1 && !str_contains($m[2], '..')) {
        $ext = strtolower($m[3]);
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $rel = 'assets/img/' . ($m[1] !== '' ? $m[1] . '/' : '') . $m[2] . '.' . $ext;
        return ['abs' => SITE_ROOT . '/' . $rel, 'kind' => $ext === 'svg' ? 'svg' : 'img'];
    }

    return ['skip' => '不在备份范围里'];
}

/* ---------------------------------------------------------------- 体检 */

function rz_img_ok(string $d): bool
{
    if (str_starts_with($d, "\xFF\xD8\xFF")) {
        return true;                                    // jpg
    }
    if (str_starts_with($d, "\x89PNG\r\n\x1A\n")) {
        return true;                                    // png
    }
    if (str_starts_with($d, 'GIF87a') || str_starts_with($d, 'GIF89a')) {
        return true;                                    // gif
    }
    if (str_starts_with($d, 'RIFF') && substr($d, 8, 4) === 'WEBP') {
        return true;                                    // webp
    }
    return false;
}

/** 通过返回 null，不通过返回原因 */
function rz_verify(string $kind, string $data): ?string
{
    $n = strlen($data);
    if ($n === 0) {
        return '空文件';
    }
    switch ($kind) {
        case 'md':
            if ($n > 1048576) {
                return '超过 1MB，不像一篇文章';
            }
            if (preg_match('//u', $data) !== 1) {
                return '不是 UTF-8 文本，编码可能坏了';
            }
            if (preg_match('/\A---\r?\n/', $data) !== 1) {
                return '开头没有 --- 那段 front matter，不认这个格式';
            }
            return null;

        case 'svg':
            if ($n > 524288) {
                return '超过 512KB';
            }
            if (stripos($data, '<svg') === false) {
                return '里面没有 <svg';
            }
            if (preg_match('/<script|javascript\s*:|\son[a-z]+\s*=/i', $data) === 1) {
                return 'SVG 里带了脚本，不收';
            }
            return null;

        case 'img':
            if ($n > 8388608) {
                return '超过 8MB';
            }
            return rz_img_ok($data) ? null : '不是能识别的图片';

        case 'comments':
            if ($n > 8388608) {
                return '超过 8MB';
            }
            $j = json_decode($data, true);
            if (!is_array($j)) {
                return '不是合法的 JSON';
            }
            // 结构是 {next, items:{slug:[{id,n,b,t,st?}]}, last, day, bad}，
            // 缺 items 的一律当不认识，免得一个随便的 json 把评论清空
            if (!isset($j['items']) || !is_array($j['items'])) {
                return '结构对不上（缺 items）';
            }
            foreach ($j['items'] as $slug => $list) {
                if (!is_string($slug) || !is_array($list)) {
                    return '结构对不上（items 里不是按页面分组）';
                }
                foreach ($list as $c) {
                    if (!is_array($c) || !isset($c['id']) || !isset($c['b'])) {
                        return '有评论缺 id 或正文';
                    }
                }
            }
            return null;

        case 'stats':
            if ($n > 4194304) {
                return '超过 4MB';
            }
            $j = json_decode($data, true);
            if (!is_array($j)) {
                return '不是合法的 JSON';
            }
            foreach ($j as $slug => $v) {
                if (!is_string($slug) || !is_array($v) || (!isset($v['v']) && !isset($v['l']))) {
                    return '结构对不上（应该是 {文章: {v, l}}）';
                }
            }
            return null;
    }
    return '不认识的类型';
}

function rz_title(string $md): string
{
    if (preg_match('/\A---\r?\n(.*?)\r?\n---/s', $md, $m) === 1
        && preg_match('/^title:\s*(.+)$/m', $m[1], $t) === 1) {
        return trim($t[1], " \t\"'");
    }
    return '';
}

/* ---------------------------------------------------------------- 出计划 */

/**
 * @return array{err:string, take:array, skip:array}
 */
function rz_plan(string $bin): array
{
    $r = bk_unzip($bin, 8388608, 33554432);
    if (!$r['ok']) {
        return ['err' => $r['err'], 'take' => [], 'skip' => []];
    }

    $take = [];
    $skip = [];
    foreach ($r['files'] as $f) {
        $m = rz_map($f['name']);
        if (!isset($m['abs'])) {
            if (empty($m['quiet'])) {
                $skip[] = ['name' => $f['name'], 'why' => (string)($m['skip'] ?? '跳过')];
            }
            continue;
        }
        $why = rz_verify($m['kind'], $f['data']);
        if ($why !== null) {
            $skip[] = ['name' => $f['name'], 'why' => $why];
            continue;
        }
        $take[] = [
            'name'   => $f['name'],
            'abs'    => $m['abs'],
            'kind'   => $m['kind'],
            'size'   => $f['size'],
            'exists' => is_file($m['abs']),
            'title'  => $m['kind'] === 'md' ? rz_title($f['data']) : '',
            'data'   => $f['data'],
        ];
    }

    // 文章排前面，图片垫后，符合「先看内容有没有回来」的心理
    $rank = ['md' => 0, 'comments' => 1, 'stats' => 2, 'svg' => 3, 'img' => 4];
    usort($take, function (array $a, array $b) use ($rank): int {
        $ra = $rank[$a['kind']] ?? 9;
        $rb = $rank[$b['kind']] ?? 9;
        return $ra === $rb ? strcmp($a['name'], $b['name']) : $ra <=> $rb;
    });

    return ['err' => '', 'take' => $take, 'skip' => $skip];
}

function rz_kind_label(string $kind): string
{
    return match ($kind) {
        'md'       => '文章',
        'svg'      => '封面/图',
        'img'      => '图片',
        'comments' => '评论',
        'stats'    => '阅读数',
        default    => '其它',
    };
}

/* ---------------------------------------------------------------- 主流程 */

$err  = '';
$step = 'form';
$plan = null;
$done = null;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$act = (string)($_POST['act'] ?? '');

$fl = adm_flash();
$notice = null;
if ($fl !== null) {
    if (isset($fl['new']) || isset($fl['over'])) {
        // 恢复结果带着统计走，单独渲染一屏
        $done = $fl;
        $step = 'done';
    } else {
        // 「已取消」这类普通提示，留在表单页显示就行
        $notice = $fl;
    }
}

// POST 超过 post_max_size 时 PHP 会把 $_POST/$_FILES 全清空，先认出来
if ($method === 'POST' && empty($_POST) && empty($_FILES)
    && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $err = '文件太大，服务器这一关就没过（上限 ' . ini_get('post_max_size') . '）。'
        . '可以在电脑上先解压，只把 content/ 里需要的那几篇单独打一个小包传上来。';
    $act = '';
} elseif ($method === 'POST' && !csrf_ok()) {
    $err = '页面过期了，刷新一下重新来。';
    $act = '';
}

if ($method === 'POST' && $err === '') {
    if ($act === 'cancel') {
        @unlink(rz_stage());
        adm_flash(['ok' => true, 'msg' => '已取消，站点上什么都没动。']);
        adm_redirect('restore.php');
    }

    /* ---- 第一步：收包并出清单 ---- */
    if ($act === 'upload') {
        $f = $_FILES['zip'] ?? null;
        if (!is_array($f)) {
            $err = '没有收到文件。';
        } elseif (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $map = [
                UPLOAD_ERR_INI_SIZE   => '超过服务器限制（upload_max_filesize = ' . ini_get('upload_max_filesize') . '）',
                UPLOAD_ERR_FORM_SIZE  => '超过表单限制',
                UPLOAD_ERR_PARTIAL    => '只传了一半，重试一次',
                UPLOAD_ERR_NO_FILE    => '没选文件',
                UPLOAD_ERR_NO_TMP_DIR => '服务器没有临时目录',
                UPLOAD_ERR_CANT_WRITE => '临时目录不可写',
                UPLOAD_ERR_EXTENSION  => '被 PHP 扩展拦下了',
            ];
            $err = '上传失败：' . ($map[$f['error']] ?? '错误码 ' . $f['error']);
        } elseif ((int)$f['size'] <= 0) {
            $err = '这是个空文件。';
        } elseif ((int)$f['size'] > RZ_CAP) {
            $err = '包不能超过 ' . round(RZ_CAP / 1048576) . ' MB。';
        } elseif (!is_uploaded_file((string)$f['tmp_name'])) {
            $err = '上传来源不对。';
        } else {
            $head = (string)@file_get_contents((string)$f['tmp_name'], false, null, 0, 4);
            if ($head !== "PK\x03\x04" && $head !== "PK\x05\x06") {
                $err = '这不是一个 zip。选 backup.php 导出的那个 xiaozuo-backup-*.zip。';
            } elseif (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0755, true)) {
                $err = 'data/ 目录建不出来，检查权限。';
            } elseif (!@move_uploaded_file((string)$f['tmp_name'], rz_stage())) {
                $err = '包存不下来，检查 data/ 的权限。';
            } else {
                $plan = rz_plan((string)file_get_contents(rz_stage()));
                if ($plan['err'] !== '') {
                    @unlink(rz_stage());
                    $err = '这个包读不了：' . $plan['err'];
                    $plan = null;
                } elseif (!$plan['take']) {
                    @unlink(rz_stage());
                    $err = '包里没有能恢复的文件。';
                    $plan = null;
                } else {
                    $step = 'preview';
                }
            }
        }
    }

    /* ---- 第二步：确认，真正写 ---- */
    if ($act === 'confirm') {
        if (!is_file(rz_stage())) {
            $err = '待确认的包不见了，重新上传一次。';
        } else {
            $plan = rz_plan((string)file_get_contents(rz_stage()));
            if ($plan['err'] !== '' || !$plan['take']) {
                @unlink(rz_stage());
                $err = '包校验没通过：' . ($plan['err'] !== '' ? $plan['err'] : '没有能恢复的文件');
                $plan = null;
            } else {
                // 目录先查一遍，免得写到一半才发现不可写
                $dirs = [];
                foreach ($plan['take'] as $it) {
                    $dirs[dirname($it['abs'])] = true;
                }
                $badDirs = [];
                foreach (array_keys($dirs) as $d) {
                    if (!is_dir($d) && !@mkdir($d, 0755, true)) {
                        $badDirs[] = str_replace(SITE_ROOT . '/', '', $d);
                    } elseif (!is_writable($d)) {
                        $badDirs[] = str_replace(SITE_ROOT . '/', '', $d);
                    }
                }

                if ($badDirs) {
                    $err = '这些目录建不出来或不可写：' . implode('、', array_unique($badDirs)) . '。改完权限再试。';
                } else {
                    // 先给现在这一刻留个底，写坏了能退回去
                    $risk = bk_collect();
                    $risk[] = ['name' => 'README.txt', 'data' => "小左爱装机 · 恢复前的自动留底\n"
                        . '时间：' . date('Y-m-d H:i:s') . "\n"
                        . "这是你点「确认恢复」之前站点的样子。想退回去，就把它当普通备份再传一次。\n", 'mtime' => time()];
                    $rollOk = @file_put_contents(rz_roll(), zip_build($risk)) !== false;

                    $okNew = 0;
                    $okOver = 0;
                    $fails = [];
                    foreach ($plan['take'] as $it) {
                        $w = @file_put_contents($it['abs'], $it['data'], LOCK_EX);
                        if ($w === false) {
                            $fails[] = $it['name'];
                            continue;
                        }
                        @chmod($it['abs'], 0644);
                        if ($it['exists']) {
                            $okOver++;
                        } else {
                            $okNew++;
                        }
                    }

                    @unlink(rz_stage());

                    audit_log('backup', '恢复备份：新写入 ' . $okNew . ' 个、覆盖 ' . $okOver . ' 个'
                        . ($fails ? '、失败 ' . count($fails) . ' 个' : ''));
                    $msg = '恢复完了：新写入 ' . $okNew . ' 个，覆盖 ' . $okOver . ' 个。';
                    if ($fails) {
                        $msg .= '另有 ' . count($fails) . ' 个没写进去。';
                    }
                    if (!$rollOk) {
                        $msg .= '（注意：这次的自动回滚包没做成，空间可能不够。）';
                    }
                    adm_flash([
                        'ok'    => $fails === [] && $rollOk,
                        'msg'   => $msg,
                        'new'   => $okNew,
                        'over'  => $okOver,
                        'fails' => $fails,
                        'roll'  => $rollOk,
                        'skip'  => $plan['skip'],
                    ]);
                    adm_redirect('restore.php');
                }
            }
        }
    }
}

/* ---------------------------------------------------------------- 渲染 */

$hasRoll = is_file(rz_roll());
$hasLast = is_file(rz_last());
$iniUp   = (string)ini_get('upload_max_filesize');
$iniPost = (string)ini_get('post_max_size');

echo adm_top('备份与恢复', '') . '<div class="ahead">
    <div>
      <h1>备份与恢复</h1>
      <p>导出是一份能自己留着的 zip；恢复是把它传回来。动文件之前会先给你留一份当次的底。</p>
    </div>
  </div>';

if ($err !== '') {
    echo '<div class="flash flash--err">' . e($err) . '</div>';
}
if ($notice !== null) {
    echo '<div class="flash ' . (!empty($notice['ok']) ? 'flash--ok' : 'flash--err') . '">'
        . e((string)($notice['msg'] ?? '')) . '</div>';
}

/* ---- 完成 ---- */
if ($step === 'done' && $done !== null) {
    $ok = !empty($done['ok']);
    echo '<div class="flash ' . ($ok ? 'flash--ok' : 'flash--warn') . '">' . e((string)($done['msg'] ?? '')) . '</div>';

    echo '<div class="rzcard">
      <h2 class="rzcard__h">接下来</h2>
      <ul class="rzfine rzfine--list">
        <li>前台刷新一下就是新的了，不用重启，也不用重新上传。</li>
        <li>评论的审核状态（待审、垃圾）也一起回来了，去「评论」看一眼就知道。</li>
        <li>点错了想退回去：下这份回滚包，把它当普通备份再传一次就好。</li>
      </ul>
      <div class="rzacts rzacts--sep">
        <a class="abtn abtn--go" href="../index.html" target="_blank" rel="noopener">去看看站点</a>
        <a class="abtn abtn--ghost" href="comments.php">看评论</a>'
        . ($hasRoll ? '<a class="abtn abtn--ghost" href="restore.php?dl=roll">下载刚才的回滚包</a>' : '')
        . '<a class="abtn abtn--ghost" href="restore.php">再传一份</a>
      </div>
    </div>';

    if (!empty($done['fails'])) {
        echo '<div class="rzcard"><h2 class="rzcard__h">没写进去的</h2><ul class="rzskip">';
        foreach ((array)$done['fails'] as $n) {
            echo '<li><code>' . e((string)$n) . '</code> 写失败，检查目录权限</li>';
        }
        echo '</ul></div>';
    }
    if (!empty($done['skip'])) {
        echo '<details class="rzmore"><summary>跳过了 ' . count((array)$done['skip']) . ' 个文件</summary><ul class="rzskip">';
        foreach ((array)$done['skip'] as $s) {
            echo '<li><code>' . e((string)$s['name']) . '</code> — ' . e((string)$s['why']) . '</li>';
        }
        echo '</ul></details>';
    }
}

/* ---- 预览 ---- */
if ($step === 'preview' && $plan !== null) {
    $take = $plan['take'];
    $news = count(array_filter($take, fn(array $x): bool => !$x['exists']));
    $overs = count($take) - $news;
    $bytes = array_sum(array_map(fn(array $x): int => $x['size'], $take));

    echo '<div class="rzcard">
      <h2 class="rzcard__h">包里是这些，确认一下</h2>
      <p class="rzcard__d">' . count($take) . ' 个文件要去，共 ' . round($bytes / 1024, 1) . ' KB。'
        . '其中 <b>' . $news . '</b> 个是新的，<b>' . $overs . '</b> 个会盖掉站上现有的。'
        . ($plan['skip'] ? '另有 ' . count($plan['skip']) . ' 个会被跳过（在下面）。' : '')
        . '</p>
      <div class="rzsum"><span class="pill pill--pub">新 ' . $news . '</span>'
        . ($overs > 0 ? '<span class="pill pill--pend">覆盖 ' . $overs . '</span>' : '')
        . '</div>
      <div class="atablewrap"><table class="atable rztable">
        <thead><tr><th>类型</th><th>文件</th><th>大小</th><th>动作</th></tr></thead>
        <tbody>';

    foreach ($take as $it) {
        $label = rz_kind_label($it['kind']);
        $show = $it['name'];
        if ($it['kind'] === 'md' && $it['title'] !== '') {
            $show = e($it['title']) . '<br><code class="rzpath">' . e($it['name']) . '</code>';
        } else {
            $show = '<code class="rzpath">' . e($show) . '</code>';
        }
        echo '<tr>
          <td class="ccat">' . e($label) . '</td>
          <td>' . $show . '</td>
          <td class="cnum">' . ($it['size'] >= 1024 ? round($it['size'] / 1024, 1) . ' KB' : $it['size'] . ' B') . '</td>
          <td class="cst">' . ($it['exists']
            ? '<span class="pill pill--pend">覆盖</span>'
            : '<span class="pill pill--pub">新增</span>') . '</td>
        </tr>';
    }

    echo '</tbody></table></div>
      <form method="post" class="rzacts rzacts--sep">
        <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
        <button class="abtn abtn--go" type="submit" name="act" value="confirm">'
        . ($overs > 0 ? '确认覆盖，恢复' : '确认恢复') . '</button>
        <button class="abtn abtn--ghost" type="submit" name="act" value="cancel">算了，不改</button>
        <span class="aact__hint">写之前会自动把现在的样子打包留底。</span>
      </form>
    </div>';

    if ($plan['skip']) {
        echo '<details class="rzmore"><summary>跳过了 ' . count($plan['skip']) . ' 个文件，点开看为什么</summary><ul class="rzskip">';
        foreach ($plan['skip'] as $s) {
            echo '<li><code>' . e((string)$s['name']) . '</code> — ' . e((string)$s['why']) . '</li>';
        }
        echo '</ul></details>';
    }
}

/* ---- 上传表单 ---- */
if ($step === 'form') {
    echo '<div class="rzgrid">';

    // 左：拿走一份
    echo '<div class="rzcard">
      <h2 class="rzcard__h">拿到手里</h2>
      <p class="rzcard__d">文章源码、封面、正文图片、评论、阅读数，打成一个 zip。'
        . '这是纯文件，换主机、误删、甚至哪天不想用这套程序了，都靠它。</p>
      <div class="rzacts">
        <a class="abtn abtn--go" href="backup.php">导出备份</a>'
        . ($hasLast ? '<a class="abtn abtn--ghost" href="restore.php?dl=last">上次自动留的底</a>' : '')
        . '</div>
      <p class="rzfine">下载的同时会在服务器 data/ 里留一份同样的，换机器时后台就能直接传，不用先找文件。<br>
        建议隔一阵导一次，扔进网盘或移动硬盘 —— 备份只有在自己手里，才算备份。</p>
    </div>';

    // 右：传一份回来
    echo '<div class="rzcard">
      <h2 class="rzcard__h">传一份回来</h2>
      <p class="rzcard__d">选之前导出的 <code>xiaozuo-backup-*.zip</code>。传上来先列清单给你看，'
        . '点了确认才动文件。</p>
      <form method="post" enctype="multipart/form-data" class="aform rzupload">
        <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
        <div class="afield">
          <span>备份包 <em>zip</em></span>
          <label class="rzpick">
            <input type="file" name="zip" accept=".zip,application/zip" required>
            <span class="rzpick__btn">选文件</span>
            <span class="rzpick__name">还没选</span>
          </label>
        </div>
        <div class="rzacts">
          <button class="abtn abtn--go" type="submit" name="act" value="upload">先看清单</button>
          <span class="aact__hint">服务器单次上传上限 ' . e($iniUp !== '' ? $iniUp : '未知')
        . '，POST 上限 ' . e($iniPost !== '' ? $iniPost : '未知') . '</span>
        </div>
      </form>
      <p class="rzfine">包里多出来的东西（别的程序的、来路不明的）会被直接跳过，不会写进来。</p>
      <script>
      (function () {
        var el = document.querySelector(".rzpick input");
        if (!el) return;
        el.addEventListener("change", function () {
          var t = this.parentNode.querySelector(".rzpick__name");
          if (t) t.textContent = this.files.length ? this.files[0].name : "还没选";
        });
      })();
      </script>
    </div>';

    echo '</div>';

    if ($hasRoll) {
        echo '<div class="rzcard rzcard--flat">
          <p class="rzcard__d">上一次恢复前（' . e(date('Y-m-d H:i', (int)filemtime(rz_roll()))) . '）的自动留底还在：'
            . '<a href="restore.php?dl=roll">下载回滚包</a>。想退回去，就把它当普通备份再传一次。</p>
        </div>';
    }

    echo '<div class="rzcard rzcard--flat">
      <h2 class="rzcard__h">恢复是个覆盖动作，先说清楚</h2>
      <ul class="rzfine rzfine--list">
        <li>同名的文章、封面、图片会被<b>整份替换</b>，不会合并。</li>
        <li>包里<b>没有</b>的文件不动。所以恢复不会删掉你后来新写的东西。</li>
        <li>评论是整份替换的：包里的评论状态（含垃圾、待审）会盖回去。</li>
        <li>密码不在备份里 —— <code>data/auth.php</code> 是哈希，换机器要重新设一次密码。</li>
      </ul>
    </div>';
}

echo adm_bottom();

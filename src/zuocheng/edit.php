<?php
/* 写作页：新建 / 编辑 / 发布 / 存草稿 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/../inc/drafts.php';
require_once __DIR__ . '/../inc/revisions.php';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$slug = (string)($_GET['slug'] ?? '');
$is_new = $slug === '';
$post = $is_new ? null : post_get($slug);
$err = '';

if (!$is_new && $post === null) {
    adm_flash(['ok' => false, 'msg' => '这篇不在了，可能已经删掉。']);
    adm_redirect('index.php');
}

// 编辑时读原始 markdown 正文
$body_md = '';
$raw_date = '';
if ($post) {
    [$m, $b] = md_parse((string)@file_get_contents(CONTENT_DIR . '/' . $post['slug'] . '.md'));
    $body_md  = $b;
    // posts_all() 里的 date 已经截成日期了，这里要拿原文，否则一进编辑页时间就被抹掉
    $raw_date = trim((string)($m['date'] ?? ''));
}

$f = [
    'title' => $post['title'] ?? '',
    'date'  => $raw_date !== '' ? $raw_date : ($post['date'] ?? date('Y-m-d H:i')),
    'cat'   => $post['cat'] ?? '教程',
    'tags'  => implode(', ', $post['tags'] ?? []),
    'lead'  => $post['lead'] ?? '',
    'read'  => $post['read'] ?? '',
    'slug'  => $post['slug'] ?? 'p-' . date('Ymd') . '-' . substr(bin2hex(random_bytes(2)), 0, 3),
    'draft' => !empty($post['draft']),
    'pin'   => !empty($post['pin']),
    'publish' => ($post && !empty($post['pub_at'])) ? date('Y-m-d H:i', (int) $post['pub_at']) : '',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_ok()) {
        $err = '页面过期了，刷新一下再提交。';
    } else {
        $f['title'] = trim((string)($_POST['title'] ?? ''));
        $f['date']  = trim((string)($_POST['date'] ?? ''));
        // 控件给的是 2026-11-30T13:20，md 里存成 2026-11-30 13:20。
        // 时间正好是 00:00 就只存日期：老文章没动过时间，不该平白多出一截。
        $dt = str_replace('T', ' ', $f['date']);
        if (preg_match('/^\d{4}-\d{2}-\d{2} 00:00$/', $dt)) {
            $dt = substr($dt, 0, 10);
        }
        $f['date'] = trim($dt);
        $f['cat']   = (string)($_POST['cat'] ?? '教程');
        // 中文逗号、顿号、分号统一成英文逗号，免得站点按英文逗号切分时整串变成一个标签
        $f['tags']  = trim(preg_replace('/\s*[,，、;；]+\s*/u', ', ', trim((string)($_POST['tags'] ?? ''))) ?? '');
        $f['lead']  = trim((string)($_POST['lead'] ?? ''));
        $f['read']  = trim((string)($_POST['read'] ?? ''));
        $f['draft'] = !empty($_POST['draft']);
        $f['pin']   = !empty($_POST['pin']);
        $f['publish'] = trim((string)($_POST['publish'] ?? ''));
        $body_md    = (string)($_POST['body'] ?? '');

        $new_slug = trim((string)($_POST['slug'] ?? ''));
        if ($new_slug === '') {
            $new_slug = $slug;   // 编辑时留空就保持原地址
        }
        $f['slug'] = $new_slug;

        if ($f['title'] === '') {
            $err = '标题不能空。';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?$/', $f['date'])) {
            $err = '发布时间看得懂，写成 2026-11-28 13:20，或者只写日期。';
        } elseif (!isset(CATS[$f['cat']])) {
            $err = '分类要从教程 / 分享 / 记录里选。';
        } elseif ($f['publish'] !== '' && strtotime($f['publish']) === false) {
            $err = '定时发布的时间看不懂，写成 2026-12-01 09:00 这样，或者留空。';
        } elseif (!preg_match('/^[a-z0-9][a-z0-9-]{1,60}$/', $new_slug)) {
            $err = '网址名只能用英文小写、数字和短横线，比如 fix-css-grid。';
        } elseif ($new_slug !== $slug && is_file(CONTENT_DIR . '/' . $new_slug . '.md')) {
            $err = '这个网址名已经有人在用了，换一个。';
        } elseif (trim($body_md) === '') {
            $err = '正文还是空的。';
        } elseif (!is_dir(CONTENT_DIR) || !is_writable(CONTENT_DIR)) {
            $err = 'content/ 目录不可写，先把权限改成 755（或 775）。';
        } else {
            $meta = [
                'title' => $f['title'],
                'date'  => $f['date'],
                'updated' => (string)($post['updated'] ?? ''),
                'cat'   => $f['cat'],
                'tags'  => $f['tags'],
                'lead'  => $f['lead'],
                'read'  => $f['read'],
                'publish' => $f['publish'],
                'pin'   => $f['pin'] ? '1' : '',
                'draft' => $f['draft'] ? '1' : '',
            ];
            $build = fn(array $m): string => md_dump($m, rtrim($body_md) . "\n");
            $text  = $build($meta);

            // 只有内容真的改了才刷新「最后更新」。对比时把 updated 这一行剔掉，
            // 否则每次保存都会把自己算成一次修改，时间永远往前跑。
            $prev_file = CONTENT_DIR . '/' . $slug . '.md';
            $prev_raw  = (!$is_new && is_file($prev_file)) ? (string)@file_get_contents($prev_file) : '';
            if ($prev_raw !== '') {
                $strip = fn(string $s): string => (string)preg_replace('/^updated:.*\n/m', '', $s);
                if ($strip($text) !== $strip($prev_raw)) {
                    $meta['updated'] = date('Y-m-d');
                    $text = $build($meta);
                }
            }

            // 覆盖前给旧版本留一份历史，误改能一键找回来
            if ($prev_raw !== '' && $prev_raw !== $text) {
                rev_push($slug, $prev_raw);
            }

            $ok = @file_put_contents(CONTENT_DIR . '/' . $new_slug . '.md', $text, LOCK_EX) !== false;

            if (!$ok) {
                $err = '写文件失败，检查 content/ 的权限。';
            } else {
                // 正式保存成功，服务端草稿就没用了
                draft_clear($slug);
                if ($new_slug !== $slug) {
                    draft_clear($new_slug);
                }
                $renamed = !$is_new && $new_slug !== $slug;

                // 改了网址：先把封面搬过去，别让刚才传的图白费
                if ($renamed) {
                    $old_photo = cover_photo($slug);
                    if ($old_photo !== '' && cover_file($new_slug) === '') {
                        @rename(
                            SITE_ROOT . '/assets/covers/' . $old_photo,
                            SITE_ROOT . '/assets/covers/' . $new_slug . '.'
                                . strtolower((string)pathinfo($old_photo, PATHINFO_EXTENSION))
                        );
                    }
                    foreach (COVER_EXTS as $ext) {
                        @unlink(SITE_ROOT . '/assets/covers/' . $slug . '.' . $ext);
                    }
                    cover_drop_thumbs($slug);   // 旧缩略图留着也是死重量
                }

                // 没传过封面就自动抓一张；主机连不上外网会退回画一张 SVG
                $had_photo = cover_photo($new_slug) !== '';
                cover_ensure(['slug' => $new_slug, 'title' => $f['title'],
                              'date' => $f['date'], 'cat' => $f['cat']]);
                $cover_note = (!$had_photo && cover_photo($new_slug) !== '')
                    ? ' 顺手配了一张随机封面，不满意在上面「封面图」里换。'
                    : '';
                cover_srcset($new_slug);   // 新封面顺手把三档缩略图备好

                // 标题、分类、日期都可能改过，旧分享卡作废，下次访问文章页重画
                @unlink(SITE_ROOT . '/assets/og/' . $new_slug . '.png');

                // 这篇之前被「隐藏」过（文件删不掉时退而求其次），现在动手编辑它，
                // 意思就是要它回来：自动解除隐藏，省得存完发现站点上还是看不到。
                $hide_note = '';
                if (isset(posts_hidden()[$new_slug])) {
                    if (posts_hide($new_slug, false)) {
                        posts_flush();
                        $hide_note = ' 这篇原来是隐藏状态，已经恢复显示。';
                    } else {
                        $hide_note = ' 注意：这篇还在隐藏名单里，data/ 目录写不进去，取消不了。';
                    }
                }

                if ($renamed) {
                    // 新文件已经写好了，再删旧的，顺序反了会丢文章
                    @unlink(CONTENT_DIR . '/' . $slug . '.md');
                    rev_move($slug, $new_slug);
                    @unlink(SITE_ROOT . '/assets/og/' . $slug . '.png');
                    // 旧地址 301 到新地址；指向旧地址的更早记录也一起改过去
                    rd_set($slug, $new_slug);
                } elseif ($is_new) {
                    // 新文章用了一个以前被重定向掉的地址，那条重定向该撤了
                    rd_forget($new_slug);
                }

                // 现在就公开的才推：草稿、排期中的推了也是 404。
                // 默认不在保存时推（见 config 里的 PUSH_ON_SAVE）：连不上会白等十几秒。
                $at_pub = $f['publish'] !== '' ? strtotime($f['publish']) : false;

                // 保存时顺手做一次 SEO 自检：只提醒，不拦着发
                $seo_tips = [];
                if (mb_strlen($f['title']) > 30) {
                    $seo_tips[] = '标题超过 30 字';
                }
                if (mb_strlen($f['lead']) < 10) {
                    $seo_tips[] = '摘要太短或没填';
                }
                if (cover_photo($new_slug) === '') {
                    $seo_tips[] = '还没配真封面';
                }
                if (trim($f['tags']) === '') {
                    $seo_tips[] = '没填标签';
                }
                if (mb_strlen(preg_replace('/\s+/u', '', $body_md) ?? '') < 300) {
                    $seo_tips[] = '正文偏短';
                }
                $seo_note = $seo_tips ? ' SEO 提醒：' . implode('、', $seo_tips) . '。' : '';

                if (PUSH_ON_SAVE && !$f['draft'] && ($at_pub === false || $at_pub <= time())) {
                    require_once __DIR__ . '/../inc/indexnow.php';
                    indexnow_async([DOMAIN . '/posts/' . $new_slug . '.html']);
                }

                audit_log('save', ($is_new ? '新建' : '保存') . '《' . $f['title'] . '》 / ' . $new_slug
                    . ($renamed ? '（由 ' . $slug . ' 改名）' : ''));
                if ($renamed) {
                    adm_flash(['ok' => true, 'msg' => '已改名：旧地址 /posts/' . $slug
                        . '.html 会 301 跳到新地址，外链不会断。' . $cover_note . $hide_note . $seo_note]);
                } else {
                    $at = $at_pub;
                    if ($f['draft']) {
                        $msg = '已存成草稿。只有登录后能通过 /posts/' . $new_slug . '.html 预览。';
                    } elseif ($at !== false && $at > time()) {
                        $msg = '已排期。《' . $f['title'] . '》会在 '
                            . date('n 月 j 日 H:i', $at) . ' 自动出现在站点上，之前只有你能预览。';
                    } else {
                        $msg = '已发布。《' . $f['title'] . '》现在在站点上了。';
                    }
                    adm_flash(['ok' => true, 'msg' => $msg . $cover_note . $hide_note . $seo_note]);
                }
                adm_redirect('edit.php?slug=' . rawurlencode($new_slug));
            }
        }
    }
}

$select = '';
foreach (array_keys(CATS) as $c) {
    $select .= '<option value="' . e($c) . '"' . ($c === $f['cat'] ? ' selected' : '') . '>' . e($c) . '</option>';
}

// datetime-local 只吃 2026-11-30T13:20；只写了日期的老文章补成当天 00:00
$date_input = strlen($f['date']) > 10
    ? str_replace(' ', 'T', substr($f['date'], 0, 16))
    : $f['date'] . 'T00:00';

$preview = $is_new ? '' : '<a class="abtn abtn--ghost" href="../posts/' . rawurlencode($slug)
    . '.html" target="_blank" rel="noopener">预览</a>';

/* ---------------- 封面那一栏 ---------------- */
$cov_file  = cover_file($f['slug']);
$cov_src   = $cov_file !== '' ? '../' . cover_url($f['slug']) : '';
$cov_photo = cover_photo($f['slug']) !== '';

$cov_hint = $cov_photo
    ? '现在用的是这张图（1200×1200）。'
    : ($cov_src !== ''
        ? '现在是自动生成的占位图，换一张真图会好看很多。'
        : '还没有封面。保存时会自动抓一张随机图，也可以现在传。');

$cov_html = '<div class="afield acover" id="acover" data-slug="' . e($f['slug']) . '">
  <span>封面图 <em>1200×1200 方图；文章顶部只露中间一条，主体别贴着上下边</em></span>
  <div class="acover__in">
    <div class="acover__pic' . ($cov_src === '' ? ' is-empty' : '') . '" id="covpic">'
    . '<img id="covimg" src="' . e($cov_src) . '" alt="" width="1200" height="1200"'
    . ($cov_src === '' ? ' hidden' : '') . '>'
    . '<span class="acover__none" id="covnone"' . ($cov_src !== '' ? ' hidden' : '') . '>还没有封面</span>'
    . '</div>
    <div class="acover__side">
      <div class="acover__btns">
        <button type="button" class="abtn abtn--ghost" id="covup">上传图片</button>
        <button type="button" class="abtn abtn--ghost" id="covrand">换一张随机图</button>
        <button type="button" class="abtn abtn--ghost" id="covreset">用生成的封面</button>
      </div>
      <p class="acover__hint" id="covhint">' . e($cov_hint) . '</p>
      <input type="file" id="covfile" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
    </div>
  </div>
</div>';

$cov_js = <<<'HTML'
<script>
(function () {
  var box = document.getElementById('acover');
  if (!box) return;
  var img = document.getElementById('covimg');
  var none = document.getElementById('covnone');
  var pic = document.getElementById('covpic');
  var hint = document.getElementById('covhint');
  var file = document.getElementById('covfile');
  var csrfEl = document.querySelector('.aform input[name="csrf"]');
  var slugEl = document.querySelector('.aform input[name="slug"]');
  var catEl = document.querySelector('.aform select[name="cat"]');
  var busy = false;

  // 网址名可能刚改过，以输入框里现在的为准，别传到旧名字上
  function slug() {
    var v = slugEl ? slugEl.value.trim() : '';
    return v || box.getAttribute('data-slug');
  }

  function say(text, bad) {
    hint.textContent = text;
    hint.className = 'acover__hint' + (bad ? ' is-bad' : '');
  }

  function show(url) {
    img.src = url;
    img.hidden = false;
    none.hidden = true;
    pic.classList.remove('is-empty');
  }

  function post(act, extra) {
    var fd = new FormData();
    fd.append('csrf', csrfEl.value);
    fd.append('act', act);
    fd.append('slug', slug());
    if (extra) {
      Object.keys(extra).forEach(function (k) { fd.append(k, extra[k]); });
    }
    return fetch('cover.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  function run(act, extra, wait) {
    if (busy) return;
    busy = true;
    say(wait, false);
    post(act, extra).then(function (j) {
      busy = false;
      if (j.ok) { show(j.url); say(j.msg, false); }
      else { say(j.err || '没成功，再试一次。', true); }
    }).catch(function () {
      busy = false;
      say('请求没通，检查网络和登录状态。', true);
    });
  }

  document.getElementById('covup').addEventListener('click', function () { file.click(); });

  file.addEventListener('change', function () {
    var f = file.files && file.files[0];
    file.value = '';
    if (!f) return;
    if (f.size > 8 * 1024 * 1024) { say('这张超过 8 MB，压一下再传。', true); return; }
    run('upload', { file: f }, '正在裁成方图…');
  });

  document.getElementById('covrand').addEventListener('click', function () {
    run('random', null, '正在抓图，最多等几秒…');
  });

  document.getElementById('covreset').addEventListener('click', function () {
    if (!window.confirm('删掉现在这张，回到自动生成的占位图？')) return;
    run('reset', { cat: catEl ? catEl.value : '' }, '正在处理…');
  });

  // 拖一张图到这个方块上也能换封面
  pic.addEventListener('dragover', function (e) { e.preventDefault(); pic.classList.add('is-over'); });
  pic.addEventListener('dragleave', function () { pic.classList.remove('is-over'); });
  pic.addEventListener('drop', function (e) {
    e.preventDefault();
    pic.classList.remove('is-over');
    var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
    if (!f) return;
    if (f.size > 8 * 1024 * 1024) { say('这张超过 8 MB，压一下再传。', true); return; }
    run('upload', { file: f }, '正在裁成方图…');
  });
})();
</script>
HTML;

$seo_js = <<<'HTML'
<script>
(function () {
  var box = document.querySelector("[data-seo]");
  if (!box) return;
  var sum = box.querySelector("[data-seo-sum]");
  var form = document.querySelector(".aform");
  if (!form) return;
  var f = function (n) { return form.querySelector('[name="' + n + '"]'); };
  var title = f("title"), lead = f("lead"), tags = f("tags");
  var body = document.getElementById("mdbody");
  var pic = document.getElementById("covpic");
  var items = {};
  Array.prototype.forEach.call(box.querySelectorAll("[data-seo-item]"), function (li) {
    items[li.getAttribute("data-seo-item")] = li;
  });
  function set(k, ok) {
    var li = items[k];
    if (!li) return;
    li.classList.toggle("is-ok", ok);
    li.classList.toggle("is-warn", !ok);
    li.textContent = (ok ? "✓ " : "! ") + li.textContent.replace(/^[✓!] /, "");
  }
  function check() {
    var tv = (title && title.value || "").trim();
    var lv = (lead && lead.value || "").trim();
    var tg = (tags && tags.value || "").trim();
    var bv = (body ? body.value : "").replace(/\s+/g, "");
    var cov = pic && !pic.classList.contains("is-empty");
    set("title", tv.length > 0 && tv.length <= 30);
    set("lead", lv.length >= 10);
    set("cover", !!cov);
    set("tags", tg !== "");
    set("body", bv.length >= 300);
    var bad = Object.keys(items).filter(function (k) {
      return items[k].classList.contains("is-warn");
    }).length;
    if (sum) sum.textContent = bad === 0 ? "全部通过" : "还有 " + bad + " 项建议优化";
  }
  [title, lead, tags, body].forEach(function (el) {
    if (el) el.addEventListener("input", check);
  });
  if (pic && window.MutationObserver) {
    new MutationObserver(check).observe(pic, { attributes: true, attributeFilter: ["class"] });
  }
  check();
})();
</script>
HTML;

echo adm_top($is_new ? '写新的' : '编辑', $is_new ? 'new' : '')
    . '<div class="ahead">
    <div>
      <h1>' . ($is_new ? '写新的' : '编辑') . '</h1>
      <p>' . ($is_new
        ? '正文用 Markdown：<code>## 小标题</code>、<code>- 列表</code>、<code>| 表格 |</code>、<code>```</code> 代码块，站里显示的样式都一样。'
        : '改完保存，站点立刻更新。') . '</p>
    </div>
    <div class="ahead__act">' . $preview . '</div>
  </div>'
    . adm_flash_html()
    . ($err !== '' ? '<div class="flash flash--err">' . e($err) . '</div>' : '')
    . '<div class="flash flash--warn" id="asbar" hidden>
    <span id="astx">这里有一份没保存的内容</span>
    <button type="button" class="clink" id="asuse">恢复</button>
    <button type="button" class="clink" id="asdrop">丢掉</button>
  </div>'
    . '<form method="post" class="aform" action="edit.php' . ($is_new ? '' : '?slug=' . rawurlencode($slug)) . '">
  <input type="hidden" name="csrf" value="' . e(csrf_token()) . '">
  <input type="hidden" name="act" value="save">
  <input type="hidden" id="draftslug" value="' . e($is_new ? '' : $slug) . '">

  <details class="aseo" data-seo>
    <summary>发布前自检 <span data-seo-sum>待检查</span></summary>
    <ul class="aseo__list">
      <li data-seo-item="title">标题不超过 30 字，搜索结果里不会被截</li>
      <li data-seo-item="lead">填一句 10 字以上的摘要，列表和分享卡会用</li>
      <li data-seo-item="cover">有封面图（自动生成的占位图也算）</li>
      <li data-seo-item="tags">至少填一个标签，方便归类与搜索</li>
      <li data-seo-item="body">正文 300 字以上，内容更完整</li>
    </ul>
  </details>

  <label class="afield afield--big"><span>标题</span>
    <input type="text" name="title" maxlength="80" required value="' . e($f['title']) . '"
           placeholder="一句话说清这篇讲什么"></label>

  <div class="arow">
    <label class="afield"><span>发布时间</span>
      <input type="datetime-local" name="date" required step="60" value="' . e($date_input) . '"></label>
    <label class="afield"><span>分类</span>
      <select name="cat">' . $select . '</select></label>
    <label class="afield"><span>网址名 ' . ($is_new ? '（决定 /posts/xxx.html）' : '（改了旧地址会 301 跳过来）') . '</span>
      <input type="text" name="slug" value="' . e($f['slug']) . '"'
    . ' pattern="[a-z0-9][a-z0-9-]{1,60}" placeholder="fix-css-grid"></label>
  </div>

  <label class="afield"><span>标签（逗号分隔）</span>
    <input type="text" name="tags" value="' . e($f['tags']) . '" placeholder="装机, 系统, 笔记"></label>

  <label class="afield"><span>摘要（列表和分享卡上显示这一句）</span>
    <textarea name="lead" rows="2" maxlength="200" placeholder="一两句话，说清这篇解决什么问题">'
    . e($f['lead']) . '</textarea></label>

  ' . $cov_html . '

  <div class="arow">
    <label class="afield afield--sm"><span>阅读时长（分钟，留空自动算）</span>
      <input type="text" name="read" value="' . e($f['read']) . '" placeholder="自动"></label>
    <label class="afield"><span>定时发布（留空就是保存即公开）</span>
      <input type="text" name="publish" value="' . e($f['publish']) . '"
             placeholder="2026-12-01 09:00"></label>
  </div>

  <div class="acheckrow">
    <label class="acheck"><input type="checkbox" name="draft" value="1"'
    . ($f['draft'] ? ' checked' : '') . '><span>先存成草稿，不公开</span></label>
    <label class="acheck"><input type="checkbox" name="pin" value="1"'
    . ($f['pin'] ? ' checked' : '') . '><span>首页置顶（排到最前，会占 Hero 位置）</span></label>
  </div>

  <div class="afield afield--body" id="mdwrap" data-view="edit">
    <span>正文 <em id="wcount">0 字</em></span>
    <div class="mdbar" id="mdbar">
      <div class="mdbar__tools">
        <button type="button" class="mdt" data-md="bold" title="加粗 Ctrl+B"><b>B</b></button>
        <button type="button" class="mdt" data-md="italic" title="斜体 Ctrl+I"><i>I</i></button>
        <button type="button" class="mdt" data-md="strike" title="删除线"><s>S</s></button>
        <span class="mdbar__sep"></span>
        <button type="button" class="mdt" data-md="h2" title="二级标题（自动进目录）">H2</button>
        <button type="button" class="mdt" data-md="h3" title="三级标题（目录子项）">H3</button>
        <span class="mdbar__sep"></span>
        <button type="button" class="mdt" data-md="ul" title="无序列表">• 列表</button>
        <button type="button" class="mdt" data-md="ol" title="有序列表">1. 列表</button>
        <button type="button" class="mdt" data-md="task" title="任务清单">清单</button>
        <button type="button" class="mdt" data-md="quote" title="引用">引用</button>
        <button type="button" class="mdt" data-md="callout" title="彩色提示块 NOTE/TIP/WARNING">提示块</button>
        <button type="button" class="mdt" data-md="fold" title="折叠块 details">折叠</button>
        <span class="mdbar__sep"></span>
        <button type="button" class="mdt" data-md="code" title="行内代码">&lt;/&gt;</button>
        <button type="button" class="mdt" data-md="cb" title="代码块">代码块</button>
        <button type="button" class="mdt" data-md="link" title="链接 Ctrl+K">链接</button>
        <button type="button" class="mdt" data-md="img" title="图片">图片</button>
        <button type="button" class="mdt" data-md="table" title="表格">表格</button>
        <span class="mdbar__sep"></span>
        <button type="button" class="mdt" data-md="hr" title="分割线">分割线</button>
        <span class="mdbar__sep"></span>
        <div class="mdtpl">
          <button type="button" class="mdt" id="mdtplbtn" aria-expanded="false">模板 ▾</button>
          <div class="mdtpl__menu" id="mdtplmenu" hidden>
            <button type="button" data-tpl="tutorial">软件 / 工具教程<span>适用场景 + 步骤 + 配图 + 常见问题</span></button>
            <button type="button" data-tpl="setup">环境 / 部署搭建<span>准备清单 + 分步安装 + 验证 + 踩坑</span></button>
            <button type="button" data-tpl="record">装机 / 硬件记录<span>配置清单 + 装机过程 + 使用体验</span></button>
            <button type="button" data-tpl="review">工具推荐 / 评测<span>亮点 + 实测 + 优缺点 + 获取方式</span></button>
            <button type="button" data-tpl="fix">问题排查 / 踩坑<span>现象 + 排查 + 解决 + 预防</span></button>
            <button type="button" data-tpl="blank">通用长文 / 项目复盘<span>引言 + 分节 + 表格 + 结语</span></button>
          </div>
        </div>
      </div>
      <div class="mdbar__views" role="group" aria-label="视图">
        <button type="button" class="mdv is-on" data-view="edit" aria-pressed="true">编辑</button>
        <button type="button" class="mdv" data-view="split" aria-pressed="false">分栏</button>
        <button type="button" class="mdv" data-view="preview" aria-pressed="false">预览</button>
      </div>
    </div>

    <div class="mdpanes">
      <textarea id="mdbody" name="body" rows="22" required spellcheck="false"
                placeholder="## 第一节&#10;&#10;从这里开始写。">' . e($body_md) . '</textarea>
      <div class="mdprev" id="mdprev"></div>
    </div>
    <p class="mdpstat" id="mdpstat">切到「分栏」或「预览」可实时看到排版效果</p>

    <details class="mdcheat" open>
      <summary>常用 Markdown 指令 · 点「插入」直接写进正文</summary>
      <div class="mdcheat__grid">
        <div class="mdcheat__row"><code>## 小标题</code><span>二级标题，自动进目录</span><button type="button" data-md="h2">插入</button></div>
        <div class="mdcheat__row"><code>### 小节标题</code><span>三级标题，目录子项</span><button type="button" data-md="h3">插入</button></div>
        <div class="mdcheat__row"><code>**加粗文字**</code><span>加粗重点</span><button type="button" data-md="bold">插入</button></div>
        <div class="mdcheat__row"><code>*斜体文字*</code><span>斜体强调</span><button type="button" data-md="italic">插入</button></div>
        <div class="mdcheat__row"><code>~~已废弃内容~~</code><span>删除线，标注旧方法</span><button type="button" data-md="strike">插入</button></div>
        <div class="mdcheat__row"><code>- 列表项</code><span>无序列表</span><button type="button" data-md="ul">插入</button></div>
        <div class="mdcheat__row"><code>1. 列表项</code><span>有序列表，写步骤</span><button type="button" data-md="ol">插入</button></div>
        <div class="mdcheat__row"><code>- [ ] 待办项 / - [x] 已完成</code><span>任务清单，只读打勾</span><button type="button" data-md="task">插入</button></div>
        <div class="mdcheat__row"><code>&gt; 引用一句话</code><span>引用或提醒</span><button type="button" data-md="quote">插入</button></div>
        <div class="mdcheat__row"><code>&gt; [!NOTE] / [!TIP] / [!WARNING]</code><span>彩色提示块，强调注意事项</span><button type="button" data-md="callout">插入</button></div>
        <div class="mdcheat__row"><code>&lt;details&gt;&lt;summary&gt;标题&lt;/summary&gt;…</code><span>可折叠内容，长配置不占篇幅</span><button type="button" data-md="fold">插入</button></div>
        <div class="mdcheat__row"><code>`代码`</code><span>行内代码 / 命令</span><button type="button" data-md="code">插入</button></div>
        <div class="mdcheat__row"><code>```php ... ```</code><span>代码块，带复制按钮</span><button type="button" data-md="cb">插入</button></div>
        <div class="mdcheat__row"><code>[文字](网址)</code><span>链接</span><button type="button" data-md="link">插入</button></div>
        <div class="mdcheat__row"><code>![说明](图片路径)</code><span>插图，也可直接拖图或 Ctrl+V 粘贴</span><button type="button" data-md="img">插入</button></div>
        <div class="mdcheat__row"><code>| 列一 | 列二 |</code><span>表格</span><button type="button" data-md="table">插入</button></div>
        <div class="mdcheat__row"><code>---</code><span>分割线</span><button type="button" data-md="hr">插入</button></div>
      </div>
    </details>
  </div>

  <div class="aact">
    <button class="abtn abtn--go" type="submit">保存' . ($f['draft'] ? '草稿' : '并发布') . '</button>
    <button class="abtn abtn--ghost" type="button" id="upbtn">插入图片</button>
    <input type="file" id="upfile" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden>
    <a class="abtn abtn--ghost" href="index.php">回列表</a>
    <span class="aact__hint"><span id="uphint">图片可以直接拖进正文，或 Ctrl+V 粘贴截图</span><span id="dstat"></span> · Ctrl/⌘ + S 保存</span>
  </div>
</form>
<script>
(function () {
  var ta = document.querySelector(\'textarea[name="body"]\');
  var out = document.getElementById(\'wcount\');
  var form = document.querySelector(\'.aform\');
  var csrfEl = form.querySelector(\'input[name="csrf"]\');
  var hint = document.getElementById(\'uphint\');
  var btn = document.getElementById(\'upbtn\');
  var file = document.getElementById(\'upfile\');
  var busy = false;

  function count() {
    var n = ta.value.replace(/\\s/g, \'\').length;
    out.textContent = n + \' 字\';
  }

  // 插到光标处，前后补空行，免得 markdown 和上一段黏在一起
  function insert(text) {
    var a = ta.selectionStart, b = ta.selectionEnd, v = ta.value;
    var pre = (a > 0 && v.charAt(a - 1) !== \'\\n\') ? \'\\n\' : \'\';
    var add = pre + text + \'\\n\';
    ta.value = v.slice(0, a) + add + v.slice(b);
    var pos = a + add.length;
    ta.focus();
    ta.setSelectionRange(pos, pos);
    count();
    // 让实时预览和自动保存也跟着更新
    ta.dispatchEvent(new Event(\'input\', { bubbles: true }));
  }

  function one(f) {
    var fd = new FormData();
    fd.append(\'csrf\', csrfEl.value);
    fd.append(\'file\', f);
    return fetch(\'upload.php\', { method: \'POST\', body: fd, credentials: \'same-origin\' })
      .then(function (r) { return r.json(); });
  }

  function upload(list) {
    if (busy || !list || !list.length) return;
    busy = true;
    var i = 0;
    (function step() {
      if (i >= list.length) { busy = false; return; }
      var f = list[i++];
      hint.textContent = \'上传中 \' + (f.name || \'剪贴板图片\') + \' …\';
      one(f).then(function (j) {
        if (!j.ok) { hint.textContent = \'上传失败：\' + j.err; busy = false; return; }
        insert(j.md);
        hint.textContent = \'已插入 \' + j.w + \'×\' + j.h + \'，\' + j.kb + \' KB\';
        step();
      }).catch(function () {
        hint.textContent = \'上传失败了，检查网络和登录状态\';
        busy = false;
      });
    })();
  }

  btn.addEventListener(\'click\', function () { file.click(); });
  file.addEventListener(\'change\', function () { upload(file.files); file.value = \'\'; });

  ta.addEventListener(\'dragover\', function (e) { e.preventDefault(); });
  ta.addEventListener(\'drop\', function (e) {
    var fs = e.dataTransfer && e.dataTransfer.files;
    if (fs && fs.length) { e.preventDefault(); upload(fs); }
  });
  // Ctrl+V 直接贴截图
  ta.addEventListener(\'paste\', function (e) {
    var it = (e.clipboardData && e.clipboardData.items) || [];
    var imgs = [];
    for (var k = 0; k < it.length; k++) {
      if (it[k].type && it[k].type.indexOf(\'image/\') === 0) {
        var f = it[k].getAsFile();
        if (f) { imgs.push(f); }
      }
    }
    if (imgs.length) { e.preventDefault(); upload(imgs); }
  });

  ta.addEventListener(\'input\', count);
  count();
  document.addEventListener(\'keydown\', function (e) {
    if ((e.metaKey || e.ctrlKey) && e.key === \'s\') {
      e.preventDefault();
      // submit() 不会触发 submit 事件，这里手动收尾，免得跳转时弹"确定离开"
      dirty = false;
      saveLocal();
      form.submit();
    }
  });

  /* ---------------- 自动保存：本地即时 + 服务端定时，换设备也不丢稿 ---------------- */
  var fTitle = form.querySelector(\'input[name="title"]\');
  var fLead = form.querySelector(\'textarea[name="lead"]\');
  var fTags = form.querySelector(\'input[name="tags"]\');
  var fDate = form.querySelector(\'input[name="date"]\');
  var fCat = form.querySelector(\'select[name="cat"]\');
  var fRead = form.querySelector(\'input[name="read"]\');
  var fPublish = form.querySelector(\'input[name="publish"]\');
  var fDraft = form.querySelector(\'input[name="draft"]\');
  var fPin = form.querySelector(\'input[name="pin"]\');
  var dSlugEl = document.getElementById(\'draftslug\');
  var dStat = document.getElementById(\'dstat\');
  var bar = document.getElementById(\'asbar\');
  var barTx = document.getElementById(\'astx\');
  var KEY = \'xz-autosave:\' + (location.search.replace(/^\\?slug=/, \'\') || \'new\');
  var dirty = false;
  var timer = null;
  var srvTimer = null;
  var srvBusy = false;
  var last = null;

  function snap() {
    return {
      t: Date.now(),
      title: fTitle.value,
      lead: fLead.value,
      tags: fTags.value,
      body: ta.value
    };
  }

  function draftSlug() { return dSlugEl ? dSlugEl.value : \'\'; }

  function draftReq(act, extra) {
    var fd = new FormData();
    fd.append(\'csrf\', csrfEl.value);
    fd.append(\'act\', act);
    fd.append(\'slug\', draftSlug());
    if (extra) {
      Object.keys(extra).forEach(function (k) { fd.append(k, String(extra[k])); });
    }
    return fetch(\'draft.php\', { method: \'POST\', body: fd, credentials: \'same-origin\' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .catch(function () { return null; });
  }

  function saveLocal() {
    try { localStorage.setItem(KEY, JSON.stringify(snap())); } catch (e1) {}
  }

  function saveServer() {
    if (srvBusy) return;
    srvBusy = true;
    draftReq(\'save\', {
      title: fTitle.value, lead: fLead.value, tags: fTags.value,
      date: fDate.value, cat: fCat.value, read: fRead.value,
      publish: fPublish.value, draft: fDraft.checked ? 1 : 0, pin: fPin.checked ? 1 : 0,
      body: ta.value
    }).then(function (j) {
      srvBusy = false;
      if (j && j.ok && dStat) {
        var d = new Date();
        dStat.textContent = \' · 草稿已同步 \' + String(d.getHours()).padStart(2, \'0\')
          + \':\' + String(d.getMinutes()).padStart(2, \'0\');
      }
    });
  }

  function onEdit() {
    dirty = true;
    clearTimeout(timer);
    clearTimeout(srvTimer);
    timer = setTimeout(saveLocal, 1200);
    srvTimer = setTimeout(saveServer, 5000);
  }

  [fTitle, fLead, fTags, fDate, fCat, fRead, fPublish, fDraft, fPin, ta].forEach(function (el) {
    if (el) {
      el.addEventListener(\'input\', onEdit);
      el.addEventListener(\'change\', onEdit);
    }
  });

  // 页面加载时对比本地与服务端草稿，取较新的一份提示恢复
  var localSnap = null;
  try {
    var raw = localStorage.getItem(KEY);
    if (raw) {
      localSnap = JSON.parse(raw);
      var stale = !localSnap.t || (Date.now() - localSnap.t) > 86400000;
      var same = localSnap.body === ta.value && localSnap.title === fTitle.value;
      if (stale || same) {
        localStorage.removeItem(KEY);
        localSnap = null;
      }
    }
  } catch (e2) { localSnap = null; }

  function offerRestore(s, fromServer) {
    if (!s || (s.body === ta.value && s.title === fTitle.value)) return;
    last = s;
    var ts = fromServer ? (s.at * 1000) : s.t;
    var mins = Math.max(1, Math.round((Date.now() - ts) / 60000));
    barTx.textContent = \'有一份 \' + mins + \' 分钟前没保存的内容\'
      + (fromServer ? \'（服务器草稿，换设备也能找回）\' : \'\') + \'，要恢复吗？\';
    bar.hidden = false;
  }

  offerRestore(localSnap, false);
  draftReq(\'load\').then(function (j) {
    if (!j || !j.ok || !j.draft) return;
    var srv = j.draft;
    if (srv.body === ta.value && srv.title === fTitle.value) return;
    if (localSnap && localSnap.t >= srv.at * 1000) return;   // 本地更新，已经提示过了
    offerRestore(srv, true);
  });

  document.getElementById(\'asuse\').addEventListener(\'click\', function () {
    if (!last) return;
    fTitle.value = last.title || \'\';
    fLead.value = last.lead || \'\';
    fTags.value = last.tags || \'\';
    ta.value = last.body || \'\';
    if (last.date && fDate) fDate.value = last.date;
    if (last.cat && fCat) fCat.value = last.cat;
    if (last.read !== undefined && fRead) fRead.value = last.read;
    if (last.publish !== undefined && fPublish) fPublish.value = last.publish;
    if (fDraft) fDraft.checked = !!last.draft;
    if (fPin) fPin.checked = !!last.pin;
    count();
    bar.hidden = true;
    dirty = true;
    ta.focus();
    ta.dispatchEvent(new Event(\'input\', { bubbles: true }));
  });
  document.getElementById(\'asdrop\').addEventListener(\'click\', function () {
    try { localStorage.removeItem(KEY); } catch (e3) {}
    draftReq(\'clear\');
    bar.hidden = true;
    last = null;
  });

  // 提交时就别再弹离开提醒了；本地副本先留着，
  // 万一服务器那边校验没过（标题空了之类），回到页面还能捡回来
  form.addEventListener(\'submit\', function () {
    dirty = false;
    saveLocal();
  });

  window.addEventListener(\'beforeunload\', function (e) {
    if (!dirty) return;
    saveLocal();
    // 关标签页时把还没到 5 秒的那份补发到服务器
    if (navigator.sendBeacon) {
      try {
        var fd = new FormData();
        fd.append(\'csrf\', csrfEl.value);
        fd.append(\'act\', \'save\');
        fd.append(\'slug\', draftSlug());
        fd.append(\'title\', fTitle.value);
        fd.append(\'lead\', fLead.value);
        fd.append(\'tags\', fTags.value);
        fd.append(\'date\', fDate.value);
        fd.append(\'cat\', fCat.value);
        fd.append(\'read\', fRead.value);
        fd.append(\'publish\', fPublish.value);
        fd.append(\'draft\', fDraft.checked ? \'1\' : \'0\');
        fd.append(\'pin\', fPin.checked ? \'1\' : \'0\');
        fd.append(\'body\', ta.value);
        navigator.sendBeacon(\'draft.php\', fd);
      } catch (e4) {}
    }
    e.preventDefault();
    e.returnValue = \'\';
    return \'\';
  });
})();
</script>'
    . $cov_js
    . $seo_js
    . '<script src="md-editor.js?v=' . (is_file(__DIR__ . '/md-editor.js') ? substr(md5_file(__DIR__ . '/md-editor.js'), 0, 8) : '0') . '"></script>'
    . adm_bottom();

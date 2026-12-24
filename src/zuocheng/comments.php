<?php
/* 评论审核：列出待审 / 已发布 / 垃圾，通过、标垃圾、删除 */

declare(strict_types=1);

require_once __DIR__ . '/inc.php';

$DATA = SITE_ROOT . '/comments/data.json';

if (!auth_logged()) {
    adm_redirect('index.php');
}

$tab = (string) ($_GET['tab'] ?? ($_POST['tab'] ?? 'pend'));
if ($tab !== 'all' && !isset(CMT_STATES[$tab])) {
    $tab = 'pend';
}

$all = cmt_load($DATA);

/* ---------------------------------------------------------------- 动作 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $back = 'comments.php?tab=' . rawurlencode($tab);

    if (!csrf_ok()) {
        adm_flash(['ok' => false, 'msg' => '页面放太久了，重新点一次。']);
        adm_redirect($back);
    }

    $one   = (string) ($_POST['one'] ?? '');
    $bulk  = (string) ($_POST['bulk'] ?? '');
    $purge = (string) ($_POST['purge'] ?? '');
    $done  = 0;

    if ($one !== '') {
        // 按钮值是 "动作:id"，比如 pub:12 / del:12
        $parts = explode(':', $one, 2);
        $to = (string) ($parts[0] ?? '');
        $hit = cmt_find($all, (int) ($parts[1] ?? 0));
        if ($hit !== null) {
            [$slug, $i] = $hit;
            if ($to === 'del') {
                array_splice($all['items'][$slug], $i, 1);
                $done = 1;
            } elseif ($to === 'own' || $to === 'unown') {
                // 历史评论发的时候还没做作者识别，允许手工补标
                if ($to === 'own') {
                    $all['items'][$slug][$i]['au'] = 1;
                } else {
                    unset($all['items'][$slug][$i]['au']);
                }
                $done = 1;
            } elseif (isset(CMT_STATES[$to])) {
                $all['items'][$slug][$i]['st'] = $to;
                if ($to === 'pub') {
                    unset($all['items'][$slug][$i]['why']);   // 通过了就别再挂着拦截原因
                }
                $done = 1;
            }
        }
    } elseif ($bulk !== '') {
        $ids = is_array($_POST['ids'] ?? null) ? $_POST['ids'] : [];
        foreach ($ids as $raw) {
            $hit = cmt_find($all, (int) $raw);
            if ($hit === null) {
                continue;   // 找 id 要每次重新找：删掉一条之后下标会挪位
            }
            [$slug, $i] = $hit;
            if ($bulk === 'del') {
                array_splice($all['items'][$slug], $i, 1);
                $done++;
            } elseif (isset(CMT_STATES[$bulk])) {
                $all['items'][$slug][$i]['st'] = $bulk;
                if ($bulk === 'pub') {
                    unset($all['items'][$slug][$i]['why']);
                }
                $done++;
            }
        }
    } elseif ($purge !== '' && isset(CMT_STATES[$purge])) {
        foreach ($all['items'] as $slug => $list) {
            $keep = [];
            foreach ($list as $c) {
                if (cmt_state($c) === $purge) {
                    $done++;
                } else {
                    $keep[] = $c;
                }
            }
            if ($keep) {
                $all['items'][$slug] = array_values($keep);
            } else {
                unset($all['items'][$slug]);
            }
        }
    }

    if ($done > 0) {
        cmt_save($DATA, $all);
        audit_log('comment', '审核处理 ' . $done . ' 条评论');
        adm_flash(['ok' => true, 'msg' => '处理了 ' . $done . ' 条。']);
    } else {
        adm_flash(['ok' => false, 'msg' => '没有选中任何评论。']);
    }
    adm_redirect($back);
}

/* ---------------------------------------------------------------- 取数 */
$counts = cmt_counts($all);

$titles = ['guestbook' => '留言板'];
foreach (posts_index(true) as $p) {
    $titles[$p['slug']] = $p['title'];
}

$rows = [];
foreach ($all['items'] as $slug => $list) {
    foreach ($list as $c) {
        $st = cmt_state($c);
        if ($tab !== 'all' && $st !== $tab) {
            continue;
        }
        $rows[] = ['slug' => (string) $slug, 'c' => $c, 'st' => $st];
    }
}
usort($rows, static fn($a, $b) => ((int) $b['c']['t']) <=> ((int) $a['c']['t']));

/* ---------------------------------------------------------------- 渲染 */
$tabs = '';
foreach (['pend' => '待审', 'pub' => '已发布', 'spam' => '垃圾', 'all' => '全部'] as $k => $label) {
    $n = $k === 'all' ? array_sum($counts) : $counts[$k];
    $cls = $k === $tab ? ' class="is-on"' : '';
    $tabs .= '<a href="comments.php?tab=' . $k . '"' . $cls . '>' . $label
        . '<b>' . $n . '</b></a>';
}

$li = '';
foreach ($rows as $r) {
    $c  = $r['c'];
    $st = $r['st'];
    $id = (int) $c['id'];

    $art = isset($titles[$r['slug']])
        ? '<a href="' . ($r['slug'] === 'guestbook'
            ? '../guestbook.html'
            : '../posts/' . rawurlencode($r['slug']) . '.html')
          . '" target="_blank" rel="noopener">《' . e($titles[$r['slug']]) . '》</a>'
        : '<span class="cmtadm__gone">《' . e($r['slug']) . '》已删除</span>';

    $why = (string) ($c['why'] ?? '');

    // 设备和属地：后台比前台多两样 —— 带运营商的明细，以及完整 IP。
    // 老评论没有这些字段，自然就不显示，不用迁移数据。
    $rep = !empty($c['re']['n'])
        ? '<span class="cmtadm__rep" title="这条是对他人的回复">回复 @' . e((string) $c['re']['n'])
          . '（#' . (int)($c['re']['id'] ?? 0) . '）</span>'
        : '';

    $dev = '';
    if (!empty($c['ua'])) {
        $dev .= '<span class="cmtadm__src" title="提交时用的浏览器和系统">' . e((string) $c['ua']) . '</span>';
    }
    if (!empty($c['gd']) || !empty($c['gl'])) {
        $dev .= '<span class="cmtadm__src cmtadm__src--geo" title="按 IP 查出来的大致位置">'
            . e((string) (!empty($c['gd']) ? $c['gd'] : $c['gl'])) . '</span>';
    }
    if (!empty($c['ip'])) {
        $dev .= '<span class="cmtadm__ip" title="提交这条评论时的 IP">' . e((string) $c['ip']) . '</span>';
    }

    $acts = '';
    if ($st !== 'pub') {
        $acts .= '<button class="clink clink--ok" type="submit" name="one" value="pub:' . $id . '">通过</button>';
    }
    if ($st !== 'pend') {
        $acts .= '<button class="clink" type="submit" name="one" value="pend:' . $id . '">转待审</button>';
    }
    if ($st !== 'spam') {
        $acts .= '<button class="clink" type="submit" name="one" value="spam:' . $id . '">标垃圾</button>';
    }
    $acts .= !empty($c['au'])
        ? '<button class="clink" type="submit" name="one" value="unown:' . $id . '" title="改回普通读者">取消站主</button>'
        : '<button class="clink" type="submit" name="one" value="own:' . $id . '" title="用自己的头像显示这条">标为站主</button>';
    $acts .= '<button class="clink clink--del" type="submit" name="one" value="del:' . $id
        . '" onclick="return confirm(\'删掉就找不回来了，确定？\')">删除</button>';

    $li .= '<li class="cmtadm__i cmtadm__i--' . $st . '">'
        . '<input class="cmtadm__pick" type="checkbox" name="ids[]" value="' . $id . '" aria-label="选中这条">'
        . '<div class="cmtadm__main">'
        . '<p class="cmtadm__meta"><b>' . e((string) $c['n']) . '</b>'
        . (!empty($c['au']) ? '<span class="cmtadm__au" title="这条是站主自己发的">站主</span>' : '')
        . '<time datetime="' . date('c', (int) $c['t']) . '">' . date('Y-m-d H:i', (int) $c['t']) . '</time>'
        . $art
        . $rep
        . $dev
        . '<span class="pill pill--' . $st . '">' . CMT_STATES[$st] . '</span>'
        . '</p>'
        . '<p class="cmtadm__tx">' . e((string) $c['b']) . '</p>'
        . (($why !== '' && $st !== 'pub') ? '<p class="cmtadm__why">拦截原因：' . e($why) . '</p>' : '')
        . '<div class="cmtadm__acts">' . $acts . '</div>'
        . '</div></li>';
}

if ($li === '') {
    $li = '<li class="cmtadm__empty">' . ($tab === 'pend'
        ? '没有待审的评论。命中规则的会出现在这里。'
        : '这里还没有评论。') . '</li>';
}

$bulk = '';
if ($rows) {
    $bulk = '<div class="abulk">'
        . '<label class="abulk__all"><input type="checkbox" data-pick-all> 全选</label>'
        . '<button class="abtn abtn--ghost" type="submit" name="bulk" value="pub">批量通过</button>'
        . '<button class="abtn abtn--ghost" type="submit" name="bulk" value="spam">批量标垃圾</button>'
        . '<button class="abtn abtn--ghost" type="submit" name="bulk" value="del"'
        . ' onclick="return confirm(\'选中的会全部删除，确定？\')">批量删除</button>'
        . ($tab === 'spam' && $counts['spam'] > 0
            ? '<button class="abtn abtn--ghost" type="submit" name="purge" value="spam"'
              . ' onclick="return confirm(\'清空全部 ' . $counts['spam'] . ' 条垃圾？\')">清空垃圾</button>'
            : '')
        . '<span class="abulk__n">共 ' . count($rows) . ' 条</span>'
        . '</div>';
}

echo adm_top('评论', 'cmt');
?>
<?php echo adm_flash_html(); ?>
<div class="afeed">
  <span class="afeed__t">评论订阅<em>有新评论（含待审）会推到阅读器里，不用天天开后台看</em></span>
  <code class="afeed__u" data-feedurl><?php echo e(DOMAIN . '/comments/feed.xml?k=' . cmt_key()); ?></code>
  <button class="abtn abtn--ghost" type="button" data-feedcopy>复制地址</button>
</div>
<p class="anote">命中规则的评论读者那边看不到，只会出现在这里等你判断。「已发布」的可以随时退回待审或标垃圾。</p>
<nav class="atabs"><?php echo $tabs; ?></nav>
<form method="post" action="comments.php" class="cmtadm__form">
  <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">
  <input type="hidden" name="tab" value="<?php echo e($tab); ?>">
  <?php echo $bulk; ?>
  <ul class="cmtadm"><?php echo $li; ?></ul>
</form>
<script>
(function () {
  var box = document.querySelector("[data-pick-all]");
  if (box) {
    var all = document.querySelectorAll(".cmtadm__pick");
    box.addEventListener("change", function () {
      Array.prototype.forEach.call(all, function (el) { el.checked = box.checked; });
    });
  }

  /* 复制订阅地址：https 下用 Clipboard API，http 预览时退回 textarea */
  var cp = document.querySelector("[data-feedcopy]");
  var url = document.querySelector("[data-feedurl]");
  if (cp && url) {
    cp.addEventListener("click", function () {
      var t = url.textContent.trim();
      var done = function () {
        cp.textContent = "已复制";
        setTimeout(function () { cp.textContent = "复制地址"; }, 1600);
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(t).then(done, done);
      } else {
        var ta = document.createElement("textarea");
        ta.value = t;
        ta.style.cssText = "position:fixed;left:-9999px";
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand("copy"); } catch (e) {}
        ta.parentNode.removeChild(ta);
        done();
      }
    });
  }
})();
</script>
<?php
echo adm_bottom();

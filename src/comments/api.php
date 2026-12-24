<?php
/**
 * 小左爱装机 · 评论接口
 *
 *   GET  comments/api.php?slug=xxx     读取某篇文章的评论（只给已发布的）
 *   POST comments/api.php              JSON: {slug, name, body, hp}
 *
 * 数据落在同目录的 data.json，不需要数据库。
 * 只暴露两个字段：昵称和正文；HTML 由前端用 textContent 渲染，不信任任何输入。
 *
 * 审核规则在 inc/comments.php —— 那是唯一出处，后台改状态也用同一份。
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/comments.php';
require_once __DIR__ . '/../inc/geo.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

$DATA = __DIR__ . '/data.json';

function jexit(array $a, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
}

function bad(string $msg, int $code = 400): void
{
    jexit(['ok' => false, 'err' => $msg], $code);
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$all    = cmt_load($DATA);

/* ---------------------------------------------------------------- 读取 */
if ($method === 'GET') {
    $slug = isset($_GET['slug']) ? (string) $_GET['slug'] : '';
    if (!preg_match('/^[a-z0-9-]{1,64}$/', $slug)) {
        bad('slug 不合法');
    }
    // 待审和垃圾不出去，计数也只算能看的
    $list = [];
    foreach (isset($all['items'][$slug]) ? $all['items'][$slug] : [] as $c) {
        if (cmt_state($c) === 'pub') {
            // 出去的信息：昵称、正文、时间，加上浏览器和属地两个标签。
            // IP 本身只留在后台，前台拿不到。
            $one = ['id' => $c['id'], 'n' => $c['n'], 'b' => $c['b'], 't' => $c['t']];
            if (!empty($c['ua'])) {
                $one['ua'] = $c['ua'];
            }
            if (!empty($c['gl'])) {
                $one['gl'] = $c['gl'];
            }
            if (!empty($c['au'])) {
                $one['au'] = 1;   // 站主本人，前端换成真人头像
            }
            if (!empty($c['re']['n'])) {
                $one['re'] = ['id' => (int) $c['re']['id'], 'n' => (string) $c['re']['n']];
            }
            $list[] = $one;
        }
    }
    $total = count($list);
    // 传了 page/size 才分页，老调用不传仍返回全部，接口向后兼容
    $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 0;
    $size = isset($_GET['size']) ? min(50, max(1, (int) $_GET['size'])) : 0;
    $pages = $size > 0 ? max(1, (int) ceil($total / $size)) : 1;
    if ($size > 0) {
        $list = array_slice($list, ($page - 1) * $size, $size);
    }
    jexit([
        'ok' => true,
        'items' => $list,
        'total' => $total,
        'page' => $page > 0 ? $page : 1,
        'pages' => $pages,
        'has_more' => $size > 0 && $page < $pages,
    ]);
}

if ($method !== 'POST') {
    bad('不支持的方法', 405);
}

/* ---------------------------------------------------------------- 提交 */
$raw = file_get_contents('php://input');
$in  = json_decode((string) $raw, true);
if (!is_array($in)) {
    $in = $_POST;
}

$slug = cmt_txt(isset($in['slug']) ? $in['slug'] : '', 64);
if (!preg_match('/^[a-z0-9-]{1,64}$/', $slug)) {
    bad('文章地址不合法');
}

// 蜜罐：真人看不到这个框，填了就按成功返回，不写库
if (!empty($in['hp'])) {
    jexit(['ok' => true, 'id' => 0]);
}

$name = cmt_txt(isset($in['name']) ? $in['name'] : '', CMT_NAME_MAX);
$body = cmt_txt(isset($in['body']) ? $in['body'] : '', CMT_BODY_MAX);

if ($name === '') {
    bad('昵称不能为空');
}
if (cmt_slen($body) < 2) {
    bad('内容太短了，至少写两个字');
}

$ip  = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
$key = substr(hash('sha256', $ip . '|xiaozuo-comment'), 0, 16);
$now = time();

// 站主本人：浏览器里还留着后台登录态就认一下，用自己的头像、跳过审核。
// 只在已经带了 session cookie 时才开 session —— 普通读者不会因为评论多出一个 cookie。
// SameSite=Lax 也保证别的站点没法替他发出一个「作者评论」。
$is_author = false;
if (!empty($_COOKIE['xz_sid'])) {
    require_once __DIR__ . '/../inc/auth.php';
    $is_author = auth_logged();
}

// 作者自己连发两条不该被「发得有点快」拦住，其余人照旧
if (!$is_author && isset($all['last'][$key]) && $now - (int) $all['last'][$key] < CMT_GAP_SECONDS) {
    $wait = CMT_GAP_SECONDS - ($now - (int) $all['last'][$key]);
    bad('发得有点快，' . $wait . ' 秒后再试。', 429);
}

$list = isset($all['items'][$slug]) ? $all['items'][$slug] : [];
if (count($list) >= CMT_MAX_PER_SLUG) {
    bad('这篇的评论已经满了', 409);
}

// 全站总量：只防 data.json 无限膨胀，真到这一步说明要么很火，要么被刷了
$total_all = 0;
foreach ($all['items'] as $one) {
    $total_all += count($one);
}
if ($total_all >= CMT_MAX_TOTAL) {
    bad('评论总量已经到上限，先让站主清一清。', 507);
}

// 同一 IP 每天的发帖配额
$today = date('Y-m-d');
$rec = isset($all['day'][$key]) && is_array($all['day'][$key]) ? $all['day'][$key] : [];
if (($rec['d'] ?? '') !== $today) {
    $rec = ['d' => $today, 'n' => 0];
}
if ((int) ($rec['n'] ?? 0) >= CMT_MAX_PER_DAY) {
    bad('今天发的有点多了，明天再来吧。', 429);
}

// 同一内容重复提交（连点两下）直接忽略
foreach (array_slice($list, -3) as $c) {
    if ($c['b'] === $body && $c['n'] === $name) {
        jexit(['ok' => true, 'id' => $c['id'], 'dup' => true]);
    }
}

// 引用式回复：只认这篇里的评论 id，昵称也从原始记录里取，不信前端传的。
// 找得到就记下来，找不到就当普通评论 —— 不报错，免得脚本一试探就知道规则。
$re = null;
if (isset($in['re']) && is_array($in['re'])) {
    $rid = (int) ($in['re']['id'] ?? 0);
    foreach ($list as $c) {
        if ((int) $c['id'] === $rid) {
            $re = ['id' => $rid, 'n' => (string) $c['n']];
            break;
        }
    }
}

$id = (int) $all['next'];
$v  = $is_author ? ['st' => 'pub', 'why' => ''] : cmt_verdict($name, $body, $all, $key, $now);

// 浏览器和属地：纯展示用，不参与任何判定。
// 属地要联网查，查不到就算了（cmt_geo 内部有缓存和熔断，不会拖住提交）。
$ua  = cmt_ua((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
$geo = cmt_geo($ip, $all);

$item = [
    'id' => $id,
    'n'  => $name,
    'b'  => $body,
    't'  => $now,
    'st' => $v['st'],
];
if ($is_author) {
    $item['au'] = 1;
}
if ($re !== null) {
    $item['re'] = $re;
}
if ($ua !== '') {
    $item['ua'] = $ua;
}
if (!empty($geo)) {
    $item['gl'] = $geo['gl'];   // 前台显示这个
    $item['gd'] = $geo['gd'];   // 后台看明细
    $item['ip'] = $ip;          // 完整地址，只在后台
}
if ($v['why'] !== '') {
    $item['why'] = $v['why'];   // 后台能看到为什么被拦下
}

$all['next'] = $id + 1;
$all['items'][$slug][] = $item;
$all['last'][$key] = $now;
$all['day'][$key] = ['d' => $today, 'n' => (int) ($rec['n'] ?? 0) + 1];

if ($v['st'] === 'spam') {
    cmt_hit($all, $key, $now);
}

// 只保留最近 200 个 IP 的时间戳，别让 last 无限长大
if (count($all['last']) > 200) {
    arsort($all['last']);
    $all['last'] = array_slice($all['last'], 0, 200, true);
}
// 每日配额表同理，留 300 个就够
if (count($all['day']) > 300) {
    $all['day'] = array_slice($all['day'], -300, null, true);
}

if (!cmt_save($DATA, $all)) {
    bad('保存失败，检查 comments 目录是否可写', 500);
}

// 待审和垃圾统一回一句「已收到」：机器人拿不到任何反馈，
// 也就不会知道该换哪个词再来一次。
if ($v['st'] !== 'pub') {
    jexit(['ok' => true, 'pending' => true]);
}
jexit(['ok' => true, 'item' => $item]);

<?php
/**
 * 评论：读写 + 审核判定
 *
 * 规则的唯一出处。comments/api.php 提交时用它判定，zuocheng/comments.php
 * 改状态时也用它读写。放在 inc/ 下 —— .htaccess 里 inc/ 是 [F]，外面拿不到。
 *
 * 三种状态：
 *   pub   已发布，读者可见
 *   pend  待审，读者不可见，后台等你判断
 *   spam  垃圾，读者不可见，后台批量清理用
 */

declare(strict_types=1);

const CMT_MAX_PER_SLUG = 300;    // 单篇最多保留多少条
const CMT_MAX_TOTAL    = 3000;   // 全站上限，防 data.json 无限长大
const CMT_MAX_PER_DAY  = 60;     // 同一 IP 一天最多发多少条
const CMT_NAME_MAX     = 24;
const CMT_BODY_MAX     = 800;
const CMT_GAP_SECONDS  = 20;     // 同一 IP 两次发表的间隔
const CMT_HIT_LIMIT    = 3;      // 同一 IP 攒够几条垃圾就拉黑
const CMT_BAN_SECONDS  = 86400;  // 拉黑多久（秒）

const CMT_STATES = ['pub' => '已发布', 'pend' => '待审', 'spam' => '垃圾'];

/** 空数据结构。老文件可能缺字段，一律从这里补齐 */
function cmt_empty(): array
{
    return ['next' => 1, 'items' => [], 'last' => [], 'day' => [], 'bad' => []];
}

function cmt_load(string $f): array
{
    if (!is_file($f)) {
        return cmt_empty();
    }
    $j = json_decode((string) @file_get_contents($f), true);
    if (!is_array($j)) {
        return cmt_empty();
    }
    return [
        'next'  => isset($j['next']) ? (int) $j['next'] : 1,
        'items' => isset($j['items']) && is_array($j['items']) ? $j['items'] : [],
        'last'  => isset($j['last']) && is_array($j['last']) ? $j['last'] : [],
        'day'   => isset($j['day']) && is_array($j['day']) ? $j['day'] : [],
        'bad'   => isset($j['bad']) && is_array($j['bad']) ? $j['bad'] : [],
        // 归属地缓存和熔断状态：之前漏读这两个字段，导致每次提交都重新联网查 IP
        'geo'   => isset($j['geo']) && is_array($j['geo']) ? $j['geo'] : [],
        'geo_fail' => $j['geo_fail'] ?? null,
    ];
}

function cmt_save(string $f, array $all): bool
{
    $json = json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }
    // 先写临时文件再改名，避免并发写坏 data.json
    $tmp = $f . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $f)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/** 收敛输入：去掉控制字符、合并空白、按字符数截断 */
function cmt_txt($v, int $max): string
{
    $s = (string) $v;
    $s = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    $s = (string) preg_replace('/\s+/u', ' ', $s);
    $s = trim($s);
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}

function cmt_slen(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

/** 取状态，老数据没有 st 一律当已发布 —— 不用改文件也不会崩 */
function cmt_state(array $c): string
{
    $s = isset($c['st']) ? (string) $c['st'] : 'pub';
    return isset(CMT_STATES[$s]) ? $s : 'pub';
}

/**
 * 归一化，用于子串匹配。
 * 去掉空白和常见分隔符，垃圾话常把词拆成「微 信」「赌·博」来绕检测；
 * 英文统一小写。所以 cmt_words() 里的词也要写成归一化之后的形态。
 */
function cmt_norm(string $s): string
{
    $s = (string) preg_replace(
        '/[\s\x{00A0}\x{00B7}\x{2022}\x{2027}\x{30FB}\x{FF65}\x{3000}.,*\-_|、。，！!？?~～+]+/u',
        '',
        $s
    );
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

/**
 * 垃圾词库。写在这里是为了改起来直观，不用碰别的文件。
 * 注意：这里的词必须是「归一化后」的形态 —— 不带空格、不带标点、英文小写，
 * 因为匹配前正文也按同样规则压过了。
 */
function cmt_words(): array
{
    return [
        // 赌博博彩
        '博彩', '菠菜', '赌场', '赌博', '賭博', '六合彩', '时时彩', '百家乐', '老虎机',
        '真人荷官', '棋牌室', '彩票代', '下注', '赌球', '赌钱',
        // 金融黑产
        '无抵押贷款', '贷款秒批', '套现', '征信修复', '代开发票', '发票代开', '洗钱', '跑分',
        'pos机', '信用卡套',
        // 引流拉人
        '加微信', '加我微信', '加vx', '微信号', '扫码加', '扫码进群', '进群领', '私聊我',
        'qq群', '扣扣群', '免费领', '领取福利',
        // 色情招嫖
        '约炮', '一夜情', '裸聊', '上门服务', '楼凤', '成人片', '色情',
        // 黑产服务
        '办证', '代考', '私服', '外挂', '破解版', '刷单', '兼职日结', '代刷', '接单平台',
        // 英文 SEO（去空格后的小写形态）
        'casino', 'viagra', 'cialis', 'porn', 'escort', 'replicawatch', 'paydayloan',
        'betting', 'gambling', 'seo服务', '外链代发',
    ];
}

/**
 * 判定一条评论。
 *
 * @return array{st:string, why:string}
 */
function cmt_verdict(string $name, string $body, array $all, string $key, int $now): array
{
    $n = cmt_norm($name);

    // 冒名顶替：读者看到「小左」会以为是站主
    if (in_array($n, ['小左', '站长', '管理员', '博主', 'admin', 'administrator'], true)) {
        return ['st' => 'pend', 'why' => '昵称冒充站主'];
    }

    // 昵称里塞网址
    if (preg_match('#https?://|www\.|\.(com|cn|net|org|top|xyz|cc|vip)(/|$)#i', $name)) {
        return ['st' => 'pend', 'why' => '昵称里带链接'];
    }

    // 惯犯：这个 IP 近期攒够垃圾条数，之后一律先压着
    if (isset($all['bad'][$key]['u']) && (int) $all['bad'][$key]['u'] > $now) {
        return ['st' => 'pend', 'why' => '该 IP 近期多次发垃圾'];
    }

    $b = cmt_norm($body);
    foreach (cmt_words() as $w) {
        if ($w !== '' && mb_strpos($b, $w) !== false) {
            return ['st' => 'spam', 'why' => '命中词库「' . $w . '」'];
        }
    }

    // 链接数量：一条正常评论很少放两个以上链接
    preg_match_all('#https?://|www\.#iu', $body, $m);
    $links = count($m[0]);
    if ($links >= 2) {
        return ['st' => 'pend', 'why' => '一条里放了 ' . $links . ' 个链接'];
    }
    if ($links === 1) {
        $promo = ['优惠', '折扣', '促销', '代理', '招商', '免费领取', '下单', '咨询', '客服',
                  '加微', '包邮', '低价', '正品', '代购', '批发'];
        foreach ($promo as $w) {
            if (mb_strpos($b, cmt_norm($w)) !== false) {
                return ['st' => 'pend', 'why' => '带链接且含推广词「' . $w . '」'];
            }
        }
    }

    return ['st' => 'pub', 'why' => ''];
}

/** 记一笔垃圾命中；攒够 CMT_HIT_LIMIT 条就把这个 IP 拉黑一段时间 */
function cmt_hit(array &$all, string $key, int $now): void
{
    $r = isset($all['bad'][$key]) && is_array($all['bad'][$key]) ? $all['bad'][$key] : [];
    $r['n'] = (int) ($r['n'] ?? 0) + 1;
    $r['u'] = (int) ($r['u'] ?? 0);
    if ($r['n'] >= CMT_HIT_LIMIT) {
        $r['u'] = $now + CMT_BAN_SECONDS;
    }
    $all['bad'][$key] = $r;

    // 只留最近 200 个，别让 bad 无限长大
    if (count($all['bad']) > 200) {
        uasort($all['bad'], static fn($a, $b) => ((int) ($b['u'] ?? 0)) <=> ((int) ($a['u'] ?? 0)));
        $all['bad'] = array_slice($all['bad'], 0, 200, true);
    }
}

/**
 * 评论 RSS 的密钥。站长用阅读器订阅 /comments/feed.xml?k=这串，
 * 有新评论（含待审）就会推过来，不用天天开后台。
 * 存在 data/ 下，那个目录外面访问不到；泄露了删掉这个文件就会换一把新的。
 */
function cmt_key(): string
{
    $f = DATA_DIR . '/cmt-key.txt';
    $k = is_file($f) ? trim((string) @file_get_contents($f)) : '';
    if (preg_match('/^[a-f0-9]{32}$/', $k) === 1) {
        return $k;
    }
    $k = bin2hex(random_bytes(16));
    @file_put_contents($f, $k, LOCK_EX);
    return $k;
}

/** 各状态计数 */
function cmt_counts(array $all): array
{
    $n = ['pub' => 0, 'pend' => 0, 'spam' => 0];
    foreach ($all['items'] as $one) {
        foreach ($one as $c) {
            $n[cmt_state($c)]++;
        }
    }
    return $n;
}

/** 按 id 找到评论，返回 [slug, 下标, 评论] */
function cmt_find(array $all, int $id): ?array
{
    foreach ($all['items'] as $slug => $list) {
        foreach ($list as $i => $c) {
            if ((int) ($c['id'] ?? 0) === $id) {
                return [(string) $slug, (int) $i, $c];
            }
        }
    }
    return null;
}

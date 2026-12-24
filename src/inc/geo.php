<?php
/**
 * 评论来源信息：浏览器型号 + 大概的地理位置。
 *
 * 两件事，都尽量少花钱：
 *   1. cmt_ua()  解析 User-Agent，纯字符串处理，不联网。
 *   2. cmt_geo() 拿 IP 查属地。要联网，所以带缓存和熔断 ——
 *      免费主机出网不一定通，查不到就安静地不显示，绝不让评论提交卡住。
 *
 * 归属地只用来在标签上写个城市名，不做行为分析，也不往任何第三方上报整条记录：
 * 请求里只有 IP 本身，没有昵称、正文、Cookie。
 */

declare(strict_types=1);

require_once __DIR__ . '/http.php';

/** 是不是内网 / 保留地址（这类查不出城市，也没什么好查的） */
function cmt_private_ip(string $ip): bool
{
    if ($ip === '' || $ip === '::1') {
        return true;
    }
    // NO_PRIV_RANGE + NO_RES_RANGE：不符合「私网或保留」才算公网地址
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
}

/**
 * 把 User-Agent 压成「Chrome · Windows」这样一句。
 *
 * 故意不带版本号：Chrome 的 UA 早被冻结在 120 了，写出来是错的；
 * 而标签总共就十几像素高的位置，版本号也挤不下。
 *
 * @return string 空串表示判断不出来（UA 被隐私插件抹掉、或者对端根本没给）
 */
function cmt_ua(string $ua): string
{
    $ua = trim($ua);
    if ($ua === '' || strlen($ua) > 1024) {
        return '';
    }

    // 顺序有讲究：壳套壳的（微信里开 Chrome 内核）必须先判，
    // 否则一律落进 Chrome 分支，读者看到的就是「Chrome」而不是「微信」。
    $b = '';
    if (stripos($ua, 'MicroMessenger') !== false) {
        $b = '微信';
    } elseif (stripos($ua, 'AlipayClient') !== false) {
        $b = '支付宝';
    } elseif (stripos($ua, 'Weibo') !== false) {
        $b = '微博';
    } elseif (stripos($ua, 'aweme') !== false || stripos($ua, 'ByteLocale') !== false) {
        $b = '抖音';
    } elseif (stripos($ua, 'MQQBrowser') !== false) {
        $b = 'QQ 浏览器';
    } elseif (stripos($ua, 'QQ/') !== false) {
        $b = 'QQ';
    } elseif (stripos($ua, 'UCBrowser') !== false || stripos($ua, 'UCWEB') !== false) {
        $b = 'UC';
    } elseif (stripos($ua, 'Quark') !== false) {
        $b = '夸克';
    } elseif (stripos($ua, 'QihooBrowser') !== false || stripos($ua, '360SE') !== false || stripos($ua, '360EE') !== false) {
        $b = '360';
    } elseif (stripos($ua, 'Edg/') !== false || stripos($ua, 'EdgA/') !== false || stripos($ua, 'EdgiOS') !== false) {
        $b = 'Edge';
    } elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'OPiOS') !== false) {
        $b = 'Opera';
    } elseif (stripos($ua, 'Firefox/') !== false || stripos($ua, 'FxiOS') !== false) {
        $b = 'Firefox';
    } elseif (stripos($ua, 'CriOS') !== false || stripos($ua, 'Chrome/') !== false) {
        $b = 'Chrome';
    } elseif (stripos($ua, 'Safari/') !== false) {
        // 只认带 Version/ 的真 Safari，否则又是 Chrome 内核来蹭
        $b = stripos($ua, 'Version/') !== false ? 'Safari' : '';
    } elseif (stripos($ua, 'MSIE') !== false || stripos($ua, 'Trident/') !== false) {
        $b = 'IE';
    }

    // 没浏览器味的，看看是不是脚本/爬虫；这类往往是刷评论的
    $bot = false;
    foreach (['HeadlessChrome', 'curl/', 'python-requests', 'python-urllib', 'Go-http-client',
                 'okhttp', 'wget/', 'bot', 'spider', 'crawler', 'scrapy', 'axios', 'node-fetch'] as $k) {
        if (stripos($ua, $k) !== false) {
            $bot = true;
            break;
        }
    }
    if ($bot) {
        return '非浏览器';
    }
    if ($b === '') {
        return '';
    }

    // 系统：iOS / Android 要排在 macOS、Linux 前面，它们的 UA 里都带着别人的名字
    $os = '';
    if (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false || stripos($ua, 'iPod') !== false) {
        $os = 'iOS';
    } elseif (stripos($ua, 'Android') !== false) {
        $os = 'Android';
    } elseif (stripos($ua, 'Windows') !== false) {
        $os = 'Windows';
    } elseif (stripos($ua, 'CrOS') !== false) {
        $os = 'ChromeOS';
    } elseif (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) {
        $os = 'macOS';
    } elseif (stripos($ua, 'Linux') !== false) {
        $os = 'Linux';
    }

    return $os === '' ? $b : $b . ' · ' . $os;
}

/**
 * 取一个 URL，超时就放弃。返回空串表示没拿到。
 * 强制校验证书（CA 包由 net_ca_file() 探测）；只取公开 JSON，不传任何用户数据。
 */
function geo_http(string $url, float $sec): string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array_merge([
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_TIMEOUT_MS        => (int) ($sec * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => 800,
            CURLOPT_FOLLOWLOCATION    => true,
            CURLOPT_MAXREDIRS         => 2,
            CURLOPT_USERAGENT         => 'xiaozuo-blog/1.0',
        ], net_curl_ssl()));
        $r = curl_exec($ch);
        curl_close($ch);
        return is_string($r) ? $r : '';
    }
    if (!ini_get('allow_url_fopen')) {
        return '';
    }
    $ctx = stream_context_create([
        'http' => ['timeout' => $sec, 'user_agent' => 'xiaozuo-blog/1.0'],
        'ssl'  => net_stream_ssl(),
    ]);
    $r = @file_get_contents($url, false, $ctx);
    return is_string($r) ? $r : '';
}

/**
 * 查一次 IP 属地。查不到返回 null（和「查到了但没城市」区分开）。
 *
 * @return array{city:string,region:string,country:string,isp:string}|null
 */
function geo_lookup(string $ip): ?array
{
    $q = rawurlencode($ip);

    // 主源：ip-api.com，免费、支持中文、只走 http（免费版没有 https）
    $r = geo_http('http://ip-api.com/json/' . $q . '?lang=zh-CN&fields=status,country,regionName,city,isp', 1.0);
    if ($r !== '') {
        $j = json_decode($r, true);
        if (is_array($j) && (string) ($j['status'] ?? '') === 'success') {
            return [
                'city'    => (string) ($j['city'] ?? ''),
                'region'  => (string) ($j['regionName'] ?? ''),
                'country' => (string) ($j['country'] ?? ''),
                'isp'     => (string) ($j['isp'] ?? ''),
            ];
        }
    }

    // 备源：ipwho.is，https，字段位置不一样
    $r = geo_http('https://ipwho.is/' . $q . '?lang=zh-CN', 1.2);
    if ($r !== '') {
        $j = json_decode($r, true);
        if (is_array($j) && ($j['success'] ?? false) === true) {
            return [
                'city'    => (string) ($j['city'] ?? ''),
                'region'  => (string) ($j['region'] ?? ''),
                'country' => (string) ($j['country'] ?? ''),
                'isp'     => (string) ($j['connection']['isp'] ?? ''),
            ];
        }
    }

    return null;
}

/**
 * 地名收拾干净：去掉「市」「省」这种后缀，标签上不需要。
 * 长度放到 18，是为了容得下「South Brisbane」这种英文城市名 ——
 * ip-api 只翻国家名，境外城市仍是原文。
 */
function geo_clean(string $s): string
{
    $s = trim($s);
    if ($s === '') {
        return '';
    }
    $s = (string) preg_replace('/(特别行政区|维吾尔自治区|壮族自治区|回族自治区|自治区|省|市)$/u', '', $s);
    return cmt_txt($s, 18);
}

/**
 * 运营商说成中文。站主看「联通」比看「China Unicom Shanghai」快得多。
 * 认不出来的原样返回（截短），总比瞎猜强。
 */
function geo_isp(string $isp): string
{
    $s = trim($isp);
    if ($s === '') {
        return '';
    }
    $rules = [
        'unicom'          => '联通',
        'telecom'         => '电信',
        'chinanet'        => '电信',
        'cernet'          => '教育网',
        'education'       => '教育网',
        'mobile'          => '移动',
        'cmnet'           => '移动',
        'cloudflare'      => 'Cloudflare',
        'google'          => 'Google',
        'amazon'          => 'AWS',
        'microsoft'       => 'Azure',
        'alibaba'         => '阿里云',
        'aliyun'          => '阿里云',
        'tencent'         => '腾讯云',
        'huawei'          => '华为云',
        'digitalocean'    => 'DigitalOcean',
        'linode'          => 'Linode',
        'vultr'           => 'Vultr',
    ];
    foreach ($rules as $needle => $name) {
        if (stripos($s, $needle) !== false) {
            return $name;
        }
    }
    // 认不出来的英文名，截断时尽量在空格处断开，别把词切一半
    if (strlen($s) > 22) {
        $cut = substr($s, 0, 22);
        $sp  = strrpos($cut, ' ');
        $s   = $sp !== false && $sp > 10 ? substr($cut, 0, $sp) : $cut;
    }
    return rtrim($s, " ,.");
}

/**
 * 拿 IP 换一句「北京 · 联通」。
 *
 * 缓存和熔断都记在评论自己的 data.json 里（$all），省一次文件 IO：
 *   $all['geo'][ip]  = ['l' => 短标签, 'f' => 明细, 't' => 时间]
 *   $all['geo_fail'] = 上次联网失败的时间戳
 *
 * @param array $all 评论数据，按引用传，缓存直接写回去
 * @return array{gl:string,gd:string} 查不到时返回空数组，调用方当没有这个字段处理
 */
function cmt_geo(string $ip, array &$all): array
{
    $ip = trim($ip);
    if ($ip === '') {
        return [];
    }
    if (cmt_private_ip($ip)) {
        return ['gl' => '本地', 'gd' => '内网或本机'];
    }

    // 命中缓存：同一个 IP 第二次来不再联网。
    // v < 2 是「按城市显示」的旧结果，国内那批城市名是错的，丢掉重查。
    if (isset($all['geo'][$ip]) && is_array($all['geo'][$ip])) {
        $g = $all['geo'][$ip];
        if (isset($g['l']) && $g['l'] !== '' && (int) ($g['v'] ?? 1) >= 2) {
            return ['gl' => (string) $g['l'], 'gd' => (string) ($g['f'] ?? '')];
        }
    }

    // 熔断：连不上就指数退避（30 分钟起、翻倍、封顶 2 小时），别每条评论都白等
    $now = time();
    $ff  = null;
    if (isset($all['geo_fail'])) {
        $ff = is_array($all['geo_fail'])
            ? $all['geo_fail']
            : ['t' => (int) $all['geo_fail'], 'n' => 1];
    }
    if ($ff !== null) {
        $cool = min(7200, 1800 * max(1, (int) ($ff['n'] ?? 1)));
        if ($now - (int) ($ff['t'] ?? 0) < $cool) {
            return [];
        }
    }

    $g = geo_lookup($ip);
    if ($g === null) {
        $all['geo_fail'] = ['t' => $now, 'n' => min(4, max(1, (int) ($ff['n'] ?? 0)) + 1)];
        return [];
    }

    $city = geo_clean($g['city']);
    $reg  = geo_clean($g['region']);
    $ctry = geo_clean($g['country']);
    $isp  = geo_isp($g['isp']);

    /*
     * 国内只信到省，不进城市。
     *
     * 实测 ip-api 免费库对河北是这么分的：联通整片给「承德」，电信整片给「石家庄」，
     * 邢台、保定、衡水统统查不出来。城市名看着具体，其实是运营商大区的代表城市，
     * 比写「河北」更容易误导 —— 人坐在邢台，标签写保定，第一反应是「谁在冒充我」。
     * 省级在国内库里基本不出错，所以国内退一级用省。
     *
     * 境外相反：城市的粒度通常是对的（ip-api 只翻国家名，城市名仍是原文），照旧用城市。
     * 直辖市（北京/上海）的 city 和 region 是同一个词，两种写法结果一样，不用特殊处理。
     */
    $is_cn = ($g['country'] === '中国' || $g['country'] === 'China');
    if ($is_cn) {
        $short = $reg !== '' ? $reg : ($city !== '' ? $city : $ctry);
    } else {
        $short = $city !== '' ? $city : ($reg !== '' ? $reg : $ctry);
    }
    if ($short === '') {
        return [];   // 查到了但什么都没给，等同于查不到，不要写空缓存
    }

    // 明细：城市 · 运营商；没有运营商就给国家
    $full = $short;
    if ($isp !== '') {
        $full .= ' · ' . $isp;
    } elseif ($ctry !== '' && $ctry !== $short) {
        $full .= ' · ' . $ctry;
    }

    // v=2：国内按省显示的版本。将来再改判定口径就 +1，让旧缓存自动失效。
    $all['geo'][$ip] = ['l' => $short, 'f' => $full, 't' => $now, 'v' => 2];

    // 缓存表别无限长，留最近 300 个地址就够
    if (count($all['geo']) > 300) {
        $geo = $all['geo'];
        uasort($geo, static function ($a, $b) {
            return ((int) ($a['t'] ?? 0)) <=> ((int) ($b['t'] ?? 0));
        });
        $all['geo'] = array_slice($geo, -300, null, true);
    }
    unset($all['geo_fail']);

    return ['gl' => $short, 'gd' => $full];
}

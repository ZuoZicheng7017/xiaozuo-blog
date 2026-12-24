<?php
/* 对外 HTTPS 请求的统一证书校验配置。
   免费主机的 CA 库有时过期，正确做法是指明一份可用的 CA 包，
   而不是把 VERIFYPEER 关掉 —— 关掉等于对中间人攻击敞开。 */

declare(strict_types=1);

/** 找一份系统自带的 CA 证书包，找不到返回空串（仍保持默认校验） */
function net_ca_file(): string
{
    $cands = [];
    foreach (['curl.cainfo', 'openssl.cafile'] as $k) {
        $v = ini_get($k);
        if (is_string($v) && $v !== '' && is_file($v)) {
            $cands[] = $v;
        }
    }
    if (function_exists('openssl_get_cert_locations')) {
        $loc = @openssl_get_cert_locations();
        if (is_array($loc) && !empty($loc['default_cert_file']) && is_file((string) $loc['default_cert_file'])) {
            $cands[] = (string) $loc['default_cert_file'];
        }
    }
    foreach ([
        '/etc/ssl/certs/ca-certificates.crt',
        '/etc/pki/tls/certs/ca-bundle.crt',
        '/etc/ssl/ca-bundle.pem',
        '/etc/ssl/cert.pem',
    ] as $p) {
        if (is_file($p)) {
            $cands[] = $p;
        }
    }
    return $cands[0] ?? '';
}

/** curl 的 SSL 选项，默认严格校验 */
function net_curl_ssl(): array
{
    $o = [CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2];
    $ca = net_ca_file();
    if ($ca !== '') {
        $o[CURLOPT_CAINFO] = $ca;
    }
    return $o;
}

/** stream_context_create 的 ssl 选项，默认严格校验 */
function net_stream_ssl(): array
{
    $o = ['verify_peer' => true, 'verify_peer_name' => true];
    $ca = net_ca_file();
    if ($ca !== '') {
        $o['cafile'] = $ca;
    }
    return $o;
}

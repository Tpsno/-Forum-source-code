<?php
/**
 * Tpsno 应用通讯加密协议 v2
 * ------------------------------------------------------------------
 * 设计目标：
 *  1. 请求与响应双向加密，网络层（含 HTTPS 被中间人/抓包）看不到业务明文
 *  2. 密钥不随请求传输：客户端持有 app_id + app_secret，双方用 HKDF-SHA256 派生
 *  3. 每个请求都有 HMAC-SHA256 信封签名 + 时间戳 + 随机 nonce 防重放
 *  4. 支持多种算法：AES-256-GCM（推荐）/ AES-256-CBC+HMAC-SHA256 / RC4+HMAC-SHA256
 *
 * 信封字段：
 *  app_id | enc | ts | nonce | iv | data | tag | sig
 *  签名串 canon = app_id|enc|ts|nonce|iv|data ，sig = HMAC-SHA256(mac_key, canon)
 *  AAD = app_id|enc|ts|nonce[|response_req_nonce]
 */

// 直接访问本文件时返回 404，避免核心文件被直连探测
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

/**
 * 可选加密方式
 */
function tpsno_crypto_modes(): array {
    return [
        'aes-256-gcm' => [
            'label'    => 'AES-256-GCM（推荐）',
            'strength' => '高',
            'desc'     => 'AEAD 认证加密，密文与完整性校验一体，性能好，无法从密文还原明文',
        ],
        'aes-256-cbc-hmac-sha256' => [
            'label'    => 'AES-256-CBC + HMAC-SHA256',
            'strength' => '中高',
            'desc'     => '先验签后解密，兼容性好；适合需要 CBC 模式的老客户端',
        ],
        'rc4-hmac-sha256' => [
            'label'    => 'RC4 + HMAC-SHA256（旧版兼容）',
            'strength' => '低',
            'desc'     => '仅为对接旧客户端保留，RC4 已被认为不安全，新应用请勿选择',
        ],
    ];
}

/**
 * 当前服务器是否支持某加密方式
 */
function tpsno_crypto_supported(string $mode): bool {
    static $cache = [];
    if (isset($cache[$mode])) return $cache[$mode];

    $ok = false;
    if ($mode === 'rc4-hmac-sha256') {
        $ok = true; // 纯 PHP 实现，不依赖 OpenSSL
    } elseif (function_exists('openssl_get_cipher_methods')) {
        $methods = openssl_get_cipher_methods();
        if ($mode === 'aes-256-gcm') {
            $ok = in_array('aes-256-gcm', $methods, true);
        } elseif ($mode === 'aes-256-cbc-hmac-sha256') {
            $ok = in_array('aes-256-cbc', $methods, true);
        }
    }
    $cache[$mode] = $ok;
    return $ok;
}

/**
 * 应用当前使用的加密方式（兼容未升级数据库的旧应用）
 */
function tpsno_crypto_app_mode(array $app): string {
    $mode = (string)($app['enc_mode'] ?? '');
    $modes = tpsno_crypto_modes();
    if ($mode === '' || !isset($modes[$mode])) {
        return 'aes-256-gcm';
    }
    return $mode;
}

/**
 * 由 app_secret + app_id 派生加密密钥与签名密钥（HKDF-SHA256）
 */
function tpsno_crypto_derive(array $app, string $mode): array {
    $secret = (string)($app['app_secret'] ?? '');
    $salt   = (string)($app['app_id'] ?? '');
    if ($secret === '' || $salt === '') {
        return ['', ''];
    }
    $encKey = hash_hkdf('sha256', $secret, 32, 'tpsno-enc-v2:' . $mode, $salt);
    $macKey = hash_hkdf('sha256', $secret, 32, 'tpsno-mac-v2:' . $mode, $salt);
    return [$encKey, $macKey];
}

/**
 * RC4 流加密（纯 PHP，仅用于旧版兼容模式）
 */
function tpsno_crypto_rc4(string $key, string $data): string {
    $keyLen = strlen($key);
    if ($keyLen === 0) {
        return '';
    }
    $s = range(0, 255);
    $j = 0;
    for ($i = 0; $i < 256; $i++) {
        $j = ($j + $s[$i] + ord($key[$i % $keyLen])) & 0xff;
        $tmp = $s[$i];
        $s[$i] = $s[$j];
        $s[$j] = $tmp;
    }
    $out = '';
    $i = 0;
    $j = 0;
    $len = strlen($data);
    for ($n = 0; $n < $len; $n++) {
        $i = ($i + 1) & 0xff;
        $j = ($j + $s[$i]) & 0xff;
        $tmp = $s[$i];
        $s[$i] = $s[$j];
        $s[$j] = $tmp;
        $k = $s[($s[$i] + $s[$j]) & 0xff];
        $out .= chr(ord($data[$n]) ^ $k);
    }
    return $out;
}

function tpsno_crypto_b64(string $raw): string {
    return base64_encode($raw);
}

/**
 * 加密明文，返回 [iv, data, tag]（均为字符串）
 */
function tpsno_crypto_seal(string $mode, string $encKey, string $macKey, string $plain, string $aad): ?array {
    if (!tpsno_crypto_supported($mode)) {
        return null;
    }

    if ($mode === 'aes-256-gcm') {
        $iv  = random_bytes(12);
        $tag = '';
        $ct  = openssl_encrypt($plain, 'aes-256-gcm', $encKey, OPENSSL_RAW_DATA, $iv, $tag, $aad, 16);
        if ($ct === false || $tag === '') {
            return null;
        }
        return [
            'iv'   => tpsno_crypto_b64($iv),
            'data' => tpsno_crypto_b64($ct),
            'tag'  => tpsno_crypto_b64($tag),
        ];
    }

    if ($mode === 'aes-256-cbc-hmac-sha256') {
        $iv = random_bytes(16);
        $ct = openssl_encrypt($plain, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
        if ($ct === false) {
            return null;
        }
        $bIv  = tpsno_crypto_b64($iv);
        $bCt  = tpsno_crypto_b64($ct);
        $tag  = hash_hmac('sha256', $aad . '|' . $bIv . '|' . $bCt, $macKey);
        return ['iv' => $bIv, 'data' => $bCt, 'tag' => $tag];
    }

    // rc4-hmac-sha256
    $ct   = tpsno_crypto_rc4(substr($encKey, 0, 16), $plain);
    $bCt  = tpsno_crypto_b64($ct);
    $tag  = hash_hmac('sha256', $aad . '||' . $bCt, $macKey);
    return ['iv' => '', 'data' => $bCt, 'tag' => $tag];
}

/**
 * 解密并校验密文
 */
function tpsno_crypto_unseal(string $mode, string $encKey, string $macKey, string $bData, string $bIv, string $tag, string $aad): ?string {
    if (!tpsno_crypto_supported($mode)) {
        return null;
    }

    $ct = base64_decode($bData, true);
    if ($ct === false) {
        return null;
    }

    if ($mode === 'aes-256-gcm') {
        $iv  = base64_decode($bIv, true);
        $rawTag = base64_decode($tag, true);
        if ($iv === false || $rawTag === false) {
            return null;
        }
        $plain = openssl_decrypt($ct, 'aes-256-gcm', $encKey, OPENSSL_RAW_DATA, $iv, $rawTag, $aad);
        return ($plain === false) ? null : $plain;
    }

    if ($mode === 'aes-256-cbc-hmac-sha256') {
        $expected = hash_hmac('sha256', $aad . '|' . $bIv . '|' . $bData, $macKey);
        if (!hash_equals($expected, strtolower($tag))) {
            return null;
        }
        $iv = base64_decode($bIv, true);
        if ($iv === false) {
            return null;
        }
        $plain = openssl_decrypt($ct, 'aes-256-cbc', $encKey, OPENSSL_RAW_DATA, $iv);
        return ($plain === false) ? null : $plain;
    }

    // rc4-hmac-sha256
    $expected = hash_hmac('sha256', $aad . '||' . $bData, $macKey);
    if (!hash_equals($expected, strtolower($tag))) {
        return null;
    }
    return tpsno_crypto_rc4(substr($encKey, 0, 16), $ct);
}

function tpsno_crypto_canonical(string $appId, string $mode, int $ts, string $nonce, string $iv, string $data): string {
    return $appId . '|' . $mode . '|' . $ts . '|' . $nonce . '|' . $iv . '|' . $data;
}

/**
 * 生成加密响应信封
 * $requestNonce 用于把响应绑定到本次请求（双向绑定）
 */
function tpsno_crypto_envelope(array $app, array $payload, string $requestNonce = ''): array {
    $mode = tpsno_crypto_app_mode($app);
    if (!tpsno_crypto_supported($mode)) {
        return [];
    }
    [$encKey, $macKey] = tpsno_crypto_derive($app, $mode);
    if ($encKey === '' || $macKey === '') {
        return [];
    }

    $appId = (string)$app['app_id'];
    $ts    = time();
    $nonce = bin2hex(random_bytes(16));
    $aad   = $appId . '|' . $mode . '|' . $ts . '|' . $nonce;
    if ($requestNonce !== '') {
        $aad .= '|' . $requestNonce;
    }

    $plain = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($plain === false) {
        return [];
    }

    $sealed = tpsno_crypto_seal($mode, $encKey, $macKey, $plain, $aad);
    if ($sealed === null) {
        return [];
    }

    $canon = tpsno_crypto_canonical($appId, $mode, $ts, $nonce, $sealed['iv'], $sealed['data']);
    $sig   = hash_hmac('sha256', $canon, $macKey);

    return [
        'app_id' => $appId,
        'enc'    => $mode,
        'ts'     => $ts,
        'nonce'  => $nonce,
        'iv'     => $sealed['iv'],
        'data'   => $sealed['data'],
        'tag'    => $sealed['tag'],
        'sig'    => $sig,
    ];
}

/**
 * 校验并解密客户端信封；成功返回业务数组，失败返回 null
 */
function tpsno_crypto_open(array $app, array $env, string $requestNonce = ''): ?array {
    if (!isset($env['app_id'], $env['enc'], $env['ts'], $env['nonce'], $env['iv'], $env['data'], $env['tag'], $env['sig'])) {
        return null;
    }
    foreach (['app_id', 'enc', 'nonce', 'iv', 'data', 'tag', 'sig'] as $key) {
        if (!is_string($env[$key])) {
            return null;
        }
    }
    if (!is_numeric($env['ts'])) {
        return null;
    }

    $appId = (string)$app['app_id'];
    $mode  = tpsno_crypto_app_mode($app);

    if ($env['app_id'] !== $appId || $env['enc'] !== $mode) {
        return null;
    }

    $ts = (int)$env['ts'];
    if (abs(time() - $ts) > 300) { // 允许 ±5 分钟时钟偏差
        return null;
    }

    $nonce = $env['nonce'];
    if (strlen($nonce) < 8 || strlen($nonce) > 64) {
        return null;
    }

    [$encKey, $macKey] = tpsno_crypto_derive($app, $mode);
    if ($encKey === '' || $macKey === '') {
        return null;
    }

    // 先验信封签名，签名不过不进入解密，避免填充/解密 oracle
    $canon    = tpsno_crypto_canonical($appId, $mode, $ts, $nonce, $env['iv'], $env['data']);
    $expected = hash_hmac('sha256', $canon, $macKey);
    if (!hash_equals($expected, strtolower($env['sig']))) {
        return null;
    }

    // 防重放：同一 app_id + nonce 只接受一次
    if (tpsno_crypto_nonce_seen($appId, $nonce)) {
        return null;
    }

    $aad = $appId . '|' . $mode . '|' . $ts . '|' . $nonce;
    if ($requestNonce !== '') {
        $aad .= '|' . $requestNonce;
    }

    $plain = tpsno_crypto_unseal($mode, $encKey, $macKey, $env['data'], $env['iv'], $env['tag'], $aad);
    if ($plain === null) {
        return null;
    }

    $data = json_decode($plain, true);
    return is_array($data) ? $data : null;
}

/**
 * 防重放：storage/nonce 下按 app_id+nonce 落盘，窗口 15 分钟
 */
function tpsno_crypto_nonce_seen(string $appId, string $nonce): bool {
    $dir = dirname(__DIR__) . '/storage/nonce';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return false; // 目录不可写时放行，避免整站通讯瘫痪
    }

    $file = $dir . '/' . hash('sha256', $appId . '|' . $nonce);
    $now  = time();

    if (is_file($file)) {
        $seenAt = (int)@file_get_contents($file);
        if ($seenAt > 0 && ($now - $seenAt) <= 900) {
            return true;
        }
    }
    @file_put_contents($file, (string)$now, LOCK_EX);

    // 低频清理过期 nonce 文件
    if (random_int(1, 100) === 1) {
        foreach ((array)glob($dir . '/*') as $f) {
            if (is_file($f) && ($now - (int)@filemtime($f)) > 1800) {
                @unlink($f);
            }
        }
    }
    return false;
}

/**
 * 读取 API 输入：优先 JSON body，其次表单
 */
function tpsno_api_input(): array {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos((string)$contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $json = json_decode((string)$raw, true);
        if (is_array($json)) {
            return $json;
        }
    }
    return is_array($_POST) ? $_POST : [];
}

function tpsno_crypto_is_encrypted_input(array $input): bool {
    return isset($input['app_id'], $input['enc'], $input['data'], $input['sig'], $input['nonce'], $input['iv'], $input['tag'])
        && is_string($input['app_id'])
        && is_string($input['enc'])
        && is_string($input['data'])
        && is_string($input['sig'])
        && is_string($input['nonce'])
        && is_string($input['iv'])
        && is_string($input['tag']);
}

function tpsno_crypto_set_context(array $app, string $requestNonce = ''): void {
    $GLOBALS['tpsno_crypto_ctx'] = ['app' => $app, 'nonce' => $requestNonce];
}

/**
 * 统一输出：若当前请求是加密请求，则响应也加密
 */
function tpsno_api_respond(array $payload, int $http = 200): void {
    if (!headers_sent()) {
        http_response_code($http);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    $ctx = $GLOBALS['tpsno_crypto_ctx'] ?? null;
    if (is_array($ctx) && isset($ctx['app']) && is_array($ctx['app'])) {
        $env = tpsno_crypto_envelope($ctx['app'], $payload, (string)($ctx['nonce'] ?? ''));
        if (!empty($env)) {
            echo json_encode($env, JSON_UNESCAPED_UNICODE);
            return;
        }
        echo json_encode(['code' => 500, 'message' => '服务器加密响应失败'], JSON_UNESCAPED_UNICODE);
        return;
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
}

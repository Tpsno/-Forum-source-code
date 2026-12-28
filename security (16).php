<?php
/**
 * 统一安全初始化：错误回显关闭 + 会话加固 + 安全响应头。
 * 所有入口页面在输出前引入本文件（sys/auth.php、sys/functions.php 已自动引入）。
 */

// 直接访问本文件（未被任何入口 include）时返回 404，避免核心文件被直连探测
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

if (PHP_SAPI !== 'cli') {
    // 关闭错误回显，绝不让绝对路径 / 行号 / 拼接细节泄露给访问者
    @ini_set('display_errors', '0');
    @ini_set('display_startup_errors', '0');
    @ini_set('log_errors', '1');

    // 错误兜底：只写日志，不输出
    set_error_handler(function ($no, $str, $file, $line) {
        if (!(error_reporting() & $no)) {
            return false; // 保留 @ 抑制语义
        }
        error_log(sprintf('[PHP %d] %s at %s:%d', $no, $str, $file, $line));
        return true;
    });

    // 异常兜底：统一 500 通用页，日志保留详情
    set_exception_handler(function ($e) {
        error_log('[UNCAUGHT] ' . (string)$e);
        if (http_response_code() === 200) {
            http_response_code(500);
        }
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo '<!doctype html><html lang="zh"><head><meta charset="utf-8"><title>服务器内部错误</title></head>'
            . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;'
            . 'background-color:#0b0b0d;color:rgba(255,255,255,.85);font-family:system-ui,sans-serif;">服务器内部错误</body></html>';
        exit;
    });

    // 会话安全配置（必须在 session_start 之前）
    @ini_set('session.use_strict_mode', '1');   // 拒绝客户端伪造的未初始化 SID
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.use_trans_sid', '0');
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.cookie_samesite', 'Lax');
    @ini_set('session.gc_maxlifetime', '1800');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on');

    // 仅在 CDN / 反代明确告知请求为明文 http 时强制跳转，避免回源误判导致死循环
    if (!$isHttps && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'http'
        && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($host !== '') {
            header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
            exit;
        }
    }

    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    // 安全响应头（缺失补齐）
    if (!headers_sent()) {
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header("Content-Security-Policy: default-src 'self' data: https:; img-src 'self' data: https: http:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    }
}

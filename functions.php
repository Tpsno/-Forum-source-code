<?php
// 直接访问本文件时返回 404，避免核心文件被直连探测
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}
/**
 * Tpsno 公共函数库（完整版）
 */
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/i18n.php';

// ========== 基础辅助 ==========
function h($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function redirect($url) {
    header("Location: $url");
    exit;
}

// ========== 邀请码 ==========
function generateInviteCode($prefix = '') {
    $db = Database::getInstance();
    do {
        $p1 = strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        $p2 = strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
        $p3 = strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
        $code = $p1 . '-' . $p2 . '-' . $p3;
        if (!empty($prefix)) {
            $code = strtoupper($prefix) . '-' . $code;
        }
        $exists = $db->fetch("SELECT id FROM invite_codes WHERE code = ?", [$code]);
    } while ($exists);
    return $code;
}

// ========== 卡密 ==========
function generateCardNumber($length = 16, $type = 'mixed', $prefix = '') {
    $chars = '';
    switch ($type) {
        case 'letters': $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'; break;
        case 'numbers': $chars = '0123456789'; break;
        case 'mixed': default: $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'; break;
    }
    $randomLen = $length - strlen($prefix);
    $random = '';
    for ($i = 0; $i < $randomLen; $i++) {
        $random .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $prefix . $random;
}

// ========== 时间转换 ==========
function timeToSeconds($type) {
    switch ($type) {
        case 'day': return 86400;
        case 'week': return 604800;
        case 'month': return 2592000;   // 30天
        case 'year': return 31536000;   // 365天
        default: return 0;
    }
}

// ========== CSRF 令牌 ==========
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf($token) {
    $stored = $_SESSION['csrf_token'] ?? '';
    return $stored !== '' && is_string($token) && $token !== '' && hash_equals($stored, $token);
}

// ========== 人机验证 ==========
function generate_captcha() {
    $a = random_int(0, 20);
    $b = random_int(0, 20);
    $operator = random_int(0, 1) ? '+' : '-';
    if ($operator == '-' && $a < $b) {
        list($a, $b) = [$b, $a];
    }
    $question = "$a $operator $b = ?";
    $answer = $operator == '+' ? $a + $b : $a - $b;
    $_SESSION['captcha_answer'] = $answer;
    return $question;
}

function verify_captcha($userAnswer) {
    return (int)$userAnswer === (int)($_SESSION['captcha_answer'] ?? -1);
}

// ========== 邮箱验证码 ==========
const EMAIL_CODE_TTL = 300;      // 验证码有效期（秒）
const EMAIL_CODE_COOLDOWN = 60;  // 同一邮箱两次发送的最小间隔（秒）

function generate_code($len = 6) {
    $code = '';
    for ($i = 0; $i < $len; $i++) {
        $code .= random_int(0, 9);
    }
    return $code;
}

/**
 * 统一的密码强度校验：8-256 位，且同时包含字母和数字。
 */
function is_strong_password($password) {
    return is_string($password)
        && strlen($password) >= 8
        && strlen($password) <= 256
        && preg_match('/[A-Za-z]/', $password)
        && preg_match('/[0-9]/', $password);
}

/** 论坛板块头像渐变色（按板块名稳定取色） */
function forum_board_color($name) {
    $palette = [
        ['#4e7dff', '#6b92ff'],
        ['#6d5efc', '#8b7dff'],
        ['#1fa2c4', '#36c5e0'],
        ['#d98132', '#f0a85a'],
        ['#1f9d7a', '#34c39a'],
        ['#cf5087', '#ec77ab'],
    ];
    $idx = abs(crc32((string)$name)) % count($palette);
    return 'linear-gradient(135deg,' . $palette[$idx][0] . ',' . $palette[$idx][1] . ')';
}

/** 论坛板块头像首字母 */
function forum_board_initial($name) {
    $name = trim((string)$name);
    return $name === '' ? '#' : mb_strtoupper(mb_substr($name, 0, 1));
}

// ========== 邮件发送（SMTP） ==========
function send_email_smtp($to, $subject, $body) {
    $db = Database::getInstance();
    $host = $db->fetch("SELECT value FROM settings WHERE `key`='smtp_host'")['value'] ?? '';
    $port = $db->fetch("SELECT value FROM settings WHERE `key`='smtp_port'")['value'] ?? '587';
    $user = $db->fetch("SELECT value FROM settings WHERE `key`='smtp_user'")['value'] ?? '';
    $pass = $db->fetch("SELECT value FROM settings WHERE `key`='smtp_pass'")['value'] ?? '';
    $name = $db->fetch("SELECT value FROM settings WHERE `key`='smtp_name'")['value'] ?? 'Tpsno';
    if (empty($host) || empty($user)) {
        return false;
    }

    $secure = ($port == 465) ? 'ssl' : (($port == 587) ? 'tls' : '');
    $remote = ($secure == 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer'      => false,
            'verify_peer_name' => false
        ]
    ]);
    $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        error_log("[Tpsno] SMTP 连接失败: $errstr ($errno)");
        return false;
    }

    $read = function () use ($socket) {
        $response = '';
        while ($line = fgets($socket, 512)) {
            $response .= $line;
            if (isset($line[3]) && $line[3] == ' ') break;
        }
        return $response;
    };
    $send = function ($cmd) use ($socket) {
        fwrite($socket, $cmd . "\r\n");
    };

    $read();
    $send("EHLO " . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $read();

    if ($secure == 'tls') {
        $send("STARTTLS");
        $read();
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            error_log("[Tpsno] STARTTLS 失败");
            fclose($socket);
            return false;
        }
        $send("EHLO " . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $read();
    }

    if (!empty($user) && !empty($pass)) {
        $send("AUTH LOGIN");
        $read();
        $send(base64_encode($user));
        $read();
        $send(base64_encode($pass));
        $result = $read();
        if (substr($result, 0, 3) != '235') {
            error_log("[Tpsno] SMTP 认证失败: $result");
            fclose($socket);
            return false;
        }
    }

    $send("MAIL FROM:<{$user}>");
    $read();
    $send("RCPT TO:<{$to}>");
    $read();
    $send("DATA");
    $read();

    $headers = "From: =?UTF-8?B?" . base64_encode($name) . "?= <{$user}>\r\n";
    $headers .= "To: {$to}\r\n";
    $headers .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=utf-8\r\n";
    $headers .= "Content-Transfer-Encoding: 8bit\r\n\r\n";

    $send($headers . $body . "\r\n.");
    $final = $read();
    $send("QUIT");
    fclose($socket);

    $success = (substr($final, 0, 3) == '250');
    if (!$success) {
        error_log("[Tpsno] SMTP 发送完成响应: $final");
    }
    return $success;
}

function send_verification_email($email, $code) {
    $db = Database::getInstance();
    $subject = $db->fetch("SELECT value FROM settings WHERE `key`='email_subject'")['value'] ?? 'Tpsno 邮箱验证码';
    $bodyTpl = $db->fetch("SELECT value FROM settings WHERE `key`='email_body'")['value'] ?? '您的验证码是：{code}，请在5分钟内使用。';
    $body = str_replace('{code}', $code, $bodyTpl);
    $body = str_replace('{email}', $email, $body);
    return send_email_smtp($email, $subject, $body);
}

/**
 * 发送带冷却与频率限制的邮箱验证码（注册 / 找回密码 / 修改密码共用）。
 *  - 同一邮箱 60 秒内只能发送一次（冷却期）
 *  - 同一邮箱同场景每天最多 5 次
 *  - 同一 IP 同场景每小时最多 10 次
 * 并发请求通过文件锁串行化，连续点击不会堆积出多封邮件。
 *
 * @param string $scene 场景：register / reset / change_pw
 * @return array{ok:bool,error?:string,wait?:int}
 */
function send_email_code($scene, $email, $ip, $extra = []) {
    $scene = preg_replace('/[^a-z0-9_]/i', '', (string)$scene);
    $email = trim((string)$email);
    $emailKey = strtolower($email);

    // 限速目录不可用时拒绝发信，避免存储权限异常导致无限发送验证码
    $rlDir = rate_limit_dir();
    if (!is_dir($rlDir) || !is_writable($rlDir)) {
        error_log('[Tpsno] 验证码限速目录不可写: ' . $rlDir);
        return ['ok' => false, 'error' => 'rate', 'wait' => 0];
    }

    $cooldownKey = $scene . '_cool:' . $emailKey;
    $dayKey      = $scene . '_day:' . $emailKey;
    $ipKey       = 'email_ip:' . (string)$ip;

    // 1) 先看冷却期剩余时间，直接返回给前端做倒计时
    $wait = rate_limit_wait($cooldownKey, EMAIL_CODE_COOLDOWN);
    if ($wait > 0) {
        return ['ok' => false, 'error' => 'cooldown', 'wait' => $wait];
    }
    // 2) 原子占用本次发送名额（存储不可写时拒绝发送，避免无限发信）
    if (!rate_limit_hit($cooldownKey, 1, EMAIL_CODE_COOLDOWN, false)) {
        $wait = rate_limit_wait($cooldownKey, EMAIL_CODE_COOLDOWN);
        return ['ok' => false, 'error' => 'cooldown', 'wait' => max(1, $wait)];
    }
    // 3) 每日与 IP 限额
    if (!rate_limit_hit($dayKey, 5, 86400, false) || !rate_limit_hit($ipKey, 10, 3600, false)) {
        return ['ok' => false, 'error' => 'rate', 'wait' => 0];
    }

    $code = generate_code(6);
    if (!send_verification_email($email, $code)) {
        return ['ok' => false, 'error' => 'mail', 'wait' => 0];
    }

    if (!isset($_SESSION['email_codes']) || !is_array($_SESSION['email_codes'])) {
        $_SESSION['email_codes'] = [];
    }
    $_SESSION['email_codes'][$scene] = array_merge($extra, [
        'code'    => $code,
        'email'   => $email,
        'time'    => time(),
        'sent_at' => time(),
    ]);
    return ['ok' => true, 'wait' => EMAIL_CODE_COOLDOWN];
}

function email_code_entry($scene) {
    $entry = $_SESSION['email_codes'][$scene] ?? null;
    return is_array($entry) ? $entry : null;
}

function email_code_sent_at($scene) {
    $entry = email_code_entry($scene);
    return $entry ? (int)($entry['sent_at'] ?? $entry['time'] ?? 0) : 0;
}

/** 距离可以再次发送验证码还剩多少秒 */
function email_code_cooldown_left($scene) {
    $sentAt = email_code_sent_at($scene);
    if ($sentAt <= 0) return 0;
    $left = EMAIL_CODE_COOLDOWN - (time() - $sentAt);
    return $left > 0 ? $left : 0;
}

/** 校验验证码：存在、未过期、内容一致 */
function verify_email_code($scene, $code) {
    $entry = email_code_entry($scene);
    if (!$entry || empty($entry['code']) || empty($entry['time'])) return false;
    if (time() - (int)$entry['time'] > EMAIL_CODE_TTL) return false;
    $code = preg_replace('/\s+/', '', is_string($code) ? $code : '');
    return $code !== '' && hash_equals((string)$entry['code'], $code);
}

function clear_email_code($scene) {
    unset($_SESSION['email_codes'][$scene]);
}

// ========== P币兑换卡 ==========
function generatePcoinCard($prefix = '') {
    $db = Database::getInstance();
    do {
        $p1 = strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        $p2 = strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
        $p3 = strtoupper(substr(bin2hex(random_bytes(2)), 0, 3));
        $code = $p1 . '-' . $p2 . '-' . $p3;
        if (!empty($prefix)) {
            $code = strtoupper($prefix) . '-' . $code;
        }
        $exists = $db->fetch("SELECT id FROM p_coin_cards WHERE card_number = ?", [$code]);
    } while ($exists);
    return $code;
}

// ========== 反爬虫 ==========
function anti_bot() {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (empty($ua) || preg_match('/bot|crawl|spider|scraper|curl|wget/i', $ua)) {
        http_response_code(403);
        die('访问被拒绝');
    }
    if (!isset($_SESSION['req_times'])) $_SESSION['req_times'] = [];
    $now = time();
    $_SESSION['req_times'] = array_filter($_SESSION['req_times'], function($t) use ($now) {
        return $now - $t < 10;
    });
    if (count($_SESSION['req_times']) >= 10) {
        http_response_code(429);
        die('请求过于频繁，请稍后再试');
    }
    $_SESSION['req_times'][] = $now;
}

// ========== Flash 消息 ==========
function setFlash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}
function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ========== 限速（文件存储，不依赖数据库） ==========
/**
 * 用户昵称颜色在暗色主题下的可读性处理：
 * 颜色过暗时向白色混合，避免深色文字在深色背景上看不见。
 * 只影响展示，不修改数据库。
 */
function nick_color($color) {
    $c = trim((string)$color);
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $c)) {
        return 'var(--text)';
    }
    $r = hexdec(substr($c, 1, 2));
    $g = hexdec(substr($c, 3, 2));
    $b = hexdec(substr($c, 5, 2));
    $lum = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
    if ($lum >= 0.55) {
        return $c;
    }
    return 'color-mix(in srgb, ' . $c . ' 40%, #ffffff)';
}

function rate_limit_dir() {
    $dir = __DIR__ . '/../storage/ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

/**
 * 记录一次请求并判断是否超过阈值；超过返回 false。
 * 使用 flock 对“读取-累加-写回”整体加锁，避免并发点击绕过限速。
 * $failOpen 为 true 时存储不可写则放行（避免权限问题锁死正常用户）；
 * 为 false 时存储不可写则拒绝（用于发送邮件等必须限速的场景）。
 */
function rate_limit_hit($key, $max, $window, $failOpen = true) {
    $dir = rate_limit_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        return $failOpen;
    }
    $file = $dir . '/' . hash('sha256', $key) . '.json';
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return $failOpen;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return $failOpen;
    }
    $raw = stream_get_contents($fp);
    $now = time();
    $data = ['n' => 0, 't' => $now];
    $decoded = json_decode((string)$raw, true);
    if (is_array($decoded) && isset($decoded['n'], $decoded['t'])) {
        $data = $decoded;
    }
    if ($now - (int)$data['t'] > (int)$window) {
        $data = ['n' => 0, 't' => $now];
    }
    $data['n'] = (int)$data['n'] + 1;
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $data['n'] <= (int)$max;
}

/**
 * 距离某个限速窗口结束还剩多少秒（窗口内已有记录时返回剩余秒数）。
 */
function rate_limit_wait($key, $window) {
    $dir = rate_limit_dir();
    if (!is_dir($dir)) return 0;
    $file = $dir . '/' . hash('sha256', $key) . '.json';
    if (!is_file($file)) return 0;
    $raw = @file_get_contents($file);
    $data = json_decode((string)$raw, true);
    if (!is_array($data) || !isset($data['n'], $data['t']) || (int)$data['n'] < 1) return 0;
    $elapsed = time() - (int)$data['t'];
    if ($elapsed < 0 || $elapsed >= (int)$window) return 0;
    return (int)$window - $elapsed;
}

function rate_limit_reset($key) {
    $dir = rate_limit_dir();
    $file = $dir . '/' . hash('sha256', $key) . '.json';
    if (is_file($file)) {
        @unlink($file);
    }
}

// ========== 文件上传处理 ==========
function handleFileUpload($fieldName = 'attachment') {
    if (!isset($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    $file = $_FILES[$fieldName];
    // 允许的文件类型
    $allowedExts = ['jpg','jpeg','png','gif','zip','rar','7z','txt','pdf','doc','docx','xls','xlsx','ppt','pptx'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts)) return false;

    $filename = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $uploadDir = __DIR__ . '/../storage/attachments/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
    $dest = $uploadDir . $filename;
    if (move_uploaded_file($file['tmp_name'], $dest)) {
        return [
            'filename' => $file['name'],
            'filepath' => 'storage/attachments/' . $filename,
            'filesize' => $file['size']
        ];
    }
    return false;
}

// ========== 点赞功能 ==========
/**
 * 判断用户是否拥有 VIP 身份（论坛/前台通用）
 * 满足任一条件即视为 VIP：users.global_vip 标志、role='vip'、或存在有效的全局 user_app_vip 记录
 * 过期的时长 VIP 记录不算数（API 侧会自动清理，这里兜底校验有效期）
 */
function user_is_vip($db, $user) {
    if (!$user) return false;
    if (!empty($user['global_vip'])) return true;
    if (($user['role'] ?? '') === 'vip') return true;
    $rec = $db->fetch(
        "SELECT id FROM user_app_vip
         WHERE user_id = ? AND (app_id IS NULL OR app_id = 0)
           AND (vip_type = 'permanent' OR expire_at IS NULL OR expire_at > NOW())
         LIMIT 1",
        [$user['id']]
    );
    return (bool)$rec;
}

function toggleLike($userId, $type, $targetId) {
    $db = Database::getInstance();
    $existing = $db->fetch("SELECT id FROM forum_likes WHERE user_id = ? AND target_type = ? AND target_id = ?", [$userId, $type, $targetId]);
    if ($existing) {
        $db->query("DELETE FROM forum_likes WHERE id = ?", [$existing['id']]);
        return 'unliked';
    } else {
        $db->insert('forum_likes', ['user_id' => $userId, 'target_type' => $type, 'target_id' => $targetId]);
        return 'liked';
    }
}
function getLikeCount($type, $targetId) {
    $db = Database::getInstance();
    return $db->fetch("SELECT COUNT(*) as cnt FROM forum_likes WHERE target_type = ? AND target_id = ?", [$type, $targetId])['cnt'] ?? 0;
}
function isLikedByUser($userId, $type, $targetId) {
    $db = Database::getInstance();
    return $db->fetch("SELECT id FROM forum_likes WHERE user_id = ? AND target_type = ? AND target_id = ?", [$userId, $type, $targetId]) ? true : false;
}

// ========== 通知邮件 ==========
function send_registration_notification($username, $email) {
    $db = Database::getInstance();
    $admins = $db->fetchAll("SELECT email FROM users WHERE role IN ('admin','owner') AND status = 'active'");
    if (empty($admins)) return;

    $subject = $db->fetch("SELECT value FROM settings WHERE `key`='reg_notify_subject'")['value'] ?? '新用户注册待审核';
    $bodyTpl = $db->fetch("SELECT value FROM settings WHERE `key`='reg_notify_body'")['value'] ?? '用户 {username} ({email}) 已注册，请前往后台审核。';
    $body = str_replace(['{username}', '{email}'], [$username, $email], $bodyTpl);

    foreach ($admins as $admin) {
        send_email_smtp($admin['email'], $subject, $body);
    }
}

function send_ticket_notification($ticket, $username) {
    $db = Database::getInstance();
    $subjectTpl = $db->fetch("SELECT value FROM settings WHERE `key`='ticket_notify_subject'")['value'] ?? '新工单通知：{subject}';
    $bodyTpl = $db->fetch("SELECT value FROM settings WHERE `key`='ticket_notify_body'")['value'] ?? "用户 {username} 提交了工单\n类型：{type}\n主题：{subject}\n内容：{message}\n请登录后台查看。";

    $subject = str_replace(
        ['{username}', '{subject}', '{type}'],
        [$username, $ticket['subject'], $ticket['type']],
        $subjectTpl
    );
    $body = str_replace(
        ['{username}', '{subject}', '{message}', '{type}'],
        [$username, $ticket['subject'], $ticket['message'], $ticket['type']],
        $bodyTpl
    );

    if ($ticket['visibility'] === 'selected' && !empty($ticket['assigned_admin'])) {
        $admin = $db->fetch("SELECT email FROM users WHERE id = ? AND role IN ('admin','owner') AND status = 'active'", [$ticket['assigned_admin']]);
        if ($admin) {
            send_email_smtp($admin['email'], $subject, $body);
        }
    } else {
        $admins = $db->fetchAll("SELECT email FROM users WHERE role IN ('admin','owner') AND status = 'active'");
        foreach ($admins as $a) {
            send_email_smtp($a['email'], $subject, $body);
        }
    }
}

// ========== 信息箱 ==========
/**
 * 向用户信息箱写入一条消息；用户开启邮件通知时会同步发送邮件。
 *
 * @param int         $userId   接收用户
 * @param string      $title    消息标题
 * @param string      $content  消息内容（可含 HTML）
 * @param string      $type     类型：system / account / ticket / admin
 * @param string|null $link     可选跳转地址（相对会员中心，如 tickets.php）
 * @param int|null    $senderId 发送者管理员 ID，系统消息为 null
 * @return int|false 消息 ID，失败返回 false
 */
function add_user_message($userId, $title, $content, $type = 'system', $link = null, $senderId = null) {
    $db = Database::getInstance();
    $userId = (int)$userId;
    if ($userId <= 0 || trim((string)$title) === '') return false;

    try {
        $messageId = $db->insert('user_messages', [
            'user_id'   => $userId,
            'sender_id' => $senderId,
            'type'      => $type,
            'title'     => $title,
            'content'   => $content,
            'link'      => $link,
            'is_read'   => 0
        ]);
    } catch (Exception $e) {
        error_log('[Tpsno] 信息写入失败: ' . $e->getMessage());
        return false;
    }

    // 邮件通知：仅当用户开启且已填写邮箱
    try {
        $user = $db->fetch("SELECT username, email, notify_email FROM users WHERE id = ?", [$userId]);
        $notify = $user ? (int)($user['notify_email'] ?? 1) : 0;
        if ($user && !empty($user['email']) && $notify === 1) {
            $row = $db->fetch("SELECT value FROM settings WHERE `key`='message_allow_html'");
            $allowHtml = is_array($row) ? ($row['value'] ?? '1') : '1';
            $row = $db->fetch("SELECT value FROM settings WHERE `key`='message_email_subject'");
            $subjectTpl = is_array($row) ? ($row['value'] ?? '您有一条新信息：{title}') : '您有一条新信息：{title}';
            $row = $db->fetch("SELECT value FROM settings WHERE `key`='message_email_body'");
            $bodyTpl = is_array($row) ? ($row['value'] ?? '<p>您好 {username}，您收到一条新信息：</p><h3>{title}</h3><div>{content}</div>') : '<p>您好 {username}，您收到一条新信息：</p><h3>{title}</h3><div>{content}</div>';
            $row = $db->fetch("SELECT value FROM settings WHERE `key`='site_name'");
            $siteName = is_array($row) ? ($row['value'] ?? 'Tpsno') : 'Tpsno';
            $safeContent = ($allowHtml === '1') ? $content : nl2br(h($content));
            $subject = str_replace(['{title}', '{username}', '{site_name}'], [$title, $user['username'], $siteName], $subjectTpl);
            $body = str_replace(
                ['{title}', '{content}', '{username}', '{site_name}'],
                [$title, $safeContent, $user['username'], $siteName],
                $bodyTpl
            );
            send_email_smtp($user['email'], $subject, $body);
        }
    } catch (Exception $e) {
        error_log('[Tpsno] 信息邮件通知失败: ' . $e->getMessage());
    }

    return $messageId;
}

/**
 * 未读消息数量（表不存在或字段缺失时安全返回 0）。
 */
function unread_message_count($userId) {
    $db = Database::getInstance();
    try {
        $row = $db->fetch("SELECT COUNT(*) AS c FROM user_messages WHERE user_id = ? AND is_read = 0", [(int)$userId]);
        return (int)($row['c'] ?? 0);
    } catch (Exception $e) {
        return 0;
    }
}

/**
 * 按后台设置的格式渲染消息正文；关闭 HTML 时自动转义并保留换行。
 */
function render_user_message($content) {
    $db = Database::getInstance();
    try {
        $row = $db->fetch("SELECT value FROM settings WHERE `key`='message_allow_html'");
        $allow = is_array($row) ? ($row['value'] ?? '1') : '1';
        $row = $db->fetch("SELECT value FROM settings WHERE `key`='message_format'");
        $format = is_array($row) ? ($row['value'] ?? '{content}') : '{content}';
    } catch (Exception $e) {
        $allow = '1';
        $format = '{content}';
    }
    $body = ($allow === '1') ? $content : nl2br(h($content));
    if (strpos($format, '{content}') === false) $format = '{content}';
    return str_replace('{content}', $body, $format);
}

// ========== 广告位 ==========
/**
 * 将站点根目录下的资源路径转换为当前脚本可用的相对路径。
 * 例如 member/index.php 中调用会得到 ../storage/ads/x.jpg
 */
function site_relative($path) {
    $path = ltrim((string)$path, '/');
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = trim(str_replace('\\', '/', dirname($script)), '/');
    $depth = ($dir === '') ? 0 : count(explode('/', $dir));
    return str_repeat('../', $depth) . $path;
}

/**
 * 生成前台广告位 HTML；无启用广告时返回空字符串。
 */
function ad_slot_html() {
    static $cached = null;
    if ($cached !== null) return $cached;

    $db = Database::getInstance();
    try {
        $ads = $db->fetchAll("SELECT * FROM advertisements WHERE is_active = 1 ORDER BY sort_order ASC, id DESC");
    } catch (Exception $e) {
        $ads = [];
    }
    if (empty($ads)) {
        $cached = '';
        return '';
    }

    $out = '<div class="ad-slot-wrap">';
    foreach ($ads as $ad) {
        $img = trim((string)($ad['bg_image'] ?? ''));
        $style = '';
        if ($img !== '') {
            $style = "background-image:linear-gradient(90deg,rgba(9,20,16,.72),rgba(9,20,16,.45)),url('" . h(site_relative($img)) . "');";
        }
        $out .= '<div class="ad-slot" style="' . $style . '">';
        if (!empty($ad['title'])) {
            $out .= '<div class="ad-slot-title">' . h($ad['title']) . '</div>';
        }
        $out .= '<div class="ad-slot-text">' . nl2br(h($ad['content'])) . '</div>';
        $out .= '</div>';
    }
    $out .= '</div>';

    $cached = $out;
    return $out;
}

/**
 * 判断当前页面是否需要注入广告位（后台、安装、接口与下载页不注入）。
 */
function ad_slot_enabled() {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (preg_match('#/(admin|_setup)/#', $script)) return false;
    if (preg_match('#/(api|bot|download|logout|pay_notify)\.php$#', $script)) return false;
    return true;
}


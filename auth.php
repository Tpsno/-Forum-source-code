<?php
// 直接访问本文件时返回 404，避免核心文件被直连探测
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/security.php';
require_once 'database.php';

class Auth {
    private $db;

    // 用户不存在时用于等时比较的合法 bcrypt（cost 12，与注册时一致）
    public const DUMMY_HASH = '$2y$12$R9hJ0kLmNpQrStUvWxYz01AbCdEfGhIjKlMnOpQrStUvWxYz01234';

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /**
     * 密码校验：优先 bcrypt/argon，兼容旧版本遗留的 md5 / sha1 / 明文
     * （只做校验判断，不修改数据库；新注册一律写 bcrypt）
     */
    public function verifyPassword($password, $stored) {
        $stored = (string)$stored;
        if (!is_string($password) || $stored === '') return false;

        // 新格式：bcrypt / argon2
        if (preg_match('/^\$(2[aby]|argon2)/', $stored)) {
            return password_verify($password, $stored);
        }

        // 旧版本遗留（md5 / sha1 / 明文）：先补跑一次 bcrypt 保持耗时一致，再做兼容校验
        password_verify($password, self::DUMMY_HASH);
        if (strlen($stored) === 32 && ctype_xdigit($stored)) {
            return hash_equals(strtolower($stored), md5($password));
        }
        if (strlen($stored) === 40 && ctype_xdigit($stored)) {
            return hash_equals(strtolower($stored), sha1($password));
        }
        return hash_equals($stored, $password);
    }

    public function login($username, $password, $remember = false) {
        // 参数类型兜底：数组等非字符串直接拒绝，避免 trim()/password_verify() 抛错泄露路径
        if (!is_string($username) || !is_string($password)) return false;
        if (strlen($username) > 64 || strlen($password) > 256) return false;

        $user = $this->db->fetch(
            "SELECT * FROM users WHERE (username = ? OR email = ?) AND status = 'active'",
            [$username, $username]
        );
        if (!$user) {
            // 用户不存在也跑一次 bcrypt，抹平“存在 ~600ms / 不存在 ~200ms”的时序差
            password_verify($password, self::DUMMY_HASH);
            return false;
        }
        if ($this->verifyPassword($password, $user['password'])) {
            if ($user['role'] === 'owner') {
                $this->completeLogin($user, $remember);
                return 'ok';
            }
            $need2fa = $this->db->fetch("SELECT value FROM settings WHERE `key`='login_2fa'");
            $need2fa = is_array($need2fa) ? ($need2fa['value'] ?? '0') : '0';
            if ($need2fa == '1') {
                $_SESSION['login_pending_id'] = $user['id'];
                $_SESSION['login_pending_remember'] = $remember;
                $code = generate_code(6);
                $_SESSION['login_code'] = $code;
                $_SESSION['login_code_time'] = time();
                send_verification_email($user['email'], $code);
                return '2fa';
            }
            $this->completeLogin($user, $remember);
            return 'ok';
        }
        return false;
    }

    public function completeLogin($user, $remember = false) {
        // 登录成功后更换会话 ID，防止会话固定攻击
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            @session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        if ($remember) {
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
            $this->db->insert('remember_tokens', [
                'user_id' => $user['id'],
                'token' => $token,
                'expires_at' => $expires
            ]);
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            setcookie('remember_token', $token, [
                'expires'  => time() + 30 * 86400,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    public function autoLogin() {
        if (isset($_COOKIE['remember_token'])) {
            $row = $this->db->fetch("SELECT * FROM remember_tokens WHERE token = ? AND expires_at > NOW()", [$_COOKIE['remember_token']]);
            if ($row) {
                $user = $this->db->fetch("SELECT * FROM users WHERE id = ? AND status = 'active'", [$row['user_id']]);
                if ($user) {
                    $this->completeLogin($user, false);
                    return true;
                }
            }
        }
        return false;
    }

    public function register($username, $password, $email, $inviteCode) {
        $row = $this->db->fetch("SELECT value FROM settings WHERE `key`='require_invite'");
        $needInvite = is_array($row) ? ($row['value'] ?? '0') : '0';
        if ($needInvite == '1') {
            $inv = $this->db->fetch("SELECT * FROM invite_codes WHERE code = ? AND status = 'unused'", [$inviteCode]);
            if (!$inv) return ['success' => false, 'message' => function_exists('t') ? t('reg_invite_invalid') : '邀请码无效或已使用'];
        }
        $exist = $this->db->fetch("SELECT id FROM users WHERE username = ? OR email = ?", [$username, $email]);
        if ($exist) return ['success' => false, 'message' => function_exists('t') ? t('reg_user_exists') : '用户名或邮箱已存在'];

        $row = $this->db->fetch("SELECT value FROM settings WHERE `key`='require_register_approval'");
        $needApproval = is_array($row) ? ($row['value'] ?? '0') : '0';
        $status = ($needApproval == '1') ? 'pending' : 'active';
        $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $uid = $this->db->insert('users', [
            'username' => $username,
            'password' => $hashed,
            'email'    => $email,
            'status'   => $status
        ]);
        if (isset($inv)) {
            $this->db->update('invite_codes', ['status' => 'used', 'used_by' => $uid, 'used_at' => date('Y-m-d H:i:s')], 'id = ?', [$inv['id']]);
        }
        if ($status === 'pending') {
            $this->notifyAdminsAboutRegistration($username, $email);
        }
        $msg = function_exists('t')
            ? (($status == 'active') ? t('reg_success') : t('reg_pending'))
            : (($status == 'active') ? '注册成功' : '注册成功，等待管理员审核');
        return ['success' => true, 'message' => $msg];
    }

    private function notifyAdminsAboutRegistration($username, $email) {
        $admins = $this->db->fetchAll("SELECT email FROM users WHERE role IN ('admin','owner') AND status = 'active'");
        if (empty($admins)) return;
        $row = $this->db->fetch("SELECT value FROM settings WHERE `key`='reg_notify_subject'");
        $subject = is_array($row) ? ($row['value'] ?? '新用户注册待审核') : '新用户注册待审核';
        $row = $this->db->fetch("SELECT value FROM settings WHERE `key`='reg_notify_body'");
        $bodyTpl = is_array($row) ? ($row['value'] ?? '用户 {username} ({email}) 已注册，请前往后台审核。') : '用户 {username} ({email}) 已注册，请前往后台审核。';
        $body = str_replace(['{username}', '{email}'], [$username, $email], $bodyTpl);
        foreach ($admins as $admin) {
            send_email_smtp($admin['email'], $subject, $body);
        }
    }

    public function logout() {
        if (isset($_COOKIE['remember_token'])) {
            $this->db->query("DELETE FROM remember_tokens WHERE token = ?", [$_COOKIE['remember_token']]);
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            setcookie('remember_token', '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 3600,
                'path'     => $params['path'] ?? '/',
                'secure'   => $params['secure'] ?? false,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
        header('Location: /');
        exit;
    }

    public function isLoggedIn() { return isset($_SESSION['user_id']); }
    public function getUser() {
        return $this->isLoggedIn() ? $this->db->fetch("SELECT * FROM users WHERE id = ?", [$_SESSION['user_id']]) : null;
    }
    public function isAdmin() { return $this->isLoggedIn() && in_array($_SESSION['role'], ['admin', 'owner']); }
    public function isOwner() { return $this->isLoggedIn() && $_SESSION['role'] === 'owner'; }

    public function hasPermission($permission) {
        if (!$this->isLoggedIn()) return false;
        if ($this->isOwner()) return true;
        if (!$this->isAdmin()) return false;
        try {
            $perms = $this->db->fetchAll(
                "SELECT permission FROM admin_permissions WHERE user_id = ?",
                [$_SESSION['user_id']]
            );
        } catch (Exception $e) {
            error_log("权限查询失败: " . $e->getMessage());
            return false;
        }
        $userPerms = array_map('strtolower', array_column($perms, 'permission'));
        return in_array(strtolower($permission), $userPerms, true);
    }

    public function requirePermission($permission) {
        $this->requireAdmin();
        if (!$this->hasPermission($permission)) {
            error_log("管理员 {$_SESSION['username']} 尝试访问需要权限 [{$permission}] 的页面，但被拒绝");
            $this->deny('您没有权限访问此功能');
        }
    }

    private function deny($message = '为何要进入我们的后台你可以加入我们的制作团队') {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="zh"><head><meta charset="UTF-8"><title>拒绝</title></head><body style="margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;background-color:#0b0b0d;color:rgba(255,255,255,.85);font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;text-align:center;padding:40px;"><h1 style="font-size:28px;margin-bottom:12px;">🚫 拒绝访问</h1><p style="color:rgba(150,150,150,.8);">' . htmlspecialchars($message) . '</p></body></html>';
        exit;
    }
    /**
     * 后台未授权访问统一返回 404，避免通过 302/404 差异枚举后台文件。
     */
    private function notFound() {
        http_response_code(404);
        echo '<!DOCTYPE html><html lang="zh"><head><meta charset="UTF-8"><title>404</title></head><body style="margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;background-color:#0b0b0d;color:rgba(255,255,255,.85);font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;text-align:center;padding:40px;"><h1 style="font-size:28px;margin-bottom:12px;">404</h1><p style="color:rgba(150,150,150,.8);">页面不存在</p></body></html>';
        exit;
    }
    public function requireLogin() { if(!$this->isLoggedIn()){ header('Location: /login.php'); exit; } }
    public function requireAdmin() { if(!$this->isAdmin()) $this->notFound(); }
    public function requireOwner() { if(!$this->isLoggedIn()) $this->notFound(); if(!$this->isOwner()) $this->deny(); }

    public function verifyApiToken() {
        $headers = getallheaders();
        $token = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        $token = str_replace('Bearer ', '', $token);
        if (empty($token)) $token = $_POST['api_token'] ?? $_GET['api_token'] ?? '';
        if (empty($token)) return null;
        return $this->db->fetch("SELECT * FROM users WHERE api_key = ? AND status = 'active'", [$token]);
    }
}

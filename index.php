<?php
/**
 * Tpsno 论坛
 * 步骤：1 环境检查 → 2 数据库 → 3 站长账号 → 4 完成
 * 说明：安装数据库使用 install.sql（全部 CREATE TABLE IF NOT EXISTS / INSERT IGNORE，可重复执行）
 */
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
if ($step < 1 || $step > 4) $step = 1;
$error = '';
$success = '';
$configFile = __DIR__ . '/../sys/config.php';
// 当前入口脚本名：兼容 /_setup/index.php 与根目录 /init.php 两种访问方式
$selfScript = basename(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? 'index.php'));

if (!isset($_SESSION['setup_csrf'])) {
    $_SESSION['setup_csrf'] = bin2hex(random_bytes(24));
}
$csrfToken = $_SESSION['setup_csrf'];

// 环境检查项（安装前必须全部通过）
function setup_checks() {
    $storageDir = __DIR__ . '/../storage';
    if (!is_dir($storageDir)) @mkdir($storageDir, 0755, true);
    foreach (['attachments', 'ads', 'nonce', 'ratelimit'] as $sub) {
        if (!is_dir($storageDir . '/' . $sub)) @mkdir($storageDir . '/' . $sub, $sub === 'ratelimit' ? 0700 : 0755, true);
    }
    return [
        'php_version'      => [version_compare(PHP_VERSION, '8.1.0', '>='), 'PHP 版本 >= 8.1', PHP_VERSION],
        'openssl'          => [extension_loaded('openssl'), 'OpenSSL 扩展', null],
        'pdo_mysql'        => [extension_loaded('pdo_mysql'), 'PDO MySQL 扩展', null],
        'mysqli'           => [extension_loaded('mysqli'), 'MySQLi 扩展', null],
        'json'             => [extension_loaded('json'), 'JSON 扩展', null],
        'curl'             => [extension_loaded('curl'), 'cURL 扩展', null],
        'fileinfo'         => [extension_loaded('fileinfo'), 'Fileinfo 扩展', null],
        'mbstring'         => [extension_loaded('mbstring'), 'Mbstring 扩展', null],
        'storage_writable' => [is_dir($storageDir) && is_writable($storageDir), 'storage 目录可写', null],
        'sys_writable'     => [is_dir(__DIR__ . '/../sys') && is_writable(__DIR__ . '/../sys'), 'sys 目录可写（用于生成 config.php）', null],
    ];
}

function setup_strong_password($password) {
    return is_string($password)
        && strlen($password) >= 8
        && strlen($password) <= 256
        && preg_match('/[A-Za-z]/', $password)
        && preg_match('/[0-9]/', $password);
}

// 已安装则锁定整个安装流程（只在安装完成页 step=4 展示成功页）
$already_installed = false;
if (file_exists($configFile) && $step !== 4) {
    $already_installed = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$already_installed) {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = '页面已过期，请刷新后重试';
    } elseif ($step === 1) {
        $checks = setup_checks();
        $failed = [];
        foreach ($checks as $key => $item) {
            if (!$item[0]) $failed[] = $item[1];
        }
        if ($failed) {
            $error = '服务器环境不满足要求：' . implode('、', $failed);
        } else {
            header('Location: ' . $selfScript . '?step=2');
            exit;
        }
    } elseif ($step === 2) {
        $db_host = trim((string)($_POST['db_host'] ?? 'localhost'));
        $db_port = trim((string)($_POST['db_port'] ?? '3306'));
        $db_name = trim((string)($_POST['db_name'] ?? 'tpsno'));
        $db_user = (string)($_POST['db_user'] ?? '');
        $db_pass = (string)($_POST['db_pass'] ?? '');
        if ($db_host === '' || !preg_match('/^\d{1,5}$/', $db_port)) {
            $error = '数据库主机或端口格式不正确';
        } elseif (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $db_name)) {
            $error = '数据库名只能包含字母、数字和下划线';
        } elseif ($db_user === '') {
            $error = '请填写数据库用户名';
        } else {
            try {
                $dsn = "mysql:host={$db_host};port={$db_port};charset=utf8mb4";
                $pdo = new PDO($dsn, $db_user, $db_pass);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db_name}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo->exec("USE `{$db_name}`");
                $sql = file_get_contents(__DIR__ . '/install.sql');
                if ($sql === false) throw new RuntimeException('无法读取 install.sql');
                $sql = preg_replace('/\A\xEF\xBB\xBF/', '', $sql);
                $statements = array_filter(array_map('trim', explode(';', $sql)));
                foreach ($statements as $statement) {
                    if ($statement !== '') $pdo->exec($statement);
                }
                // 初始化默认存储目录
                $storageDir = __DIR__ . '/../storage';
                foreach ([$storageDir, $storageDir . '/attachments', $storageDir . '/ads', $storageDir . '/nonce', $storageDir . '/ratelimit'] as $dir) {
                    if (!is_dir($dir)) @mkdir($dir, $dir === $storageDir . '/ratelimit' ? 0700 : 0755, true);
                }

                $_SESSION['db_config'] = [
                    'host' => $db_host, 'port' => $db_port,
                    'name' => $db_name, 'user' => $db_user, 'pass' => $db_pass
                ];
                header('Location: ' . $selfScript . '?step=3');
                exit;
            } catch (PDOException $e) {
                $error = '数据库连接或安装失败：' . $e->getMessage();
            } catch (Throwable $e) {
                $error = '安装失败：' . $e->getMessage();
            }
        }
    } elseif ($step === 3) {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $email = trim((string)($_POST['email'] ?? ''));
        $invite_code = trim((string)($_POST['invite_code'] ?? ''));
        if (empty($_SESSION['db_config'])) {
            $error = '请先完成第 2 步数据库配置';
        } elseif (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{3,20}$/u', $username)) {
            $error = '用户名需为 3-20 位字母、数字、下划线或中文';
        } elseif (!setup_strong_password($password)) {
            $error = '密码至少 8 位，且需同时包含字母和数字';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = '邮箱格式不正确';
        } elseif (!preg_match('/^[A-Za-z0-9]{4}-[A-Za-z0-9]{3}-[A-Za-z0-9]{3}$/', $invite_code)) {
            $error = '站长邀请码格式应为 xxxx-xxx-xxx';
        } else {
            try {
                $db = $_SESSION['db_config'];
                $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass']);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $exists = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
                $exists->execute([$username, $email]);
                if ($exists->fetch()) {
                    $error = '该用户名或邮箱已存在，请更换';
                } else {
                    $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                    $api_key = bin2hex(random_bytes(32));
                    $stmt = $pdo->prepare("INSERT INTO users (username, password, email, role, invite_code, api_key, status) VALUES (?, ?, ?, 'owner', ?, ?, 'active')");
                    $stmt->execute([$username, $hashed, $email, $invite_code, $api_key]);

                    $selfPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/_setup/index.php');
                    $basePath = preg_replace('#/(?:_setup/)?index\.php$|/init\.php$#', '', $selfPath);
                    $siteUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
                        . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                        . $basePath;
                    $config_content = "<?php\n";
                    // 直接访问 config.php 时返回 404，避免核心配置被直连探测
                    $config_content .= "if (PHP_SAPI !== 'cli' && isset(\$_SERVER['SCRIPT_FILENAME']) && realpath(\$_SERVER['SCRIPT_FILENAME']) === __FILE__) { http_response_code(404); exit; }\n";
                    $config_content .= "define('DB_HOST', " . var_export($db['host'], true) . ");\n";
                    $config_content .= "define('DB_PORT', " . var_export((string)$db['port'], true) . ");\n";
                    $config_content .= "define('DB_NAME', " . var_export($db['name'], true) . ");\n";
                    $config_content .= "define('DB_USER', " . var_export($db['user'], true) . ");\n";
                    $config_content .= "define('DB_PASS', " . var_export($db['pass'], true) . ");\n";
                    $config_content .= "define('SITE_URL', " . var_export($siteUrl, true) . ");\n";
                    $config_content .= "define('ENCRYPTION_KEY', '" . bin2hex(random_bytes(32)) . "');\n";
                    $config_content .= "?>\n";
                    if (@file_put_contents($configFile, $config_content) === false) {
                        $error = '无法写入 sys/config.php，请检查目录权限';
                    } else {
                        @chmod($configFile, 0640);
                        unset($_SESSION['db_config']);
                        header('Location: ' . $selfScript . '?step=4');
                        exit;
                    }
                }
            } catch (PDOException $e) {
                $error = '创建站长账号失败：' . $e->getMessage();
            }
        }
    }
}

if ($step === 4 && !file_exists($configFile)) {
    header('Location: ' . $selfScript . '?step=1');
    exit;
}
if ($step === 3 && empty($_SESSION['db_config']) && !$already_installed && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $step = 2;
    $error = '请先填写数据库配置';
}
$checks = $step === 1 ? setup_checks() : [];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>GameLose 安装向导</title>
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background-color:#f5f8fd; background-image: radial-gradient(760px 380px at 85% -10%, rgba(10,122,214,.10), transparent 62%), linear-gradient(rgba(14,23,38,.03) 1px, transparent 1px), linear-gradient(90deg, rgba(14,23,38,.03) 1px, transparent 1px); background-size:auto,32px 32px,32px 32px; color:#0e1726; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:18px; }
        .container { background:#fff; border-radius:16px; border:1px solid #e2e9f3; box-shadow:0 28px 64px -32px rgba(15,23,42,.38); max-width:600px; width:100%; padding:32px; }
        h1 { font-size:22px; color:#0e1726; margin-bottom:10px; letter-spacing:-.02em; }
        h2 { font-size:18px; margin-bottom:14px; letter-spacing:-.01em; }
        .steps { display:flex; margin-bottom:24px; gap:4px; }
        .step { flex:1; text-align:center; padding:8px 4px; border-bottom:2px solid #eef3fa; color:#93a1b5; font-weight:500; font-size:12.5px; }
        .step.active { border-bottom-color:#0a7ad6; color:#0a7ad6; }
        .step.completed { border-bottom-color:#bcdcf7; color:#0762ab; }
        .form-group { margin-bottom:16px; }
        label { display:block; margin-bottom:7px; color:#5a6b82; font-weight:500; font-size:13.5px; }
        input { width:100%; padding:11px 13px; border:1px solid #e2e9f3; border-radius:10px; font-size:15px; color:#0e1726; background:#fff; transition:.18s; }
        input:focus { outline:none; border-color:#0a7ad6; box-shadow:0 0 0 3px rgba(10,122,214,.14); }
        .btn { display:inline-block; background:linear-gradient(135deg,#0a7ad6,#3d8eea); color:#fff; border:none; padding:11px 28px; border-radius:10px; font-size:14px; font-weight:600; cursor:pointer; transition:.18s; text-decoration:none; }
        .btn:hover { background:linear-gradient(135deg,#0762ab,#2f7ad0); }
        .alert { padding:12px 15px; border-radius:10px; margin-bottom:16px; font-size:13.5px; }
        .alert-error { background:#fdf2f2; color:#b3261e; border:1px solid #f3c3c3; }
        .alert-success { background:#ecfaf4; color:#0a7f5e; border:1px solid #bde8d7; }
        .check-item { display:flex; justify-content:space-between; gap:12px; padding:11px 2px; border-bottom:1px solid #eef3fa; font-size:13.5px; }
        .check-item:last-of-type { border-bottom:none; }
        .pass { color:#0a7f5e; } .fail { color:#b3261e; }
        code { background:#edf3fb; padding:2px 6px; border-radius:5px; font-size:.9em; }
        .hint { color:#667085; font-size:13px; line-height:1.7; margin-top:14px; }
        @media (max-width:560px) {
            body { padding:10px; }
            .container { padding:20px 16px; border-radius:14px; }
            h1 { font-size:19px; }
            .step { font-size:11.5px; }
        }
    </style>
</head>
<body>
<div class="container">
    <h1>GameLose 安装向导</h1>
    <div class="steps">
        <div class="step <?= $step>=1?'completed':'' ?> <?= $step==1?'active':'' ?>">环境检查</div>
        <div class="step <?= $step>=2?'completed':'' ?> <?= $step==2?'active':'' ?>">数据库</div>
        <div class="step <?= $step>=3?'completed':'' ?> <?= $step==3?'active':'' ?>">站长设置</div>
        <div class="step <?= $step>=4?'completed':'' ?> <?= $step==4?'active':'' ?>">完成</div>
    </div>
    <?php if($error): ?><div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if($success): ?><div class="alert alert-success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <?php if ($already_installed): ?>
        <h2>系统已安装</h2>
        <p style="margin:20px 0; color:#667085;">配置文件 <code>sys/config.php</code> 已存在，系统已安装完成。</p>
        <div style="margin:20px 0; padding:15px; background:#fffbeb; border-radius:10px; border:1px solid #fde68a; border-left:4px solid #f59e0b;">
            <p style="color:#b45309; margin:0;">
                <strong>如需重新安装：</strong>请先删除 <code>sys/config.php</code> 文件，然后刷新本页面。安装完成后建议删除 <code>_setup</code> 目录。
            </p>
        </div>
        <a href="../index.php" class="btn">进入系统</a>
    <?php else: ?>

    <?php if($step===1): ?>
        <h2>环境检查</h2>
        <?php foreach ($checks as $item): ?>
            <div class="check-item">
                <span><?= htmlspecialchars($item[1], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="<?= $item[0] ? 'pass' : 'fail' ?>"><?= $item[2] !== null ? htmlspecialchars((string)$item[2], ENT_QUOTES, 'UTF-8') : ($item[0] ? '✓' : '✗') ?></span>
            </div>
        <?php endforeach; ?>
        <form method="POST" style="margin-top:20px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn">下一步</button>
        </form>
    <?php elseif($step===2): ?>
        <h2>数据库配置</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-group"><label>数据库主机</label><input name="db_host" value="localhost" required></div>
            <div class="form-group"><label>端口</label><input name="db_port" value="3306" required></div>
            <div class="form-group"><label>数据库名（仅字母、数字、下划线）</label><input name="db_name" value="tpsno" pattern="[A-Za-z0-9_]+" required></div>
            <div class="form-group"><label>用户名</label><input name="db_user" required></div>
            <div class="form-group"><label>密码</label><input type="password" name="db_pass"></div>
            <button type="submit" class="btn">安装数据库</button>
        </form>
        <p class="hint">将自动创建数据库并导入最新版完整表结构（含论坛、商城、人物介绍、信息箱、支付配置等，共 35 张表），可重复执行。</p>
    <?php elseif($step===3): ?>
        <h2>站长账号设置</h2>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-group"><label>用户名（3-20 位）</label><input name="username" required minlength="3" maxlength="20"></div>
            <div class="form-group"><label>密码（至少 8 位，含字母和数字）</label><input type="password" name="password" required minlength="8"></div>
            <div class="form-group"><label>邮箱</label><input type="email" name="email" required></div>
            <div class="form-group"><label>站长邀请码（格式：xxxx-xxx-xxx）</label><input name="invite_code" pattern="[A-Za-z0-9]{4}-[A-Za-z0-9]{3}-[A-Za-z0-9]{3}" required></div>
            <button type="submit" class="btn">创建站长账号</button>
        </form>
    <?php elseif($step===4): ?>
        <h2>安装完成</h2>
        <p style="margin:20px 0; color:#4a5568;">系统已安装完成，配置文件 <code>sys/config.php</code> 已生成。</p>
        <div style="margin:20px 0; padding:15px; background:#fffbeb; border-radius:10px; border:1px solid #fde68a; border-left:4px solid #f59e0b;">
            <p style="color:#b45309; margin:0;"><strong>安全提示：</strong>请立即删除 <code>_setup</code> 目录，避免安装程序被再次访问。</p>
        </div>
        <a href="../index.php" class="btn">进入官网首页</a>
        <a href="../admin/index.php" class="btn" style="background:#fff;color:#0a7ad6;border:1px solid #bcdcf7;margin-left:8px;">进入后台</a>
    <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>

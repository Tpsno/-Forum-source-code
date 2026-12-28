<?php
require_once 'sys/auth.php';
require_once 'sys/functions.php';
require_once 'bot.php'; // 登录前先通过人机验证
$auth = new Auth();
if ($auth->autoLogin()) {
    header('Location: index.php');
    exit;
}

$step = 0;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = verify_csrf($_POST['csrf_token'] ?? '');
    $ipKey  = 'login_ip:' . ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $rawUsername = $_POST['username'] ?? null;
    $acctKey = 'login_acct:' . strtolower(trim(is_string($rawUsername) ? $rawUsername : ''));
    if (!$csrfOk) {
        $error = t('auth_err_csrf');
    } elseif (isset($_POST['username'])) {
        // 类型兜底：数组注入直接拒，不进 trim / password_verify
        if (!is_string($rawUsername) || !is_string($_POST['password'] ?? null)) {
            $error = t('auth_err_param');
        // 登录限速：同一 IP 10 分钟最多 20 次，同一账号 15 分钟最多 10 次
        } elseif (!rate_limit_hit($ipKey, 20, 600) || !rate_limit_hit($acctKey, 10, 900)) {
            $error = t('auth_err_rate');
        } else {
            $remember = isset($_POST['remember']);
            $result = $auth->login($rawUsername, $_POST['password'], $remember);
            if ($result === 'ok') {
                rate_limit_reset($ipKey);
                rate_limit_reset($acctKey);
                header('Location: index.php');
                exit;
            } elseif ($result === '2fa') {
                $step = 2;
            } else {
                usleep(300000); // 统一失败耗时，降低账号枚举的时间侧信道
                $error = t('auth_err_cred');
            }
        }
    } elseif (isset($_POST['code'])) {
        $rawCode = $_POST['code'];
        if (!is_string($rawCode)) {
            $error = t('auth_err_param');
        } elseif (!rate_limit_hit('2fa:' . ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 5, 600)) {
            $error = t('auth_err_rate');
        } elseif (!empty($_SESSION['login_pending_id'])
            && (int)$rawCode === (int)($_SESSION['login_code'] ?? -1)
            && (time() - (int)($_SESSION['login_code_time'] ?? 0)) <= 300) {
            $user = Database::getInstance()->fetch("SELECT * FROM users WHERE id = ?", [$_SESSION['login_pending_id']]);
            if ($user) {
                $auth->completeLogin($user, $_SESSION['login_pending_remember'] ?? false);
                unset($_SESSION['login_code'], $_SESSION['login_code_time'], $_SESSION['login_pending_id'], $_SESSION['login_pending_remember']);
                header('Location: index.php');
                exit;
            }
            $error = t('auth_err_code');
        } else {
            $error = t('auth_err_code');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('auth_login')) ?> - Tpsno</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="static/style.css">
</head>
<body class="auth-page">
<div class="card">
    <h4 class="title"><?= h(t('auth_login')) ?></h4>

    <?php if ($step === 2): ?>
        <!-- 两步验证码 -->
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <label class="field">
                <span class="input-icon">🔒</span>
                <input type="text" name="code" class="input-field" placeholder="<?= h(t('auth_email_code')) ?>" required autofocus>
            </label>
            <?php if ($error): ?><p class="error-msg"><?= h($error) ?></p><?php endif; ?>
            <button class="btn" type="submit"><?= h(t('auth_verify_btn')) ?></button>
        </form>
    <?php else: ?>
        <!-- 登录表单 -->
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <label class="field" for="logemail">
                <span class="input-icon">@</span>
                <input autocomplete="off" id="logemail" placeholder="Email" class="input-field" name="username" type="text" required autofocus>
            </label>
            <label class="field" for="logpass">
                <svg class="input-icon" viewBox="0 0 500 500" xmlns="http://www.w3.org/2000/svg">
                    <path d="M80 192V144C80 64.47 144.5 0 224 0C303.5 0 368 64.47 368 144V192H384C419.3 192 448 220.7 448 256V448C448 483.3 419.3 512 384 512H64C28.65 512 0 483.3 0 448V256C0 220.7 28.65 192 64 192H80zM144 192H304V144C304 99.82 268.2 64 224 64C179.8 64 144 99.82 144 144V192z"/>
                </svg>
                <input id="logpass" placeholder="Password" class="input-field" name="password" type="password" required>
            </label>
            <div class="remember-row">
                <label><input type="checkbox" name="remember" value="1"> <?= h(t('auth_remember')) ?></label>
                <a class="forgot-link" href="forgot_password.php"><?= h(t('auth_forgot')) ?></a>
            </div>
            <?php if ($error): ?><p class="error-msg"><?= h($error) ?></p><?php endif; ?>
            <button class="btn" type="submit"><?= h(t('auth_login_btn')) ?></button>
            <a class="btn-link" href="register.php"><?= h(t('auth_no_account')) ?></a>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
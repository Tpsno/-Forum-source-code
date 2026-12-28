<?php
require_once 'sys/auth.php';
require_once 'sys/functions.php';
require_once 'bot.php'; // 注册前先通过人机验证
$auth = new Auth();
$db = Database::getInstance();
$registered = false;
$msg = '';
$error = '';
$cooldown = 0;

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['change_email'])) {
    clear_email_code('register');
    redirect('register.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = verify_csrf($_POST['csrf_token'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    if (!$csrfOk) {
        $error = t('auth_err_csrf');
    } elseif (isset($_POST['send_code'])) {
        // 第一步直接提交邮箱；第二步“重新发送”沿用会话中已校验过的邮箱
        $resend = email_code_entry('register');
        $emailRaw = $resend ? ($resend['email'] ?? '') : ($_POST['email'] ?? null);
        $email = is_string($emailRaw) ? trim($emailRaw) : '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
            $error = t('reg_enter_email');
        } elseif ($db->fetch("SELECT id FROM users WHERE email = ?", [$email])) {
            $error = t('reg_email_used');
        } else {
            $sent = send_email_code('register', $email, $ip);
            if (!empty($sent['ok'])) {
                $msg = t('reg_code_sent') . $email;
                $cooldown = (int)($sent['wait'] ?? 0);
            } elseif (($sent['error'] ?? '') === 'cooldown') {
                $error = t('auth_code_cooldown', ['s' => (int)($sent['wait'] ?? 1)]);
                $cooldown = (int)($sent['wait'] ?? 0);
            } elseif (($sent['error'] ?? '') === 'mail') {
                $error = t('reg_mail_fail');
            } else {
                $error = t('auth_err_rate');
            }
        }
    } elseif (isset($_POST['register'])) {
        $code     = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
        $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $invite   = is_string($_POST['invite'] ?? null) ? trim($_POST['invite']) : '';
        $paramOk  = is_string($_POST['code'] ?? null)
                 && is_string($_POST['username'] ?? null)
                 && is_string($_POST['password'] ?? null);
        $entry = email_code_entry('register');

        if (!$paramOk) {
            $error = t('auth_err_param');
        } elseif (!$entry || empty($entry['code']) || empty($entry['time']) || time() - (int)$entry['time'] > EMAIL_CODE_TTL) {
            $error = t('reg_code_expired');
        } elseif (!rate_limit_hit('reg_code:' . $ip, 10, 600)) {
            $error = t('auth_err_rate');
        } elseif (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{2,20}$/u', $username)) {
            $error = t('reg_username_invalid');
        } elseif (!is_strong_password($password)) {
            $error = t('reg_password_weak');
        } elseif (!verify_email_code('register', $code)) {
            $error = t('auth_err_code');
        } else {
            $res = $auth->register($username, $password, (string)($entry['email'] ?? ''), $invite);
            if ($res['success']) {
                clear_email_code('register');
                $registered = true;
                $msg = $res['message'];
            } else {
                $error = $res['message'];
            }
        }
    }
}

$entry = email_code_entry('register');
$hasCode = $entry && !empty($entry['code']);
if ($cooldown <= 0 && $hasCode) {
    $cooldown = email_code_cooldown_left('register');
}
$codeExpired = $hasCode && (time() - (int)$entry['time'] > EMAIL_CODE_TTL);
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('auth_register')) ?> - Tpsno</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="static/style.css">
</head>
<body class="auth-page">
<div class="card">
    <h4 class="title"><?= h(t('auth_register')) ?></h4>

    <?php if ($registered): ?>
        <p class="success-msg"><?= h($msg) ?></p>
        <a href="login.php" class="btn" style="display:inline-block; margin-top:10px;"><?= h(t('auth_go_login')) ?></a>
    <?php elseif ($hasCode): ?>
        <!-- 第二步：输入验证码、用户名、密码 -->
        <?php if ($msg): ?><p class="success-msg"><?= h($msg) ?></p><?php endif; ?>
        <?php if ($codeExpired): ?><p class="error-msg"><?= h(t('reg_code_expired')) ?></p><?php endif; ?>
        <form method="POST" data-once>
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="register" value="1">
            <label class="field">
                <span class="input-icon">@</span>
                <input type="email" class="input-field" value="<?= h($entry['email'] ?? '') ?>" readonly>
            </label>
            <label class="field">
                <span class="input-icon"><?= h(t('auth_email_code')) ?></span>
                <input type="text" name="code" class="input-field" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="<?= h(t('auth_email_code')) ?>" required autofocus>
            </label>
            <label class="field">
                <span class="input-icon"><?= h(t('auth_username')) ?></span>
                <input type="text" name="username" class="input-field" placeholder="<?= h(t('auth_username')) ?>" required>
            </label>
            <label class="field">
                <svg class="input-icon" viewBox="0 0 500 500"><path d="M80 192V144C80 64.47 144.5 0 224 0C303.5 0 368 64.47 368 144V192H384C419.3 192 448 220.7 448 256V448C448 483.3 419.3 512 384 512H64C28.65 512 0 483.3 0 448V256C0 220.7 28.65 192 64 192H80zM144 192H304V144C304 99.82 268.2 64 224 64C179.8 64 144 99.82 144 144V192z"/></svg>
                <input type="password" name="password" class="input-field" placeholder="<?= h(t('auth_password')) ?>" required>
            </label>
            <label class="field">
                <span class="input-icon"><?= h(t('auth_invite')) ?></span>
                <input type="text" name="invite" class="input-field" placeholder="<?= h(t('auth_invite')) ?>">
            </label>
            <?php if ($error): ?><p class="error-msg"><?= h($error) ?></p><?php endif; ?>
            <button type="submit" class="btn" data-loading-label="<?= h(t('auth_submitting')) ?>"><?= h(t('auth_register_btn')) ?></button>
        </form>
        <form method="POST" data-once style="margin-top:10px;">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="send_code" value="1">
            <button type="submit" class="btn btn-outline auth-resend-btn"
                    data-cooldown-btn
                    data-remaining="<?= (int)$cooldown ?>"
                    data-idle-label="<?= h(t('auth_send_code_again')) ?>"
                    data-wait-label="<?= h(t('auth_send_code_countdown', ['s' => '{s}'])) ?>"
                    data-loading-label="<?= h(t('auth_sending')) ?>"
                    <?= $cooldown > 0 ? 'disabled' : '' ?>><?= h($cooldown > 0 ? t('auth_send_code_countdown', ['s' => (int)$cooldown]) : t('auth_send_code_again')) ?></button>
        </form>
        <a href="register.php?change_email=1" class="btn-link" style="margin-top:12px;"><?= h(t('auth_change_email')) ?></a>
    <?php else: ?>
        <!-- 第一步：输入邮箱 -->
        <form method="POST" data-once>
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="send_code" value="1">
            <label class="field">
                <span class="input-icon"><?= h(t('auth_email')) ?></span>
                <input type="email" name="email" class="input-field" placeholder="<?= h(t('auth_email_ph')) ?>" required autofocus>
            </label>
            <?php if ($error): ?><p class="error-msg"><?= h($error) ?></p><?php endif; ?>
            <button type="submit" class="btn"
                    data-cooldown-btn
                    data-remaining="<?= (int)$cooldown ?>"
                    data-idle-label="<?= h(t('auth_send_code')) ?>"
                    data-wait-label="<?= h(t('auth_send_code_countdown', ['s' => '{s}'])) ?>"
                    data-loading-label="<?= h(t('auth_sending')) ?>"
                    <?= $cooldown > 0 ? 'disabled' : '' ?>><?= h($cooldown > 0 ? t('auth_send_code_countdown', ['s' => (int)$cooldown]) : t('auth_send_code')) ?></button>
        </form>
        <?php if ($msg): ?><p class="success-msg"><?= h($msg) ?></p><?php endif; ?>
    <?php endif; ?>

    <?php if (!$registered): ?>
        <a href="login.php" class="btn-link" style="margin-top:15px;"><?= h(t('auth_has_account')) ?></a>
    <?php endif; ?>
</div>
<script>
(function () {
    // 发送按钮倒计时：冷却期内禁用，避免连续点击堆积多封邮件
    document.querySelectorAll('[data-cooldown-btn]').forEach(function (btn) {
        var remain = parseInt(btn.getAttribute('data-remaining') || '0', 10);
        var idle = btn.getAttribute('data-idle-label') || btn.textContent;
        var waitTpl = btn.getAttribute('data-wait-label') || '({s}s)';
        var loading = btn.getAttribute('data-loading-label') || idle;
        btn._idleLabel = idle;
        function render() {
            if (remain > 0) {
                btn.disabled = true;
                btn.classList.add('is-cooling');
                btn.textContent = waitTpl.replace('{s}', remain);
            } else {
                btn.disabled = false;
                btn.classList.remove('is-cooling');
                btn.textContent = idle;
            }
        }
        btn._renderCooldown = render;
        render();
        setInterval(function () {
            if (remain > 0) { remain -= 1; render(); }
        }, 1000);
        btn._startCooldown = function (sec) {
            remain = parseInt(sec, 10) || 0;
            render();
        };
    });
    // 防重复提交：提交后立即禁用按钮，防止连点发出多次请求
    document.querySelectorAll('form[data-once]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (form.getAttribute('data-submitting') === '1') {
                e.preventDefault();
                return;
            }
            form.setAttribute('data-submitting', '1');
            var btn = e.submitter || form.querySelector('button[type="submit"]');
            if (btn) {
                btn.disabled = true;
                var label = btn.getAttribute('data-loading-label');
                if (label) btn.textContent = label;
            }
        });
    });
})();
</script>
</body>
</html>

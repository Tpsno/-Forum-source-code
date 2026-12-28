<?php
require_once 'sys/auth.php';
require_once 'sys/functions.php';
require_once 'bot.php'; // 找回密码前先通过人机验证
$auth = new Auth();
if ($auth->isLoggedIn()) {
    header('Location: member/security.php');
    exit;
}
$db = Database::getInstance();
$done = false;
$msg = '';
$error = '';
$cooldown = 0;

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['restart'])) {
    clear_email_code('reset');
    redirect('forgot_password.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = verify_csrf($_POST['csrf_token'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $entry = email_code_entry('reset');

    if (!$csrfOk) {
        $error = t('auth_err_csrf');
    } elseif (isset($_POST['send_code'])) {
        $resend = email_code_entry('reset');
        $emailRaw = $resend ? ($resend['email'] ?? '') : ($_POST['email'] ?? null);
        $email = is_string($emailRaw) ? trim($emailRaw) : '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
            $error = t('reg_enter_email');
        } else {
            $user = $db->fetch("SELECT id, status FROM users WHERE email = ?", [$email]);
            if (!$user) {
                $error = t('reset_email_not_found');
            } elseif ($user['status'] !== 'active') {
                $error = t('reset_email_unavailable');
            } else {
                $sent = send_email_code('reset', $email, $ip, ['uid' => (int)$user['id']]);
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
        }
    } elseif (isset($_POST['reset_password'])) {
        $code     = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirm  = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
        $paramOk  = is_string($_POST['code'] ?? null)
                 && is_string($_POST['password'] ?? null)
                 && is_string($_POST['password2'] ?? null);

        if (!$paramOk) {
            $error = t('auth_err_param');
        } elseif (!$entry || empty($entry['code']) || empty($entry['time']) || time() - (int)$entry['time'] > EMAIL_CODE_TTL) {
            $error = t('reg_code_expired');
        } elseif (!rate_limit_hit('reset_code:' . $ip, 10, 600)) {
            $error = t('auth_err_rate');
        } elseif (!is_strong_password($password)) {
            $error = t('reg_password_weak');
        } elseif (!hash_equals($password, $confirm)) {
            $error = t('auth_pw_mismatch');
        } elseif (!verify_email_code('reset', $code)) {
            $error = t('auth_err_code');
        } else {
            $user = $db->fetch("SELECT id FROM users WHERE id = ? AND email = ? AND status = 'active'", [(int)($entry['uid'] ?? 0), (string)($entry['email'] ?? '')]);
            if (!$user) {
                $error = t('reset_email_not_found');
            } else {
                $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $db->update('users', ['password' => $hashed], 'id = ?', [$user['id']]);
                try {
                    $db->query("DELETE FROM remember_tokens WHERE user_id = ?", [$user['id']]);
                } catch (Exception $e) { /* 旧库无此表时忽略 */ }
                clear_email_code('reset');
                $done = true;
                $msg = t('reset_done');
            }
        }
    }
}

$entry = email_code_entry('reset');
$hasCode = $entry && !empty($entry['code']);
if ($cooldown <= 0 && $hasCode) {
    $cooldown = email_code_cooldown_left('reset');
}
$codeExpired = $hasCode && (time() - (int)$entry['time'] > EMAIL_CODE_TTL);
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('forgot_title')) ?> - Tpsno</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="static/style.css">
</head>
<body class="auth-page">
<div class="card">
    <h4 class="title"><?= h(t('forgot_title')) ?></h4>

    <?php if ($done): ?>
        <p class="success-msg"><?= h($msg) ?></p>
        <a href="login.php" class="btn" style="display:inline-block; margin-top:10px;"><?= h(t('auth_go_login')) ?></a>
    <?php elseif ($hasCode): ?>
        <p class="auth-sub"><?= h(t('forgot_desc')) ?></p>
        <?php if ($msg): ?><p class="success-msg"><?= h($msg) ?></p><?php endif; ?>
        <?php if ($codeExpired): ?><p class="error-msg"><?= h(t('reg_code_expired')) ?></p><?php endif; ?>
        <form method="POST" data-once>
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="reset_password" value="1">
            <label class="field">
                <span class="input-icon">@</span>
                <input type="email" class="input-field" value="<?= h($entry['email'] ?? '') ?>" readonly>
            </label>
            <label class="field">
                <span class="input-icon"><?= h(t('auth_email_code')) ?></span>
                <input type="text" name="code" class="input-field" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="<?= h(t('auth_email_code')) ?>" required autofocus>
            </label>
            <label class="field">
                <svg class="input-icon" viewBox="0 0 500 500"><path d="M80 192V144C80 64.47 144.5 0 224 0C303.5 0 368 64.47 368 144V192H384C419.3 192 448 220.7 448 256V448C448 483.3 419.3 512 384 512H64C28.65 512 0 483.3 0 448V256C0 220.7 28.65 192 64 192H80zM144 192H304V144C304 99.82 268.2 64 224 64C179.8 64 144 99.82 144 144V192z"/></svg>
                <input type="password" name="password" class="input-field" placeholder="<?= h(t('reset_new_password_ph')) ?>" required>
            </label>
            <label class="field">
                <svg class="input-icon" viewBox="0 0 500 500"><path d="M80 192V144C80 64.47 144.5 0 224 0C303.5 0 368 64.47 368 144V192H384C419.3 192 448 220.7 448 256V448C448 483.3 419.3 512 384 512H64C28.65 512 0 483.3 0 448V256C0 220.7 28.65 192 64 192H80zM144 192H304V144C304 99.82 268.2 64 224 64C179.8 64 144 99.82 144 144V192z"/></svg>
                <input type="password" name="password2" class="input-field" placeholder="<?= h(t('auth_confirm_password')) ?>" required>
            </label>
            <?php if ($error): ?><p class="error-msg"><?= h($error) ?></p><?php endif; ?>
            <button type="submit" class="btn" data-loading-label="<?= h(t('auth_submitting')) ?>"><?= h(t('forgot_reset_btn')) ?></button>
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
        <a href="forgot_password.php?restart=1" class="btn-link" style="margin-top:12px;"><?= h(t('reset_back_email')) ?></a>
    <?php else: ?>
        <p class="auth-sub"><?= h(t('forgot_desc')) ?></p>
        <form method="POST" data-once>
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="send_code" value="1">
            <label class="field">
                <span class="input-icon">@</span>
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

    <?php if (!$done): ?>
        <a href="login.php" class="btn-link" style="margin-top:15px;"><?= h(t('auth_has_account')) ?></a>
    <?php endif; ?>
</div>
<script>
(function () {
    document.querySelectorAll('[data-cooldown-btn]').forEach(function (btn) {
        var remain = parseInt(btn.getAttribute('data-remaining') || '0', 10);
        var idle = btn.getAttribute('data-idle-label') || btn.textContent;
        var waitTpl = btn.getAttribute('data-wait-label') || '({s}s)';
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
        render();
        setInterval(function () {
            if (remain > 0) { remain -= 1; render(); }
        }, 1000);
    });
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

<?php
require_once __DIR__ . '/sys/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 如果已经通过验证，直接返回（有效期 2 小时）
if (!empty($_SESSION['human_verified'])) {
    $passedAt = (int)($_SESSION['human_verified_ts'] ?? 0);
    if ($passedAt > 0 && time() - $passedAt < 7200) {
        $_SESSION['human_verified_ts'] = time();
        return;
    }
    unset($_SESSION['human_verified'], $_SESSION['human_verified_ts']);
}

// 处理验证提交
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['captcha_input'])) {
    $ipKey = 'captcha:' . ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (!rate_limit_hit($ipKey, 8, 600)) {
        $error = t('auth_captcha_err');
    } else {
        $rawInput  = $_POST['captcha_input'] ?? null;
        $userInput = is_string($rawInput) ? strtoupper(trim($rawInput)) : '';
        $correct   = strtoupper((string)($_SESSION['captcha_code'] ?? ''));
        $fresh     = isset($_SESSION['captcha_time']) && (time() - (int)$_SESSION['captcha_time']) <= 300;
        if ($correct !== '' && $fresh && $userInput !== '' && hash_equals($correct, $userInput)) {
            unset($_SESSION['captcha_code']);
            $_SESSION['human_verified'] = true;
            $_SESSION['human_verified_ts'] = time();
            rate_limit_reset($ipKey);
            // 重定向到当前页面（防止刷新重复提交）
            $back = str_replace(["\r", "\n"], '', (string)($_SERVER['REQUEST_URI'] ?? '/'));
            header('Location: ' . $back);
            exit;
        } else {
            $error = t('auth_captcha_err');
        }
    }
}
$captchaSrc = site_relative('captcha.php');
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h(t('bot_page_title')) ?> - <?= h(t('site_brand')) ?></title>
    <style>
        :root { --brand: #4e7dff; --text: rgba(255,255,255,.85); --muted: rgba(150,150,150,.8); --border: rgba(255,255,255,.12); }
        * { box-sizing: border-box; }
        html { color-scheme: dark; }
        body { background-color: #0b0b0d; background-image: radial-gradient(900px 520px at 80% -12%, rgba(78,125,255,.16), transparent 62%), radial-gradient(700px 420px at 4% 2%, rgba(255,255,255,.05), transparent 60%); color: var(--text); font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 18px; }
        .box { width: 100%; max-width: 388px; background: rgba(10,10,12,.85); border: 1px solid rgba(255,255,255,.10); border-radius: 18px; padding: 30px 22px; text-align: center; box-shadow: 0 0 0 1px rgba(255,255,255,.065), 0 8px 40px rgba(10,10,10,.45); backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px); }
        h1 { font-size: 19px; font-weight: 600; letter-spacing: -.02em; color: #f2f2f4; margin: 0 0 10px; }
        p { color: var(--muted); font-size: 13.5px; margin: 0; line-height: 1.6; }
        .captcha-img { border: 0; border-radius: 10px; margin: 16px 0 4px; cursor: pointer; background: rgba(255,255,255,.07); max-width: 100%; box-shadow: inset 0 0 0 1px rgba(255,255,255,.12); }
        input { padding: 11px 14px; background: rgba(255,255,255,.075); border: 1px solid transparent; color: #f2f2f4; border-radius: 10px; text-align: center; font-size: 18px; letter-spacing: .3em; width: 156px; max-width: 100%; outline: none; transition: .15s; }
        input:focus { box-shadow: 0 0 0 2px rgba(78,125,255,.6); background: rgba(255,255,255,.075); }
        button { padding: 12px 30px; background: #4e7dff; border: 0; border-radius: 9999px; color: #fff; font-weight: 500; font-size: 14px; cursor: pointer; margin-top: 14px; transition: .15s; }
        button:hover { background: #6b92ff; }
        button:active { scale: .97; }
        .error { color: #fca5a5; margin-bottom: 10px; font-size: 13px; }
        .hint { margin-top: 16px; font-size: 12.5px; color: rgba(255,255,255,.25); }
    </style>
</head>
<body>
<div class="box">
    <h1><?= h(t('site_brand')) ?> <?= h(t('bot_verify')) ?></h1>
    <p><?= h(t('bot_enter_code')) ?></p>
    <img class="captcha-img" src="<?= h($captchaSrc) ?>?t=<?= time() ?>" alt="<?= h(t('bot_captcha_alt')) ?>" onclick="this.src='<?= h($captchaSrc) ?>?t='+Date.now()">
    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="POST">
        <input type="text" name="captcha_input" maxlength="4" autocomplete="off" autofocus>
        <br>
        <button type="submit"><?= h(t('auth_verify_btn')) ?></button>
    </form>
    <p class="hint"><?= h(t('bot_refresh_hint')) ?></p>
</div>
</body>
</html>
<?php exit; ?>

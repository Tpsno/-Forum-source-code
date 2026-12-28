<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_payments');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

$fields = ['epay_enabled', 'epay_version', 'epay_apiurl', 'epay_pid', 'epay_key', 'epay_platform_public_key', 'epay_merchant_private_key'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    $version = ($_POST['epay_version'] ?? 'v2') === 'v1' ? 'v1' : 'v2';
    $values = [
        'epay_enabled' => isset($_POST['epay_enabled']) ? '1' : '0',
        'epay_version' => $version,
        'epay_apiurl' => trim($_POST['epay_apiurl'] ?? ''),
        'epay_pid' => trim($_POST['epay_pid'] ?? ''),
        'epay_key' => trim($_POST['epay_key'] ?? ''),
        'epay_platform_public_key' => trim($_POST['epay_platform_public_key'] ?? ''),
        'epay_merchant_private_key' => trim($_POST['epay_merchant_private_key'] ?? ''),
    ];
    foreach ($values as $key => $value) {
        $db->query("INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?", [$key, $value, $value]);
    }
    setFlash('success', '支付配置已保存');
    redirect('payments.php');
}

$config = [];
$rows = $db->fetchAll("SELECT `key`, `value` FROM settings WHERE `key` LIKE 'epay_%'");
foreach ($rows as $r) $config[$r['key']] = $r['value'];
$config = array_merge([
    'epay_enabled' => '0', 'epay_version' => 'v2', 'epay_apiurl' => '', 'epay_pid' => '',
    'epay_key' => '', 'epay_platform_public_key' => '', 'epay_merchant_private_key' => 'REDACTED_CONFIG_VALUE'
], $config);
$version = $config['epay_version'] === 'v1' ? 'v1' : 'v2';
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>支付管理 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>支付管理（易支付）</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <div class="card">
        <p style="color:var(--text-secondary); font-size:0.9em;">
            支持「V1（MD5 签名，只需商户密钥 key）」与「V2（RSA 签名，需平台公钥 + 商户私钥）」两种对接方式，请按你的支付平台提供的版本选择。
        </p>
    </div>

    <div class="card">
        <h3>支付设置</h3>
        <form method="POST">
            <input type="hidden" name="save" value="1">

            <div class="form-group">
                <label><input type="checkbox" name="epay_enabled" value="1" <?= $config['epay_enabled'] == '1' ? 'checked' : '' ?>> 启用支付</label>
            </div>

            <div class="form-group">
                <label>接口版本</label>
                <div style="display:flex; gap:20px;">
                    <label><input type="radio" name="epay_version" value="v1" <?= $version === 'v1' ? 'checked' : '' ?>> V1（MD5，仅需商户密钥）</label>
                    <label><input type="radio" name="epay_version" value="v2" <?= $version === 'v2' ? 'checked' : '' ?>> V2（RSA，需平台公钥+商户私钥）</label>
                </div>
            </div>

            <div class="form-group">
                <label>支付接口地址（apiurl）</label>
                <input type="text" name="epay_apiurl" class="form-input" value="<?= h($config['epay_apiurl']) ?>" placeholder="http://pay.xxx.com/ 或 https://zf.senwtech.cn/">
            </div>
            <div class="form-group">
                <label>商户ID（pid）</label>
                <input type="text" name="epay_pid" class="form-input" value="<?= h($config['epay_pid']) ?>" placeholder="1000">
            </div>

            <div id="v1_fields" <?= $version === 'v1' ? '' : 'style="display:none;"' ?>>
                <div class="form-group">
                    <label>商户密钥（key，V1 签名密钥）</label>
                    <input type="text" name="epay_key" class="form-input" value="<?= h($config['epay_key']) ?>" placeholder="89unJUB8HZ54Hj7x4nUj56HN4nUzUJ8i">
                </div>
            </div>

            <div id="v2_fields" <?= $version === 'v2' ? '' : 'style="display:none;"' ?>>
                <div class="form-group">
                    <label>平台公钥（platform_public_key）</label>
                    <textarea name="epay_platform_public_key" class="form-input" rows="5" placeholder="MIIBIjANBgkqhkiG9w0BAQEFAAOC..."><?= h($config['epay_platform_public_key']) ?></textarea>
                </div>
                <div class="form-group">
                    <label>商户私钥（merchant_private_key）</label>
                    <textarea name="epay_merchant_private_key" class="form-input" rows="8" placeholder="MIIEvQIBADANBgkqhkiG9w0BAQEF..."><?= h($config['epay_merchant_private_key']) ?></textarea>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">保存设置</button>
        </form>
    </div>
</div>
<script>
(function () {
    var v1 = document.getElementById('v1_fields');
    var v2 = document.getElementById('v2_fields');
    document.querySelectorAll('input[name="epay_version"]').forEach(function (r) {
        r.addEventListener('change', function () {
            var isV1 = this.value === 'v1';
            v1.style.display = isV1 ? '' : 'none';
            v2.style.display = isV1 ? 'none' : '';
        });
    });
})();
</script>
</body>
</html>
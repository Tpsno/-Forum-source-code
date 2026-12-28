<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
require_once '../sys/pay.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$userId = $_SESSION['user_id'];

$config = epay_config();
$gateway = new PayGateway($config);

$productId = (int)($_GET['product_id'] ?? $_POST['product_id'] ?? 0);
$kind = $_GET['kind'] ?? $_POST['kind'] ?? '';

$product = $db->fetch("SELECT p.*, c.name AS cat_name FROM shop_products p LEFT JOIN shop_categories c ON p.category_id=c.id WHERE p.id=? AND p.status='on'", [$productId]);
$error = '';

if (!$product) {
    $error = t('pay_product_off');
} elseif ($product['type'] === 'app') {
    if ($kind === 'direct' && empty($product['allow_direct'])) $error = t('pay_no_direct');
    if ($kind === 'card' && empty($product['allow_card'])) $error = t('pay_no_card');
    if ($kind !== 'direct' && $kind !== 'card') $error = t('pay_invalid_kind');
} else {
    $kind = 'virtual';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    if ($config['enabled'] !== '1' || !$gateway->isConfigured()) {
        $error = t('pay_not_ready');
    } else {
        $channel = $_POST['channel'] ?? 'alipay';
        if (!in_array($channel, ['alipay','wxpay','qqpay','bank'])) $channel = 'alipay';

        $orderNo = date('YmdHis') . str_pad(mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $db->insert('orders', [
            'order_no'     => $orderNo,
            'user_id'      => $userId,
            'product_id'   => $product['id'],
            'product_name' => $product['name'],
            'pay_kind'     => $kind,
            'channel'      => $channel,
            'amount'       => $product['price'],
            'status'       => 'pending'
        ]);

        $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
        $base = epay_base_url();
        $params = [
            'type'        => $channel,
            'out_trade_no'=> $orderNo,
            'name'        => $product['name'],
            'money'       => number_format((float)$product['price'], 2, '.', ''),
            'notify_url'  => $base . $dir . '/pay_notify.php',
            'return_url'  => $base . $dir . '/pay_return.php',
        ];
        try {
            $link = $gateway->getPayLink($params);
            header('Location: ' . $link);
            exit;
        } catch (Exception $e) {
            $error = t('pay_launch_fail') . $e->getMessage();
        }
    }
}

$kindLabels = ['direct' => t('pay_kind_direct'), 'card' => t('pay_kind_card'), 'virtual' => t('pay_kind_virtual')];
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= h(t('pay_title')) ?> - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2><?= h(t('pay_title')) ?></h2><a href="store.php"><?= h(t('pay_back_store')) ?></a></div>
<div class="container">
    <?php if ($error): ?><div class="flash-msg flash-error"><?= h($error) ?></div><?php endif; ?>

    <?php if (!$error): ?>
    <div class="card">
        <h3><?= h($product['name']) ?></h3>
        <p style="color:var(--text-secondary);"><?= h($product['description'] ?? '') ?></p>
        <p><?= h(t('pay_buy_kind')) ?>：<?= h($kindLabels[$kind] ?? $kind) ?></p>
        <?php if ($product['type'] === 'app'): ?>
            <p><?= h(t('pay_duration')) ?>：<?= $product['days'] > 0 ? h(t('store_days', ['n' => $product['days']])) : h(t('store_permanent')) ?></p>
        <?php endif; ?>
        <p class="price" style="color:var(--accent); font-weight:bold; font-size:1.3em;"><?= h(t('pay_amount_due')) ?>￥<?= $product['price'] ?></p>

        <form method="POST">
            <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
            <input type="hidden" name="kind" value="<?= $kind ?>">
            <div class="form-group">
                <label><?= h(t('pay_method')) ?></label>
                <div style="display:flex; gap:15px;">
                    <label><input type="radio" name="channel" value="alipay" checked> <?= h(t('pay_alipay')) ?></label>
                    <label><input type="radio" name="channel" value="wxpay"> <?= h(t('pay_wxpay')) ?></label>
                    <label><input type="radio" name="channel" value="qqpay"> <?= h(t('pay_qqpay')) ?></label>
                    <label><input type="radio" name="channel" value="bank"> <?= h(t('pay_bank')) ?></label>
                </div>
            </div>
            <button class="btn btn-primary"><?= h(t('pay_btn')) ?></button>
        </form>
    </div>
    <?php endif; ?>
</div>
</body>
</html>
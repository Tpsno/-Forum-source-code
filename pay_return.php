<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
require_once '../sys/pay.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$userId = $_SESSION['user_id'];

$params = array_merge($_GET, $_POST);
$orderNo = $params['out_trade_no'] ?? '';
$order = $orderNo ? $db->fetch("SELECT * FROM orders WHERE order_no=? AND user_id=?", [$orderNo, $userId]) : null;

// 安全兜底：若跳回时订单仍为待支付，则尝试验签并补发货
if ($order && $order['status'] === 'pending') {
    $gateway = new PayGateway(epay_config());
    $tradeSuccess = (isset($params['trade_status']) && $params['trade_status'] === 'TRADE_SUCCESS')
        || (isset($params['status']) && (string)$params['status'] === '1');
    if ($tradeSuccess && $gateway->verify($params)) {
        fulfill_order($db, $order, $params['trade_no'] ?? '');
        $order = $db->fetch("SELECT * FROM orders WHERE order_no=? ", [$orderNo]);
    }
}
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= h(t('pr_title')) ?> - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2><?= h(t('pr_title')) ?></h2><div><a href="store.php"><?= h(t('nav_store')) ?></a> <a href="orders.php"><?= h(t('nav_orders')) ?></a></div></div>
<div class="container">
    <div class="card" style="text-align:center; padding:40px;">
        <?php if (!$order): ?>
            <h2 style="color:var(--danger);"><?= h(t('pr_not_found')) ?></h2>
        <?php elseif ($order['status'] === 'paid'): ?>
            <h2 style="color:var(--success);"><?= h(t('pr_success')) ?></h2>
            <p><?= h(t('pr_order_no')) ?><?= h($order['order_no']) ?></p>
            <p><a href="orders.php" class="btn btn-primary"><?= h(t('pr_view_orders')) ?></a></p>
        <?php else: ?>
            <h2 style="color:#f59e0b;"><?= h(t('pr_processing')) ?></h2>
            <p><?= h(t('pr_order_no')) ?><?= h($order['order_no']) ?></p>
            <p style="color:var(--text-secondary);"><?= h(t('pr_pending_hint')) ?></p>
            <p><a href="orders.php" class="btn btn-primary"><?= h(t('nav_orders')) ?></a></p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
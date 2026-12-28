<?php
/**
 * 易支付异步通知回调（无需登录）
 * 验证签名 -> 校验订单 -> 发货 -> 返回 success
 */
require_once '../sys/database.php';
require_once '../sys/functions.php';
require_once '../sys/pay.php';

$db = Database::getInstance();
$gateway = new PayGateway(epay_config());
$params = array_merge($_GET, $_POST);

if (!$gateway->verify($params)) {
    echo 'fail';
    exit;
}

$tradeSuccess = (isset($params['trade_status']) && $params['trade_status'] === 'TRADE_SUCCESS')
    || (isset($params['status']) && (string)$params['status'] === '1');

if (!$tradeSuccess) {
    echo 'fail';
    exit;
}

$orderNo = $params['out_trade_no'] ?? '';
$tradeNo = $params['trade_no'] ?? '';
$order = $db->fetch("SELECT * FROM orders WHERE order_no=?", [$orderNo]);
if (!$order) {
    echo 'fail';
    exit;
}

// 金额校验（如网关返回了金额）
if (isset($params['money']) && (float)$params['money'] != (float)$order['amount']) {
    echo 'fail';
    exit;
}

if ($order['status'] === 'pending') {
    fulfill_order($db, $order, $tradeNo);
}

echo 'success';
exit;
<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$userId = $_SESSION['user_id'];

$orders = $db->fetchAll("SELECT * FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 200", [$userId]);
$drows = $db->fetchAll("SELECT od.* FROM order_deliveries od JOIN orders o ON od.order_id=o.id WHERE o.user_id=? ORDER BY od.id", [$userId]);
$deliveries = [];
foreach ($drows as $d) $deliveries[$d['order_id']][] = $d['content'];

$kindLabels = ['direct' => t('pay_kind_direct'), 'card' => t('pay_kind_card'), 'virtual' => t('pay_kind_virtual')];
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= h(t('o_title')) ?> - <?= h(t('site_brand')) ?></title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2><?= h(t('o_title')) ?></h2><div><a href="store.php"><?= h(t('nav_store')) ?></a> <a href="index.php"><?= h(t('nav_member')) ?></a></div></div>
<div class="container">
    <h3><?= h(t('o_records', ['n' => count($orders)])) ?></h3>
    <?php if (empty($orders)): ?><div class="card"><p style="color:var(--text-secondary);"><?= h(t('o_empty')) ?></p></div><?php endif; ?>
    <?php foreach ($orders as $o): ?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
            <div>
                <strong><?= h($o['product_name']) ?></strong>
                <span class="badge bg-blue"><?= h($kindLabels[$o['pay_kind']] ?? $o['pay_kind']) ?></span>
                <?php if ($o['status']==='paid'): ?><span class="badge bg-green"><?= h(t('o_paid')) ?></span><?php elseif ($o['status']==='pending'): ?><span class="badge" style="background:#f59e0b;color:#fff;"><?= h(t('o_pending')) ?></span><?php else: ?><span class="badge bg-red"><?= h(t('o_failed')) ?></span><?php endif; ?>
                <div style="color:var(--text-secondary); font-size:0.9em;">
                    <?= h(t('o_no_label')) ?><code><?= h($o['order_no']) ?></code> ｜ <?= h(t('o_amount_label')) ?>￥<?= $o['amount'] ?> ｜ <?= $o['created_at'] ?>
                </div>
            </div>
        </div>
        <?php if ($o['status'] === 'paid' && !empty($deliveries[$o['id']])): ?>
            <div style="margin-top:10px; padding:10px; background:rgba(255,255,255,.05); border:1px solid var(--border); border-radius:8px;">
                <?php foreach ($deliveries[$o['id']] as $c): ?>
                    <div style="font-family:monospace; word-break:break-all;"><?= h($c) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
</body>
</html>

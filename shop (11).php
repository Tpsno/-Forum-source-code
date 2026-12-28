<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$userId = $_SESSION['user_id'];
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';
$code = '';

if (isset($_POST['buy']) && ($itemId = (int)$_POST['item_id'])) {
    $item = $db->fetch("SELECT * FROM workshop_items WHERE id = ? AND status = 'approved'", [$itemId]);
    if ($item) {
        $balance = $db->fetch("SELECT balance FROM p_coins WHERE user_id = ?", [$userId])['balance'] ?? 0;
        if ($balance >= $item['price']) {
            $db->query("UPDATE p_coins SET balance = balance - ? WHERE user_id = ?", [$item['price'], $userId]);
            do {
                $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 12));
                $exists = $db->fetch("SELECT id FROM workshop_purchases WHERE code = ?", [$code]);
            } while ($exists);
            $db->insert('workshop_purchases', ['item_id' => $itemId, 'buyer_id' => $userId, 'code' => $code]);
            $db->query("INSERT INTO p_coins (user_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?", [$item['user_id'], $item['price'], $item['price']]);
            setFlash('success', t('ms_buy_ok', ['code' => $code]));
        } else {
            setFlash('error', t('ms_err_balance'));
        }
    } else {
        setFlash('error', t('ms_err_item'));
    }
    redirect('shop.php');
}

$items = $db->fetchAll("SELECT i.*, u.username FROM workshop_items i JOIN users u ON i.user_id = u.id WHERE i.status = 'approved' ORDER BY i.approved_at DESC");
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= h(t('ms_title')) ?></title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2><?= h(t('ms_title')) ?></h2><a href="index.php"><?= h(t('ms_back')) ?></a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= $msg ?></div><?php endif; ?>
    <?php foreach ($items as $item):
        $purchase = $db->fetch("SELECT code FROM workshop_purchases WHERE item_id = ? AND buyer_id = ?", [$item['id'], $userId]);
        $isAuthor = ($item['user_id'] == $userId);
    ?>
    <div class="card">
        <h4><?= h($item['title']) ?> <small>by <?= h($item['username']) ?></small></h4>
        <p><?= h($item['description']) ?></p>
        <p><?= h(t('ms_price', ['n' => $item['price']])) ?></p>
        <?php if ($isAuthor): ?>
            <p><strong><?= h(t('ms_is_author')) ?></strong></p>
            <pre style="background:rgba(255,255,255,.05); border:1px solid var(--border); border-radius:8px; padding:10px; white-space: pre-wrap;"><?= h($item['file_content']) ?></pre>
        <?php elseif ($purchase): ?>
            <p><strong><?= h(t('ms_purchased')) ?></strong><code><?= h($purchase['code']) ?></code></p>
        <?php else: ?>
            <form method="POST"><input type="hidden" name="item_id" value="<?= $item['id'] ?>"><button name="buy" class="btn btn-sm btn-primary"><?= h(t('ms_buy')) ?></button></form>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
</body>
</html>

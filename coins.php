<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$userId = $_SESSION['user_id'];
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

if (isset($_POST['redeem'])) {
    $cardNum = trim($_POST['card'] ?? '');
    $card = $db->fetch("SELECT * FROM p_coin_cards WHERE card_number = ? AND status = 'unused'", [$cardNum]);
    if ($card) {
        $db->update('p_coin_cards', ['status'=>'used', 'used_by'=>$userId, 'used_at'=>date('Y-m-d H:i:s')], 'id=?', [$card['id']]);
        $db->query("INSERT INTO p_coins (user_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?", [$userId, $card['amount'], $card['amount']]);
        setFlash('success', t('mc_redeem_success', ['n' => $card['amount']]));
    } else {
        setFlash('error', t('mc_invalid_card'));
    }
    redirect('coins.php');
}

$balance = $db->fetch("SELECT balance FROM p_coins WHERE user_id = ?", [$userId])['balance'] ?? 0;
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= h(t('mc_title')) ?></title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2><?= h(t('mc_wallet')) ?></h2><a href="index.php">← <?= h(t('mc_back')) ?></a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>
    <div class="card"><h3><?= h(t('mc_balance', ['n' => (int)$balance])) ?></h3></div>
    <div class="card">
        <h3><?= h(t('mc_redeem_title')) ?></h3>
        <form method="POST">
            <input type="text" name="card" class="form-input" placeholder="<?= h(t('mc_card_ph')) ?>" required>
            <button name="redeem" class="btn btn-primary"><?= h(t('mc_redeem_btn')) ?></button>
        </form>
    </div>
</div>
</body>
</html>

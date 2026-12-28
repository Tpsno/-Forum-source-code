<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['card'])) {
    $card = trim($_POST['card']);
    $cardData = $db->fetch("SELECT * FROM cards WHERE card_number = ? AND status = 'unused'", [$card]);
    if (!$cardData) {
        setFlash('error', t('ma_invalid_card'));
    } elseif (!in_array($cardData['type'], ['vip', 'global_vip'])) {
        setFlash('error', t('ma_not_vip_card'));
    } else {
        $uid = $_SESSION['user_id'];
        $now = date('Y-m-d H:i:s');
        if ($cardData['type'] == 'global_vip') {
            $db->query("INSERT INTO user_app_vip (user_id, app_id, vip_type, expire_at, device_id) VALUES (?, NULL, 'permanent', NULL, NULL) ON DUPLICATE KEY UPDATE vip_type='permanent', expire_at=NULL, device_id=NULL", [$uid]);
            $db->update('users', ['global_vip' => 1], 'id = ?', [$uid]);
        } elseif ($cardData['type'] == 'vip' && $cardData['app_id']) {
            $expire = ($cardData['duration'] > 0) ? date('Y-m-d H:i:s', time() + $cardData['duration']) : null;
            $db->query("INSERT INTO user_app_vip (user_id, app_id, vip_type, expire_at, device_id) VALUES (?, ?, ?, ?, NULL) ON DUPLICATE KEY UPDATE vip_type = ?, expire_at = ?, device_id = NULL", [$uid, $cardData['app_id'], ($cardData['duration']==0?'permanent':'time'), $expire, ($cardData['duration']==0?'permanent':'time'), $expire]);
        }
        $db->update('cards', ['status' => 'used', 'used_by' => $uid, 'used_at' => $now], 'id = ?', [$cardData['id']]);
        setFlash('success', t('ma_success'));
    }
    redirect('activate.php');
}
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= h(t('ma_title')) ?></title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2><?= h(t('ma_title')) ?></h2><a href="index.php">← <?= h(t('ma_back')) ?></a></div>
<div class="container" style="max-width:500px; margin:50px auto;">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>
    <div class="card">
        <h3><?= h(t('ma_enter_code')) ?></h3>
        <form method="POST">
            <input type="text" name="card" class="form-input" placeholder="XXXX-XXXX-XXXX" required>
            <button class="btn btn-primary" type="submit"><?= h(t('ma_activate_btn')) ?></button>
        </form>
    </div>
</div>
</body>
</html>

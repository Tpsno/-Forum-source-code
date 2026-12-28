<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_pcoins');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['generate_card'])) {
        $prefix = $_POST['prefix'] ?? '';
        $amount = (int)$_POST['amount'];
        $count = max(1, (int)$_POST['count']);
        $cards = [];
        for ($i = 0; $i < $count; $i++) {
            $code = generatePcoinCard($prefix);
            $db->insert('p_coin_cards', ['card_number' => $code, 'amount' => $amount, 'created_by' => $_SESSION['user_id']]);
            $cards[] = $code;
        }
        setFlash('success', '已生成兑换卡：' . implode(', ', $cards));
        redirect('pcoins.php');
    }
    if (isset($_POST['recharge'])) {
        $uid = (int)$_POST['user_id'];
        $amount = (int)$_POST['amount'];
        $db->query("INSERT INTO p_coins (user_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?", [$uid, $amount, $amount]);
        setFlash('success', "已为用户充值 {$amount} P币");
        redirect('pcoins.php');
    }
}

$cards = $db->fetchAll("SELECT * FROM p_coin_cards ORDER BY created_at DESC LIMIT 50");
$users = $db->fetchAll("SELECT id, username FROM users ORDER BY username");
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>P币管理 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>P币管理</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= $msg ?></div><?php endif; ?>

    <div class="card">
        <h3>生成P币兑换卡</h3>
        <form method="POST">
            <input type="hidden" name="generate_card" value="1">
            <input name="prefix" placeholder="前缀 (可选)" class="form-input">
            <input name="amount" type="number" value="10" class="form-input" placeholder="P币数量" required>
            <input name="count" type="number" value="1" min="1" class="form-input" placeholder="生成数量">
            <button class="btn btn-primary">生成</button>
        </form>
    </div>

    <div class="card">
        <h3>用户充值</h3>
        <form method="POST">
            <input type="hidden" name="recharge" value="1">
            <select name="user_id" class="form-input"><?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>"><?= h($u['username']) ?></option><?php endforeach; ?></select>
            <input name="amount" type="number" value="10" class="form-input" placeholder="P币数量" required>
            <button class="btn btn-primary">充值</button>
        </form>
    </div>

    <h3>兑换卡列表</h3>
    <table>
        <tr><th>卡号</th><th>金额</th><th>状态</th><th>使用者</th><th>创建时间</th></tr>
        <?php foreach ($cards as $c): ?>
        <tr><td><?= h($c['card_number']) ?></td><td><?= $c['amount'] ?></td><td><?= $c['status'] ?></td><td><?= $c['used_by']??'-' ?></td><td><?= $c['created_at'] ?></td></tr>
        <?php endforeach; ?>
    </table>
</div>
</body>
</html>
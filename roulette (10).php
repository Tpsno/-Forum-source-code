<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$userId = $_SESSION['user_id'];
$msg = '';

$limit = (int)($db->fetch("SELECT value FROM roulette_settings WHERE `key`='daily_limit'")['value'] ?? 1);
$today = date('Y-m-d');
$countToday = $db->fetch("SELECT COUNT(*) as cnt FROM roulette_records WHERE user_id = ? AND DATE(created_at) = ?", [$userId, $today])['cnt'] ?? 0;
$canSpin = $countToday < $limit;

if (isset($_POST['spin']) && $canSpin) {
    $prizes = $db->fetchAll("SELECT * FROM roulette_prizes WHERE is_active = 1");
    if (empty($prizes)) {
        $msg = t('mr_no_prizes');
    } else {
        // 按概率抽取
        $rand = mt_rand(1, 100);
        $sum = 0;
        $win = null;
        foreach ($prizes as $p) {
            $sum += $p['probability'];
            if ($rand <= $sum) { $win = $p; break; }
        }
        if (!$win) $win = $prizes[0];

        $now = date('Y-m-d H:i:s');
        if ($win['type'] == 'empty') {
            $msg = t('mr_win_empty');
        } elseif ($win['type'] == 'vip') {
            $appId = $win['vip_app_id'] ? (int)$win['vip_app_id'] : null; // null 表示全局
            $duration = (int)$win['vip_duration'];
            $expire = $duration > 0 ? date('Y-m-d H:i:s', time() + $duration) : null;
            $db->query("INSERT INTO user_app_vip (user_id, app_id, vip_type, expire_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE vip_type=VALUES(vip_type), expire_at=VALUES(expire_at), device_id=NULL", [$userId, $appId, $duration==0?'permanent':'time', $expire]);
            $msg = t('mr_win_vip');
        } elseif ($win['type'] == 'invite') {
            $code = generateInviteCode();
            $db->insert('invite_codes', ['code'=>$code, 'issued_user_id'=>$userId, 'created_by'=>0]);
            $msg = str_replace('{code}', '<code>' . h($code) . '</code>', t('mr_win_invite'));
        } elseif ($win['type'] == 'pcoin') {
            $amount = (int)($win['pcoin_amount'] ?? 0);
            $db->query("INSERT INTO p_coins (user_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?", [$userId, $amount, $amount]);
            $msg = t('mr_win_pcoin', ['n' => $amount]);
        }

        // 记录抽奖
        $db->insert('roulette_records', [
            'user_id' => $userId,
            'prize_id' => $win['id'],
            'prize_name' => $win['name'],
            'prize_type' => $win['type'],
            'created_at' => $now
        ]);
        $countToday++;
    }
}
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h(t('mr_title')) ?> - <?= h(t('site_brand')) ?></title>
    <link rel="stylesheet" href="../static/style.css">
</head>
<body>
<div class="navbar"><h2>🎰 <?= h(t('mr_title')) ?></h2><div><a href="index.php">← <?= h(t('mr_back')) ?></a> <a href="../index.php"><?= h(t('nav_home')) ?></a></div></div>
<div class="container" style="text-align:center;">
    <div class="card">
        <h3><?= h(t('mr_today_count', ['n' => $countToday, 'm' => $limit])) ?></h3>
        <?php if ($canSpin): ?>
            <form method="POST">
                <button name="spin" class="btn btn-primary" style="padding:20px 40px; font-size:1.5em;"><?= h(t('mr_spin')) ?></button>
            </form>
        <?php else: ?>
            <p><?= h(t('mr_limit_reached')) ?></p>
        <?php endif; ?>
        <?php if ($msg): ?>
            <div class="card" style="background:#dcfce7; margin-top:20px;"><?= $msg ?></div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>

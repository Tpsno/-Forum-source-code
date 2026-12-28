<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requireLogin();
$db = Database::getInstance();
$user = $auth->getUser();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

// 获取试用设置
$trialAppsSetting = $db->fetch("SELECT value FROM settings WHERE `key` = 'trial_apps'")['value'] ?? '';
$trialDays = (int)($db->fetch("SELECT value FROM settings WHERE `key` = 'trial_days'")['value'] ?? 3);
$trialMaxCount = (int)($db->fetch("SELECT value FROM settings WHERE `key` = 'trial_max_count'")['value'] ?? 1);

$trialAppIds = array_filter(array_map('intval', explode(',', $trialAppsSetting)));

// 获取试用记录
$myTrials = $db->fetchAll(
    "SELECT tr.*, a.name AS app_name FROM trial_records tr 
     JOIN applications a ON tr.app_id = a.id 
     WHERE tr.user_id = ? 
     ORDER BY tr.trial_at DESC",
    [$user['id']]
);

// 统计每个应用的试用次数
$trialCountByApp = [];
foreach ($myTrials as $t) {
    $aid = $t['app_id'];
    if (!isset($trialCountByApp[$aid])) $trialCountByApp[$aid] = 0;
    $trialCountByApp[$aid]++;
}

// 获取可试用应用列表
$trialApps = [];
if (!empty($trialAppIds)) {
    $placeholders = implode(',', array_fill(0, count($trialAppIds), '?'));
    $trialApps = $db->fetchAll(
        "SELECT id, name, description FROM applications WHERE id IN ($placeholders) AND status = 'active' ORDER BY name",
        $trialAppIds
    );
}

// 获取当前有效试用
$activeTrial = $db->fetch(
    "SELECT tr.*, a.name AS app_name FROM trial_records tr 
     JOIN applications a ON tr.app_id = a.id 
     WHERE tr.user_id = ? AND (tr.expire_at IS NULL OR tr.expire_at > NOW())
     ORDER BY tr.expire_at DESC LIMIT 1",
    [$user['id']]
);

// 处理试用申请
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_trial'])) {
    $appId = (int)$_POST['app_id'];
    
    // 验证应用是否在可试用列表中
    if (!in_array($appId, $trialAppIds)) {
        setFlash('error', t('mtr_app_not_allowed'));
        redirect('trial.php');
    }

    // 检查试用次数
    $currentCount = $trialCountByApp[$appId] ?? 0;
    if ($currentCount >= $trialMaxCount) {
        setFlash('error', t('mtr_max_trials', ['n' => $trialMaxCount]));
        redirect('trial.php');
    }

    // 检查是否有正在进行的试用
    if ($activeTrial) {
        setFlash('error', str_replace('{name}', h($activeTrial['app_name']), t('mtr_active_trial_exists')));
        redirect('trial.php');
    }

    // 创建试用记录
    $expireAt = date('Y-m-d H:i:s', time() + $trialDays * 86400);
    $db->insert('trial_records', [
        'user_id' => $user['id'],
        'app_id' => $appId,
        'trial_count' => $currentCount + 1,
        'trial_at' => date('Y-m-d H:i:s'),
        'expire_at' => $expireAt
    ]);

    // 同时创建 user_app_vip 记录，使验证流程能识别试用
    $existingVip = $db->fetch("SELECT * FROM user_app_vip WHERE user_id = ? AND app_id = ?", [$user['id'], $appId]);
    if ($existingVip) {
        // 更新已有的VIP记录
        $db->update('user_app_vip', [
            'vip_type' => 'time',
            'expire_at' => $expireAt
        ], 'id = ?', [$existingVip['id']]);
    } else {
        // 创建新的VIP记录
        $db->insert('user_app_vip', [
            'user_id' => $user['id'],
            'app_id' => $appId,
            'vip_type' => 'time',
            'expire_at' => $expireAt
        ]);
    }

    setFlash('success', t('mtr_trial_success', ['date' => $expireAt, 'n' => $trialDays]));
    redirect('trial.php');
}
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('mtr_title')) ?> - <?= h(t('site_brand')) ?></title>
    <link rel="stylesheet" href="../static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .trial-container { max-width: 900px; margin: 0 auto; }
        .trial-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 25px; margin-bottom: 20px; }
        .trial-card h3 { margin-top: 0; color: var(--accent); }
        .app-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 15px; margin-top: 15px; }
        .app-item { background: var(--brand-soft); border: 1px solid #bfe6d8; border-radius: 10px; padding: 20px; text-align: center; transition: 0.2s; }
        .app-item:hover { border-color: var(--accent); transform: translateY(-2px); }
        .app-item h4 { margin: 0 0 10px; color: var(--text); }
        .app-item p { color: var(--text-secondary); font-size: 0.9em; margin: 0 0 15px; }
        .trial-info { display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 20px; }
        .trial-stat { background: rgba(255,255,255,.045); border: 1px solid var(--border); border-radius: 10px; padding: 15px 20px; text-align: center; flex: 1; min-width: 120px; }
        .trial-stat .num { font-size: 1.5em; font-weight: bold; color: var(--accent); }
        .trial-stat .label { color: var(--text-secondary); font-size: 0.85em; }
        .active-trial { background: rgba(110,231,183,.1); border: 1px solid rgba(110,231,183,.22); border-radius: 10px; padding: 15px 20px; margin-bottom: 20px; }
        .active-trial .app-name { font-weight: bold; color: #0b7f5f; }
        .history-table { width: 100%; border-collapse: collapse; }
        .history-table th, .history-table td { padding: 10px; text-align: left; border-bottom: 1px solid var(--border); }
        .history-table th { color: var(--text-secondary); font-weight: 500; }
        .expired { color: var(--danger); }
        .active { color: var(--brand); }
        .back-link { display: inline-block; margin-bottom: 20px; color: var(--accent); text-decoration: none; }
        .back-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="navbar"><h2><?= h(t('site_brand')) ?></h2><div><a href="../index.php"><?= h(t('nav_home')) ?></a> <a href="../forum.php"><?= h(t('nav_forum')) ?></a> <a href="../logout.php"><?= h(t('nav_logout')) ?></a></div></div>
<div class="container trial-container">
    <a href="index.php" class="back-link">← <?= h(t('mtr_back_member')) ?></a>

    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= $msg ?></div><?php endif; ?>

    <div class="trial-info">
        <div class="trial-stat">
            <div class="num"><?= $trialDays ?></div>
            <div class="label"><?= h(t('mtr_days_label')) ?></div>
        </div>
        <div class="trial-stat">
            <div class="num"><?= $trialMaxCount ?></div>
            <div class="label"><?= h(t('mtr_max_label')) ?></div>
        </div>
        <div class="trial-stat">
            <div class="num"><?= count($trialApps) ?></div>
            <div class="label"><?= h(t('mtr_available_label')) ?></div>
        </div>
    </div>

    <?php if ($activeTrial): ?>
    <div class="active-trial">
        <strong><?= h(t('mtr_current_trial')) ?></strong>
        <span class="app-name"><?= h($activeTrial['app_name']) ?></span>
        &nbsp;|&nbsp; <?= h(t('mtr_expire_time')) ?>: <strong><?= $activeTrial['expire_at'] ?></strong>
        &nbsp;|&nbsp; <?= h(t('mtr_device')) ?>: <?= $activeTrial['device_id'] ? h(t('mtr_bound')) : h(t('mtr_unbound')) ?>
    </div>
    <?php endif; ?>

    <div class="trial-card">
        <h3><?= h(t('mtr_choose_app')) ?></h3>
        <?php if (empty($trialApps)): ?>
            <p style="color:var(--text-secondary);"><?= h(t('mtr_no_apps')) ?></p>
        <?php elseif ($activeTrial): ?>
            <p style="color:var(--text-secondary);"><?= h(t('mtr_active_notice')) ?></p>
        <?php else: ?>
            <div class="app-grid">
                <?php foreach ($trialApps as $app):
                    $usedCount = $trialCountByApp[$app['id']] ?? 0;
                    $canTrial = $usedCount < $trialMaxCount;
                    $confirmMsg = t('mtr_confirm_trial', ['name' => $app['name'], 'n' => $trialDays]);
                ?>
                <div class="app-item">
                    <h4><?= h($app['name']) ?></h4>
                    <p><?= h($app['description'] ?? t('mtr_no_desc')) ?></p>
                    <p style="font-size:0.8em;color:var(--text-secondary);"><?= h(t('mtr_used_count', ['n' => $usedCount, 'm' => $trialMaxCount])) ?></p>
                    <?php if ($canTrial): ?>
                    <form method="POST" onsubmit="return confirm(<?= h(json_encode($confirmMsg, JSON_UNESCAPED_UNICODE)) ?>)">
                        <input type="hidden" name="start_trial" value="1">
                        <input type="hidden" name="app_id" value="<?= $app['id'] ?>">
                        <button class="btn btn-primary btn-sm"><?= h(t('mtr_start_btn')) ?></button>
                    </form>
                    <?php else: ?>
                    <button class="btn btn-sm" disabled style="opacity:0.5;"><?= h(t('mtr_used_up')) ?></button>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="trial-card">
        <h3><?= h(t('mtr_history_title')) ?></h3>
        <?php if (empty($myTrials)): ?>
            <p style="color:var(--text-secondary);"><?= h(t('mtr_no_history')) ?></p>
        <?php else: ?>
            <table class="history-table">
                <tr><th><?= h(t('mtr_th_app')) ?></th><th><?= h(t('mtr_th_attempt')) ?></th><th><?= h(t('mtr_th_start')) ?></th><th><?= h(t('mtr_expire_time')) ?></th><th><?= h(t('mtr_th_status')) ?></th></tr>
                <?php foreach ($myTrials as $t):
                    $isExpired = $t['expire_at'] && strtotime($t['expire_at']) < time();
                    $isActive = !$isExpired;
                ?>
                <tr>
                    <td><?= h($t['app_name']) ?></td>
                    <td><?= h(t('mtr_attempt_n', ['n' => $t['trial_count']])) ?></td>
                    <td><?= $t['trial_at'] ?></td>
                    <td><?= $t['expire_at'] ?? h(t('store_permanent')) ?></td>
                    <td class="<?= $isActive ? 'active' : 'expired' ?>"><?= $isActive ? h(t('mtr_status_active')) : h(t('mtr_status_expired')) ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>
</div>
</body>
</html>

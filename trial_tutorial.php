<?php
require_once 'sys/auth.php';
require_once 'sys/functions.php';
$db = Database::getInstance();

// 获取试用设置
$trialDays = (int)($db->fetch("SELECT value FROM settings WHERE `key` = 'trial_days'")['value'] ?? 3);
$trialMaxCount = (int)($db->fetch("SELECT value FROM settings WHERE `key` = 'trial_max_count'")['value'] ?? 1);
$trialAppsSetting = $db->fetch("SELECT value FROM settings WHERE `key` = 'trial_apps'")['value'] ?? '';
$trialAppIds = array_filter(array_map('intval', explode(',', $trialAppsSetting)));
$trialApps = [];
if (!empty($trialAppIds)) {
    $placeholders = implode(',', array_fill(0, count($trialAppIds), '?'));
    $trialApps = $db->fetchAll(
        "SELECT name FROM applications WHERE id IN ($placeholders) AND status = 'active' ORDER BY name",
        $trialAppIds
    );
}

$siteName = $db->fetch("SELECT value FROM settings WHERE `key` = 'site_name'")['value'] ?? t('tut_default_site_name');
$siteUrl = defined('SITE_URL') ? SITE_URL : 'https://plague.cc/';
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('tut_title')) ?> - <?= h($siteName) ?></title>
    <link rel="stylesheet" href="static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .tutorial-container { max-width: 800px; margin: 0 auto; padding: 20px; }
        .step-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 25px; margin-bottom: 20px; position: relative; }
        .step-number { position: absolute; top: -15px; left: 20px; background: var(--accent); color: #fff; width: 30px; height: 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 1em; }
        .step-card h3 { margin-top: 10px; color: var(--accent); }
        .code-block { background: rgba(255,255,255,.05); border: 1px solid var(--border); border-radius: 8px; padding: 15px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #9eb8ff; overflow-x: auto; margin: 10px 0; }
        .highlight { color: #f59e0b; font-weight: bold; }
        .note { background: rgba(245,158,11,0.1); border-left: 3px solid #f59e0b; padding: 10px 15px; border-radius: 0 8px 8px 0; margin: 15px 0; }
        .info-box { background: var(--brand-soft); border: 1px solid rgba(78,125,255,.28); border-radius: 10px; padding: 20px; margin: 20px 0; }
        .info-box h4 { color: var(--accent); margin-top: 0; }
    </style>
</head>
<body>
<div class="navbar"><h2><?= h($siteName) ?></h2><div><a href="index.php"><?= h(t('nav_home')) ?></a> <a href="forum.php"><?= h(t('nav_forum')) ?></a> <a href="login.php"><?= h(t('nav_login')) ?></a> <a href="register.php"><?= h(t('nav_register')) ?></a></div></div>
<div class="container tutorial-container">
    <h1 style="color:var(--accent); text-align:center; margin-bottom:30px;"><?= h(t('tut_title')) ?></h1>

    <div class="info-box">
        <h4><?= h(t('tut_info_title')) ?></h4>
        <p><?= h(t('tut_info_a')) ?><strong><?= $trialDays ?></strong><?= h(t('tut_info_b')) ?><strong><?= $trialMaxCount ?></strong><?= h(t('tut_info_c')) ?></p>
        <?php if (!empty($trialApps)): ?>
        <p><?= h(t('tut_current_apps')) ?><strong><?= implode(h(t('tut_apps_sep')), array_map(function($a){ return $a['name']; }, $trialApps)) ?></strong></p>
        <?php endif; ?>
    </div>

    <div class="step-card">
        <div class="step-number">1</div>
        <h3><?= h(t('tut_step1_title')) ?></h3>
        <p><?= h(t('tut_step1_p1')) ?></p>
        <p><?= h(t('tut_step1_p2a')) ?><a href="login.php" style="color:var(--accent);"><?= h(t('tut_step1_login_link')) ?></a><?= h(t('tut_step1_p2b')) ?></p>
        <div class="note"><?= h(t('tut_step1_note')) ?></div>
    </div>

    <div class="step-card">
        <div class="step-number">2</div>
        <h3><?= h(t('tut_step2_title')) ?></h3>
        <p><?= h(t('tut_step2_p1a')) ?><a href="member/index.php" style="color:var(--accent);"><?= h(t('nav_member')) ?></a><?= h(t('tut_step2_p1b')) ?><strong>"<?= h(t('tut_trial_center')) ?>"</strong><?= h(t('tut_step2_p1c')) ?></p>
        <p><?= h(t('tut_step2_p2a')) ?><a href="member/trial.php" style="color:var(--accent);"><?= h(t('tut_trial_center')) ?></a></p>
    </div>

    <div class="step-card">
        <div class="step-number">3</div>
        <h3><?= h(t('tut_step3_title')) ?></h3>
        <p><?= h(t('tut_step3_p1')) ?></p>
        <ul>
            <li><?= h(t('tut_step3_li1')) ?></li>
            <li><?= h(t('tut_step3_li2')) ?></li>
            <li><?= h(t('tut_trial_days_label')) ?><strong><?= h(t('tut_days_unit', ['n' => $trialDays])) ?></strong></li>
        </ul>
        <p><?= h(t('tut_step3_p2a')) ?><strong>"<?= h(t('tut_btn_try_now')) ?>"</strong><?= h(t('tut_step3_p2b')) ?></p>
    </div>

    <div class="step-card">
        <div class="step-number">4</div>
        <h3><?= h(t('tut_step4_title')) ?></h3>
        <p><?= h(t('tut_step4_p1a')) ?><strong>"<?= h(t('tut_mode_trial')) ?>"</strong><?= h(t('tut_step4_p1b')) ?></p>
        <p><?= h(t('tut_step4_p2a')) ?><strong><?= h(t('tut_login_method')) ?></strong><?= h(t('tut_step4_p2b')) ?></p>
        <div class="note">
            <strong><?= h(t('tut_note_title')) ?></strong><br>
            - <?= h(t('tut_note_li1')) ?><br>
            - <?= h(t('tut_note_li2')) ?><br>
            - <?= h(t('tut_note_li3')) ?>
        </div>
    </div>

    <div class="step-card">
        <div class="step-number">5</div>
        <h3><?= h(t('tut_step5_title')) ?></h3>
        <p><?= h(t('tut_step5_p1a')) ?><strong>"<?= h(t('tut_trial_records')) ?>"</strong><?= h(t('tut_step5_p1b')) ?></p>
        <ul>
            <li><?= h(t('tut_step5_li1')) ?></li>
            <li><?= h(t('tut_step5_li2')) ?></li>
            <li><?= h(t('tut_step5_li3')) ?></li>
        </ul>
    </div>

    <div class="info-box" style="text-align:center; margin-top:30px;">
        <h4><?= h(t('tut_cta_title')) ?></h4>
        <p style="margin-bottom:15px;"><?= h(t('tut_cta_text')) ?></p>
        <a href="member/trial.php" class="btn btn-primary" style="display:inline-block; padding:12px 30px; font-size:1.1em;"><?= h(t('tut_cta_btn')) ?></a>
    </div>
</div>
</body>
</html>
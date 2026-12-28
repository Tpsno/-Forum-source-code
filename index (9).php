<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
require_once '../sys/member_ui.php';
$auth = new Auth();
$auth->requireLogin();
$db = Database::getInstance();
$user = $auth->getUser();
$profile = $db->fetch('SELECT * FROM user_profiles WHERE user_id = ?', [$user['id']]);
$counts = member_ui_counts($db, $user['id']);
$unreadMessages = unread_message_count($user['id']);
$balance = (int)($db->fetch('SELECT balance FROM p_coins WHERE user_id = ?', [$user['id']])['balance'] ?? 0);
$appVips = $db->fetchAll("SELECT uv.*, a.name AS app_name FROM user_app_vip uv JOIN applications a ON uv.app_id=a.id WHERE uv.user_id=? AND (uv.vip_type='permanent' OR uv.expire_at>NOW()) ORDER BY a.name", [$user['id']]);
$hasGlobalVip = !empty($user['global_vip']) || !empty($db->fetch("SELECT id FROM user_app_vip WHERE user_id=? AND app_id IS NULL AND (vip_type='permanent' OR expire_at>NOW())", [$user['id']]));
$recentTopics = $db->fetchAll('SELECT id,title,created_at FROM forum_posts WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT 4', [$user['id']]);
$navGroups = [
    'account_personal' => [
        ['index.php','overview','account_overview'], ['profile.php','user','mi_nav_profile'],
        ['security.php','shield','sec_nav'], ['messages.php','message','msg_inbox'],
    ],
    'account_community' => [
        ['../forum.php','post','nav_forum'], ['../intro_people.php','user','nav_intro'],
        ['invite.php','gift','mi_nav_invite'], ['roulette.php','star','mi_nav_roulette'],
    ],
    'account_services' => [
        ['coins.php','wallet','mi_nav_wallet'], ['store.php','shop','store_title'],
        ['shop.php','shop','mi_nav_shop'], ['orders.php','post','nav_orders'],
        ['activate.php','star','mi_nav_activate'], ['trial.php','gift','mi_nav_trial'],
        ['tickets.php','ticket','mi_nav_tickets'],
    ],
];
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('nav_member')) ?> - Tpsno</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../static/style.css">
    <link rel="stylesheet" href="../static/member.css?v=20261228-2">
</head>
<body>
<div class="navbar"><h2><a href="../index.php">Tpsno</a></h2><div><a href="../index.php"><?= h(t('nav_home')) ?></a><a href="../forum.php"><?= h(t('nav_forum')) ?></a><?php if ($auth->isAdmin()): ?><a href="../admin/index.php"><?= h(t('nav_admin')) ?></a><?php endif; ?><a href="../logout.php"><?= h(t('nav_logout')) ?></a></div></div>
<main class="container account-shell">
    <header class="account-heading">
        <div><div class="account-eyebrow">TPSNO / <?= h(t('account_personal')) ?></div><h1><?= h(t('nav_member')) ?></h1><p class="account-muted"><?= h(t('account_welcome')) ?></p></div>
        <a href="../forum.php" class="btn btn-sm"><?= h(t('mi_nav_forum_enter')) ?> <?= member_ui_icon('arrow') ?></a>
    </header>
    <div class="account-layout">
        <nav class="account-sidebar" aria-label="<?= h(t('mi_quick_actions')) ?>">
            <?php foreach ($navGroups as $heading => $links): ?>
            <p class="account-sidebar-label"><?= h(t($heading)) ?></p>
            <?php foreach ($links as [$href,$icon,$label]): ?>
            <a class="account-nav-link" href="<?= h($href) ?>"<?= $href === 'index.php' ? ' aria-current="page"' : '' ?>><?= member_ui_icon($icon) ?><span><?= h(t($label)) ?></span><?php if ($href === 'messages.php' && $unreadMessages > 0): ?><span class="msg-badge"><?= (int)$unreadMessages ?></span><?php endif; ?></a>
            <?php endforeach; endforeach; ?>
        </nav>
        <div class="account-main">
            <section class="account-panel account-hero" aria-label="<?= h(t('mp_profile')) ?>">
                <a href="profile.php" class="account-avatar-link" aria-label="<?= h(t('mi_avatar_change')) ?>"><?= member_ui_avatar($user,$profile) ?></a>
                <div class="account-identity"><h2><?= h($user['username']) ?></h2><p><?= h($user['email']) ?></p><div class="account-badges"><span class="account-badge"><?= h(member_ui_role($user['role'])) ?></span><span class="account-badge<?= $user['status']==='active' ? ' account-badge-active' : '' ?>"><?= h($user['status']==='active' ? t('mi_status_active') : $user['status']) ?></span></div></div>
                <a href="profile.php" class="btn"><?= member_ui_icon('user') ?> <?= h(t('mp_edit_profile')) ?></a>
            </section>
            <section class="account-stats" aria-label="<?= h(t('account_activity')) ?>">
                <div class="account-stat"><div class="account-stat-top"><span><?= h(t('account_topics')) ?></span><?= member_ui_icon('post') ?></div><strong><?= (int)$counts['topics'] ?></strong></div>
                <div class="account-stat"><div class="account-stat-top"><span><?= h(t('account_replies')) ?></span><?= member_ui_icon('message') ?></div><strong><?= (int)$counts['replies'] ?></strong></div>
                <a class="account-stat" href="messages.php"><div class="account-stat-top"><span><?= h(t('account_unread')) ?></span><?= member_ui_icon('message') ?></div><strong><?= (int)$unreadMessages ?></strong></a>
                <a class="account-stat" href="coins.php"><div class="account-stat-top"><span><?= h(t('account_balance')) ?></span><?= member_ui_icon('wallet') ?></div><strong><?= $balance ?></strong></a>
            </section>
            <div class="account-columns">
                <section class="account-panel">
                    <div class="account-panel-heading"><h2><?= h(t('mi_account_info')) ?></h2><a href="security.php"><?= h(t('sec_nav')) ?> ↗</a></div>
                    <dl class="account-details">
                        <div class="account-detail"><dt><?= h(t('auth_username')) ?></dt><dd><?= h($user['username']) ?></dd></div>
                        <div class="account-detail"><dt><?= h(t('auth_email')) ?></dt><dd><?= h($user['email']) ?></dd></div>
                        <div class="account-detail"><dt><?= h(t('account_role')) ?></dt><dd><?= h(member_ui_role($user['role'])) ?></dd></div>
                        <div class="account-detail"><dt><?= h(t('account_joined')) ?></dt><dd><?= h(date('Y.m.d',strtotime($user['created_at']))) ?></dd></div>
                        <div class="account-detail"><dt><?= h(t('account_status')) ?></dt><dd class="<?= $user['status']==='active' ? 'is-active' : '' ?>"><?= h($user['status']==='active' ? t('mi_status_active') : $user['status']) ?></dd></div>
                    </dl>
                </section>
                <div class="account-stack">
                    <section class="account-panel">
                        <div class="account-panel-heading"><h2><?= h(t('mi_my_vip')) ?></h2><?= member_ui_icon('star') ?></div>
                        <?php if ($hasGlobalVip || $appVips): ?><div class="account-vip">
                            <?php if ($hasGlobalVip): ?><span class="account-badge"><?= h(t('mi_vip_global')) ?></span><?php endif; ?>
                            <?php foreach ($appVips as $vip): ?><span class="account-badge"><?= h($vip['app_name']) ?> <?= h($vip['vip_type']==='permanent' ? t('mi_vip_lifetime') : t('mi_vip_until',['date'=>substr($vip['expire_at'],0,10)])) ?></span><?php endforeach; ?>
                        </div><?php else: ?><div class="account-empty"><?= member_ui_icon('star') ?><div><p><?= h(t('mi_vip_none')) ?></p><a href="activate.php"><?= h(t('mi_nav_activate')) ?> →</a></div></div><?php endif; ?>
                    </section>
                    <section class="account-panel">
                        <div class="account-panel-heading"><h2><?= h(t('mi_quick_actions')) ?></h2></div>
                        <div class="account-shortcuts">
                            <a href="messages.php" class="account-shortcut"><?= member_ui_icon('message') ?><div><strong><?= h(t('msg_inbox')) ?></strong><small><?= h(t('account_inbox_hint')) ?></small></div><?= member_ui_icon('arrow') ?></a>
                            <a href="tickets.php" class="account-shortcut"><?= member_ui_icon('ticket') ?><div><strong><?= h(t('mi_nav_tickets')) ?></strong><small><?= h(t('account_support_hint')) ?></small></div><?= member_ui_icon('arrow') ?></a>
                        </div>
                    </section>
                </div>
            </div>
            <section class="account-panel">
                <div class="account-panel-heading"><h2><?= h(t('account_recent')) ?></h2><a href="../forum.php"><?= h(t('nav_forum')) ?> ↗</a></div>
                <?php if ($recentTopics): ?><ul class="account-activity-list"><?php foreach ($recentTopics as $topic): ?><li><a href="../post.php?id=<?= (int)$topic['id'] ?>"><span><?= h($topic['title']) ?></span><time datetime="<?= h(date('c',strtotime($topic['created_at']))) ?>"><?= h(date('m.d',strtotime($topic['created_at']))) ?></time></a></li><?php endforeach; ?></ul>
                <?php else: ?><div class="account-empty"><?= member_ui_icon('post') ?><div><p><?= h(t('account_no_topics')) ?></p><a href="../forum.php"><?= h(t('account_join_discussion')) ?> →</a></div></div><?php endif; ?>
            </section>
        </div>
    </div>
</main>
</body>
</html>

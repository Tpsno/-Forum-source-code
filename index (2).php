<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requireAdmin();  // 仅检查管理员角色，不要求具体权限
$db = Database::getInstance();

$usersCount    = $db->fetch("SELECT COUNT(*) as c FROM users")['c'];
$appsCount     = $db->fetch("SELECT COUNT(*) as c FROM applications")['c'];
$cardsUnused   = $db->fetch("SELECT COUNT(*) as c FROM cards WHERE status='unused'")['c'];
$ticketsOpen   = $db->fetch("SELECT COUNT(*) as c FROM tickets WHERE status='open'")['c'];
$pendingUsers  = $db->fetch("SELECT COUNT(*) as c FROM users WHERE status='pending'")['c'];
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>管理后台 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>管理后台</h2><div><a href="../index.php">前台</a> <a href="../logout.php">退出</a></div></div>
<div class="container">
    <h1>仪表盘</h1>
    <div class="stat-grid">
        <div class="stat-card"><h3>用户总数</h3><p class="stat-value"><?=$usersCount?></p></div>
        <div class="stat-card"><h3>应用数</h3><p class="stat-value"><?=$appsCount?></p></div>
        <div class="stat-card"><h3>未用卡密</h3><p class="stat-value"><?=$cardsUnused?></p></div>
        <div class="stat-card"><h3>待处理工单</h3><p class="stat-value"><?=$ticketsOpen?></p></div>
        <?php if ($pendingUsers > 0): ?><div class="stat-card warn"><h3>待审核用户</h3><p class="stat-value"><a href="users.php"><?=$pendingUsers?></a></p></div><?php endif; ?>
    </div>
    <div style="margin-top:18px; display:flex; gap:9px; flex-wrap:wrap;">
        <a href="apps.php" class="btn">应用管理</a>
        <a href="cards.php" class="btn">卡密管理</a>
        <a href="users.php" class="btn">用户管理</a>
        <a href="tickets.php" class="btn">工单管理</a>
        <a href="forum.php" class="btn">论坛管理</a>
        <a href="settings.php" class="btn">系统设置</a>
        <?php if($auth->isOwner()): ?><a href="admins.php" class="btn">管理员权限</a><?php endif; ?>
        <a href="invites.php" class="btn">邀请码管理</a>
        <a href="roulette.php" class="btn">轮盘管理</a>
        <a href="pcoins.php" class="btn">P币管理</a>
        <a href="workshop.php" class="btn">创意工坊</a>
        <a href="intro_people.php" class="btn">人物介绍管理</a>
        <a href="payments.php" class="btn">支付管理</a>
        <a href="shop.php" class="btn">商品管理</a>
        <?php if($auth->hasPermission('manage_ads')): ?><a href="ads.php" class="btn">广告位管理</a><?php endif; ?>
    </div>
</div>
</body>
</html>

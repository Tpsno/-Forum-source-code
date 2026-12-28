<?php
require_once 'bot.php';
require_once 'sys/auth.php';
require_once 'sys/functions.php';
$auth = new Auth();
$loggedIn = $auth->isLoggedIn();
$db = Database::getInstance();

// 站点统计与最新讨论（数据表缺失时安全降级，cnm死妈bug折磨我10086小时😡）
$stats = ['members' => 0, 'threads' => 0, 'posts' => 0];
$latestThreads = [];
try {
    $stats['members'] = (int)($db->fetch("SELECT COUNT(*) AS c FROM users WHERE status = 'active'")['c'] ?? 0);
    $stats['threads'] = (int)($db->fetch("SELECT COUNT(*) AS c FROM forum_posts")['c'] ?? 0);
    $replies = (int)($db->fetch("SELECT COUNT(*) AS c FROM forum_replies")['c'] ?? 0);
    $stats['posts'] = $stats['threads'] + $replies;
    $latestThreads = $db->fetchAll(
        "SELECT p.id, p.title, p.is_anonymous, p.created_at, u.username, up.avatar, b.name AS board_name
         FROM forum_posts p
         JOIN users u ON p.user_id = u.id
         LEFT JOIN user_profiles up ON u.id = up.user_id
         LEFT JOIN forum_boards b ON p.board_id = b.id
         ORDER BY p.created_at DESC, p.id DESC
         LIMIT 6"
    );
} catch (Exception $e) {
    $latestThreads = [];
}
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('home_title')) ?> - <?= h(t('site_brand')) ?></title>
    <link rel="stylesheet" href="static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b0b0d">
</head>
<body>
<div class="navbar">
    <h2><a href="index.php"><?= h(t('site_brand')) ?></a></h2>
    <div>
        <a href="index.php" class="nav-active"><?= h(t('nav_home')) ?></a>
        <a href="forum.php"><?= h(t('nav_forum')) ?></a>
        <a href="intro_people.php"><?= h(t('nav_intro')) ?></a>
        <a href="member/store.php"><?= h(t('nav_store')) ?></a>
        <?php if ($loggedIn): ?>
            <a href="member/index.php"><?= h(t('nav_member')) ?></a>
            <?php if ($auth->isAdmin()): ?><a href="admin/index.php"><?= h(t('nav_admin')) ?></a><?php endif; ?>
            <a href="logout.php"><?= h(t('nav_logout')) ?></a>
        <?php else: ?>
            <a href="login.php"><?= h(t('nav_login')) ?></a>
            <a href="register.php" class="nav-btn nav-btn-primary"><?= h(t('nav_register')) ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="container">
    <section class="home-hero">
        <span class="home-eyebrow"><?= h(t('home_eyebrow')) ?></span>
        <h1><?= h(t('home_title')) ?></h1>
        <p class="home-tagline"><?= h(t('home_tagline')) ?></p>
        <p class="home-desc"><?= h(t('home_desc')) ?></p>
        <div class="home-actions">
            <a href="forum.php" class="btn btn-primary btn-lg"><?= h(t('home_cta_forum')) ?></a>
            <?php if ($loggedIn): ?>
                <a href="member/index.php" class="btn btn-lg"><?= h(t('home_cta_member')) ?></a>
            <?php else: ?>
                <a href="register.php" class="btn btn-lg"><?= h(t('home_cta_register')) ?></a>
            <?php endif; ?>
        </div>
        <div class="home-stats">
            <div class="home-stat"><b><?= (int)$stats['threads'] ?></b><span><?= h(t('home_stat_threads')) ?></span></div>
            <div class="home-stat"><b><?= (int)$stats['posts'] ?></b><span><?= h(t('home_stat_posts')) ?></span></div>
            <div class="home-stat"><b><?= (int)$stats['members'] ?></b><span><?= h(t('home_stat_members')) ?></span></div>
        </div>
    </section>

    <section class="home-features">
        <div class="home-feature">
            <div class="home-feature-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
            </div>
            <h3><?= h(t('home_feat1_title')) ?></h3>
            <p><?= h(t('home_feat1_desc')) ?></p>
        </div>
        <div class="home-feature">
            <div class="home-feature-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            </div>
            <h3><?= h(t('home_feat2_title')) ?></h3>
            <p><?= h(t('home_feat2_desc')) ?></p>
        </div>
        <div class="home-feature">
            <div class="home-feature-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
            </div>
            <h3><?= h(t('home_feat3_title')) ?></h3>
            <p><?= h(t('home_feat3_desc')) ?></p>
        </div>
        <div class="home-feature">
            <div class="home-feature-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
            </div>
            <h3><?= h(t('home_feat4_title')) ?></h3>
            <p><?= h(t('home_feat4_desc')) ?></p>
        </div>
    </section>

    <section class="home-forum">
        <div class="home-section-head">
            <h2><?= h(t('home_forum_title')) ?></h2>
            <a href="forum.php"><?= h(t('home_forum_more')) ?></a>
        </div>
        <div class="home-forum-list">
            <?php if (empty($latestThreads)): ?>
                <div class="home-empty" style="grid-column:1 / -1;"><?= h(t('home_forum_empty')) ?></div>
            <?php else: ?>
                <?php foreach ($latestThreads as $th): ?>
                <a class="home-forum-item" href="post.php?id=<?= (int)$th['id'] ?>">
                    <img class="avatar-mini" src="<?= (!$th['is_anonymous'] && $th['avatar']) ? h($th['avatar']) : 'static/default-avatar.png' ?>" alt="">
                    <div class="home-forum-item-main">
                        <span class="home-forum-item-title"><?= h($th['title']) ?></span>
                        <div class="home-forum-item-meta">
                            <?= h($th['is_anonymous'] ? t('forum_anonymous') : $th['username']) ?>
                            <?php if (!empty($th['board_name'])): ?> · <?= h($th['board_name']) ?><?php endif; ?>
                            · <?= date('m-d H:i', strtotime($th['created_at'])) ?>
                        </div>
                    </div>
                </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <footer class="home-footer">
        <div class="home-footer-links">
            <a href="index.php"><?= h(t('nav_home')) ?></a>
            <a href="forum.php"><?= h(t('nav_forum')) ?></a>
            <a href="intro_people.php"><?= h(t('nav_intro')) ?></a>
            <a href="member/store.php"><?= h(t('nav_store')) ?></a>
            <?php if ($loggedIn): ?>
                <a href="member/index.php"><?= h(t('nav_member')) ?></a>
            <?php else: ?>
                <a href="login.php"><?= h(t('nav_login')) ?></a>
            <?php endif; ?>
        </div>
        <div>© <?= date('Y') ?> <?= h(t('site_brand')) ?> · <?= h(t('home_footer_note')) ?></div>
    </footer>
</div>
</body>
</html>

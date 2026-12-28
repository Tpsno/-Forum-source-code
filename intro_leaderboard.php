<?php
/**
 * 人物介绍 - 每日排行榜
 * 今日好评TOP10 / 今日差评TOP10
 */
require_once 'sys/auth.php';
require_once 'sys/functions.php';
$auth = new Auth();
$db = Database::getInstance();
$loggedIn = $auth->isLoggedIn();

$topGood = $db->fetchAll(
    "SELECT p.*, u.username, up.avatar, up.name_color,
            COUNT(r.id) as today_count
     FROM intro_people p
     JOIN intro_reviews r ON p.id = r.person_id
     LEFT JOIN users u ON p.user_id = u.id
     LEFT JOIN user_profiles up ON u.id = up.user_id
     WHERE r.rating_type = 'good'
       AND DATE(r.created_at) = CURDATE()
       AND p.status = 'active'
     GROUP BY p.id
     ORDER BY today_count DESC
     LIMIT 10"
);

$topBad = $db->fetchAll(
    "SELECT p.*, u.username, up.avatar, up.name_color,
            COUNT(r.id) as today_count
     FROM intro_people p
     JOIN intro_reviews r ON p.id = r.person_id
     LEFT JOIN users u ON p.user_id = u.id
     LEFT JOIN user_profiles up ON u.id = up.user_id
     WHERE r.rating_type = 'bad'
       AND DATE(r.created_at) = CURDATE()
       AND p.status = 'active'
     GROUP BY p.id
     ORDER BY today_count DESC
     LIMIT 10"
);
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('lead_title')) ?> - <?= h(t('nav_intro')) ?> - <?= h(t('site_brand')) ?></title>
    <link rel="stylesheet" href="static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .leaderboard-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 25px; }
        .rank-item { display: flex; align-items: center; gap: 15px; padding: 12px 0; border-bottom: 1px solid var(--border); }
        .rank-item:last-child { border-bottom: none; }
        .rank-num { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 0.9em; }
        .rank-num.top3 { background: var(--main-col); color: var(--bg-col); }
        .rank-num.other { background: var(--bg-col); color: var(--text-secondary); border: 1px solid var(--border); }
        .rank-info { flex: 1; }
        .rank-info a { font-weight: 600; font-size: 1.05em; }
        .rank-count { font-weight: bold; font-size: 1.1em; }
        .rank-count-good { color: var(--success); }
        .rank-count-bad { color: var(--danger); }
        @media (max-width: 768px) { .leaderboard-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="navbar">
    <h2><a href="intro_people.php" style="color:var(--main-col);"><?= h(t('nav_intro')) ?></a> → <?= h(t('lead_title')) ?></h2>
    <div>
        <a href="index.php"><?= h(t('nav_home')) ?></a>
        <a href="intro_people.php"><?= h(t('lead_nav_list')) ?></a>
        <a href="forum.php"><?= h(t('nav_forum')) ?></a>
        <?php if ($loggedIn): ?>
            <a href="intro_add.php"><?= h(t('lead_nav_publish')) ?></a>
            <a href="member/index.php"><?= h(t('nav_member')) ?></a>
            <?php if ($auth->isAdmin()): ?><a href="admin/index.php"><?= h(t('nav_admin')) ?></a><?php endif; ?>
            <a href="logout.php"><?= h(t('nav_logout')) ?></a>
        <?php else: ?>
            <a href="login.php"><?= h(t('nav_login')) ?></a>
        <?php endif; ?>
    </div>
</div>
<div class="container">
    <h1><?= h(t('lead_today')) ?> - <?= h(date(t('lead_date_fmt'))) ?></h1>

    <div class="leaderboard-grid">
        <div class="card">
            <h2 style="color:var(--success); margin-bottom:15px;">👍 <?= h(t('lead_top_good')) ?></h2>
            <?php if (empty($topGood)): ?>
                <p style="color:var(--text-secondary); text-align:center; padding:30px 0;"><?= h(t('lead_no_good')) ?></p>
            <?php else: ?>
                <?php foreach ($topGood as $i => $item): ?>
                    <div class="rank-item">
                        <div class="rank-num <?= $i < 3 ? 'top3' : 'other' ?>"><?= $i + 1 ?></div>
                        <div class="rank-info">
                            <a href="intro_view.php?id=<?= $item['id'] ?>"><?= h($item['title']) ?></a>
                            <div style="font-size:0.85em; color:var(--text-secondary);">
                                <?php if ($item['is_anonymous']): ?><?= h(t('lead_anonymous')) ?><?php else: ?><?= h($item['username'] ?? t('lead_user_deleted')) ?><?php endif; ?>
                            </div>
                        </div>
                        <div class="rank-count rank-count-good">+<?= $item['today_count'] ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2 style="color:var(--danger); margin-bottom:15px;">👎 <?= h(t('lead_top_bad')) ?></h2>
            <?php if (empty($topBad)): ?>
                <p style="color:var(--text-secondary); text-align:center; padding:30px 0;"><?= h(t('lead_no_bad')) ?></p>
            <?php else: ?>
                <?php foreach ($topBad as $i => $item): ?>
                    <div class="rank-item">
                        <div class="rank-num <?= $i < 3 ? 'top3' : 'other' ?>"><?= $i + 1 ?></div>
                        <div class="rank-info">
                            <a href="intro_view.php?id=<?= $item['id'] ?>"><?= h($item['title']) ?></a>
                            <div style="font-size:0.85em; color:var(--text-secondary);">
                                <?php if ($item['is_anonymous']): ?><?= h(t('lead_anonymous')) ?><?php else: ?><?= h($item['username'] ?? t('lead_user_deleted')) ?><?php endif; ?>
                            </div>
                        </div>
                        <div class="rank-count rank-count-bad">-<?= $item['today_count'] ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div style="text-align:center; margin-top:30px;">
        <a href="intro_people.php" class="btn btn-primary"><?= h(t('lead_view_all')) ?></a>
    </div>
</div>
</body>
</html>

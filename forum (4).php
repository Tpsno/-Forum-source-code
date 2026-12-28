<?php
require_once 'bot.php'; // 公开页面人机验证闸门
require_once 'sys/auth.php';
require_once 'sys/functions.php';
$auth = new Auth();
$loggedIn = $auth->isLoggedIn();
$db = Database::getInstance();

$user = $loggedIn ? $auth->getUser() : null;
$isVip = $user ? user_is_vip($db, $user) : false;

// 创建分组处理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_board'])) {
    if (!$loggedIn) {
        setFlash('error', t('forum_need_login'));
        redirect('login.php');
    }
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', t('auth_err_csrf'));
        redirect('forum.php');
    }
    $sectionId = (int)($_POST['section_id'] ?? 0);
    $sec = $db->fetch("SELECT * FROM forum_sections WHERE id = ?", [$sectionId]);
    $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
    $desc = is_string($_POST['desc'] ?? null) ? trim($_POST['desc']) : '';
    if (mb_strlen($name) > 100) $name = mb_substr($name, 0, 100);
    if (mb_strlen($desc) > 300) $desc = mb_substr($desc, 0, 300);

    // 权限判断：管理员总是可以；VIP/普通用户按分区设置
    $canCreate = false;
    if ($sec) {
        if ($auth->isAdmin()) {
            $canCreate = true;
        } elseif ($isVip && $sec['allow_vip_create_board']) {
            $canCreate = true;
        } elseif (!$isVip && $sec['allow_user_create_board']) {
            $canCreate = true;
        }
    }

    if (!$canCreate) {
        setFlash('error', t('forum_create_no_permission'));
    } elseif ($name === '') {
        setFlash('error', t('forum_board_name_required'));
    } else {
        $db->insert('forum_boards', [
            'section_id'      => $sectionId,
            'name'            => $name,
            'description'     => $desc,
            'allow_reply'     => 1,
            'allow_user_post' => isset($_POST['allow_user_post']) ? 1 : 0,
            'allow_vip_post'  => isset($_POST['allow_vip_post']) ? 1 : 0,
            'created_by'      => $_SESSION['user_id']
        ]);
        setFlash('success', t('forum_create_success'));
    }
    redirect('forum.php');
}

$sections = $db->fetchAll("SELECT * FROM forum_sections ORDER BY sort_order ASC, id ASC");

// 论坛公告（可多条）
$announcements = [];
try {
    $announcements = $db->fetchAll("SELECT * FROM forum_announcements WHERE is_active = 1 ORDER BY sort_order ASC, id DESC");
} catch (Exception $e) {
    $announcements = [];
}

// 未读信息数
$unreadMessages = $loggedIn ? unread_message_count($user['id']) : 0;

// 板块 + 主题数/回复数统计
$boardsBySection = [];
try {
    $boardRows = $db->fetchAll(
        "SELECT b.*, u.username AS creator_name,
                (SELECT COUNT(*) FROM forum_posts p WHERE p.board_id = b.id) AS post_count,
                (SELECT COUNT(*) FROM forum_replies r JOIN forum_posts p2 ON r.post_id = p2.id WHERE p2.board_id = b.id) AS reply_count
         FROM forum_boards b
         LEFT JOIN users u ON b.created_by = u.id
         ORDER BY b.sort_order ASC, b.id ASC"
    );
    foreach ($boardRows as $b) {
        $boardsBySection[(int)$b['section_id']][] = $b;
    }
} catch (Exception $e) {
    $boardsBySection = [];
}

// 每个板块的最新帖子
$latestByBoard = [];
try {
    $rows = $db->fetchAll(
        "SELECT p.id, p.board_id, p.title, p.created_at, p.is_anonymous, u.username
         FROM forum_posts p
         JOIN users u ON p.user_id = u.id
         ORDER BY p.created_at DESC, p.id DESC
         LIMIT 300"
    );
    foreach ($rows as $row) {
        $bid = (int)$row['board_id'];
        if (!isset($latestByBoard[$bid])) $latestByBoard[$bid] = $row;
    }
} catch (Exception $e) {
    $latestByBoard = [];
}

// 侧栏最新帖子
$latestPosts = [];
try {
    $latestPosts = $db->fetchAll(
        "SELECT p.id, p.title, p.user_id, p.is_anonymous, p.created_at, u.username, up.avatar, b.name AS board_name, b.id AS board_id
         FROM forum_posts p
         JOIN users u ON p.user_id = u.id
         LEFT JOIN user_profiles up ON u.id = up.user_id
         JOIN forum_boards b ON p.board_id = b.id
         ORDER BY p.created_at DESC, p.id DESC
         LIMIT 10"
    );
} catch (Exception $e) {
    $latestPosts = [];
}

// 全站统计
$forumStats = ['sections' => count($sections), 'boards' => 0, 'threads' => 0, 'posts' => 0, 'members' => 0];
try {
    foreach ($boardsBySection as $list) $forumStats['boards'] += count($list);
    $forumStats['threads']  = (int)($db->fetch("SELECT COUNT(*) AS c FROM forum_posts")['c'] ?? 0);
    $forumStats['posts']    = (int)($db->fetch("SELECT COUNT(*) AS c FROM forum_replies")['c'] ?? 0);
    $forumStats['members']  = (int)($db->fetch("SELECT COUNT(*) AS c FROM users WHERE status = 'active'")['c'] ?? 0);
} catch (Exception $e) {}

$secIcons = [
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2 2 7l10 5 10-5-10-5z"/><path d="m2 17 10 5 10-5"/><path d="m2 12 10 5 10-5"/></svg>',
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>',
];
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('forum_title')) ?> - <?= h(t('site_brand')) ?></title>
    <link rel="stylesheet" href="static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body>
<div class="navbar">
    <h2><a href="index.php"><?= h(t('site_brand')) ?></a></h2>
    <div>
        <a href="index.php"><?= h(t('nav_home')) ?></a>
        <a href="forum.php" class="nav-active"><?= h(t('nav_forum')) ?></a>
        <a href="intro_people.php"><?= h(t('nav_intro')) ?></a>
        <a href="member/store.php"><?= h(t('nav_store')) ?></a>
        <?php if ($loggedIn): ?>
            <a href="member/messages.php" class="nav-inbox"><?= h(t('msg_inbox')) ?><?php if ($unreadMessages > 0): ?><span class="msg-badge"><?= (int)$unreadMessages ?></span><?php endif; ?></a>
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
    <?php $flash = getFlash(); if (!empty($flash['message'])): ?>
        <div class="flash-msg flash-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
    <?php endif; ?>

    <div class="forum-head">
        <div>
            <h1><?= h(t('forum_title')) ?></h1>
            <p class="forum-sub"><?= h(t('forum_subtitle')) ?></p>
        </div>
    </div>

    <div class="forum-stats">
        <div class="fstat"><b><?= (int)$forumStats['boards'] ?></b><span><?= h(t('forum_stat_boards')) ?></span></div>
        <div class="fstat"><b><?= (int)$forumStats['threads'] ?></b><span><?= h(t('forum_stat_threads')) ?></span></div>
        <div class="fstat"><b><?= (int)$forumStats['posts'] ?></b><span><?= h(t('forum_stat_replies')) ?></span></div>
        <div class="fstat"><b><?= (int)$forumStats['members'] ?></b><span><?= h(t('forum_stat_members')) ?></span></div>
    </div>

    <?php if (!empty($announcements)): ?>
    <div class="announcement-list">
        <?php foreach ($announcements as $an): ?>
            <div class="announcement">
                <div class="announcement-head">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
                    <strong><?= h($an['title']) ?></strong>
                </div>
                <div class="announcement-body"><?= nl2br(h($an['content'])) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="forum-layout">
        <div class="forum-main">
            <?php if (empty($sections)): ?>
                <div class="card"><?= h(t('forum_no_sections')) ?></div>
            <?php else: ?>
                <?php foreach ($sections as $idx => $sec):
                    $boards = $boardsBySection[(int)$sec['id']] ?? [];
                    $canCreateHere = false;
                    if ($loggedIn) {
                        if ($auth->isAdmin()) $canCreateHere = true;
                        elseif ($isVip)       $canCreateHere = (bool)$sec['allow_vip_create_board'];
                        else                  $canCreateHere = (bool)$sec['allow_user_create_board'];
                    }
                    $icon = $secIcons[$idx % count($secIcons)];
                ?>
                <section class="card forum-section">
                    <div class="section-head">
                        <div class="section-title-wrap">
                            <span class="section-icon"><?= $icon ?></span>
                            <div>
                                <h2 class="section-title"><?= h($sec['name']) ?></h2>
                                <?php if (!empty($sec['description'])): ?><p class="section-desc"><?= h($sec['description']) ?></p><?php endif; ?>
                            </div>
                        </div>
                        <span class="section-count"><?= count($boards) ?> <?= h(t('forum_stat_boards')) ?></span>
                    </div>

                    <?php if (!empty($boards)): ?>
                    <div class="board-list">
                        <?php foreach ($boards as $board):
                            $last = $latestByBoard[(int)$board['id']] ?? null;
                            $creatorName = $board['created_by'] ? ($board['creator_name'] ?: t('forum_anonymous')) : t('forum_creator_admin');
                        ?>
                        <div class="board-row">
                            <a class="board-avatar" href="board.php?id=<?= (int)$board['id'] ?>" style="background:<?= h(forum_board_color($board['name'])) ?>"><?= h(forum_board_initial($board['name'])) ?></a>
                            <div class="board-info">
                                <a class="board-name" href="board.php?id=<?= (int)$board['id'] ?>"><?= h($board['name']) ?></a>
                                <?php if (!empty($board['description'])): ?><p class="board-desc"><?= h($board['description']) ?></p><?php endif; ?>
                                <div class="board-creator"><?= h(t('forum_board_by', ['name' => $creatorName])) ?></div>
                            </div>
                            <div class="board-stats">
                                <div><b><?= (int)$board['post_count'] ?></b><span><?= h(t('forum_board_threads')) ?></span></div>
                                <div><b><?= (int)$board['reply_count'] ?></b><span><?= h(t('forum_board_replies')) ?></span></div>
                            </div>
                            <div class="board-last">
                                <?php if ($last): ?>
                                    <a class="board-last-title" href="post.php?id=<?= (int)$last['id'] ?>"><?= h($last['title']) ?></a>
                                    <span class="board-last-meta"><?= h($last['is_anonymous'] ? t('forum_anonymous') : $last['username']) ?> · <?= date('m-d H:i', strtotime($last['created_at'])) ?></span>
                                <?php else: ?>
                                    <span class="board-last-empty"><?= h(t('forum_board_no_posts')) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <p style="padding:16px 20px; margin:0; color:var(--text-secondary); font-size:13px;"><?= h(t('forum_section_empty')) ?></p>
                    <?php endif; ?>

                    <?php if ($canCreateHere): ?>
                    <details class="create-board">
                        <summary>＋ <?= h(t('forum_create_board')) ?></summary>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="create_board" value="1">
                            <input type="hidden" name="section_id" value="<?= (int)$sec['id'] ?>">
                            <input class="form-input" name="name" maxlength="100" placeholder="<?= h(t('forum_board_name_ph')) ?>" required>
                            <input class="form-input" name="desc" maxlength="300" placeholder="<?= h(t('forum_board_desc_ph')) ?>">
                            <div style="display:flex; gap:14px; flex-wrap:wrap;">
                                <label><input type="checkbox" name="allow_user_post" checked> <?= h(t('forum_allow_user_post')) ?></label>
                                <label><input type="checkbox" name="allow_vip_post" checked> <?= h(t('forum_allow_vip_post')) ?></label>
                            </div>
                            <div><button class="btn btn-primary btn-sm" type="submit"><?= h(t('forum_create_btn')) ?></button></div>
                        </form>
                    </details>
                    <?php endif; ?>
                </section>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <aside class="forum-sidebar">
            <div class="card sidebar-card">
                <h3><?= h(t('forum_latest_posts')) ?></h3>
                <?php if (empty($latestPosts)): ?>
                    <p style="color:var(--text-secondary); font-size:13px;"><?= h(t('forum_no_posts')) ?></p>
                <?php else: ?>
                    <?php foreach ($latestPosts as $lp): ?>
                        <div class="latest-post-item">
                            <img class="avatar-mini" src="<?= (!$lp['is_anonymous'] && $lp['avatar']) ? h($lp['avatar']) : 'static/default-avatar.png' ?>" alt="">
                            <div>
                                <a class="latest-post-title" href="post.php?id=<?= (int)$lp['id'] ?>"><?= h($lp['title']) ?></a>
                                <div class="post-meta">
                                    <?php if ($lp['is_anonymous']): ?>
                                        <?= h(t('forum_anonymous')) ?>
                                    <?php else: ?>
                                        <a href="member/profile.php?id=<?= (int)$lp['user_id'] ?>"><?= h($lp['username']) ?></a>
                                    <?php endif; ?>
                                    · <?= date('m-d H:i', strtotime($lp['created_at'])) ?>
                                    · <a href="board.php?id=<?= (int)$lp['board_id'] ?>"><?= h($lp['board_name']) ?></a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if ($loggedIn): ?>
            <div class="card sidebar-card">
                <h3><?= h(t('forum_quick_links')) ?></h3>
                <div class="side-links">
                    <a href="member/profile.php"><?= h(t('forum_link_profile')) ?></a>
                    <a href="member/security.php"><?= h(t('forum_link_security')) ?></a>
                    <a href="member/messages.php"><?= h(t('msg_inbox')) ?><?php if ($unreadMessages > 0): ?><span class="msg-badge"><?= (int)$unreadMessages ?></span><?php endif; ?></a>
                    <a href="member/index.php"><?= h(t('nav_member')) ?></a>
                </div>
            </div>
            <?php else: ?>
            <div class="card sidebar-card guest-cta">
                <h3><?= h(t('nav_login')) ?></h3>
                <p><?= h(t('forum_guest_cta')) ?></p>
                <a href="login.php" class="btn btn-sm"><?= h(t('nav_login')) ?></a>
                <a href="register.php" class="btn btn-sm btn-primary"><?= h(t('nav_register')) ?></a>
            </div>
            <?php endif; ?>
        </aside>
    </div>
</div>
</body>
</html>

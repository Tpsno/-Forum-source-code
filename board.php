<?php
require_once 'bot.php'; // 公开页面人机验证闸门
require_once 'sys/auth.php';
require_once 'sys/functions.php';
$auth = new Auth();
$db = Database::getInstance();
$boardId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($boardId === false || $boardId === null) {
    http_response_code(404);
    die(h(t('board_not_found')));
}
$board = $db->fetch("SELECT * FROM forum_boards WHERE id = ?", [$boardId]);
if (!$board) {
    http_response_code(404);
    die(h(t('board_not_found')));
}

$loggedIn = $auth->isLoggedIn();
$isAdmin = $auth->isAdmin();
$user = $loggedIn ? $auth->getUser() : null;
$isVip = $user ? user_is_vip($db, $user) : false;
$unreadMessages = $loggedIn ? unread_message_count($user['id']) : 0;

// 分组发帖权限：管理员总是可以；VIP/普通用户按分组设置
$canPost = false;
if ($loggedIn) {
    if ($isAdmin)          $canPost = true;
    elseif ($isVip)        $canPost = (bool)$board['allow_vip_post'];
    else                   $canPost = (bool)$board['allow_user_post'];
}

// 管理员删除帖子（POST + CSRF，防止通过 GET 链接被 CSRF 删除）
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_post'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', t('auth_err_csrf'));
        redirect("board.php?id={$boardId}");
    }
    $deleteId = (int)$_POST['delete_post'];
    $db->query("DELETE FROM forum_posts WHERE id = ? AND board_id = ?", [$deleteId, $boardId]);
    setFlash('success', t('board_post_deleted'));
    redirect("board.php?id={$boardId}");
}

// 发帖处理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['title']) && !isset($_POST['delete_post'])) {
    if (!$canPost) {
        setFlash('error', t('board_no_permission'));
        redirect("board.php?id={$boardId}");
    }
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', t('auth_err_csrf'));
        redirect("board.php?id={$boardId}");
    }
    $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
    $content = is_string($_POST['content'] ?? null) ? trim($_POST['content']) : '';
    if ($title === '' || $content === '') {
        setFlash('error', t('board_title_content_required'));
        redirect("board.php?id={$boardId}");
    }
    if (mb_strlen($title) > 255) $title = mb_substr($title, 0, 255);
    if (mb_strlen($content) > 50000) $content = mb_substr($content, 0, 50000);
    $postId = $db->insert('forum_posts', [
        'board_id'     => $boardId,
        'user_id'      => $_SESSION['user_id'],
        'title'        => $title,
        'content'      => $content,
        'is_anonymous' => isset($_POST['is_anonymous']) ? 1 : 0
    ]);
    $attachment = handleFileUpload('attachment');
    if ($attachment) {
        $db->insert('forum_attachments', [
            'post_id' => $postId,
            'user_id' => $_SESSION['user_id'],
            'filename' => $attachment['filename'],
            'filepath' => $attachment['filepath'],
            'filesize' => $attachment['filesize']
        ]);
    }
    setFlash('success', t('board_post_published'));
    redirect("post.php?id={$postId}");
}

$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';
$composerOpen = ($msgType === 'error');

$posts = $db->fetchAll(
    "SELECT p.*, u.username, up.avatar, up.name_color,
            (SELECT COUNT(*) FROM forum_replies r WHERE r.post_id = p.id) AS reply_count
     FROM forum_posts p
     JOIN users u ON p.user_id = u.id
     LEFT JOIN user_profiles up ON u.id = up.user_id
     WHERE p.board_id = ?
     ORDER BY p.is_pinned DESC, p.updated_at DESC, p.id DESC",
    [$boardId]
);

$threadCount = count($posts);
$replyCount = 0;
$viewCount = 0;
foreach ($posts as $p) {
    $replyCount += (int)$p['reply_count'];
    $viewCount += (int)$p['views'];
}
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h($board['name']) ?> - <?= h(t('site_brand')) ?></title>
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
            <a href="member/messages.php"><?= h(t('msg_inbox')) ?><?php if ($unreadMessages > 0): ?><span class="msg-badge"><?= (int)$unreadMessages ?></span><?php endif; ?></a>
            <a href="member/index.php"><?= h(t('nav_member')) ?></a>
            <?php if ($isAdmin): ?><a href="admin/index.php"><?= h(t('nav_admin')) ?></a><?php endif; ?>
            <a href="logout.php"><?= h(t('nav_logout')) ?></a>
        <?php else: ?>
            <a href="login.php"><?= h(t('nav_login')) ?></a>
            <a href="register.php" class="nav-btn nav-btn-primary"><?= h(t('nav_register')) ?></a>
        <?php endif; ?>
    </div>
</div>

<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= h($msgType) ?>"><?= h($msg) ?></div><?php endif; ?>

    <nav class="breadcrumb">
        <a href="index.php"><?= h(t('nav_home')) ?></a>
        <span>/</span>
        <a href="forum.php"><?= h(t('nav_forum')) ?></a>
        <span>/</span>
        <span class="current"><?= h($board['name']) ?></span>
    </nav>

    <div class="card board-hero">
        <div class="board-hero-main">
            <span class="board-avatar board-avatar-lg" style="background:<?= h(forum_board_color($board['name'])) ?>"><?= h(forum_board_initial($board['name'])) ?></span>
            <div style="min-width:0;">
                <h1><?= h($board['name']) ?></h1>
                <?php if (!empty($board['description'])): ?><p class="board-desc"><?= h($board['description']) ?></p><?php endif; ?>
                <a class="breadcrumb" style="margin:0;" href="forum.php"><?= h(t('board_back_forum')) ?></a>
            </div>
        </div>
        <div class="board-hero-stats">
            <div class="bstat"><b><?= (int)$threadCount ?></b><span><?= h(t('forum_board_threads')) ?></span></div>
            <div class="bstat"><b><?= (int)$replyCount ?></b><span><?= h(t('forum_board_replies')) ?></span></div>
            <div class="bstat"><b><?= (int)$viewCount ?></b><span><?= h(t('board_col_views')) ?></span></div>
        </div>
    </div>

    <?php if ($canPost): ?>
    <details class="card composer-card" <?= $composerOpen ? 'open' : '' ?>>
        <summary class="composer-toggle">
            <span>＋ <?= h(t('board_new_thread_btn')) ?></span>
            <span class="composer-arrow">▾</span>
        </summary>
        <form method="POST" enctype="multipart/form-data" class="composer-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input class="form-input" name="title" maxlength="255" placeholder="<?= h(t('board_title_ph')) ?>" required>
            <textarea class="form-input" name="content" rows="6" placeholder="<?= h(t('board_content_ph')) ?>" required></textarea>
            <div class="composer-row">
                <label><input type="checkbox" name="is_anonymous" value="1"> <?= h(t('board_anonymous_post')) ?></label>
                <input type="file" name="attachment" class="form-input" aria-label="<?= h(t('board_attachment_optional')) ?>">
                <button class="btn btn-primary" type="submit"><?= h(t('board_submit')) ?></button>
            </div>
        </form>
    </details>
    <?php elseif ($loggedIn): ?>
        <div class="flash-msg flash-info"><?= h(t('board_no_permission')) ?></div>
    <?php else: ?>
        <div class="flash-msg flash-info"><?= h(t('forum_guest_cta')) ?> · <a href="login.php"><?= h(t('nav_login')) ?></a> / <a href="register.php"><?= h(t('nav_register')) ?></a></div>
    <?php endif; ?>

    <div class="card topic-list">
        <div class="topic-list-head">
            <span><?= h(t('board_col_topic')) ?></span>
            <span><?= h(t('board_col_author')) ?></span>
            <span class="th-num"><?= h(t('board_col_replies')) ?></span>
            <span class="th-num"><?= h(t('board_col_views')) ?></span>
            <span class="th-last"><?= h(t('board_col_last')) ?></span>
        </div>
        <?php foreach ($posts as $p): ?>
        <div class="topic-row">
            <div class="topic-main">
                <img class="avatar-small" src="<?= (!$p['is_anonymous'] && $p['avatar']) ? h($p['avatar']) : 'static/default-avatar.png' ?>" alt="">
                <div class="topic-main-body">
                    <a class="topic-title" href="post.php?id=<?= (int)$p['id'] ?>"><?= h($p['title']) ?></a>
                    <?php if ($p['is_pinned']): ?><span class="pin-badge"><?= h(t('board_pinned')) ?></span><?php endif; ?>
                    <?php if ($isAdmin): ?>
                    <form method="POST" class="topic-actions" onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('board_confirm_delete_post'), JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)">
                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="delete_post" value="<?= (int)$p['id'] ?>">
                        <button type="submit" class="delete-btn" title="<?= h(t('board_delete_post')) ?>" aria-label="<?= h(t('board_delete_post')) ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                    </form>
                    <?php endif; ?>
                    <div class="topic-sub">
                        <?php if ($p['is_anonymous']): ?>
                            <?= h(t('forum_anonymous')) ?>
                        <?php else: ?>
                            <a href="member/profile.php?id=<?= (int)$p['user_id'] ?>"><?= h($p['username']) ?></a>
                        <?php endif; ?>
                        · <?= h($p['created_at']) ?>
                        · <?= h(t('board_col_replies')) ?> <?= (int)$p['reply_count'] ?> · <?= h(t('board_col_views')) ?> <?= (int)$p['views'] ?>
                    </div>
                </div>
            </div>
            <div class="topic-author">
                <?php if ($p['is_anonymous']): ?>
                    <?= h(t('forum_anonymous')) ?>
                <?php else: ?>
                    <a href="member/profile.php?id=<?= (int)$p['user_id'] ?>" style="color:<?= $p['name_color'] ? h(nick_color($p['name_color'])) : 'inherit' ?>"><?= h($p['username']) ?></a>
                <?php endif; ?>
            </div>
            <div class="topic-num"><?= (int)$p['reply_count'] ?></div>
            <div class="topic-num"><?= (int)$p['views'] ?></div>
            <div class="topic-last"><?= h(date('m-d H:i', strtotime($p['updated_at']))) ?></div>
        </div>
        <?php endforeach; ?>
        <?php if (empty($posts)): ?>
        <div class="empty-state">
            <h3><?= h(t('board_no_posts_title')) ?></h3>
            <p><?= h(t('board_no_posts_hint')) ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>

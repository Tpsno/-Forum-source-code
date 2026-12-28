<?php
require_once 'bot.php'; // 公开页面人机验证闸门
require_once 'sys/auth.php';
require_once 'sys/functions.php';
$auth = new Auth();
$db = Database::getInstance();
$postId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($postId === false || $postId === null) {
    http_response_code(404);
    die(h(t('post_not_found')));
}

$post = $db->fetch(
    "SELECT p.*, u.username, up.avatar, up.name_color, b.allow_reply, b.name AS board_name
     FROM forum_posts p
     JOIN users u ON p.user_id = u.id
     LEFT JOIN user_profiles up ON u.id = up.user_id
     JOIN forum_boards b ON p.board_id = b.id
     WHERE p.id = ?",
    [$postId]
);
if (!$post) {
    http_response_code(404);
    die(h(t('post_not_found')));
}

$loggedIn = $auth->isLoggedIn();
$isAdmin = $auth->isAdmin();
$currentUserId = $loggedIn ? (int)$_SESSION['user_id'] : 0;
$isLocked = !empty($post['is_locked']);
$canReply = !empty($post['allow_reply']) && $loggedIn && !$isLocked;

// 所有写操作统一做 CSRF 校验，且管理员删除改为 POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', t('auth_err_csrf'));
        redirect("post.php?id={$postId}");
    }

    // 管理员删除帖子（跳回板块）
    if ($isAdmin && isset($_POST['delete_post'])) {
        $db->query("DELETE FROM forum_posts WHERE id = ?", [$postId]);
        setFlash('success', t('post_deleted'));
        redirect("board.php?id=" . (int)$post['board_id']);
    }

    // 管理员删除回复
    if ($isAdmin && isset($_POST['delete_reply'])) {
        $replyId = (int)$_POST['delete_reply'];
        $db->query("DELETE FROM forum_replies WHERE id = ? AND post_id = ?", [$replyId, $postId]);
        setFlash('success', t('post_reply_deleted'));
        redirect("post.php?id={$postId}");
    }

    // 点赞
    if ($loggedIn && isset($_POST['like'])) {
        $type = is_string($_POST['like_type'] ?? null) ? $_POST['like_type'] : '';
        $targetId = (int)($_POST['like_id'] ?? 0);
        $valid = false;
        if ($type === 'post' && $targetId === $postId) {
            $valid = true;
        } elseif ($type === 'reply' && $targetId > 0) {
            $valid = (bool)$db->fetch("SELECT id FROM forum_replies WHERE id = ? AND post_id = ?", [$targetId, $postId]);
        }
        if ($valid) {
            toggleLike($currentUserId, $type, $targetId);
        }
        redirect("post.php?id={$postId}");
    }

    // 回复提交
    if (isset($_POST['content']) && !isset($_POST['like'])) {
        if (!$canReply) {
            setFlash('error', t('post_replies_closed'));
            redirect("post.php?id={$postId}");
        }
        $content = is_string($_POST['content'] ?? null) ? trim($_POST['content']) : '';
        if ($content !== '') {
            if (mb_strlen($content) > 20000) $content = mb_substr($content, 0, 20000);
            $replyId = $db->insert('forum_replies', [
                'post_id' => $postId,
                'user_id' => $currentUserId,
                'content' => $content
            ]);
            $attachment = handleFileUpload('attachment');
            if ($attachment) {
                $db->insert('forum_attachments', [
                    'reply_id' => $replyId,
                    'user_id' => $currentUserId,
                    'filename' => $attachment['filename'],
                    'filepath' => $attachment['filepath'],
                    'filesize' => $attachment['filesize']
                ]);
            }
            // 回复后更新主题活跃时间，便于板块列表按最新回复排序
            $db->query("UPDATE forum_posts SET updated_at = NOW() WHERE id = ?", [$postId]);
            setFlash('success', t('post_reply_success'));
            redirect("post.php?id={$postId}");
        }
        setFlash('error', t('board_title_content_required'));
        redirect("post.php?id={$postId}");
    }
}

$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

// 浏览计数：显式把 updated_at 赋回原值，避免触发 ON UPDATE 刷新排序时间
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $db->query("UPDATE forum_posts SET views = views + 1, updated_at = updated_at WHERE id = ?", [$postId]);
    $post['views'] = (int)$post['views'] + 1;
}

$postAttachments = $db->fetchAll("SELECT * FROM forum_attachments WHERE post_id = ?", [$postId]);
$postLikes = getLikeCount('post', $postId);
$postLiked = $loggedIn && isLikedByUser($currentUserId, 'post', $postId);

$replies = $db->fetchAll(
    "SELECT r.*, u.username, up.avatar, up.name_color
     FROM forum_replies r
     JOIN users u ON r.user_id = u.id
     LEFT JOIN user_profiles up ON u.id = up.user_id
     WHERE r.post_id = ? ORDER BY r.created_at ASC, r.id ASC",
    [$postId]
);

foreach ($replies as &$reply) {
    $reply['attachments'] = $db->fetchAll("SELECT * FROM forum_attachments WHERE reply_id = ?", [$reply['id']]);
    $reply['likes'] = getLikeCount('reply', $reply['id']);
    $reply['liked'] = $loggedIn && isLikedByUser($currentUserId, 'reply', $reply['id']);
}
unset($reply);
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h($post['title']) ?> - <?= h(t('site_brand')) ?></title>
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
        <a href="board.php?id=<?= (int)$post['board_id'] ?>"><?= h($post['board_name']) ?></a>
        <span>/</span>
        <span class="current"><?= h(t('post_nav_post')) ?></span>
    </nav>

    <article class="card thread-card">
        <div class="thread-head">
            <h1 class="thread-title"><?= h($post['title']) ?></h1>
            <div style="margin-top:8px; display:flex; gap:8px; flex-wrap:wrap;">
                <?php if ($post['is_pinned']): ?><span class="pin-badge" style="margin-left:0;"><?= h(t('board_pinned')) ?></span><?php endif; ?>
                <?php if ($isLocked): ?><span class="badge bg-red"><?= h(t('post_replies_closed')) ?></span><?php endif; ?>
            </div>
        </div>
        <div class="thread-post">
            <aside class="thread-author">
                <img class="avatar-large" src="<?= (!$post['is_anonymous'] && $post['avatar']) ? h($post['avatar']) : 'static/default-avatar.png' ?>" alt="">
                <?php if ($post['is_anonymous']): ?>
                    <span class="author-name"><?= h(t('forum_anonymous')) ?></span>
                <?php else: ?>
                    <a class="author-name" href="member/profile.php?id=<?= (int)$post['user_id'] ?>" style="color:<?= h(nick_color($post['name_color'] ?: '')) ?>"><?= h($post['username']) ?></a>
                <?php endif; ?>
                <div class="author-meta"><?= h(t('post_floor_op')) ?> · <?= h($post['created_at']) ?></div>
            </aside>
            <div class="thread-body">
                <div class="thread-content"><?= nl2br(h($post['content'])) ?></div>
                <?php if ($postAttachments): ?>
                    <div style="margin-top:14px;">
                        <?php foreach ($postAttachments as $att): ?>
                            <span class="attachment-item"><a href="download.php?id=<?= (int)$att['id'] ?>"><?= h($att['filename']) ?></a> (<?= round($att['filesize'] / 1024, 1) ?> KB)</span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="thread-meta-row">
                    <div class="thread-meta-left">
                        <?php if ($loggedIn): ?>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="like" value="1">
                                <input type="hidden" name="like_type" value="post">
                                <input type="hidden" name="like_id" value="<?= (int)$postId ?>">
                                <button class="like-btn <?= $postLiked ? 'liked' : '' ?>" type="submit">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"/></svg>
                                    <?= h(t('post_like')) ?> <?= (int)$postLikes ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="thread-meta-item"><?= h(t('post_like')) ?> <?= (int)$postLikes ?></span>
                        <?php endif; ?>
                        <span class="thread-meta-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <?= h(t('post_views')) ?> <?= (int)$post['views'] ?>
                        </span>
                    </div>
                    <div class="thread-meta-left">
                        <?php if ($isAdmin): ?>
                        <form method="POST" onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('post_confirm_delete_post'), JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="delete_post" value="1">
                            <button type="submit" class="delete-btn" title="<?= h(t('post_delete_post')) ?>" aria-label="<?= h(t('post_delete_post')) ?>" style="width:auto; padding:0 10px; gap:5px; font-size:12px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                <?= h(t('post_delete_post')) ?>
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </article>

    <div class="replies-head">
        <h2><?= h(t('post_replies_count', ['n' => count($replies)])) ?></h2>
    </div>

    <?php foreach ($replies as $idx => $r): ?>
    <article class="card reply-card" id="reply-<?= (int)$r['id'] ?>">
        <div class="reply-grid">
            <aside class="reply-author">
                <img class="avatar-medium" src="<?= $r['avatar'] ? h($r['avatar']) : 'static/default-avatar.png' ?>" alt="">
                <a class="author-name" href="member/profile.php?id=<?= (int)$r['user_id'] ?>" style="color:<?= h(nick_color($r['name_color'] ?: '')) ?>"><?= h($r['username']) ?></a>
                <div class="author-meta"><?= h(t('post_floor', ['n' => $idx + 2])) ?></div>
            </aside>
            <div class="reply-body">
                <div class="reply-top">
                    <span class="reply-floor"><?= h(t('post_floor', ['n' => $idx + 2])) ?></span>
                    <span class="reply-time"><?= h($r['created_at']) ?></span>
                </div>
                <div class="thread-content"><?= nl2br(h($r['content'])) ?></div>
                <?php if (!empty($r['attachments'])): ?>
                    <div style="margin-top:10px;">
                        <?php foreach ($r['attachments'] as $att): ?>
                            <span class="attachment-item"><a href="download.php?id=<?= (int)$att['id'] ?>"><?= h($att['filename']) ?></a> (<?= round($att['filesize'] / 1024, 1) ?> KB)</span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="reply-actions">
                    <?php if ($loggedIn): ?>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="like" value="1">
                            <input type="hidden" name="like_type" value="reply">
                            <input type="hidden" name="like_id" value="<?= (int)$r['id'] ?>">
                            <button class="like-btn <?= $r['liked'] ? 'liked' : '' ?>" type="submit">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"/></svg>
                                <?= h(t('post_like')) ?> <?= (int)$r['likes'] ?>
                            </button>
                        </form>
                    <?php else: ?>
                        <span class="thread-meta-item"><?= h(t('post_like')) ?> <?= (int)$r['likes'] ?></span>
                    <?php endif; ?>
                    <?php if ($isAdmin): ?>
                        <form method="POST" style="display:inline; margin-left:auto;" onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('post_confirm_delete_reply'), JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)">
                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="delete_reply" value="<?= (int)$r['id'] ?>">
                            <button type="submit" class="delete-btn" title="<?= h(t('post_delete_reply')) ?>" aria-label="<?= h(t('post_delete_reply')) ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </article>
    <?php endforeach; ?>

    <?php if ($canReply): ?>
    <div class="card reply-composer">
        <h3><?= h(t('post_reply_btn')) ?></h3>
        <form method="POST" enctype="multipart/form-data" class="composer-form" style="padding:0;">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <textarea name="content" class="form-input" rows="4" placeholder="<?= h(t('post_reply_ph')) ?>" required></textarea>
            <div class="composer-row">
                <input type="file" name="attachment" class="form-input" aria-label="<?= h(t('post_attachment_optional')) ?>">
                <button class="btn btn-primary" type="submit"><?= h(t('post_reply_btn')) ?></button>
            </div>
        </form>
    </div>
    <?php elseif (!$loggedIn): ?>
        <div class="flash-msg flash-info"><?= h(t('post_reply_login_prefix')) ?><a href="login.php"><?= h(t('nav_login')) ?></a><?= h(t('post_reply_login_suffix')) ?></div>
    <?php else: ?>
        <div class="flash-msg flash-info"><?= h(t('post_replies_closed')) ?></div>
    <?php endif; ?>
</div>
</body>
</html>

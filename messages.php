<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$user = $auth->getUser();

// 全部标为已读
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {
    try {
        $db->query("UPDATE user_messages SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0", [$user['id']]);
        setFlash('success', t('msg_all_read_done'));
    } catch (Exception $e) {
        setFlash('error', t('msg_not_found'));
    }
    redirect('messages.php');
}

$msgId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$detail = null;
$list = [];
try {
    if ($msgId > 0) {
        $detail = $db->fetch("SELECT * FROM user_messages WHERE id = ? AND user_id = ?", [$msgId, $user['id']]);
        if ($detail && (int)$detail['is_read'] === 0) {
            $db->update('user_messages', ['is_read' => 1, 'read_at' => date('Y-m-d H:i:s')], 'id = ?', [$detail['id']]);
            $detail['is_read'] = 1;
        }
    } else {
        $list = $db->fetchAll("SELECT * FROM user_messages WHERE user_id = ? ORDER BY created_at DESC, id DESC", [$user['id']]);
    }
} catch (Exception $e) {
    $list = [];
}

$typeLabels = [
    'system'  => t('msg_from_system'),
    'account' => t('msg_type_account'),
    'ticket'  => t('msg_type_ticket'),
    'admin'   => t('msg_type_admin'),
];
$unread = unread_message_count($user['id']);
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('msg_inbox')) ?> - <?= h(t('site_brand')) ?></title>
    <link rel="stylesheet" href="../static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body>
<div class="navbar">
    <h2><?= h(t('msg_inbox')) ?></h2>
    <div>
        <a href="index.php"><?= h(t('nav_member')) ?></a>
        <a href="../forum.php"><?= h(t('nav_forum')) ?></a>
        <a href="../logout.php"><?= h(t('nav_logout')) ?></a>
    </div>
</div>
<div class="container" style="max-width:860px;">
    <?php $flash = getFlash(); if (!empty($flash['message'])): ?>
        <div class="flash-msg flash-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div>
    <?php endif; ?>

    <?php if ($msgId > 0): ?>
        <?php if (!$detail): ?>
            <div class="card"><?= h(t('msg_not_found')) ?></div>
            <a class="btn btn-sm" href="messages.php" style="margin-top:14px;"><?= h(t('msg_back_list')) ?></a>
        <?php else: ?>
            <div class="card msg-detail">
                <div class="msg-detail-head">
                    <h3><?= h($detail['title']) ?></h3>
                    <div class="msg-meta">
                        <span class="msg-type"><?= h($typeLabels[$detail['type']] ?? $detail['type']) ?></span>
                        <span><?= h($detail['created_at']) ?></span>
                    </div>
                </div>
                <div class="msg-content"><?= render_user_message($detail['content']) ?></div>
                <div class="msg-actions">
                    <a class="btn btn-sm" href="messages.php"><?= h(t('msg_back_list')) ?></a>
                    <?php if (!empty($detail['link'])): ?>
                        <a class="btn btn-sm btn-primary" href="<?= h($detail['link']) ?>"><?= h(t('msg_related')) ?> →</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="msg-toolbar">
            <span class="msg-toolbar-title"><?= h(t('msg_title')) ?><?php if ($unread > 0): ?> <span class="msg-badge"><?= (int)$unread ?></span><?php endif; ?></span>
            <?php if ($unread > 0): ?>
            <form method="POST">
                <input type="hidden" name="mark_all_read" value="1">
                <button class="btn btn-sm" type="submit"><?= h(t('msg_mark_all_read')) ?></button>
            </form>
            <?php endif; ?>
        </div>

        <div class="card msg-list-card">
            <?php if (empty($list)): ?>
                <p class="msg-empty"><?= h(t('msg_empty')) ?></p>
            <?php else: ?>
                <?php foreach ($list as $m): ?>
                    <a class="msg-item<?= (int)$m['is_read'] === 0 ? ' unread' : '' ?>" href="messages.php?id=<?= (int)$m['id'] ?>">
                        <div class="msg-item-main">
                            <div class="msg-item-title">
                                <?php if ((int)$m['is_read'] === 0): ?><span class="msg-dot"></span><?php endif; ?>
                                <?= h($m['title']) ?>
                            </div>
                            <div class="msg-meta">
                                <span class="msg-type"><?= h($typeLabels[$m['type']] ?? $m['type']) ?></span>
                                <span><?= h($m['created_at']) ?></span>
                                <?php if ((int)$m['is_read'] === 0): ?><span class="msg-unread-tag"><?= h(t('msg_unread')) ?></span><?php endif; ?>
                            </div>
                        </div>
                        <span class="msg-open"><?= h(t('msg_open')) ?> →</span>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>

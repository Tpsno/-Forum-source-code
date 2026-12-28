<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

// 处理工单提交（仅 POST 且有内容时）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subject'], $_POST['message'])) {
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);
    $adminId = $_POST['admin_id'] ?? '0';
    $visibility = ($adminId == '0') ? 'all' : 'selected';
    $assigned = ($adminId == '0') ? null : (int)$adminId;

    if ($subject !== '' && $message !== '') {
        $db->insert('tickets', [
            'user_id' => $_SESSION['user_id'],
            'subject' => $subject,
            'message' => $message,
            'type' => $_POST['type'] ?? 'support',
            'assigned_admin' => $assigned,
            'visibility' => $visibility
        ]);
        // 发送通知（如果有此函数）
        if (function_exists('send_ticket_notification')) {
            $ticketData = compact('subject', 'message', 'type', 'visibility', 'assigned_admin');
            send_ticket_notification($ticketData, $auth->getUser()['username']);
        }
        setFlash('success', t('mt_submitted'));
    } else {
        setFlash('error', t('mt_err_empty'));
    }
    // 重定向到 GET 页面，防止刷新重复提交
    redirect('tickets.php');
}

// 获取管理员列表
$admins = $db->fetchAll("SELECT id, username FROM users WHERE role IN ('admin','owner') AND status = 'active'");
// 获取当前用户的工单
$tickets = $db->fetchAll("SELECT * FROM tickets WHERE user_id = ? ORDER BY created_at DESC", [$_SESSION['user_id']]);
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h(t('mt_title')) ?></title>
    <link rel="stylesheet" href="../static/style.css">
</head>
<body>
<div class="navbar"><h2><?= h(t('mt_nav')) ?></h2><a href="index.php"><?= h(t('mt_back')) ?></a></div>
<div class="container">
    <?php if ($msg): ?>
        <div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div>
    <?php endif; ?>

    <div class="card">
        <h3><?= h(t('mt_create')) ?></h3>
        <form method="POST">
            <input class="form-input" name="subject" placeholder="<?= h(t('mt_subject_ph')) ?>" required>
            <select class="form-input" name="type">
                <option value="support"><?= h(t('mt_type_support')) ?></option>
                <option value="unbind"><?= h(t('mt_type_unbind')) ?></option>
                <option value="other"><?= h(t('mt_type_other')) ?></option>
            </select>
            <select class="form-input" name="admin_id">
                <option value="0"><?= h(t('mt_all_admins')) ?></option>
                <?php foreach ($admins as $a): ?>
                    <option value="<?= $a['id'] ?>"><?= h($a['username']) ?></option>
                <?php endforeach; ?>
            </select>
            <textarea class="form-input" name="message" rows="5" required></textarea>
            <button class="btn btn-primary" type="submit"><?= h(t('mt_submit')) ?></button>
        </form>
    </div>

    <h3><?= h(t('mt_my_tickets')) ?></h3>
    <?php if (empty($tickets)): ?>
        <p><?= h(t('mt_empty')) ?></p>
    <?php else: ?>
        <?php foreach ($tickets as $t): ?>
            <div class="card">
                <div style="display:flex; justify-content:space-between;">
                    <strong><?= h($t['subject']) ?></strong>
                    <span class="badge"><?= $t['status'] ?></span>
                </div>
                <div style="white-space: pre-wrap; margin:10px 0;"><?= h($t['message']) ?></div>
                <small style="color:var(--text-secondary);"><?= $t['created_at'] ?></small>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>

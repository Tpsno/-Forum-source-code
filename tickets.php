<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_tickets');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['ticket_id'])) {
        $tid = (int)$_POST['ticket_id'];
        if (isset($_POST['reply'])) {
            $reply = trim($_POST['reply']);
            $ticket = $db->fetch("SELECT * FROM tickets WHERE id = ?", [$tid]);
            $newMsg = $ticket['message'] . "\n\n[管理员回复 " . date('Y-m-d H:i:s') . "]: " . $reply;
            $db->update('tickets', ['message' => $newMsg, 'status' => 'in_progress'], 'id = ?', [$tid]);
            if (!empty($ticket['user_id'])) {
                add_user_message(
                    $ticket['user_id'],
                    '工单回复：' . $ticket['subject'],
                    '<p>管理员回复了您的工单：</p><div>' . nl2br(h($reply)) . '</div>',
                    'ticket',
                    'tickets.php',
                    $_SESSION['user_id']
                );
            }
            setFlash('success', '回复已添加');
        } elseif (isset($_POST['close'])) {
            $db->update('tickets', ['status' => 'closed'], 'id = ?', [$tid]);
            $ticket = $db->fetch("SELECT * FROM tickets WHERE id = ?", [$tid]);
            if ($ticket && !empty($ticket['user_id'])) {
                add_user_message(
                    $ticket['user_id'],
                    '工单已关闭：' . $ticket['subject'],
                    '<p>您的工单已被管理员关闭，如有疑问可重新提交工单。</p>',
                    'ticket',
                    'tickets.php',
                    $_SESSION['user_id']
                );
            }
            setFlash('success', '工单已关闭');
        } elseif (isset($_POST['assign'])) {
            $db->update('tickets', ['assigned_to' => $_SESSION['user_id']], 'id = ?', [$tid]);
            setFlash('success', '已接手');
        }
        redirect('tickets.php');
    }
}

// 显示工单（根据权限：管理员只能看到分配给自己的或visibility为all的）
$where = "";
if (!$auth->isOwner()) {
    $where = " AND (t.assigned_admin = {$_SESSION['user_id']} OR t.visibility = 'all')";
}
$tickets = $db->fetchAll("SELECT t.*, u.username, a.name AS app_name FROM tickets t LEFT JOIN users u ON t.user_id = u.id LEFT JOIN applications a ON t.app_id = a.id WHERE 1 $where ORDER BY t.updated_at DESC");
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>工单管理 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>工单管理</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>
    <?php foreach ($tickets as $t): ?>
    <div class="card">
        <div style="display:flex; justify-content:space-between;">
            <strong><?= h($t['subject']) ?></strong>
            <span>状态: <?= $t['status'] ?> | 提交者: <?= h($t['username']) ?> | 应用: <?= h($t['app_name'] ?? '无') ?></span>
        </div>
        <pre style="white-space: pre-wrap;"><?= h($t['message']) ?></pre>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <form method="POST" style="display:flex; gap:5px; flex:1;">
                <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                <textarea name="reply" rows="2" class="form-input" placeholder="输入回复..."></textarea>
                <button type="submit" class="btn btn-sm btn-primary">回复</button>
            </form>
            <form method="POST">
                <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                <button type="submit" name="close" class="btn btn-sm btn-danger">关闭</button>
            </form>
            <?php if (empty($t['assigned_to'])): ?>
            <form method="POST">
                <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                <button type="submit" name="assign" class="btn btn-sm">接手</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
</body>
</html>
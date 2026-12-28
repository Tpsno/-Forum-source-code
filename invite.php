<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$userId = $_SESSION['user_id'];
$invites = $db->fetchAll(
    "SELECT i.*, u.username AS used_username FROM invite_codes i LEFT JOIN users u ON i.used_by = u.id WHERE i.issued_user_id = ? ORDER BY i.created_at DESC", [$userId]
);
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= h(t('minv_title')) ?></title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2><?= h(t('minv_title')) ?></h2><a href="index.php"><?= h(t('minv_back')) ?></a></div>
<div class="container">
    <div class="card">
        <h3><?= h(t('minv_received')) ?></h3>
        <?php if (empty($invites)): ?>
            <p><?= h(t('minv_empty')) ?></p>
        <?php else: ?>
            <table>
                <tr><th><?= h(t('minv_th_code')) ?></th><th><?= h(t('minv_th_status')) ?></th><th><?= h(t('minv_th_used_by')) ?></th><th><?= h(t('minv_th_issued')) ?></th></tr>
                <?php foreach ($invites as $i): ?>
                <tr>
                    <td><code><?= h($i['code']) ?></code></td>
                    <td><?= $i['status'] == 'unused' ? '<span class="badge bg-green">' . h(t('minv_unused')) . '</span>' : '<span class="badge bg-red">' . h(t('minv_used')) . '</span>' ?></td>
                    <td><?= $i['used_username'] ? h($i['used_username']) : '-' ?></td>
                    <td><?= $i['created_at'] ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>
</div>
</body>
</html>

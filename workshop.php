<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_workshop');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)$_POST['id'];
    if (isset($_POST['approve'])) {
        $db->update('workshop_items', ['status'=>'approved','reviewed_by'=>$_SESSION['user_id'],'approved_at'=>date('Y-m-d H:i:s')], 'id=?', [$id]);
        setFlash('success', '已通过审核');
    } elseif (isset($_POST['reject'])) {
        $db->update('workshop_items', ['status'=>'rejected','reviewed_by'=>$_SESSION['user_id']], 'id=?', [$id]);
        setFlash('success', '已拒绝');
    }
    redirect('workshop.php');
}

$items = $db->fetchAll("SELECT i.*, u.username FROM workshop_items i JOIN users u ON i.user_id=u.id WHERE i.status='pending' ORDER BY i.created_at");
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>创意工坊审核 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>创意工坊审核</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>
    <?php foreach ($items as $item): ?>
    <div class="card">
        <h4><?= h($item['title']) ?> <small>by <?= h($item['username']) ?></small></h4>
        <p><?= h($item['description']) ?></p>
        <p>价格: <?= $item['price'] ?> P币</p>
        <form method="POST" style="display:inline">
            <input type="hidden" name="id" value="<?= $item['id'] ?>">
            <button name="approve" class="btn btn-sm btn-success">通过</button>
            <button name="reject" class="btn btn-sm btn-danger">拒绝</button>
        </form>
    </div>
    <?php endforeach; ?>
</div>
</body>
</html>
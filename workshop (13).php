<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

if (isset($_POST['upload'])) {
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $price = max(0, (int)$_POST['price']);
    $content = trim($_POST['content'] ?? '');
    if ($title && $content) {
        $db->insert('workshop_items', [
            'user_id' => $_SESSION['user_id'],
            'title' => $title,
            'description' => $desc,
            'price' => $price,
            'file_content' => $content
        ]);
        setFlash('success', t('mw_submitted'));
    } else {
        setFlash('error', t('mw_required_fields'));
    }
    redirect('workshop.php');
}
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= h(t('mw_title')) ?></title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2><?= h(t('mw_title')) ?></h2><a href="index.php">← <?= h(t('mw_back')) ?></a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>
    <div class="card">
        <h3><?= h(t('mw_upload_title')) ?></h3>
        <form method="POST">
            <input type="hidden" name="upload" value="1">
            <input class="form-input" name="title" placeholder="<?= h(t('mw_ph_title')) ?>" required>
            <textarea class="form-input" name="description" rows="3" placeholder="<?= h(t('mw_ph_desc')) ?>"></textarea>
            <input class="form-input" type="number" name="price" value="0" min="0" placeholder="<?= h(t('mw_ph_price')) ?>">
            <textarea class="form-input" name="content" rows="8" placeholder="<?= h(t('mw_ph_content')) ?>" required></textarea>
            <button class="btn btn-primary" type="submit"><?= h(t('mw_submit')) ?></button>
        </form>
    </div>
</div>
</body>
</html>

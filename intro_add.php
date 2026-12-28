<?php
/**
 * 人物介绍 - 发布新介绍
 * 仅登录用户可发布，支持匿名
 */
require_once 'sys/auth.php';
require_once 'sys/functions.php';
$auth = new Auth();
$auth->requireLogin();
$db = Database::getInstance();

$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $isAnonymous = isset($_POST['is_anonymous']) ? 1 : 0;

    if (empty($title) || empty($content)) {
        setFlash('error', t('introadd_err_required'));
        redirect('intro_add.php');
    }

    $db->insert('intro_people', [
        'user_id' => $_SESSION['user_id'],
        'title' => $title,
        'description' => $description,
        'content' => $content,
        'is_anonymous' => $isAnonymous
    ]);

    setFlash('success', t('introadd_success'));
    redirect('intro_people.php');
}
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('introadd_title')) ?> - <?= h(t('site_brand')) ?></title>
    <link rel="stylesheet" href="static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body>
<div class="navbar">
    <h2><a href="intro_people.php" style="color:var(--main-col);"><?= h(t('nav_intro')) ?></a> → <?= h(t('introadd_breadcrumb_publish')) ?></h2>
    <div>
        <a href="intro_people.php"><?= h(t('introadd_back_list')) ?></a>
        <a href="intro_leaderboard.php"><?= h(t('introadd_leaderboard')) ?></a>
        <a href="member/index.php"><?= h(t('nav_member')) ?></a>
        <a href="logout.php"><?= h(t('nav_logout')) ?></a>
    </div>
</div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <div class="card">
        <h2><?= h(t('introadd_title')) ?></h2>
        <form method="POST">
            <div class="form-group">
                <label><?= h(t('introadd_label_name')) ?></label>
                <input type="text" name="title" class="form-input" placeholder="<?= h(t('introadd_ph_name')) ?>" required>
            </div>
            <div class="form-group">
                <label><?= h(t('introadd_label_desc')) ?></label>
                <textarea name="description" class="form-input" rows="2" placeholder="<?= h(t('introadd_ph_desc')) ?>"></textarea>
            </div>
            <div class="form-group">
                <label><?= h(t('introadd_label_content')) ?></label>
                <textarea name="content" class="form-input" rows="8" placeholder="<?= h(t('introadd_ph_content')) ?>" required></textarea>
            </div>
            <div class="form-group">
                <label>
                    <input type="checkbox" name="is_anonymous" value="1">
                    <?= h(t('introadd_anonymous')) ?>
                </label>
            </div>
            <button type="submit" class="btn btn-primary"><?= h(t('introadd_submit')) ?></button>
            <a href="intro_people.php" class="btn"><?= h(t('introadd_cancel')) ?></a>
        </form>
    </div>
</div>
</body>
</html>

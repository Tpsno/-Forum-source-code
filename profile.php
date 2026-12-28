<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
require_once '../sys/member_ui.php';
$auth = new Auth(); $auth->requireLogin();
$db = Database::getInstance();

$profileUserId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($profileUserId === false) $profileUserId = 0;
if ($profileUserId === null) $profileUserId = 0;
$currentUser = $auth->getUser();
$isOwner = ($profileUserId == 0 || $profileUserId == $currentUser['id']);

if (!$isOwner) {
    $user = $db->fetch("SELECT * FROM users WHERE id = ?", [$profileUserId]);
    if (!$user) die(t('mp_user_not_found'));
    $profile = $db->fetch("SELECT * FROM user_profiles WHERE user_id = ?", [$profileUserId]);
} else {
    $user = $currentUser;
    $profile = $db->fetch("SELECT * FROM user_profiles WHERE user_id = ?", [$user['id']]);
}

$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

// 仅自己可编辑
if ($isOwner && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        setFlash('error', t('auth_err_csrf'));
        redirect('profile.php');
    }
    $avatar = $profile['avatar'] ?? '';
    if (!empty($_FILES['avatar']['tmp_name'])) {
        if (($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || (int)($_FILES['avatar']['size'] ?? 0) > 2 * 1024 * 1024) {
            setFlash('error', '头像文件无效或超过 2MB');
            redirect('profile.php');
        }
        $info = @getimagesize($_FILES['avatar']['tmp_name']);
        $extMap = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($extMap[$info[2]])) {
            setFlash('error', '头像仅支持 PNG / JPG / GIF / WEBP 图片');
            redirect('profile.php');
        }
        $filename = 'avatar_' . bin2hex(random_bytes(16)) . '.' . $extMap[$info[2]];
        if (!move_uploaded_file($_FILES['avatar']['tmp_name'], '../storage/' . $filename)) {
            setFlash('error', '头像保存失败，请稍后重试');
            redirect('profile.php');
        }
        $avatar = 'storage/' . $filename;
    }
    $bio = is_string($_POST['bio'] ?? null) ? trim($_POST['bio']) : '';
    $colorRaw = $_POST['name_color'] ?? null;
    $color = is_string($colorRaw) && preg_match('/^#[0-9a-fA-F]{6}$/', $colorRaw) ? $colorRaw : '#9eb8ff';
    // 信息邮件通知开关
    try {
        $db->update('users', ['notify_email' => isset($_POST['notify_email']) ? 1 : 0], 'id = ?', [$user['id']]);
    } catch (Exception $e) { /* 旧库未升级时忽略 */ }
    if ($profile) {
        $db->update('user_profiles', ['avatar' => $avatar, 'bio' => $bio, 'name_color' => $color], 'user_id = ?', [$user['id']]);
    } else {
        $db->insert('user_profiles', ['user_id' => $user['id'], 'avatar' => $avatar, 'bio' => $bio, 'name_color' => $color]);
    }
    setFlash('success', t('mp_profile_updated'));
    redirect('profile.php');
}

$profileCounts = member_ui_counts($db, $user['id'], !$isOwner);
$savedColor = (string)($profile['name_color'] ?? '');
$inputColor = preg_match('/^#[0-9a-fA-F]{6}$/', $savedColor) && !in_array(strtolower($savedColor), ['#ffffff','#0e1726'], true) ? $savedColor : '#9eb8ff';
$nameColor = $inputColor;
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h($user['username']) ?> - <?= h(t('mp_profile')) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../static/style.css">
    <link rel="stylesheet" href="../static/member.css?v=20261228-2">
</head>
<body>
<div class="navbar"><h2><a href="../index.php">Tpsno</a></h2><div><a href="../forum.php"><?= h(t('nav_forum')) ?></a><a href="index.php"><?= h(t('nav_member')) ?></a><a href="../logout.php"><?= h(t('nav_logout')) ?></a></div></div>
<main class="container account-shell">
    <header class="account-heading"><div><div class="account-eyebrow">TPSNO / <?= h(t('account_personal')) ?></div><h1><?= h(t($isOwner ? 'mp_mine' : 'mp_user')) ?></h1><p class="account-muted"><?= h(t($isOwner ? 'profile_intro' : 'profile_public_intro')) ?></p></div><a href="index.php" class="btn btn-sm">← <?= h(t('sec_back_member')) ?></a></header>
    <?php if ($msg): ?><div role="status" class="flash-msg flash-<?= h($msgType) ?>"><?= h($msg) ?></div><?php endif; ?>
    <div class="account-layout profile-layout">
        <aside class="account-panel profile-summary">
            <?= member_ui_avatar($user,$profile) ?>
            <h2 style="color:<?= h($nameColor) ?>"><?= h($user['username']) ?></h2>
            <div class="account-badges"><span class="account-badge"><?= h(member_ui_role($user['role'])) ?></span></div>
            <p class="profile-summary-bio"><?= h(trim((string)($profile['bio'] ?? '')) !== '' ? $profile['bio'] : t('mp_no_bio')) ?></p>
            <div class="profile-summary-stats"><div><strong><?= (int)$profileCounts['topics'] ?></strong><span><?= h(t('home_stat_threads')) ?></span></div><div><strong><?= (int)$profileCounts['replies'] ?></strong><span><?= h(t('account_replies')) ?></span></div></div>
            <div class="profile-summary-meta"><span><?= h(t('account_joined')) ?></span><time datetime="<?= h(date('Y-m-d',strtotime($user['created_at']))) ?>"><?= h(date('Y.m.d',strtotime($user['created_at']))) ?></time></div>
        </aside>
        <div class="account-main">
            <?php if ($isOwner): ?>
            <form class="account-panel profile-form" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <section class="profile-form-section">
                    <div class="profile-section-title"><?= member_ui_icon('user') ?><h2><?= h(t('profile_identity')) ?></h2></div>
                    <div class="profile-field"><label for="profile-avatar"><?= h(t('mp_label_avatar')) ?></label><div class="profile-upload"><?= member_ui_avatar($user,$profile) ?><div><input id="profile-avatar" type="file" name="avatar" accept="image/png,image/jpeg,image/gif,image/webp"><small><?= h(t('profile_avatar_hint')) ?></small></div></div></div>
                    <div class="profile-field"><label for="profile-bio"><?= h(t('mp_label_bio')) ?></label><textarea id="profile-bio" name="bio" class="form-input" rows="4" placeholder="<?= h(t('profile_bio_placeholder')) ?>"><?= h($profile['bio'] ?? '') ?></textarea><small><?= h(t('profile_bio_hint')) ?></small></div>
                    <div class="profile-field"><label for="profile-color"><?= h(t('mp_label_color')) ?></label><div class="profile-color"><input id="profile-color" type="color" name="name_color" value="<?= h($inputColor) ?>"><span id="profile-name-preview" style="color:<?= h($inputColor) ?>"><?= h($user['username']) ?></span></div><small><?= h(t('profile_color_hint')) ?></small></div>
                </section>
                <section class="profile-form-section">
                    <div class="profile-section-title"><?= member_ui_icon('message') ?><h2><?= h(t('profile_notifications')) ?></h2></div>
                    <label class="profile-notification" for="profile-notify"><span><strong><?= h(t('msg_email_setting')) ?></strong><small><?= h(t('msg_email_setting_desc')) ?></small></span><input id="profile-notify" type="checkbox" name="notify_email" value="1"<?= (int)($user['notify_email'] ?? 1) === 1 ? ' checked' : '' ?>></label>
                </section>
                <div class="profile-form-actions"><span><?= h(t('profile_save_hint')) ?></span><button type="submit" class="btn btn-primary"><?= h(t('profile_save')) ?></button></div>
            </form>
            <section class="account-panel"><div class="account-panel-heading"><h2><?= h(t('sec_nav')) ?></h2><a href="security.php"><?= h(t('profile_manage')) ?> ↗</a></div><p class="account-muted"><?= h(t('profile_security_hint')) ?></p></section>
            <?php else: ?>
            <section class="account-panel"><div class="account-panel-heading"><h2><?= h(t('account_community')) ?></h2></div><p class="account-muted"><?= h(t('profile_public_intro')) ?></p><a href="../forum.php" class="btn btn-sm"><?= h(t('mi_nav_forum_enter')) ?> <?= member_ui_icon('arrow') ?></a></section>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php if ($isOwner): ?><script>
document.getElementById('profile-color').addEventListener('input', function () {
    document.getElementById('profile-name-preview').style.color = this.value;
});
</script><?php endif; ?>
</body>
</html>

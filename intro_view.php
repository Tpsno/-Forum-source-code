<?php
/**
 * 人物介绍 - 详情页 + 评价
 * 显示人物详情，支持发表好评/差评评论
 */
require_once 'sys/auth.php';
require_once 'sys/functions.php';
$auth = new Auth();
$db = Database::getInstance();
$personId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($personId === false || $personId === null) {
    $personId = 0;
}

$person = $db->fetch(
    "SELECT p.*, u.username, up.avatar, up.name_color
     FROM intro_people p
     LEFT JOIN users u ON p.user_id = u.id
     LEFT JOIN user_profiles up ON u.id = up.user_id
     WHERE p.id = ? AND p.status = 'active'",
    [$personId]
) or die(t('introview_not_found'));

$loggedIn = $auth->isLoggedIn();
$isAdmin = $auth->isAdmin();
$currentUserId = $loggedIn ? $_SESSION['user_id'] : null;

$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

// 管理员删除介绍
if ($isAdmin && isset($_GET['delete_person'])) {
    $db->update('intro_people', ['status' => 'deleted'], 'id = ?', [$personId]);
    setFlash('success', t('introview_deleted'));
    redirect('intro_people.php');
}

// 管理员删除评价
if ($isAdmin && isset($_GET['delete_review'])) {
    $reviewId = (int)$_GET['delete_review'];
    $review = $db->fetch("SELECT * FROM intro_reviews WHERE id = ? AND person_id = ?", [$reviewId, $personId]);
    if ($review) {
        if ($review['rating_type'] === 'good') {
            $db->query("UPDATE intro_people SET good_count = GREATEST(good_count - 1, 0) WHERE id = ?", [$personId]);
        } else {
            $db->query("UPDATE intro_people SET bad_count = GREATEST(bad_count - 1, 0) WHERE id = ?", [$personId]);
        }
        $db->query("DELETE FROM intro_reviews WHERE id = ?", [$reviewId]);
        setFlash('success', t('introview_review_deleted'));
        redirect("intro_view.php?id={$personId}");
    }
}

// 发表评价（仅登录用户，每人限1条）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    if (!$loggedIn) {
        setFlash('error', t('introview_need_login'));
        redirect("intro_view.php?id={$personId}");
    }

    // 检查是否已评价过
    $exist = $db->fetch("SELECT id FROM intro_reviews WHERE person_id = ? AND user_id = ?", [$personId, $currentUserId]);
    if ($exist) {
        setFlash('error', t('introview_already_reviewed'));
        redirect("intro_view.php?id={$personId}");
    }

    $content = trim($_POST['content'] ?? '');
    $ratingType = $_POST['rating_type'] ?? 'good';
    $isAnonymous = isset($_POST['is_anonymous']) ? 1 : 0;

    if (empty($content)) {
        setFlash('error', t('introview_err_empty'));
        redirect("intro_view.php?id={$personId}");
    }
    if (!in_array($ratingType, ['good', 'bad'])) {
        $ratingType = 'good';
    }

    $db->insert('intro_reviews', [
        'person_id' => $personId,
        'user_id' => $currentUserId,
        'content' => $content,
        'rating_type' => $ratingType,
        'is_anonymous' => $isAnonymous
    ]);

    if ($ratingType === 'good') {
        $db->query("UPDATE intro_people SET good_count = good_count + 1 WHERE id = ?", [$personId]);
    } else {
        $db->query("UPDATE intro_people SET bad_count = bad_count + 1 WHERE id = ?", [$personId]);
    }

    setFlash('success', t('introview_review_posted'));
    redirect("intro_view.php?id={$personId}");
}

// 检查当前用户是否已评价过
$alreadyReviewed = false;
if ($loggedIn) {
    $alreadyReviewed = (bool)$db->fetch("SELECT id FROM intro_reviews WHERE person_id = ? AND user_id = ?", [$personId, $currentUserId]);
}

$reviews = $db->fetchAll(
    "SELECT r.*, u.username, up.avatar, up.name_color
     FROM intro_reviews r
     LEFT JOIN users u ON r.user_id = u.id
     LEFT JOIN user_profiles up ON u.id = up.user_id
     WHERE r.person_id = ?
     ORDER BY r.created_at DESC",
    [$personId]
);
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h($person['title']) ?> - <?= h(t('nav_intro')) ?> - <?= h(t('site_brand')) ?></title>
    <link rel="stylesheet" href="static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .person-header { margin-bottom: 20px; }
        .person-header h1 { color: var(--main-col); margin-bottom: 8px; }
        .person-meta { color: var(--text-secondary); font-size: 0.9em; margin-bottom: 10px; }
        .person-content { white-space: pre-wrap; line-height: 1.8; margin-top: 15px; }
        .review-card { margin-bottom: 12px; }
        .review-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
        .review-good { border-left: 3px solid var(--success); }
        .review-bad { border-left: 3px solid var(--danger); }
        .rating-tag { font-size: 0.8em; padding: 2px 8px; border-radius: 12px; font-weight: bold; }
        .rating-tag-good { background: rgba(76,175,80,0.15); color: var(--success); }
        .rating-tag-bad { background: rgba(255,82,82,0.15); color: var(--danger); }
        .review-form-card { margin-top: 25px; }
        .delete-btn { background: none; border: none; color: var(--danger); cursor: pointer; font-size: 0.85em; }
    </style>
</head>
<body>
<div class="navbar">
    <h2><a href="intro_people.php" style="color:var(--main-col);"><?= h(t('nav_intro')) ?></a> → <?= h($person['title']) ?></h2>
    <div>
        <a href="intro_people.php"><?= h(t('introview_back_list')) ?></a>
        <a href="intro_leaderboard.php"><?= h(t('introview_leaderboard')) ?></a>
        <?php if ($loggedIn): ?>
            <a href="intro_add.php"><?= h(t('introview_nav_publish')) ?></a>
            <a href="member/index.php"><?= h(t('nav_member')) ?></a>
            <?php if ($isAdmin): ?><a href="admin/index.php"><?= h(t('nav_admin')) ?></a><?php endif; ?>
            <a href="logout.php"><?= h(t('nav_logout')) ?></a>
        <?php else: ?>
            <a href="login.php"><?= h(t('nav_login')) ?></a>
        <?php endif; ?>
    </div>
</div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:flex-start;">
            <div class="person-header" style="flex:1;">
                <h1><?= h($person['title']) ?></h1>
                <div class="person-meta">
                    <?= h(t('introview_by')) ?>
                    <?php if ($person['is_anonymous']): ?>
                        <span style="color:var(--text-secondary);"><?= h(t('introview_anonymous')) ?></span>
                    <?php else: ?>
                        <span style="color:<?= h(nick_color($person['name_color'] ?: '')) ?>"><?= h($person['username'] ?? t('introview_user_deleted')) ?></span>
                    <?php endif; ?>
                    · <?= $person['created_at'] ?>
                    ·
                    <span style="color:var(--success);">👍 <?= $person['good_count'] ?></span>
                    ·
                    <span style="color:var(--danger);">👎 <?= $person['bad_count'] ?></span>
                </div>
            </div>
            <?php if ($isAdmin): ?>
                <a href="intro_view.php?id=<?= $personId ?>&delete_person=1" class="btn btn-danger btn-sm" onclick="return confirm(<?= h(json_encode(t('introview_confirm_delete_person'), JSON_UNESCAPED_UNICODE)) ?>)"><?= h(t('introview_delete_person')) ?></a>
            <?php endif; ?>
        </div>
        <?php if ($person['description']): ?>
            <p style="color:var(--text-secondary); font-style:italic; margin-bottom:10px;"><?= h($person['description']) ?></p>
        <?php endif; ?>
        <div class="person-content"><?= nl2br(h($person['content'])) ?></div>
    </div>

    <h3><?= h(t('introview_reviews_count', ['n' => count($reviews)])) ?></h3>
    <?php if (empty($reviews)): ?>
        <div class="card"><p style="text-align:center; color:var(--text-secondary);"><?= h(t('introview_no_reviews')) ?></p></div>
    <?php else: ?>
        <?php foreach ($reviews as $r): ?>
        <div class="card review-card <?= $r['rating_type'] === 'good' ? 'review-good' : 'review-bad' ?>">
            <div class="review-header">
                <div>
                    <span class="rating-tag <?= $r['rating_type'] === 'good' ? 'rating-tag-good' : 'rating-tag-bad' ?>">
                        <?= $r['rating_type'] === 'good' ? '👍 ' . h(t('introview_good')) : '👎 ' . h(t('introview_bad')) ?>
                    </span>
                    <span style="margin-left:8px;">
                        <?php if ($r['is_anonymous']): ?>
                            <?= h(t('introview_anon_user')) ?>
                        <?php else: ?>
                            <span style="color:<?= h(nick_color($r['name_color'] ?: '')) ?>"><?= h($r['username'] ?? t('introview_user_deleted')) ?></span>
                        <?php endif; ?>
                    </span>
                    · <span style="color:var(--text-secondary); font-size:0.85em;"><?= $r['created_at'] ?></span>
                </div>
                <?php if ($isAdmin): ?>
                    <a href="intro_view.php?id=<?= $personId ?>&delete_review=<?= $r['id'] ?>" class="delete-btn" onclick="return confirm(<?= h(json_encode(t('introview_confirm_delete_review'), JSON_UNESCAPED_UNICODE)) ?>)">🗑️ <?= h(t('introview_delete')) ?></a>
                <?php endif; ?>
            </div>
            <p style="white-space:pre-wrap;"><?= nl2br(h($r['content'])) ?></p>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="card review-form-card">
        <?php if (!$loggedIn): ?>
            <p style="text-align:center; padding:15px 0;"><?= t('introview_login_first', ['url' => 'login.php', 'login' => h(t('nav_login'))]) ?></p>
        <?php elseif ($alreadyReviewed): ?>
            <p style="text-align:center; padding:15px 0; color:var(--text-secondary);"><?= h(t('introview_already_reviewed')) ?></p>
        <?php else: ?>
            <h3><?= h(t('introview_form_title')) ?></h3>
            <form method="POST">
                <input type="hidden" name="submit_review" value="1">
                <div class="form-group">
                    <label><?= h(t('introview_rating_type')) ?></label>
                    <div style="display:flex; gap:15px;">
                        <label style="display:inline-flex; align-items:center; gap:5px;">
                            <input type="radio" name="rating_type" value="good" checked> 👍 <?= h(t('introview_good')) ?>
                        </label>
                        <label style="display:inline-flex; align-items:center; gap:5px;">
                            <input type="radio" name="rating_type" value="bad"> 👎 <?= h(t('introview_bad')) ?>
                        </label>
                    </div>
                </div>
                <div class="form-group">
                    <label><?= h(t('introview_content_label')) ?></label>
                    <textarea name="content" class="form-input" rows="3" placeholder="<?= h(t('introview_ph_content')) ?>" required></textarea>
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_anonymous" value="1">
                        <?= h(t('introview_anon_review')) ?>
                    </label>
                </div>
                <button type="submit" class="btn btn-primary"><?= h(t('introview_submit')) ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>
</body>
</html>

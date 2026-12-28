<?php
/**
 * 人物介绍管理 - 管理员后台
 * 查看、删除人物介绍和评价
 */
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requireAdmin();
$db = Database::getInstance();

$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

// 删除人物介绍
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_person'])) {
    $pid = (int)$_POST['person_id'];
    $db->update('intro_people', ['status' => 'deleted'], 'id = ?', [$pid]);
    setFlash('success', '人物介绍已标记为删除');
    redirect('intro_people.php');
}

// 删除单条评价
if (isset($_GET['delete_review'])) {
    $rid = (int)$_GET['delete_review'];
    $review = $db->fetch("SELECT * FROM intro_reviews WHERE id = ?", [$rid]);
    if ($review) {
        if ($review['rating_type'] === 'good') {
            $db->query("UPDATE intro_people SET good_count = GREATEST(good_count - 1, 0) WHERE id = ?", [$review['person_id']]);
        } else {
            $db->query("UPDATE intro_people SET bad_count = GREATEST(bad_count - 1, 0) WHERE id = ?", [$review['person_id']]);
        }
        $db->query("DELETE FROM intro_reviews WHERE id = ?", [$rid]);
        setFlash('success', '评价已删除');
    }
    redirect(isset($_GET['person_id']) ? "intro_people.php?view_reviews=" . (int)$_GET['person_id'] : 'intro_people.php');
}

$viewReviewsId = isset($_GET['view_reviews']) ? (int)$_GET['view_reviews'] : 0;

$total = $db->fetch("SELECT COUNT(*) as c FROM intro_people WHERE status = 'active'")['c'];
$totalPages = ceil($total / $perPage);

$people = $db->fetchAll(
    "SELECT p.*, u.username, up.avatar
     FROM intro_people p
     LEFT JOIN users u ON p.user_id = u.id
     LEFT JOIN user_profiles up ON u.id = up.user_id
     WHERE p.status = 'active'
     ORDER BY p.created_at DESC
     LIMIT $perPage OFFSET $offset"
);

$detailReviews = [];
if ($viewReviewsId) {
    $detailReviews = $db->fetchAll(
        "SELECT r.*, u.username
         FROM intro_reviews r
         LEFT JOIN users u ON r.user_id = u.id
         WHERE r.person_id = ?
         ORDER BY r.created_at DESC",
        [$viewReviewsId]
    );
}
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title>人物介绍管理 - Tpsno</title>
    <link rel="stylesheet" href="../static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .action-btn { padding: 4px 10px; font-size: 0.8em; margin: 0 2px; }
        .review-detail-card { margin-top: 20px; }
        .pagination { display: flex; gap: 8px; justify-content: center; margin-top: 20px; }
        .pagination a, .pagination span { padding: 6px 12px; border-radius: 4px; border: 1px solid var(--border); color: var(--text); text-decoration: none; font-size: 0.9em; }
        .pagination a:hover { background: var(--main-col); color: var(--bg-col); }
        .pagination .current { background: var(--main-col); color: var(--bg-col); font-weight: bold; }
    </style>
</head>
<body>
<div class="navbar">
    <h2>人物介绍管理</h2>
    <div><a href="index.php">← 返回后台</a></div>
</div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <div class="card">
        <h3>人物介绍列表 (共 <?= $total ?> 条)</h3>
        <div style="margin-bottom:15px; font-size:0.9em; color:var(--text-secondary);">
            提示：点击"查看评价"可管理该介绍下的所有评论。
        </div>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>标题</th>
                    <th>发布者</th>
                    <th>匿名</th>
                    <th>好评</th>
                    <th>差评</th>
                    <th>发布时间</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($people as $p): ?>
                    <tr>
                        <td><?= $p['id'] ?></td>
                        <td><a href="../intro_view.php?id=<?= $p['id'] ?>" target="_blank"><?= h($p['title']) ?></a></td>
                        <td><?= $p['is_anonymous'] ? '匿名' : h($p['username'] ?? '已注销') ?></td>
                        <td><?= $p['is_anonymous'] ? '是' : '否' ?></td>
                        <td style="color:var(--success);"><?= $p['good_count'] ?></td>
                        <td style="color:var(--danger);"><?= $p['bad_count'] ?></td>
                        <td><?= $p['created_at'] ?></td>
                        <td>
                            <a href="?view_reviews=<?= $p['id'] ?>" class="btn btn-sm action-btn">查看评价</a>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('确定删除该人物介绍？')">
                                <input type="hidden" name="delete_person" value="1">
                                <input type="hidden" name="person_id" value="<?= $p['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger action-btn">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($people)): ?>
                    <tr><td colspan="8" style="text-align:center; color:var(--text-secondary);">暂无人物介绍</td></tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page-1 ?><?= $viewReviewsId ? '&view_reviews='.$viewReviewsId : '' ?>">上一页</a>
                <?php endif; ?>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <?php if ($i == $page): ?>
                        <span class="current"><?= $i ?></span>
                    <?php else: ?>
                        <a href="?page=<?= $i ?><?= $viewReviewsId ? '&view_reviews='.$viewReviewsId : '' ?>"><?= $i ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?= $page+1 ?><?= $viewReviewsId ? '&view_reviews='.$viewReviewsId : '' ?>">下一页</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($viewReviewsId): ?>
    <div class="card review-detail-card">
        <h3>评价管理 - 人物介绍 #<?= $viewReviewsId ?></h3>
        <?php if (empty($detailReviews)): ?>
            <p style="color:var(--text-secondary);">暂无评价</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>评价者</th>
                        <th>类型</th>
                        <th>匿名</th>
                        <th>内容</th>
                        <th>时间</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($detailReviews as $r): ?>
                        <tr>
                            <td><?= $r['id'] ?></td>
                            <td><?= $r['is_anonymous'] ? '匿名' : h($r['username'] ?? ($r['user_id'] ? '已注销' : '游客')) ?></td>
                            <td>
                                <span style="color:<?= $r['rating_type'] === 'good' ? 'var(--success)' : 'var(--danger)' ?>;">
                                    <?= $r['rating_type'] === 'good' ? '👍 好评' : '👎 差评' ?>
                                </span>
                            </td>
                            <td><?= $r['is_anonymous'] ? '是' : '否' ?></td>
                            <td style="max-width:250px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><?= h($r['content']) ?></td>
                            <td><?= $r['created_at'] ?></td>
                            <td>
                                <a href="?view_reviews=<?= $viewReviewsId ?>&delete_review=<?= $r['id'] ?>&person_id=<?= $viewReviewsId ?>"
                                   class="btn btn-sm btn-danger action-btn"
                                   onclick="return confirm('确定删除该评价？')">
                                    删除
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
</body>
</html>

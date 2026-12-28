<?php
/**
 * 人物介绍 - 首页列表
 * 展示所有人物介绍，支持搜索和排序
 */
require_once 'sys/auth.php';
require_once 'sys/functions.php';
$auth = new Auth();
$db = Database::getInstance();

$sort = $_GET['sort'] ?? 'newest';
$search = trim($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

// 构建查询
$where = "WHERE p.status = 'active'";
$params = [];
if ($search) {
    $where .= " AND (p.title LIKE ? OR p.description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

switch ($sort) {
    case 'good': $order = "p.good_count DESC"; break;
    case 'bad': $order = "p.bad_count DESC"; break;
    default: $order = "p.created_at DESC";
}

$countSql = "SELECT COUNT(*) as c FROM intro_people p $where";
$total = $db->fetch($countSql, $params)['c'];
$totalPages = ceil($total / $perPage);

$sql = "SELECT p.*, u.username, up.avatar, up.name_color
        FROM intro_people p
        LEFT JOIN users u ON p.user_id = u.id
        LEFT JOIN user_profiles up ON u.id = up.user_id
        $where ORDER BY $order LIMIT $perPage OFFSET $offset";
$people = $db->fetchAll($sql, $params);

$loggedIn = $auth->isLoggedIn();
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title><?= h(t('nav_intro')) ?> - <?= h(t('site_brand')) ?></title>
    <link rel="stylesheet" href="static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .intro-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; }
        .intro-card { cursor: pointer; transition: transform 0.2s; }
        .intro-card:hover { transform: translateY(-3px); }
        .intro-card h3 { margin-bottom: 8px; color: var(--main-col); }
        .intro-card .desc { color: var(--text-secondary); font-size: 0.9em; margin-bottom: 12px; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
        .intro-meta { display: flex; justify-content: space-between; align-items: center; font-size: 0.85em; color: var(--text-secondary); }
        .rating-badges { display: flex; gap: 10px; }
        .rating-good { color: var(--success); }
        .rating-bad { color: var(--danger); }
        .toolbar { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-bottom: 20px; }
        .toolbar .form-input { width: auto; min-width: 200px; }
        .pagination { display: flex; gap: 8px; justify-content: center; margin-top: 25px; }
        .pagination a, .pagination span { padding: 8px 14px; border-radius: var(--radius); border: 1px solid var(--border); color: var(--text); text-decoration: none; }
        .pagination a:hover { background: var(--main-col); color: var(--bg-col); }
        .pagination .current { background: var(--main-col); color: var(--bg-col); font-weight: bold; }
    </style>
</head>
<body>
<div class="navbar">
    <h2><a href="intro_people.php" style="color:var(--main-col);"><?= h(t('nav_intro')) ?></a></h2>
    <div>
        <a href="index.php"><?= h(t('nav_home')) ?></a>
        <a href="forum.php"><?= h(t('nav_forum')) ?></a>
        <a href="intro_leaderboard.php"><?= h(t('intropeople_leaderboard')) ?></a>
        <?php if ($loggedIn): ?>
            <a href="intro_add.php" class="btn btn-primary btn-sm"><?= h(t('intropeople_nav_publish')) ?></a>
            <a href="member/index.php"><?= h(t('nav_member')) ?></a>
            <?php if ($auth->isAdmin()): ?><a href="admin/index.php"><?= h(t('nav_admin')) ?></a><?php endif; ?>
            <a href="logout.php"><?= h(t('nav_logout')) ?></a>
        <?php else: ?>
            <a href="login.php"><?= h(t('nav_login')) ?></a>
        <?php endif; ?>
    </div>
</div>
<div class="container">
    <h1><?= h(t('nav_intro')) ?></h1>

    <div class="card">
        <form method="GET" class="toolbar">
            <input type="text" name="search" class="form-input" placeholder="<?= h(t('intropeople_search_ph')) ?>" value="<?= h($search) ?>">
            <select name="sort" class="form-input" style="width:auto;" onchange="this.form.submit()">
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>><?= h(t('intropeople_sort_newest')) ?></option>
                <option value="good" <?= $sort === 'good' ? 'selected' : '' ?>><?= h(t('intropeople_sort_good')) ?></option>
                <option value="bad" <?= $sort === 'bad' ? 'selected' : '' ?>><?= h(t('intropeople_sort_bad')) ?></option>
            </select>
            <button type="submit" class="btn btn-primary"><?= h(t('intropeople_search_btn')) ?></button>
        </form>
    </div>

    <?php if (empty($people)): ?>
        <div class="card"><p style="text-align:center; color:var(--text-secondary);"><?= h(t('intropeople_empty')) ?></p></div>
    <?php else: ?>
        <div class="intro-grid">
            <?php foreach ($people as $p): ?>
                <a href="intro_view.php?id=<?= $p['id'] ?>" style="text-decoration:none; color:inherit;">
                    <div class="card intro-card">
                        <h3><?= h($p['title']) ?></h3>
                        <?php if ($p['description']): ?>
                            <div class="desc"><?= h($p['description']) ?></div>
                        <?php endif; ?>
                        <div class="intro-meta">
                            <span>
                                <?php if ($p['is_anonymous']): ?>
                                    <?= h(t('intropeople_anonymous')) ?>
                                <?php else: ?>
                                    <?= h($p['username'] ?? t('intropeople_user_deleted')) ?>
                                <?php endif; ?>
                                · <?= date('m-d H:i', strtotime($p['created_at'])) ?>
                            </span>
                            <span class="rating-badges">
                                <span class="rating-good">👍 <?= $p['good_count'] ?></span>
                                <span class="rating-bad">👎 <?= $p['bad_count'] ?></span>
                            </span>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page-1 ?>&sort=<?= $sort ?>&search=<?= urlencode($search) ?>"><?= h(t('intropeople_prev')) ?></a>
                <?php endif; ?>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <?php if ($i == $page): ?>
                        <span class="current"><?= $i ?></span>
                    <?php else: ?>
                        <a href="?page=<?= $i ?>&sort=<?= $sort ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?= $page+1 ?>&sort=<?= $sort ?>&search=<?= urlencode($search) ?>"><?= h(t('intropeople_next')) ?></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>

<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_forum');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

// 处理所有表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 添加分区
    if (isset($_POST['add_section'])) {
        $db->insert('forum_sections', [
            'name' => $_POST['name'],
            'description' => $_POST['desc'] ?? '',
            'allow_user_create_board' => isset($_POST['allow_user_create']) ? 1 : 0,
            'allow_vip_create_board' => isset($_POST['allow_vip_create']) ? 1 : 0,
            'created_by' => $_SESSION['user_id']
        ]);
        setFlash('success', '分区已添加');
        redirect('forum.php');
    }
    // 编辑分区
    if (isset($_POST['edit_section'])) {
        $sid = (int)$_POST['section_id'];
        $db->update('forum_sections', [
            'name' => $_POST['name'],
            'description' => $_POST['desc'] ?? '',
            'allow_user_create_board' => isset($_POST['allow_user_create']) ? 1 : 0,
            'allow_vip_create_board' => isset($_POST['allow_vip_create']) ? 1 : 0
        ], 'id = ?', [$sid]);
        setFlash('success', '分区已更新');
        redirect('forum.php');
    }
    // 删除分区
    if (isset($_POST['delete_section'])) {
        $db->query("DELETE FROM forum_sections WHERE id = ?", [$_POST['section_id']]);
        setFlash('success', '分区已删除');
        redirect('forum.php');
    }
    // 添加分组
    if (isset($_POST['add_board'])) {
        $db->insert('forum_boards', [
            'section_id' => $_POST['section_id'],
            'name' => $_POST['name'],
            'description' => $_POST['desc'] ?? '',
            'allow_reply' => isset($_POST['allow_reply']) ? 1 : 0,
            'allow_user_post' => isset($_POST['allow_user_post']) ? 1 : 0,
            'allow_vip_post' => isset($_POST['allow_vip_post']) ? 1 : 0,
            'created_by' => $_SESSION['user_id']
        ]);
        setFlash('success', '分组已添加');
        redirect('forum.php');
    }
    // 编辑分组
    if (isset($_POST['edit_board'])) {
        $bid = (int)$_POST['board_id'];
        $db->update('forum_boards', [
            'name' => $_POST['name'],
            'description' => $_POST['desc'] ?? '',
            'allow_reply' => isset($_POST['allow_reply']) ? 1 : 0,
            'allow_user_post' => isset($_POST['allow_user_post']) ? 1 : 0,
            'allow_vip_post' => isset($_POST['allow_vip_post']) ? 1 : 0
        ], 'id = ?', [$bid]);
        setFlash('success', '分组已更新');
        redirect('forum.php');
    }
    // 删除分组
    if (isset($_POST['delete_board'])) {
        $db->query("DELETE FROM forum_boards WHERE id = ?", [$_POST['board_id']]);
        setFlash('success', '分组已删除');
        redirect('forum.php');
    }
    // 添加公告
    if (isset($_POST['add_announcement'])) {
        $db->insert('forum_announcements', [
            'title'      => trim($_POST['title'] ?? ''),
            'content'    => $_POST['content'] ?? '',
            'is_active'  => isset($_POST['is_active']) ? 1 : 0,
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'created_by' => $_SESSION['user_id']
        ]);
        setFlash('success', '公告已添加');
        redirect('forum.php');
    }
    // 编辑公告
    if (isset($_POST['edit_announcement'])) {
        $aid = (int)$_POST['announcement_id'];
        $db->update('forum_announcements', [
            'title'      => trim($_POST['title'] ?? ''),
            'content'    => $_POST['content'] ?? '',
            'is_active'  => isset($_POST['is_active']) ? 1 : 0,
            'sort_order' => (int)($_POST['sort_order'] ?? 0)
        ], 'id = ?', [$aid]);
        setFlash('success', '公告已更新');
        redirect('forum.php');
    }
    // 删除公告
    if (isset($_POST['delete_announcement'])) {
        $db->query("DELETE FROM forum_announcements WHERE id = ?", [(int)$_POST['announcement_id']]);
        setFlash('success', '公告已删除');
        redirect('forum.php');
    }
}

$sections = $db->fetchAll("SELECT * FROM forum_sections ORDER BY sort_order");
$announcements = [];
try {
    $announcements = $db->fetchAll("SELECT * FROM forum_announcements ORDER BY sort_order ASC, id DESC");
} catch (Exception $e) {
    $announcements = [];
}
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>论坛管理 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>论坛管理</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <!-- 论坛公告 -->
    <div class="card">
        <h3>论坛公告</h3>
        <p style="color:var(--text-secondary); font-size:13px; margin-top:-6px;">公告显示在论坛页面顶部，可设置多条；停用后前台不再展示。</p>

        <?php if (empty($announcements)): ?>
            <p style="color:var(--text-secondary);">暂无公告</p>
        <?php else: ?>
            <?php foreach ($announcements as $an): ?>
            <div class="admin-announcement-item">
                <div class="admin-announcement-main">
                    <strong><?= h($an['title']) ?></strong>
                    <span class="badge <?= $an['is_active'] ? 'bg-green' : 'bg-red' ?>"><?= $an['is_active'] ? '启用' : '停用' ?></span>
                    <span style="font-size:12px; color:var(--text-secondary);">排序 <?= (int)$an['sort_order'] ?></span>
                    <div style="font-size:13px; color:var(--text-secondary); margin-top:4px;"><?= h(mb_substr($an['content'], 0, 120)) ?></div>
                </div>
                <div class="admin-announcement-actions">
                    <button onclick="toggleEdit('ann-<?= $an['id'] ?>')" class="btn btn-sm">编辑</button>
                    <form method="POST" style="display:inline" onsubmit="return confirm('确定删除该公告？')">
                        <input type="hidden" name="delete_announcement" value="1">
                        <input type="hidden" name="announcement_id" value="<?= $an['id'] ?>">
                        <button class="btn btn-sm btn-danger">删除</button>
                    </form>
                </div>
            </div>
            <div id="ann-<?= $an['id'] ?>" style="display:none; margin:10px 0;">
                <form method="POST">
                    <input type="hidden" name="edit_announcement" value="1">
                    <input type="hidden" name="announcement_id" value="<?= $an['id'] ?>">
                    <input class="form-input" name="title" value="<?= h($an['title']) ?>" placeholder="公告标题" required>
                    <textarea class="form-input" name="content" rows="4" placeholder="公告内容（支持换行）" required><?= h($an['content']) ?></textarea>
                    <div style="display:flex; gap:15px; align-items:center; flex-wrap:wrap;">
                        <label style="margin:0;"><input type="checkbox" name="is_active" <?= $an['is_active'] ? 'checked' : '' ?>> 启用</label>
                        <label style="margin:0;">排序 <input type="number" name="sort_order" value="<?= (int)$an['sort_order'] ?>" style="width:80px;"></label>
                        <button class="btn btn-sm btn-success">保存</button>
                    </div>
                </form>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <details class="create-board" style="margin-top:12px;">
            <summary>＋ 添加公告</summary>
            <form method="POST" style="margin-top:10px;">
                <input type="hidden" name="add_announcement" value="1">
                <input class="form-input" name="title" placeholder="公告标题" required>
                <textarea class="form-input" name="content" rows="4" placeholder="公告内容（支持换行）" required></textarea>
                <div style="display:flex; gap:15px; align-items:center; flex-wrap:wrap;">
                    <label style="margin:0;"><input type="checkbox" name="is_active" checked> 启用</label>
                    <label style="margin:0;">排序 <input type="number" name="sort_order" value="0" style="width:80px;"></label>
                    <button class="btn btn-sm btn-primary">添加公告</button>
                </div>
            </form>
        </details>
    </div>

    <!-- 添加分区 -->
    <div class="card">
        <h3>添加分区</h3>
        <form method="POST">
            <input type="hidden" name="add_section" value="1">
            <input class="form-input" name="name" placeholder="分区名称" required>
            <textarea class="form-input" name="desc" placeholder="描述"></textarea>
            <label><input type="checkbox" name="allow_user_create" checked> 普通用户可创建分组</label>
            <label><input type="checkbox" name="allow_vip_create" checked> VIP可创建分组</label>
            <button class="btn btn-primary">添加</button>
        </form>
    </div>

    <!-- 现有分区和分组 -->
    <?php foreach ($sections as $sec):
        $boards = $db->fetchAll(
            "SELECT b.*, u.username FROM forum_boards b
             LEFT JOIN users u ON b.created_by = u.id
             WHERE b.section_id = ?", [$sec['id']]);
    ?>
    <div class="card">
        <div style="display:flex; justify-content:space-between;">
            <div>
                <strong><?= h($sec['name']) ?></strong>
                <span style="font-size:0.9em;">(建分组 普通用户:<?= $sec['allow_user_create_board']?'是':'否'?> VIP:<?= $sec['allow_vip_create_board']?'是':'否'?>)</span>
                <p><?= h($sec['description'] ?: '') ?></p>
            </div>
            <div>
                <button onclick="toggleEdit('sec-<?= $sec['id'] ?>')" class="btn btn-sm">编辑</button>
                <form method="POST" style="display:inline" onsubmit="return confirm('删除分区将同时删除所有分组和帖子，确定？')">
                    <input type="hidden" name="delete_section" value="1">
                    <input type="hidden" name="section_id" value="<?= $sec['id'] ?>">
                    <button class="btn btn-sm btn-danger">删除</button>
                </form>
            </div>
        </div>
        <div id="sec-<?= $sec['id'] ?>" style="display:none; margin-top:10px;">
            <form method="POST">
                <input type="hidden" name="edit_section" value="1">
                <input type="hidden" name="section_id" value="<?= $sec['id'] ?>">
                <input class="form-input" name="name" value="<?= h($sec['name']) ?>" required>
                <textarea class="form-input" name="desc"><?= h($sec['description'] ?? '') ?></textarea>
                <label><input type="checkbox" name="allow_user_create" <?= $sec['allow_user_create_board'] ? 'checked' : '' ?>> 普通用户可创建分组</label>
                <label><input type="checkbox" name="allow_vip_create" <?= $sec['allow_vip_create_board'] ? 'checked' : '' ?>> VIP可创建分组</label>
                <button class="btn btn-sm btn-success">保存</button>
            </form>
        </div>

        <h4>分组</h4>
        <?php foreach ($boards as $b): ?>
        <div style="border-top:1px solid var(--border); padding:8px 0;">
            <strong><?= h($b['name']) ?></strong> <?= h($b['description'] ?? '') ?>
            <span style="font-size:0.85em; color:#888;">(发帖 普通用户:<?= $b['allow_user_post']?'是':'否'?> VIP:<?= $b['allow_vip_post']?'是':'否'?> · 回复:<?= $b['allow_reply']?'开':'关'?> · 创建者:<?= $b['created_by'] ? h($b['username'] ?: '已注销') : '管理员' ?>)</span>
            <button onclick="toggleEdit('brd-<?= $b['id'] ?>')" class="btn btn-sm">编辑</button>
            <form method="POST" style="display:inline" onsubmit="return confirm('删除分组？')">
                <input type="hidden" name="delete_board" value="1">
                <input type="hidden" name="board_id" value="<?= $b['id'] ?>">
                <button class="btn btn-sm btn-danger">删除</button>
            </form>
            <div id="brd-<?= $b['id'] ?>" style="display:none; margin-top:5px;">
                <form method="POST">
                    <input type="hidden" name="edit_board" value="1">
                    <input type="hidden" name="board_id" value="<?= $b['id'] ?>">
                    <input class="form-input" name="name" value="<?= h($b['name']) ?>" required>
                    <input class="form-input" name="desc" value="<?= h($b['description'] ?? '') ?>">
                    <label><input type="checkbox" name="allow_user_post" <?= $b['allow_user_post'] ? 'checked' : '' ?>> 普通用户可发帖</label>
                    <label><input type="checkbox" name="allow_vip_post" <?= $b['allow_vip_post'] ? 'checked' : '' ?>> VIP可发帖</label>
                    <label><input type="checkbox" name="allow_reply" <?= $b['allow_reply'] ? 'checked' : '' ?>> 允许回复</label>
                    <button class="btn btn-sm btn-success">保存</button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- 添加分组 -->
        <form method="POST" style="margin-top:10px;">
            <input type="hidden" name="add_board" value="1">
            <input type="hidden" name="section_id" value="<?= $sec['id'] ?>">
            <input class="form-input" name="name" placeholder="分组名称" required>
            <input class="form-input" name="desc" placeholder="描述">
            <label><input type="checkbox" name="allow_user_post" checked> 普通用户可发帖</label>
            <label><input type="checkbox" name="allow_vip_post" checked> VIP可发帖</label>
            <label><input type="checkbox" name="allow_reply" checked> 允许回复</label>
            <button class="btn btn-sm btn-primary">添加分组</button>
        </form>
    </div>
    <?php endforeach; ?>
</div>
<script>function toggleEdit(id){ var d=document.getElementById(id); d.style.display = d.style.display==='none'?'block':'none'; }</script>
</body>
</html>

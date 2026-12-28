<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_ads');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

// 处理背景图上传，返回相对站点根的路径
function save_ad_image($field = 'bg_image') {
    if (empty($_FILES[$field]['tmp_name']) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        return null;
    }
    $dir = __DIR__ . '/../storage/ads/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = 'ad_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dir . $name)) {
        return null;
    }
    return 'storage/ads/' . $name;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 添加广告
    if (isset($_POST['add_ad'])) {
        $image = save_ad_image();
        $db->insert('advertisements', [
            'title'      => trim($_POST['title'] ?? ''),
            'content'    => trim($_POST['content'] ?? ''),
            'bg_image'   => $image,
            'is_active'  => isset($_POST['is_active']) ? 1 : 0,
            'sort_order' => (int)($_POST['sort_order'] ?? 0)
        ]);
        setFlash('success', '广告已添加');
        redirect('ads.php');
    }
    // 编辑广告
    if (isset($_POST['edit_ad'])) {
        $aid = (int)$_POST['ad_id'];
        $old = $db->fetch("SELECT * FROM advertisements WHERE id = ?", [$aid]);
        if (!$old) {
            setFlash('error', '广告不存在');
            redirect('ads.php');
        }
        $image = save_ad_image();
        $data = [
            'title'      => trim($_POST['title'] ?? ''),
            'content'    => trim($_POST['content'] ?? ''),
            'is_active'  => isset($_POST['is_active']) ? 1 : 0,
            'sort_order' => (int)($_POST['sort_order'] ?? 0)
        ];
        if ($image !== null) {
            $data['bg_image'] = $image;
        } elseif (isset($_POST['remove_image'])) {
            $data['bg_image'] = null;
        }
        $db->update('advertisements', $data, 'id = ?', [$aid]);
        setFlash('success', '广告已更新');
        redirect('ads.php');
    }
    // 删除广告
    if (isset($_POST['delete_ad'])) {
        $db->query("DELETE FROM advertisements WHERE id = ?", [(int)$_POST['ad_id']]);
        setFlash('success', '广告已删除');
        redirect('ads.php');
    }
}

$ads = [];
try {
    $ads = $db->fetchAll("SELECT * FROM advertisements ORDER BY sort_order ASC, id DESC");
} catch (Exception $e) {
    $ads = [];
}
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <title>广告位管理 - Tpsno</title>
    <link rel="stylesheet" href="../static/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body>
<div class="navbar"><h2>广告位管理</h2><div><a href="index.php">← 返回</a></div></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <div class="card">
        <h3>添加广告</h3>
        <p style="color:var(--text-secondary); font-size:13px; margin-top:-6px;">广告会显示在所有前台页面的底部；文字与背景图均可自定义，可添加多条。</p>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="add_ad" value="1">
            <div class="form-group"><label>广告标题（可选）</label><input type="text" name="title" class="form-input" placeholder="例如：限时优惠"></div>
            <div class="form-group"><label>广告文字</label><textarea name="content" class="form-input" rows="3" placeholder="输入广告文字内容，支持换行"></textarea></div>
            <div class="form-group"><label>广告背景图（jpg / png / gif / webp）</label><input type="file" name="bg_image" class="form-input" accept="image/*"></div>
            <div style="display:flex; gap:18px; align-items:center; flex-wrap:wrap;">
                <label style="margin:0;"><input type="checkbox" name="is_active" checked> 启用</label>
                <label style="margin:0;">排序 <input type="number" name="sort_order" value="0" style="width:80px;"></label>
                <button class="btn btn-primary" type="submit">添加广告</button>
            </div>
        </form>
    </div>

    <div class="card" style="margin-top:20px;">
        <h3>广告列表</h3>
        <?php if (empty($ads)): ?>
            <p style="color:var(--text-secondary);">暂无广告</p>
        <?php else: ?>
            <?php foreach ($ads as $ad): ?>
            <div class="admin-ad-item">
                <div class="admin-ad-preview" style="<?= $ad['bg_image'] ? 'background-image:url(' . h('../' . $ad['bg_image']) . ')' : '' ?>">
                    <div class="admin-ad-preview-text"><?= h(mb_substr($ad['title'] !== '' ? $ad['title'] : $ad['content'], 0, 30)) ?></div>
                </div>
                <div class="admin-ad-main">
                    <strong><?= h($ad['title'] !== '' ? $ad['title'] : '(无标题)') ?></strong>
                    <span class="badge <?= $ad['is_active'] ? 'bg-green' : 'bg-red' ?>"><?= $ad['is_active'] ? '启用' : '停用' ?></span>
                    <span style="font-size:12px; color:var(--text-secondary);">排序 <?= (int)$ad['sort_order'] ?></span>
                    <div style="font-size:13px; color:var(--text-secondary); margin-top:4px;"><?= h(mb_substr($ad['content'], 0, 120)) ?></div>
                </div>
                <div class="admin-ad-actions">
                    <button onclick="toggleEdit('ad-<?= $ad['id'] ?>')" class="btn btn-sm">编辑</button>
                    <form method="POST" style="display:inline" onsubmit="return confirm('确定删除该广告？')">
                        <input type="hidden" name="delete_ad" value="1">
                        <input type="hidden" name="ad_id" value="<?= $ad['id'] ?>">
                        <button class="btn btn-sm btn-danger">删除</button>
                    </form>
                </div>
            </div>
            <div id="ad-<?= $ad['id'] ?>" style="display:none; margin:10px 0 18px;">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="edit_ad" value="1">
                    <input type="hidden" name="ad_id" value="<?= $ad['id'] ?>">
                    <div class="form-group"><label>广告标题</label><input type="text" name="title" class="form-input" value="<?= h($ad['title']) ?>"></div>
                    <div class="form-group"><label>广告文字</label><textarea name="content" class="form-input" rows="3"><?= h($ad['content']) ?></textarea></div>
                    <div class="form-group"><label>更换背景图</label><input type="file" name="bg_image" class="form-input" accept="image/*"><small>不选择则保留当前背景图</small></div>
                    <?php if ($ad['bg_image']): ?>
                    <div class="form-group"><label><input type="checkbox" name="remove_image" value="1"> 移除当前背景图</label></div>
                    <?php endif; ?>
                    <div style="display:flex; gap:18px; align-items:center; flex-wrap:wrap;">
                        <label style="margin:0;"><input type="checkbox" name="is_active" <?= $ad['is_active'] ? 'checked' : '' ?>> 启用</label>
                        <label style="margin:0;">排序 <input type="number" name="sort_order" value="<?= (int)$ad['sort_order'] ?>" style="width:80px;"></label>
                        <button class="btn btn-sm btn-success">保存</button>
                    </div>
                </form>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<script>function toggleEdit(id){ var d=document.getElementById(id); d.style.display = d.style.display==='none'?'block':'none'; }</script>
</body>
</html>

<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requireOwner();  // 仅站长
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

$allPermissions = [
    'manage_apps' => '应用管理','manage_cards' => '卡密管理','manage_users' => '用户管理',
    'manage_tickets' => '工单管理','manage_forum' => '论坛管理','manage_settings' => '系统设置',
    'manage_invites' => '邀请码管理','manage_roulette' => '轮盘管理','manage_pcoins' => 'P币管理','manage_workshop' => '创意工坊',
    'manage_payments' => '支付管理','manage_shop' => '商品管理','manage_ads' => '广告位管理'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['promote'])) {
        $uid = (int)$_POST['user_id'];
        $db->update('users', ['role' => 'admin'], 'id = ? AND role = "user"', [$uid]);
        setFlash('success', '已提升为管理员。该用户需重新登录才能生效。');
    } elseif (isset($_POST['demote'])) {
        $uid = (int)$_POST['user_id'];
        $db->update('users', ['role' => 'user'], 'id = ? AND role = "admin"', [$uid]);
        $db->query("DELETE FROM admin_permissions WHERE user_id = ?", [$uid]);
        setFlash('success', '已降级为普通用户');
    } elseif (isset($_POST['ban_admin'])) {
        $uid = (int)$_POST['user_id'];
        $db->update('users', ['status' => 'banned', 'role' => 'user'], 'id = ? AND role = "admin"', [$uid]);
        $db->query("DELETE FROM admin_permissions WHERE user_id = ?", [$uid]);
        setFlash('success', '管理员已封禁并降级');
    } elseif (isset($_POST['unban_admin'])) {
        $uid = (int)$_POST['user_id'];
        $db->update('users', ['status' => 'active'], 'id = ? AND role = "admin"', [$uid]);
        setFlash('success', '管理员已解封');
    } elseif (isset($_POST['delete_admin'])) {
        $uid = (int)$_POST['user_id'];
        $db->query("DELETE FROM users WHERE id = ? AND role = 'admin'", [$uid]);
        $db->query("DELETE FROM admin_permissions WHERE user_id = ?", [$uid]);
        setFlash('success', '管理员已删除');
    } elseif (isset($_POST['save_perms'])) {
        $uid = (int)$_POST['user_id'];
        $db->query("DELETE FROM admin_permissions WHERE user_id = ?", [$uid]);
        if (!empty($_POST['perms']) && is_array($_POST['perms'])) {
            foreach ($_POST['perms'] as $p) {
                if (array_key_exists($p, $allPermissions)) {
                    $db->insert('admin_permissions', ['user_id' => $uid, 'permission' => $p]);
                }
            }
        }
        setFlash('success', '权限已更新。管理员需重新登录才能生效。');
    }
    redirect('admins.php');
}

$admins = $db->fetchAll("SELECT * FROM users WHERE role IN ('admin','owner') ORDER BY role DESC, username ASC");
$normalUsers = $db->fetchAll("SELECT id, username FROM users WHERE role = 'user' AND status = 'active' ORDER BY username");
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>管理员权限 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>管理员权限管理</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <div class="card">
        <h3>提升用户为管理员</h3>
        <form method="POST">
            <select name="user_id" class="form-input"><?php foreach ($normalUsers as $u): ?><option value="<?= $u['id'] ?>"><?= h($u['username']) ?></option><?php endforeach; ?></select>
            <button type="submit" name="promote" class="btn btn-primary">提升</button>
        </form>
        <p style="color:var(--text-secondary); font-size:0.9em; margin-top:5px;">提升后，用户需重新登录才会显示管理后台入口。</p>
    </div>

    <h3>现有管理员</h3>
    <?php foreach ($admins as $admin):
        $perms = $db->fetchAll("SELECT permission FROM admin_permissions WHERE user_id = ?", [$admin['id']]);
        $userPerms = array_column($perms, 'permission');
    ?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <div>
                <strong><?= h($admin['username']) ?></strong>
                <span class="badge bg-blue"><?= $admin['role']==='owner'?'站长':'管理员' ?></span>
                <span>状态: <?= $admin['status']==='active'?'<span style="color:var(--success)">正常</span>':'<span style="color:var(--danger)">封禁</span>' ?></span>
            </div>
            <div>
                <?php if ($admin['role'] === 'admin'): ?>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="user_id" value="<?= $admin['id'] ?>">
                        <?php if ($admin['status']==='active'): ?><button name="ban_admin" class="btn btn-sm btn-danger">封禁</button>
                        <?php else: ?><button name="unban_admin" class="btn btn-sm btn-success">解封</button><?php endif; ?>
                    </form>
                    <form method="POST" style="display:inline" onsubmit="return confirm('确定降级？')"><input type="hidden" name="user_id" value="<?= $admin['id'] ?>"><button name="demote" class="btn btn-sm">降级</button></form>
                    <form method="POST" style="display:inline" onsubmit="return confirm('确定删除？')"><input type="hidden" name="user_id" value="<?= $admin['id'] ?>"><button name="delete_admin" class="btn btn-sm btn-danger">删除</button></form>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($admin['role'] === 'admin'): ?>
        <button onclick="togglePerm(<?= $admin['id'] ?>)" class="btn btn-sm" style="margin-top:8px;">设置权限</button>
        <div id="perm-<?= $admin['id'] ?>" style="display:none; margin-top:10px;" class="card">
            <form method="POST">
                <input type="hidden" name="user_id" value="<?= $admin['id'] ?>">
                <input type="hidden" name="save_perms" value="1">
                <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap:8px;">
                    <?php foreach ($allPermissions as $key => $label): ?>
                    <label><input type="checkbox" name="perms[]" value="<?= $key ?>" <?= in_array($key, $userPerms)?'checked':'' ?>> <?= $label ?></label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-sm btn-primary" style="margin-top:10px;">保存权限</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<script>function togglePerm(id){ var d=document.getElementById('perm-'+id); d.style.display = d.style.display==='none'?'block':'none'; }</script>
</body>
</html>
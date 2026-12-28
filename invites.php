<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_invites');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

$sysPrefix = $db->fetch("SELECT value FROM settings WHERE `key` = 'invite_prefix'");
$defaultPrefix = $sysPrefix ? $sysPrefix['value'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 生成通用邀请码
    if (isset($_POST['generate'])) {
        $prefix = trim($_POST['prefix'] ?? $defaultPrefix);
        $count = max(1, (int)$_POST['count']);
        $generated = [];
        for ($i = 0; $i < $count; $i++) {
            $code = generateInviteCode($prefix);
            $db->insert('invite_codes', ['code' => $code, 'prefix' => $prefix, 'created_by' => $_SESSION['user_id']]);
            $generated[] = $code;
        }
        setFlash('success', '已生成 ' . $count . ' 个邀请码：' . implode(', ', $generated));
        redirect('invites.php');
    }
    // 下发邀请码到指定角色用户
    if (isset($_POST['distribute'])) {
        $roles = $_POST['roles'] ?? [];
        $prefix = trim($_POST['dist_prefix'] ?? $defaultPrefix);
        if (empty($roles)) {
            setFlash('error', '请至少选择一个角色');
        } else {
            $placeholders = implode(',', array_fill(0, count($roles), '?'));
            $users = $db->fetchAll("SELECT id, username FROM users WHERE role IN ($placeholders) AND status = 'active'", $roles);
            if (!$users) {
                setFlash('error', '所选角色下没有活跃用户');
            } else {
                $cnt = 0;
                foreach ($users as $u) {
                    $code = generateInviteCode($prefix);
                    $db->update('users', ['invite_code' => $code], 'id = ?', [$u['id']]);
                    $db->insert('invite_codes', [
                        'code' => $code, 'prefix' => $prefix, 'created_by' => $_SESSION['user_id'],
                        'issued_user_id' => $u['id'], 'status' => 'unused'
                    ]);
                    $cnt++;
                }
                setFlash('success', "已为 {$cnt} 个用户下发邀请码");
            }
        }
        redirect('invites.php');
    }
    // 删除单个邀请码
    if (isset($_POST['delete_code'])) {
        $id = (int)$_POST['id'];
        $db->query("DELETE FROM invite_codes WHERE id = ? AND status = 'unused'", [$id]);
        setFlash('success', '邀请码已删除');
        redirect('invites.php');
    }
    // 批量删除
    if (isset($_POST['bulk_delete']) && !empty($_POST['ids'])) {
        $ids = array_map('intval', $_POST['ids']);
        $db->query("DELETE FROM invite_codes WHERE id IN (" . implode(',', $ids) . ") AND status = 'unused'");
        setFlash('success', '已批量删除未使用的邀请码');
        redirect('invites.php');
    }
}

$invites = $db->fetchAll("SELECT i.*, u.username AS used_username, ou.username AS issued_username 
                         FROM invite_codes i 
                         LEFT JOIN users u ON i.used_by = u.id 
                         LEFT JOIN users ou ON i.issued_user_id = ou.id 
                         ORDER BY i.created_at DESC LIMIT 100");
$roles = ['admin', 'vip', 'user'];
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>邀请码管理 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>邀请码管理</h2><div><a href="index.php">← 返回仪表盘</a><a href="../index.php">前台首页</a></div></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <div class="card">
        <h3>📨 下发专属邀请码</h3>
        <p>为选定角色的所有活跃用户分配专属邀请码。</p>
        <form method="POST">
            <input type="hidden" name="distribute" value="1">
            <div class="form-group"><label>目标角色（可多选）</label>
                <div style="display:flex; gap:20px;">
                    <?php foreach ($roles as $r): ?>
                    <label><input type="checkbox" name="roles[]" value="<?= $r ?>" <?= $r==='user'?'checked':'' ?>><?= ucfirst($r) ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="form-group"><label>邀请码前缀</label><input type="text" name="dist_prefix" class="form-input" value="<?= h($defaultPrefix) ?>" placeholder="留空使用系统默认"></div>
            <button type="submit" class="btn btn-primary">开始下发</button>
        </form>
    </div>

    <div class="card">
        <h3>🎫 生成通用邀请码</h3>
        <form method="POST">
            <input type="hidden" name="generate" value="1">
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:15px;">
                <div><label>前缀（默认：<?= h($defaultPrefix ?: '无') ?>）</label><input type="text" name="prefix" class="form-input" value="<?= h($defaultPrefix) ?>"></div>
                <div><label>数量</label><input type="number" name="count" class="form-input" value="1" min="1" max="50"></div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top:15px;">生成</button>
        </form>
    </div>

    <div class="card">
        <h3>📋 现有邀请码</h3>
        <?php if (empty($invites)): ?><p>暂无邀请码。</p><?php else: ?>
        <form method="POST">
            <div style="margin-bottom:10px;"><button type="submit" name="bulk_delete" class="btn btn-sm btn-danger" onclick="return confirm('确定删除选中未使用邀请码？')">批量删除选中</button></div>
            <table>
                <tr><th><input type="checkbox" id="selectAll"></th><th>邀请码</th><th>下发对象</th><th>状态</th><th>使用者</th><th>创建时间</th><th>操作</th></tr>
                <?php foreach ($invites as $inv): ?>
                <tr>
                    <td><?php if ($inv['status']=='unused'): ?><input type="checkbox" name="ids[]" value="<?= $inv['id'] ?>" class="invite-check"><?php endif; ?></td>
                    <td><code><?= h($inv['code']) ?></code></td>
                    <td><?= $inv['issued_username'] ? h($inv['issued_username']) : '通用池' ?></td>
                    <td><?= $inv['status']=='unused'?'<span style="color:green">未使用</span>':'<span style="color:gray">已使用</span>' ?></td>
                    <td><?= $inv['used_username'] ? h($inv['used_username']) : '-' ?></td>
                    <td><?= $inv['created_at'] ?></td>
                    <td><?php if ($inv['status']=='unused'): ?>
                        <form method="POST" style="display:inline" onsubmit="return confirm('确定删除？')"><input type="hidden" name="id" value="<?= $inv['id'] ?>"><button type="submit" name="delete_code" class="btn btn-sm btn-danger">删除</button></form>
                    <?php endif; ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </form>
        <?php endif; ?>
    </div>
</div>
<script>document.getElementById('selectAll').addEventListener('change',function(){document.querySelectorAll('.invite-check').forEach(c=>c.checked=this.checked);});</script>
</body>
</html>
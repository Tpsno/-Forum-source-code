<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requireAdmin();
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

// ========== 处理各种操作 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = (int)($_POST['user_id'] ?? 0);

    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        if ($action === 'ban') {
            $db->update('users', ['status' => 'banned'], 'id = ? AND role != "owner"', [$uid]);
            setFlash('success', '用户已封禁');
        } elseif ($action === 'unban') {
            $db->update('users', ['status' => 'active'], 'id = ?', [$uid]);
            setFlash('success', '用户已解封');
        } elseif ($action === 'delete') {
            $db->query("DELETE FROM users WHERE id = ? AND role != 'owner'", [$uid]);
            setFlash('success', '用户已删除');
        } elseif ($action === 'set_role') {
            if ($auth->isOwner()) {
                $newRole = $_POST['role'] ?? 'user';
                if (in_array($newRole, ['user','vip','admin']) && $uid != $_SESSION['user_id']) {
                    $db->update('users', ['role' => $newRole], "id = ? AND role != 'owner'", [$uid]);
                    setFlash('success', '角色已更新');
                }
            } else {
                setFlash('error', '只有站长可以更改角色');
            }
        } elseif ($action === 'grant_app_vip') {
            $app_id = $_POST['app_id'] === '0' ? null : (int)$_POST['app_id'];
            $duration = $_POST['vip_duration'] ?? 'permanent';
            $sec = timeToSeconds($duration);
            $expire = $sec > 0 ? date('Y-m-d H:i:s', time() + $sec) : null;
            $db->query(
                "INSERT INTO user_app_vip (user_id, app_id, vip_type, expire_at, device_id) 
                 VALUES (?, ?, ?, ?, NULL) 
                 ON DUPLICATE KEY UPDATE vip_type = ?, expire_at = ?, device_id = NULL",
                [$uid, $app_id, $sec == 0 ? 'permanent' : 'time', $expire, 
                 $sec == 0 ? 'permanent' : 'time', $expire]
            );
            $vipName = '全局VIP';
            if ($app_id !== null) {
                $appRow = $db->fetch("SELECT name FROM applications WHERE id = ?", [$app_id]);
                if ($appRow) $vipName = $appRow['name'] . ' VIP';
            }
            add_user_message($uid, 'VIP 已开通', '管理员已为您开通「' . $vipName . '」。', 'account', 'index.php', $_SESSION['user_id']);
            setFlash('success', ($app_id === null) ? '已授予全局VIP' : '已授予应用VIP');
        } elseif ($action === 'remove_app_vip') {
            $app_id = $_POST['app_id'] === '0' ? null : (int)$_POST['app_id'];
            $db->query("DELETE FROM user_app_vip WHERE user_id = ? AND app_id <=> ?", [$uid, $app_id]);
            $vipName = '全局VIP';
            if ($app_id !== null) {
                $appRow = $db->fetch("SELECT name FROM applications WHERE id = ?", [$app_id]);
                if ($appRow) $vipName = $appRow['name'] . ' VIP';
            }
            add_user_message($uid, 'VIP 已取消', '管理员已取消您的「' . $vipName . '」。', 'account', 'index.php', $_SESSION['user_id']);
            setFlash('success', ($app_id === null) ? '已取消全局VIP' : '已移除应用VIP');
        } elseif ($action === 'approve') {
            $db->update('users', ['status' => 'active'], 'id = ? AND status = "pending"', [$uid]);
            add_user_message($uid, '账号审核通过', '您的账号已通过审核，现在可以正常使用全部功能了。', 'account', 'index.php', $_SESSION['user_id']);
            setFlash('success', '用户已通过审核');
        } elseif ($action === 'send_message') {
            $title = trim($_POST['msg_title'] ?? '');
            $content = trim($_POST['msg_content'] ?? '');
            if ($title === '' || $content === '') {
                setFlash('error', '信息标题和内容不能为空');
            } else {
                add_user_message($uid, $title, $content, 'admin', null, $_SESSION['user_id']);
                setFlash('success', '信息已发送至该用户的信息箱');
            }
        } elseif ($action === 'reject') {
            $db->query("DELETE FROM users WHERE id = ? AND status = 'pending'", [$uid]);
            setFlash('success', '已拒绝并删除该用户');
        }
        redirect('users.php');
    }

    // VIP 管理操作（解绑设备 / 加时 / 扣时）
    if (isset($_POST['vip_action'])) {
        $uid = (int)$_POST['user_id'];
        $app_id = $_POST['app_id'] === '0' ? null : (int)$_POST['app_id'];
        $vipAction = $_POST['vip_action'];
        if ($vipAction == 'unbind') {
            $db->update('user_app_vip', ['device_id' => null], 'user_id = ? AND app_id <=> ?', [$uid, $app_id]);
            setFlash('success', '设备已解绑');
        } elseif ($vipAction == 'add_time' || $vipAction == 'sub_time') {
            $seconds = (int)$_POST['seconds'];
            $vip = $db->fetch("SELECT * FROM user_app_vip WHERE user_id = ? AND app_id <=> ?", [$uid, $app_id]);
            if ($vip && $vip['expire_at']) {
                $newExpire = strtotime($vip['expire_at']) + ($vipAction == 'add_time' ? $seconds : -$seconds);
                if ($newExpire <= time()) {
                    $db->query("DELETE FROM user_app_vip WHERE id = ?", [$vip['id']]);
                    setFlash('success', 'VIP已过期，记录已删除');
                } else {
                    $db->update('user_app_vip', ['expire_at' => date('Y-m-d H:i:s', $newExpire)], 'id = ?', [$vip['id']]);
                    setFlash('success', 'VIP到期时间已调整');
                }
            } else {
                setFlash('error', '该VIP没有到期时间或已是永久VIP');
            }
        }
        redirect('users.php');
    }

    // 批量操作
    if (isset($_POST['bulk_action']) && !empty($_POST['ids'])) {
        $ids = array_map('intval', $_POST['ids']);
        $act = $_POST['bulk_action'];
        if ($act === 'ban') {
            $db->query("UPDATE users SET status='banned' WHERE id IN (" . implode(',', $ids) . ") AND role != 'owner'");
            setFlash('success', '已批量封禁');
        } elseif ($act === 'unban') {
            $db->query("UPDATE users SET status='active' WHERE id IN (" . implode(',', $ids) . ")");
            setFlash('success', '已批量解封');
        } elseif ($act === 'delete') {
            $db->query("DELETE FROM users WHERE id IN (" . implode(',', $ids) . ") AND role != 'owner'");
            setFlash('success', '已批量删除');
        } elseif ($act === 'approve') {
            $db->query("UPDATE users SET status='active' WHERE id IN (" . implode(',', $ids) . ") AND status='pending'");
            setFlash('success', '已批量通过审核');
        }
        redirect('users.php');
    }
}

// 获取所有用户
$users = $db->fetchAll("SELECT * FROM users ORDER BY created_at DESC");
$pendingCount = $db->fetch("SELECT COUNT(*) AS c FROM users WHERE status = 'pending'")['c'];
$apps = $db->fetchAll("SELECT id, name FROM applications ORDER BY name");
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>用户管理 - Tpsno 后台</title>
    <link rel="stylesheet" href="../static/style.css">
    <style>
        .vip-mgr-panel { background: rgba(255,255,255,.045); border: 1px solid var(--border); border-radius: 10px; padding: 15px; margin-top: 10px; }
        .vip-mgr-panel .row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 10px; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; }
        .bg-green { background: rgba(110,231,183,.12); color: #6ee7b7; border: 1px solid rgba(110,231,183,.22); }
        .bg-red { background: rgba(252,165,165,.12); color: #fca5a5; border: 1px solid rgba(252,165,165,.22); }
        .bg-blue { background: rgba(78,125,255,.14); color: #9eb8ff; border: 1px solid rgba(78,125,255,.28); }
        .btn-group { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
    </style>
</head>
<body>
<div class="navbar"><h2>用户管理</h2><div><a href="index.php">← 返回仪表盘</a></div></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($pendingCount > 0): ?><div class="flash-msg flash-info"><strong>待审核用户：<?= $pendingCount ?> 人</strong></div><?php endif; ?>

    <form method="POST" id="bulkForm">
        <div style="margin-bottom:15px; display:flex; gap:10px;">
            <select name="bulk_action" class="form-input" style="width:200px;">
                <option value="">批量操作</option>
                <option value="ban">封禁</option>
                <option value="unban">解封</option>
                <option value="delete">删除</option>
                <option value="approve">通过审核</option>
            </select>
            <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('确定执行批量操作？')">执行</button>
        </div>
        <table>
            <thead>
                <tr>
                    <th><input type="checkbox" id="selectAll"></th>
                    <th>ID</th>
                    <th>用户名</th>
                    <th>邮箱</th>
                    <th>角色</th>
                    <th>VIP</th>
                    <th>状态</th>
                    <th style="min-width:380px;">操作</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u):
                    $globalVip = $db->fetch("SELECT * FROM user_app_vip WHERE user_id = ? AND app_id IS NULL", [$u['id']]);
                    $appVips = $db->fetchAll("SELECT uv.*, a.name as app_name FROM user_app_vip uv JOIN applications a ON uv.app_id = a.id WHERE uv.user_id = ? AND uv.app_id IS NOT NULL", [$u['id']]);
                ?>
                <tr>
                    <td><input type="checkbox" name="ids[]" value="<?= $u['id'] ?>" class="user-check"></td>
                    <td><?= $u['id'] ?></td>
                    <td><?= h($u['username']) ?></td>
                    <td><?= h($u['email']) ?></td>
                    <td><?= $u['role'] ?></td>
                    <td>
                        <?php if ($globalVip): ?><span class="badge bg-green">全局VIP</span> (<?= h($globalVip['device_id']??'未绑') ?>)<br><?php endif; ?>
                        <?php foreach ($appVips as $av): ?><span class="badge bg-blue"><?= h($av['app_name']) ?> VIP</span> <?= $av['expire_at']?'至'.substr($av['expire_at'],0,10):'永久' ?><br><?php endforeach; ?>
                    </td>
                    <td><?php if ($u['status'] == 'active'): ?><span style="color:var(--success)">正常</span><?php elseif ($u['status'] == 'pending'): ?><span style="color:var(--warning)">待审核</span><?php else: ?><span style="color:var(--danger)"><?= $u['status'] ?></span><?php endif; ?></td>
                    <td>
                        <?php if ($u['role'] != 'owner'): ?>
                            <?php if ($u['status'] == 'pending'): ?>
                                <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="approve"><button class="btn btn-sm btn-success">通过</button></form>
                                <form method="POST" style="display:inline" onsubmit="return confirm('确定拒绝并删除？')"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="reject"><button class="btn btn-sm btn-danger">拒绝</button></form>
                            <?php else: ?>
                                <div class="btn-group">
                                    <?php if ($u['status'] == 'active'): ?>
                                        <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="ban"><button class="btn btn-sm btn-danger">封禁</button></form>
                                    <?php else: ?>
                                        <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="unban"><button class="btn btn-sm btn-success">解封</button></form>
                                    <?php endif; ?>
                                    <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                        <form method="POST" style="display:inline" onsubmit="return confirm('确定删除？')"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger">删除</button></form>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-sm" onclick="toggleMsgPanel(<?= $u['id'] ?>)">发消息</button>
                                    <?php if ($auth->isOwner()): ?>
                                        <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="set_role"><select name="role" onchange="this.form.submit()" style="padding:2px 4px; font-size:12px;"><option value="user" <?= $u['role']=='user'?'selected':'' ?>>用户</option><option value="vip" <?= $u['role']=='vip'?'selected':'' ?>>VIP</option><option value="admin" <?= $u['role']=='admin'?'selected':'' ?>>管理员</option></select></form>
                                    <?php endif; ?>
                                    <!-- VIP 授予 -->
                                    <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="grant_app_vip"><select name="app_id" style="padding:2px; font-size:12px;"><option value="0">全局</option><?php foreach ($apps as $a): ?><option value="<?= $a['id'] ?>"><?= h($a['name']) ?></option><?php endforeach; ?></select><select name="vip_duration" style="padding:2px; font-size:12px;"><option value="permanent">永久</option><option value="day">1天</option><option value="week">1周</option><option value="month">1月</option><option value="year">1年</option></select><button class="btn btn-sm btn-success" style="padding:2px 6px;">授</button></form>
                                    <?php if ($globalVip || !empty($appVips)): ?>
                                        <button type="button" class="btn btn-sm" onclick="toggleVipPanel(<?= $u['id'] ?>)">VIP管理</button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <!-- 站长本人也显示VIP管理按钮 -->
                            <?php if ($globalVip || !empty($appVips)): ?>
                                <button type="button" class="btn btn-sm" onclick="toggleVipPanel(<?= $u['id'] ?>)">VIP管理</button>
                            <?php endif; ?>
                            <span class="badge bg-blue">站长</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <!-- VIP管理面板 -->
                <?php if ($globalVip || !empty($appVips)): ?>
                <tr id="vip-panel-<?= $u['id'] ?>" style="display:none;"><td colspan="8">
                    <div class="vip-mgr-panel">
                        <?php if ($globalVip): ?>
                        <div class="row"><div><strong>全局VIP</strong> 设备: <?= h($globalVip['device_id']??'未绑') ?></div><div>
                            <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="app_id" value="0"><button name="vip_action" value="unbind" class="btn btn-sm btn-danger">解绑</button></form>
                            <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="remove_app_vip"><input type="hidden" name="app_id" value="0"><button class="btn btn-sm btn-warning">移除</button></form>
                        </div></div>
                        <?php endif; ?>
                        <?php foreach ($appVips as $av): ?>
                        <div class="row"><div><strong><?= h($av['app_name']) ?> VIP</strong> <?= $av['expire_at']?'至'.substr($av['expire_at'],0,10):'永久' ?> 设备: <?= h($av['device_id']??'未绑') ?></div><div>
                            <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="app_id" value="<?= $av['app_id'] ?>"><button name="vip_action" value="unbind" class="btn btn-sm btn-danger">解绑</button></form>
                            <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="remove_app_vip"><input type="hidden" name="app_id" value="<?= $av['app_id'] ?>"><button class="btn btn-sm btn-warning">移除</button></form>
                            <?php if ($av['expire_at']): ?>
                            <form method="POST" style="display:inline"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="app_id" value="<?= $av['app_id'] ?>"><input type="number" name="seconds" value="86400" style="width:60px;" required><button name="vip_action" value="add_time" class="btn btn-sm btn-success">+</button><button name="vip_action" value="sub_time" class="btn btn-sm btn-warning">-</button></form>
                            <?php endif; ?>
                        </div></div>
                        <?php endforeach; ?>
                    </div>
                </td></tr>
                <?php endif; ?>
                <!-- 发消息面板 -->
                <tr id="msg-panel-<?= $u['id'] ?>" style="display:none;"><td colspan="8">
                    <div class="vip-mgr-panel">
                        <form method="POST">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <input type="hidden" name="action" value="send_message">
                            <div class="form-group"><label>信息标题</label><input type="text" name="msg_title" class="form-input" placeholder="例如：账号功能调整通知" required></div>
                            <div class="form-group"><label>信息内容（支持 HTML，是否解析取决于系统设置）</label><textarea name="msg_content" class="form-input" rows="4" placeholder="输入要发送给该用户的信息内容" required></textarea></div>
                            <button class="btn btn-sm btn-primary" type="submit">发送到信息箱</button>
                        </form>
                    </div>
                </td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </form>
</div>
<script>
document.getElementById('selectAll').addEventListener('change', function(){ document.querySelectorAll('.user-check').forEach(c=>c.checked=this.checked); });
function toggleVipPanel(uid){ var p=document.getElementById('vip-panel-'+uid); if(p) p.style.display = p.style.display==='none' ? 'table-row' : 'none'; }
function toggleMsgPanel(uid){ var p=document.getElementById('msg-panel-'+uid); if(p) p.style.display = p.style.display==='none' ? 'table-row' : 'none'; }
</script>
</body>
</html>
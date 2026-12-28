<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_cards');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['generate'])) {
        $type = $_POST['type'];
        $app_id = null;
        if ($type === 'vip') {
            $app_id = $_POST['app_id'] ?: null;
            if (!$app_id) {
                setFlash('error', '请选择应用');
                redirect('cards.php');
            }
        } elseif ($type === 'global_vip') {
            $app_id = null;
        } else {
            $app_id = $_POST['app_id'] ?: null;
        }
        $duration = timeToSeconds($_POST['duration_type'] ?? 'permanent');
        $length = (int)$_POST['length'];
        $card_type = $_POST['card_type'] ?? 'mixed';
        $prefix = $_POST['prefix'] ?? '';
        $count = max(1, (int)$_POST['count']);
        $max_devices = min(999, max(1, (int)($_POST['max_devices'] ?? 1)));
        $cards = [];
        for ($i = 0; $i < $count; $i++) {
            $card = generateCardNumber($length, $card_type, $prefix);
            $db->insert('cards', [
                'card_number' => $card,
                'app_id' => $app_id,
                'type' => $type,
                'duration' => $duration,
                'max_devices' => $max_devices,
                'created_by' => $_SESSION['user_id']
            ]);
            $cards[] = $card;
        }
        $cardList = implode('<br>', array_map('h', $cards));
        setFlash('success', '成功生成 ' . $count . ' 张卡密（每张最多绑定 ' . $max_devices . ' 个设备）：<br><br>' . $cardList);
        redirect('cards.php');
    } elseif (isset($_POST['edit_card'])) {
        $id = (int)$_POST['id'];
        if (isset($_POST['status'])) {
            $newStatus = $_POST['status'];
            $db->update('cards', ['status' => $newStatus], 'id = ?', [$id]);
            // 如果改为unused或banned状态，清除所有设备绑定
            if ($newStatus === 'unused' || $newStatus === 'banned') {
                $db->query("DELETE FROM card_devices WHERE card_id = ?", [$id]);
                $db->update('cards', ['device_id' => null, 'expire_at' => null, 'used_at' => null, 'used_by' => null], 'id = ?', [$id]);
            }
            setFlash('success', '状态已更新，设备绑定已重置');
        }
        if (isset($_POST['delete'])) {
            $db->query("DELETE FROM card_devices WHERE card_id = ?", [$id]);
            $db->query("DELETE FROM cards WHERE id = ?", [$id]);
            setFlash('success', '已删除');
        }
        if (isset($_POST['unbind_all'])) {
            // 解绑全部设备
            $db->query("DELETE FROM card_devices WHERE card_id = ?", [$id]);
            $db->update('cards', ['device_id' => null, 'status' => 'unused', 'expire_at' => null, 'used_at' => null, 'used_by' => null], 'id = ?', [$id]);
            setFlash('success', '已解绑全部设备，卡密重置为未使用');
        }
        redirect('cards.php');
    } elseif (isset($_POST['bulk_action']) && !empty($_POST['ids'])) {
        $ids = array_map('intval', $_POST['ids']);
        $action = $_POST['bulk_action'];
        if ($action === 'delete') {
            $db->query("DELETE FROM card_devices WHERE card_id IN (" . implode(',', $ids) . ")");
            $db->query("DELETE FROM cards WHERE id IN (" . implode(',', $ids) . ")");
            setFlash('success', '已批量删除');
        } elseif ($action === 'ban') {
            $db->query("UPDATE cards SET status='banned' WHERE id IN (" . implode(',', $ids) . ")");
            $db->query("DELETE FROM card_devices WHERE card_id IN (" . implode(',', $ids) . ")");
            $db->query("UPDATE cards SET device_id=NULL, expire_at=NULL, used_at=NULL, used_by=NULL WHERE id IN (" . implode(',', $ids) . ")");
            setFlash('success', '已批量封禁并重置设备绑定');
        } elseif ($action === 'export') {
            $rows = $db->fetchAll("SELECT card_number FROM cards WHERE id IN (" . implode(',', $ids) . ") ORDER BY id");
            $content = '';
            foreach ($rows as $r) {
                $content .= $r['card_number'] . "\n";
            }
            $filename = date('Y-m-d_Hi') . '.txt';
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($content));
            echo $content;
            exit;
        }
        redirect('cards.php');
    }
}

$search = $_GET['search'] ?? '';
$where = "1";
if ($search) $where .= " AND (c.card_number LIKE '%" . addslashes($search) . "%' OR a.name LIKE '%" . addslashes($search) . "%')";
$cards = $db->fetchAll("SELECT c.*, a.name AS app_name, (SELECT COUNT(*) FROM card_devices cd WHERE cd.card_id = c.id) AS device_count FROM cards c LEFT JOIN applications a ON c.app_id = a.id WHERE $where ORDER BY c.created_at DESC LIMIT 200");
$apps = $db->fetchAll("SELECT id, name FROM applications ORDER BY name");
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>卡密管理 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>卡密管理</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= $msg ?></div><?php endif; ?>

    <div class="card">
        <h3>生成卡密</h3>
        <form method="POST">
            <input type="hidden" name="generate" value="1">
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:15px;">
                <div>
                    <label>卡密类型</label>
                    <select name="type" class="form-input" id="cardTypeSelect" onchange="document.getElementById('appSelect').style.display = this.value==='vip'?'block':'none'">
                        <option value="time">时长卡</option>
                        <option value="vip">应用VIP</option>
                        <option value="global_vip">全局VIP</option>
                    </select>
                </div>
                <div id="appSelect">
                    <label>选择应用</label>
                    <select name="app_id" class="form-input">
                        <option value="">全应用通用</option>
                        <?php foreach ($apps as $a): ?><option value="<?= $a['id'] ?>"><?= h($a['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label>时长</label>
                    <select name="duration_type" class="form-input">
                        <option value="permanent">永久</option>
                        <option value="day">1天</option>
                        <option value="week">1周</option>
                        <option value="month">1月</option>
                        <option value="year">1年</option>
                    </select>
                </div>
                <div>
                    <label>卡密长度</label>
                    <input type="number" name="length" class="form-input" value="16" min="4">
                </div>
                <div>
                    <label>字符类型</label>
                    <select name="card_type" class="form-input">
                        <option value="mixed">混合</option>
                        <option value="numbers">纯数字</option>
                        <option value="letters">纯字母</option>
                    </select>
                </div>
                <div>
                    <label>前缀</label>
                    <input type="text" name="prefix" class="form-input" placeholder="可选">
                </div>
                <div>
                    <label>数量</label>
                    <input type="number" name="count" class="form-input" value="1" min="1">
                </div>
                <div>
                    <label>最大绑定设备数（1-999）</label>
                    <input type="number" name="max_devices" class="form-input" value="1" min="1" max="999">
                </div>
            </div>
            <button class="btn btn-primary" style="margin-top:15px;">生成卡密</button>
        </form>
    </div>

    <div class="card">
        <form method="GET" style="margin-bottom:15px;">
            <input type="text" name="search" class="form-input" placeholder="搜索卡密或应用" value="<?= h($search) ?>">
            <button class="btn btn-sm">搜索</button>
        </form>
        <div style="margin-bottom:10px;">
                <select id="bulkActionSelect" class="form-input" style="width:200px; display:inline;">
                    <option value="">批量操作</option>
                    <option value="delete">删除</option>
                    <option value="ban">封禁并重置</option>
                    <option value="export">导出TXT</option>
                </select>
                <button class="btn btn-sm btn-danger" onclick="doBulkAction()">执行</button>
            </div>
            <table>
                <tr><th><input type="checkbox" id="selectAll"></th><th>卡密</th><th>应用</th><th>类型</th><th>状态</th><th>已绑设备</th><th>最大设备</th><th>操作</th></tr>
                <?php foreach ($cards as $c): ?>
                <tr>
                    <td><input type="checkbox" name="ids[]" value="<?= $c['id'] ?>" class="card-check"></td>
                    <td style="font-family:monospace;"><?= h($c['card_number']) ?></td>
                    <td><?= h($c['app_name'] ?? '全局') ?></td>
                    <td><?= $c['type'] ?></td>
                    <td><?= $c['status'] ?></td>
                    <td><?= $c['device_count'] ?? 0 ?></td>
                    <td><?= $c['max_devices'] ?? 1 ?></td>
                    <td style="white-space:nowrap;">
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="edit_card" value="1">
                            <input type="hidden" name="id" value="<?= $c['id'] ?>">
                            <select name="status" onchange="this.form.submit()">
                                <option value="unused" <?= $c['status']=='unused'?'selected':'' ?>>未使用</option>
                                <option value="used" <?= $c['status']=='used'?'selected':'' ?>>已使用</option>
                                <option value="banned" <?= $c['status']=='banned'?'selected':'' ?>>已封禁</option>
                                <option value="expired" <?= $c['status']=='expired'?'selected':'' ?>>已过期</option>
                            </select>
                        </form>
                        <?php if ($c['status'] == 'used'): ?>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('确定解绑全部设备并重置卡密？')">
                            <input type="hidden" name="edit_card" value="1">
                            <input type="hidden" name="id" value="<?= $c['id'] ?>">
                            <input type="hidden" name="unbind_all" value="1">
                            <button class="btn btn-sm" style="background:#f59e0b;color:#fff;">解绑全部</button>
                        </form>
                        <?php endif; ?>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('删除？')">
                            <input type="hidden" name="edit_card" value="1">
                            <input type="hidden" name="id" value="<?= $c['id'] ?>">
                            <input type="hidden" name="delete" value="1">
                            <button class="btn btn-sm btn-danger">删除</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
    </div>
</div>
<script>
document.getElementById('selectAll').addEventListener('change',function(){
    document.querySelectorAll('.card-check').forEach(c=>c.checked=this.checked);
});
function doBulkAction(){
    var action = document.getElementById('bulkActionSelect').value;
    if (!action) { alert('请选择操作'); return; }
    var checked = document.querySelectorAll('.card-check:checked');
    if (checked.length === 0) { alert('请选择卡密'); return; }
    if (action === 'delete' || action === 'ban') {
        if (!confirm('确定执行？')) return;
    }
    var form = document.createElement('form');
    form.method = 'POST';
    var a = document.createElement('input');
    a.type = 'hidden'; a.name = 'bulk_action'; a.value = action;
    form.appendChild(a);
    checked.forEach(function(cb){
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = 'ids[]'; i.value = cb.value;
        form.appendChild(i);
    });
    document.body.appendChild(form);
    form.submit();
}
</script>
</body>
</html>
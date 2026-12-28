<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_roulette');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

// 处理添加奖项 / 删除奖项 / 保存设置
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_prize'])) {
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? 'empty';
        if ($name === '') {
            setFlash('error', '奖项名称不能为空');
        } else {
            $vipAppId = ($type === 'vip' && !empty($_POST['vip_app_id'])) ? (int)$_POST['vip_app_id'] : null;
            $vipDuration = null;
            if ($type === 'vip') {
                $vipDuration = ($_POST['duration_type'] === 'permanent') ? 0 : timeToSeconds($_POST['duration_type'] ?? 'day');
            }
            $pcoinAmount = ($type === 'pcoin') ? (int)$_POST['pcoin_amount'] : null;
            $probability = (int)$_POST['probability'];
            $db->insert('roulette_prizes', [
                'name' => $name, 'type' => $type, 'vip_app_id' => $vipAppId,
                'vip_duration' => $vipDuration, 'pcoin_amount' => $pcoinAmount, 'probability' => $probability
            ]);
            setFlash('success', '奖项已添加');
        }
        redirect('roulette.php');
    }
    if (isset($_POST['delete_prize'])) {
        $db->query("DELETE FROM roulette_prizes WHERE id = ?", [(int)$_POST['id']]);
        setFlash('success', '奖项已删除');
        redirect('roulette.php');
    }
    if (isset($_POST['save_settings'])) {
        $dailyLimit = max(1, (int)$_POST['daily_limit']);
        $db->query("INSERT INTO roulette_settings (`key`, `value`) VALUES ('daily_limit', ?) ON DUPLICATE KEY UPDATE `value` = ?", [$dailyLimit, $dailyLimit]);
        setFlash('success', '设置已保存');
        redirect('roulette.php');
    }
}

$prizes = $db->fetchAll("SELECT * FROM roulette_prizes ORDER BY id ASC");
$apps = $db->fetchAll("SELECT id, name FROM applications ORDER BY name");
$settings = $db->fetchAll("SELECT * FROM roulette_settings");
$dailyLimit = 1;
foreach ($settings as $s) { if ($s['key'] == 'daily_limit') $dailyLimit = (int)$s['value']; }
$totalProb = array_sum(array_column($prizes, 'probability'));
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>轮盘管理 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>🎰 轮盘管理</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <div class="card">
        <h3>抽奖设置</h3>
        <form method="POST">
            <input type="hidden" name="save_settings" value="1">
            <label>每人每日可抽奖次数</label>
            <input type="number" name="daily_limit" class="form-input" value="<?= $dailyLimit ?>" min="1">
            <button class="btn btn-primary" style="margin-top:10px;">保存</button>
        </form>
    </div>

    <div class="card">
        <h3>添加奖项</h3>
        <form method="POST">
            <input type="hidden" name="add_prize" value="1">
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:15px;">
                <div><label>奖项名称</label><input type="text" name="name" class="form-input" required></div>
                <div><label>概率 (%)</label><input type="number" name="probability" class="form-input" required min="1" max="100" value="10"></div>
            </div>
            <div><label>类型</label><select name="type" id="prizeType" onchange="toggleType()" class="form-input">
                <option value="empty">空奖</option><option value="vip">VIP</option><option value="invite">邀请码</option><option value="pcoin">P币</option>
            </select></div>
            <div id="vipConfig" style="display:none; margin-top:10px;">
                <label>VIP应用（留空为全局）</label><select name="vip_app_id" class="form-input"><option value="">全局VIP</option><?php foreach ($apps as $a): ?><option value="<?= $a['id'] ?>"><?= h($a['name']) ?></option><?php endforeach; ?></select>
                <label>时长</label><select name="duration_type" class="form-input"><option value="day">1天</option><option value="week">1周</option><option value="month">1月</option><option value="year">1年</option><option value="permanent">永久</option></select>
            </div>
            <div id="pcoinConfig" style="display:none; margin-top:10px;"><label>P币数量</label><input type="number" name="pcoin_amount" class="form-input" value="10"></div>
            <button class="btn btn-primary" style="margin-top:10px;">添加奖项</button>
        </form>
    </div>

    <div class="card">
        <h3>奖项列表 (总概率: <?= $totalProb ?>%)</h3>
        <table>
            <tr><th>名称</th><th>类型</th><th>配置</th><th>概率</th><th>操作</th></tr>
            <?php foreach ($prizes as $p): ?>
            <tr>
                <td><?= h($p['name']) ?></td><td><?= $p['type'] ?></td>
                <td><?php if ($p['type']=='vip') echo ($p['vip_app_id']?h($apps[array_search($p['vip_app_id'], array_column($apps,'id'))]['name']??'未知'):'全局') . ' ' . ($p['vip_duration']>0?timeToSeconds(array_search($p['vip_duration'],[86400=>'day',604800=>'week',2592000=>'month',31536000=>'year'])):'永久'); elseif($p['type']=='pcoin') echo $p['pcoin_amount'].'P币'; elseif($p['type']=='invite') echo '邀请码'; else echo '无'; ?></td>
                <td><?= $p['probability'] ?>%</td>
                <td><form method="POST" style="display:inline" onsubmit="return confirm('删除？')"><input type="hidden" name="delete_prize" value="1"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-sm btn-danger">删除</button></form></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
<script>
function toggleType(){ var t=document.getElementById('prizeType').value; document.getElementById('vipConfig').style.display=t==='vip'?'block':'none'; document.getElementById('pcoinConfig').style.display=t==='pcoin'?'block':'none'; }
</script>
</body>
</html>
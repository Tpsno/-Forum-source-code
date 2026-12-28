<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
$auth = new Auth();
$auth->requirePermission('manage_shop');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

$tab = $_GET['tab'] ?? 'category';

// ========== 处理 POST ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 分类
    if (isset($_POST['save_category'])) {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            setFlash('error', '分类名称不能为空');
        } else {
            $data = [
                'name' => $name,
                'description' => $_POST['description'] ?? '',
                'sort_order' => (int)($_POST['sort_order'] ?? 0)
            ];
            if (!empty($_POST['category_id'])) {
                $db->update('shop_categories', $data, 'id=?', [(int)$_POST['category_id']]);
            } else {
                $db->insert('shop_categories', $data);
            }
            setFlash('success', '分类已保存');
        }
        redirect('shop.php?tab=category');
    }
    if (isset($_POST['delete_category'])) {
        $cid = (int)$_POST['category_id'];
        $pids = $db->fetchAll("SELECT id FROM shop_products WHERE category_id=?", [$cid]);
        foreach ($pids as $p) {
            $db->query("DELETE FROM shop_product_cards WHERE product_id=?", [$p['id']]);
        }
        $db->query("DELETE FROM shop_products WHERE category_id=?", [$cid]);
        $db->query("DELETE FROM shop_categories WHERE id=?", [$cid]);
        setFlash('success', '分类及其商品已删除');
        redirect('shop.php?tab=category');
    }

    // 商品
    if (isset($_POST['save_product'])) {
        $type = ($_POST['type'] ?? 'app') === 'virtual' ? 'virtual' : 'app';
        $data = [
            'category_id' => (int)($_POST['category_id'] ?? 0),
            'name' => trim($_POST['name'] ?? ''),
            'description' => $_POST['description'] ?? '',
            'type' => $type,
            'price' => (float)($_POST['price'] ?? 0),
            'days' => (int)($_POST['days'] ?? 0),
            'allow_direct' => isset($_POST['allow_direct']) ? 1 : 0,
            'allow_card' => isset($_POST['allow_card']) ? 1 : 0,
            'card_kind' => ($_POST['card_kind'] ?? 'vip') === 'global_vip' ? 'global_vip' : 'vip',
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'status' => (($_POST['status'] ?? 'on') === 'off') ? 'off' : 'on'
        ];
        if ($type === 'app') {
            $data['app_id'] = (int)($_POST['app_id'] ?? 0);
            if ($data['app_id'] <= 0) {
                setFlash('error', '请选择关联应用');
                redirect('shop.php?tab=product');
            }
        } else {
            $data['app_id'] = null;
            $data['allow_direct'] = 0; $data['allow_card'] = 0;
        }
        if ($data['category_id'] <= 0) {
            setFlash('error', '请选择分类');
            redirect('shop.php?tab=product');
        }
        if ($data['name'] === '') {
            setFlash('error', '商品名称不能为空');
            redirect('shop.php?tab=product');
        }
        if (!empty($_POST['product_id'])) {
            $db->update('shop_products', $data, 'id=?', [(int)$_POST['product_id']]);
        } else {
            $db->insert('shop_products', $data);
        }
        setFlash('success', '商品已保存');
        redirect('shop.php?tab=product');
    }
    if (isset($_POST['delete_product'])) {
        $pid = (int)$_POST['product_id'];
        $db->query("DELETE FROM shop_product_cards WHERE product_id=?", [$pid]);
        $db->query("DELETE FROM shop_products WHERE id=?", [$pid]);
        setFlash('success', '商品已删除');
        redirect('shop.php?tab=product');
    }

    // 虚拟商品卡密库存
    if (isset($_POST['import_cards'])) {
        $pid = (int)($_POST['product_id'] ?? 0);
        $product = $db->fetch("SELECT * FROM shop_products WHERE id=? AND type='virtual'", [$pid]);
        if (!$product) {
            setFlash('error', '仅虚拟商品支持卡密库存');
        } else {
            $text = $_POST['cards_text'] ?? '';
            // 支持 .txt 文件上传
            if (!empty($_FILES['cards_file']['tmp_name']) && is_uploaded_file($_FILES['cards_file']['tmp_name'])) {
                $text .= "\n" . file_get_contents($_FILES['cards_file']['tmp_name']);
            }
            $lines = preg_split('/\r\n|\r|\n/', $text);
            $count = 0;
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') continue;
                $num = $line; $pwd = '';
                foreach (['----', '|', "\t", '：', ':'] as $sep) {
                    if (strpos($line, $sep) !== false) {
                        $parts = explode($sep, $line, 2);
                        $num = trim($parts[0]);
                        $pwd = trim($parts[1] ?? '');
                        break;
                    }
                }
                if ($num === '') continue;
                $db->insert('shop_product_cards', ['product_id' => $pid, 'card_number' => $num, 'card_password' => $pwd !== '' ? $pwd : null]);
                $count++;
            }
            setFlash('success', "成功导入 {$count} 张卡密");
        }
        redirect('shop.php?tab=cards&product_id=' . $pid);
    }
    if (isset($_POST['delete_card'])) {
        $cid = (int)$_POST['card_id'];
        $row = $db->fetch("SELECT product_id FROM shop_product_cards WHERE id=?", [$cid]);
        $db->query("DELETE FROM shop_product_cards WHERE id=?", [$cid]);
        setFlash('success', '卡密已删除');
        redirect('shop.php?tab=cards&product_id=' . ($row['product_id'] ?? 0));
    }
}

// ========== 读取数据 ==========
$categories = $db->fetchAll("SELECT * FROM shop_categories ORDER BY sort_order, id");
$apps = $db->fetchAll("SELECT id, name FROM applications ORDER BY name");

$editing = null;
if ($tab === 'category' && isset($_GET['edit'])) {
    $editing = $db->fetch("SELECT * FROM shop_categories WHERE id=?", [(int)$_GET['edit']]);
}
if ($tab === 'product' && isset($_GET['edit'])) {
    $editing = $db->fetch("SELECT * FROM shop_products WHERE id=?", [(int)$_GET['edit']]);
}

$products = $db->fetchAll("SELECT p.*, c.name AS cat_name, a.name AS app_name FROM shop_products p LEFT JOIN shop_categories c ON p.category_id=c.id LEFT JOIN applications a ON p.app_id=a.id ORDER BY p.category_id, p.sort_order, p.id");

$stockProduct = null;
$stocks = [];
if ($tab === 'cards') {
    $stockProduct = $db->fetch("SELECT * FROM shop_products WHERE id=? AND type='virtual'", [(int)($_GET['product_id'] ?? 0)]);
    if ($stockProduct) {
        $stocks = $db->fetchAll("SELECT * FROM shop_product_cards WHERE product_id=? ORDER BY id DESC LIMIT 500", [$stockProduct['id']]);
    }
}

$orders = [];
$deliveries = [];
if ($tab === 'orders') {
    $orders = $db->fetchAll("SELECT o.*, u.username FROM orders o LEFT JOIN users u ON o.user_id=u.id ORDER BY o.id DESC LIMIT 200");
    $drows = $db->fetchAll("SELECT * FROM order_deliveries ORDER BY id");
    foreach ($drows as $d) $deliveries[$d['order_id']][] = $d['content'];
}

$payKindLabels = ['direct' => '直接充值', 'card' => '购买卡密', 'virtual' => '虚拟商品'];
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>商品管理 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>商品管理</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= $msg ?></div><?php endif; ?>

    <div style="margin-bottom:15px;">
        <a href="shop.php?tab=category" class="btn btn-sm <?= $tab==='category'?'btn-primary':'' ?>">分类管理</a>
        <a href="shop.php?tab=product" class="btn btn-sm <?= $tab==='product'?'btn-primary':'' ?>">商品管理</a>
        <a href="shop.php?tab=orders" class="btn btn-sm <?= $tab==='orders'?'btn-primary':'' ?>">订单记录</a>
    </div>

    <?php if ($tab === 'category'): ?>
        <div class="card">
            <h3><?= $editing ? '编辑分类' : '新增分类' ?></h3>
            <form method="POST">
                <input type="hidden" name="save_category" value="1">
                <?php if ($editing): ?><input type="hidden" name="category_id" value="<?= $editing['id'] ?>"><?php endif; ?>
                <input type="text" name="name" class="form-input" placeholder="分类名称" value="<?= h($editing['name'] ?? '') ?>" required>
                <input type="text" name="description" class="form-input" placeholder="描述" value="<?= h($editing['description'] ?? '') ?>">
                <input type="number" name="sort_order" class="form-input" placeholder="排序" value="<?= (int)($editing['sort_order'] ?? 0) ?>">
                <button class="btn btn-primary"><?= $editing ? '保存修改' : '新增' ?></button>
                <?php if ($editing): ?><a class="btn btn-sm" href="shop.php?tab=category">取消</a><?php endif; ?>
            </form>
        </div>

        <h3>分类列表 (<?= count($categories) ?>)</h3>
        <?php foreach ($categories as $c): ?>
        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <div><strong><?= h($c['name']) ?></strong> <small><?= h($c['description'] ?? '') ?></small></div>
                <div>
                    <a class="btn btn-sm" href="shop.php?tab=category&edit=<?= $c['id'] ?>">编辑</a>
                    <form method="POST" style="display:inline" onsubmit="return confirm('删除分类会同时删除其下所有商品和卡密，确定？')">
                        <input type="hidden" name="delete_category" value="1">
                        <input type="hidden" name="category_id" value="<?= $c['id'] ?>">
                        <button class="btn btn-sm btn-danger">删除</button>
                    </form>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

    <?php elseif ($tab === 'product'): ?>
        <div class="card">
            <h3><?= $editing ? '编辑商品' : '新增商品' ?></h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="save_product" value="1">
                <?php if ($editing): ?><input type="hidden" name="product_id" value="<?= $editing['id'] ?>"><?php endif; ?>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:15px;">
                    <div><label>分类</label>
                        <select name="category_id" class="form-input">
                            <?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>" <?= ($editing['category_id'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div><label>商品名称</label><input type="text" name="name" class="form-input" value="<?= h($editing['name'] ?? '') ?>" required></div>
                    <div><label>商品类型</label>
                        <select name="type" class="form-input" id="typeSelect" onchange="toggleType()">
                            <option value="app" <?= ($editing['type'] ?? 'app') !== 'virtual' ? 'selected' : '' ?>>应用充值</option>
                            <option value="virtual" <?= ($editing['type'] ?? '') === 'virtual' ? 'selected' : '' ?>>虚拟商品（卡密）</option>
                        </select>
                    </div>
                    <div><label>价格（元）</label><input type="number" name="price" class="form-input" step="0.01" min="0" value="<?= h($editing['price'] ?? '0.00') ?>" required></div>
                    <div class="app-only"><label>关联应用</label>
                        <select name="app_id" class="form-input">
                            <?php foreach ($apps as $a): ?><option value="<?= $a['id'] ?>" <?= ($editing['app_id'] ?? '') == $a['id'] ? 'selected' : '' ?>><?= h($a['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="app-only"><label>充值天数（0=永久）</label><input type="number" name="days" class="form-input" min="0" value="<?= (int)($editing['days'] ?? 0) ?>"></div>
                    <div class="app-only"><label>卡密类型（购买卡密时生成）</label>
                        <select name="card_kind" class="form-input">
                            <option value="vip" <?= ($editing['card_kind'] ?? 'vip') !== 'global_vip' ? 'selected' : '' ?>>应用VIP卡</option>
                            <option value="global_vip" <?= ($editing['card_kind'] ?? '') === 'global_vip' ? 'selected' : '' ?>>全局VIP卡</option>
                        </select>
                    </div>
                    <div class="app-only" style="display:flex; gap:20px; align-items:center;">
                        <label><input type="checkbox" name="allow_direct" value="1" <?= !empty($editing['allow_direct']) ? 'checked' : '' ?>> 允许直接充值到账</label>
                        <label><input type="checkbox" name="allow_card" value="1" <?= !empty($editing['allow_card']) ? 'checked' : '' ?>> 允许购买卡密</label>
                    </div>
                    <div><label>状态</label>
                        <select name="status" class="form-input">
                            <option value="on" <?= ($editing['status'] ?? 'on') !== 'off' ? 'selected' : '' ?>>上架</option>
                            <option value="off" <?= ($editing['status'] ?? '') === 'off' ? 'selected' : '' ?>>下架</option>
                        </select>
                    </div>
                    <div><label>排序</label><input type="number" name="sort_order" class="form-input" value="<?= (int)($editing['sort_order'] ?? 0) ?>"></div>
                </div>
                <div style="margin-top:10px;"><label>描述</label><textarea name="description" class="form-input" rows="2"><?= h($editing['description'] ?? '') ?></textarea></div>
                <button class="btn btn-primary" style="margin-top:10px;"><?= $editing ? '保存修改' : '新增商品' ?></button>
                <?php if ($editing): ?><a class="btn btn-sm" href="shop.php?tab=product">取消</a><?php endif; ?>
            </form>
        </div>

        <h3>商品列表 (<?= count($products) ?>)</h3>
        <?php foreach ($products as $p): ?>
        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <strong><?= h($p['name']) ?></strong>
                    <span class="badge <?= $p['status']==='on'?'bg-green':'bg-red' ?>"><?= $p['status']==='on'?'上架':'下架' ?></span>
                    <span class="badge bg-blue"><?= $p['type']==='app'?'应用充值':'虚拟商品' ?></span>
                    <div style="color:var(--text-secondary); font-size:0.9em;">
                        分类：<?= h($p['cat_name'] ?? '—') ?> ｜ 价格：<?= $p['price'] ?> 元
                        <?php if ($p['type']==='app'): ?>
                            ｜ 应用：<?= h($p['app_name'] ?? '—') ?> ｜ 天数：<?= $p['days'] > 0 ? $p['days'].'天' : '永久' ?>
                            ｜ 直接充值：<?= $p['allow_direct']?'是':'否' ?> ｜ 购卡：<?= $p['allow_card']?'是':'否' ?>
                        <?php endif; ?>
                        <div><?= h($p['description'] ?? '') ?></div>
                    </div>
                </div>
                <div style="white-space:nowrap;">
                    <a class="btn btn-sm" href="shop.php?tab=product&edit=<?= $p['id'] ?>">编辑</a>
                    <?php if ($p['type']==='virtual'): ?><a class="btn btn-sm" href="shop.php?tab=cards&product_id=<?= $p['id'] ?>">卡密库存</a><?php endif; ?>
                    <form method="POST" style="display:inline" onsubmit="return confirm('删除商品会同时删除其卡密库存，确定？')">
                        <input type="hidden" name="delete_product" value="1">
                        <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                        <button class="btn btn-sm btn-danger">删除</button>
                    </form>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

    <?php elseif ($tab === 'cards'): ?>
        <?php if (!$stockProduct): ?>
            <div class="card"><p>请从「商品管理」中选择一个虚拟商品进入卡密库存。</p></div>
        <?php else: ?>
            <div class="card">
                <h3>导入卡密 — <?= h($stockProduct['name']) ?></h3>
                <p style="color:var(--text-secondary); font-size:0.9em;">每行一张，支持「卡号----密码」的格式（分隔符可用 <code>----</code>、<code>|</code>、制表符或中文冒号）。</p>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="import_cards" value="1">
                    <input type="hidden" name="product_id" value="<?= $stockProduct['id'] ?>">
                    <textarea name="cards_text" class="form-input" rows="8" placeholder="卡号----密码&#10;卡号2----密码2"></textarea>
                    <div style="margin-top:8px;"><label>或上传 .txt 文件</label><input type="file" name="cards_file" accept=".txt"></div>
                    <button class="btn btn-primary" style="margin-top:10px;">导入</button>
                </form>
            </div>

            <h3>库存列表（<?= count($stocks) ?>，最多显示 500 条）</h3>
            <table>
                <tr><th>卡号</th><th>密码</th><th>状态</th><th>订单</th><th>创建时间</th><th>操作</th></tr>
                <?php foreach ($stocks as $s): ?>
                <tr>
                    <td style="font-family:monospace;"><?= h($s['card_number']) ?></td>
                    <td style="font-family:monospace;"><?= h($s['card_password'] ?? '') ?></td>
                    <td><?= $s['status']==='unused'?'<span style="color:var(--success)">未售</span>':'<span style="color:var(--danger)">已售</span>' ?></td>
                    <td><?= $s['order_id'] ?: '-' ?></td>
                    <td><?= $s['created_at'] ?></td>
                    <td>
                        <form method="POST" style="display:inline" onsubmit="return confirm('删除该卡密？')">
                            <input type="hidden" name="delete_card" value="1">
                            <input type="hidden" name="card_id" value="<?= $s['id'] ?>">
                            <button class="btn btn-sm btn-danger">删除</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

    <?php elseif ($tab === 'orders'): ?>
        <h3>订单记录（<?= count($orders) ?>）</h3>
        <table>
            <tr><th>订单号</th><th>用户</th><th>商品</th><th>类型</th><th>金额</th><th>状态</th><th>交付内容</th><th>时间</th></tr>
            <?php foreach ($orders as $o): ?>
            <tr>
                <td style="font-family:monospace;"><?= h($o['order_no']) ?></td>
                <td><?= h($o['username'] ?? '') ?></td>
                <td><?= h($o['product_name']) ?></td>
                <td><?= $payKindLabels[$o['pay_kind']] ?? $o['pay_kind'] ?></td>
                <td><?= $o['amount'] ?></td>
                <td><?= $o['status']==='paid'?'<span style="color:var(--success)">已支付</span>':($o['status']==='pending'?'<span style="color:#f59e0b">待支付</span>':'<span style="color:var(--danger)">失败</span>') ?></td>
                <td style="font-family:monospace; max-width:260px; word-break:break-all;">
                    <?php foreach ($deliveries[$o['id']] ?? [] as $c): ?><div><?= h($c) ?></div><?php endforeach; ?>
                </td>
                <td><?= $o['created_at'] ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>
<script>
function toggleType() {
    var v = document.getElementById('typeSelect').value === 'virtual';
    document.querySelectorAll('.app-only').forEach(function(el){ el.style.display = v ? 'none' : ''; });
}
toggleType();
</script>
</body>
</html>
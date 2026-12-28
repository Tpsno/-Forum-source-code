<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
require_once '../sys/crypto.php';
$auth = new Auth();
$auth->requirePermission('manage_apps');
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

$modes = tpsno_crypto_modes();

/**
 * 读取字符串参数，避免数组注入
 */
function apps_post_str($key, $default = '') {
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : $default;
}

/**
 * 检查 applications 表是否已有加密字段
 */
function apps_crypto_columns($db) {
    $cols = $db->fetchAll("SHOW COLUMNS FROM `applications`");
    return array_map(function ($row) { return $row['Field']; }, $cols);
}

$colNames  = apps_crypto_columns($db);
$hasCrypto = in_array('enc_mode', $colNames) && in_array('require_enc', $colNames);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = is_string($_POST['action']) ? $_POST['action'] : '';

    // -------- 一键安装 / 升级数据库 --------
    if ($action === 'upgrade_db') {
        if (!$auth->isOwner()) {
            setFlash('error', '只有站长可以执行数据库升级');
        } else {
            try {
                if (!in_array('enc_mode', $colNames)) {
                    $db->query("ALTER TABLE `applications` ADD COLUMN `enc_mode` VARCHAR(32) NOT NULL DEFAULT 'aes-256-gcm' COMMENT '通讯加密方式'");
                }
                if (!in_array('require_enc', $colNames)) {
                    $db->query("ALTER TABLE `applications` ADD COLUMN `require_enc` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否强制加密通讯'");
                }
                setFlash('success', '数据库升级完成：applications 表已启用通讯加密配置');
            } catch (Exception $e) {
                setFlash('error', '数据库升级失败：' . $e->getMessage());
            }
        }
        redirect('apps.php');
    }

    // -------- 创建应用 --------
    if ($action === 'create') {
        $name = apps_post_str('name');
        $mode = apps_post_str('enc_mode', 'aes-256-gcm');
        if (!isset($modes[$mode])) {
            $mode = 'aes-256-gcm';
        }
        if ($name === '') {
            setFlash('error', '应用名称不能为空');
        } else {
            $data = [
                'name'         => $name,
                'app_id'       => bin2hex(random_bytes(8)),
                'app_secret'   => bin2hex(random_bytes(32)),
                'description'  => apps_post_str('description'),
                'free_mode'    => isset($_POST['free_mode']) ? 1 : 0,
                'announcement' => apps_post_str('announcement'),
                'version'      => apps_post_str('version', '1.0.0'),
                'force_update' => isset($_POST['force_update']) ? 1 : 0,
                'created_by'   => $_SESSION['user_id'],
            ];
            if ($hasCrypto) {
                $data['enc_mode']    = $mode;
                $data['require_enc'] = isset($_POST['require_enc']) ? 1 : 0;
            }
            $db->insert('applications', $data);
            setFlash('success', '应用创建成功！App ID: ' . $data['app_id']
                . ($hasCrypto ? '，加密方式：' . $modes[$mode]['label'] : '（加密字段未就绪，请先点击上方数据库升级）'));
        }
        redirect('apps.php');
    }

    // -------- 更新应用 --------
    if ($action === 'update' && isset($_POST['app_id'])) {
        $appId = (int)$_POST['app_id'];
        $mode = apps_post_str('enc_mode', 'aes-256-gcm');
        if (!isset($modes[$mode])) {
            $mode = 'aes-256-gcm';
        }
        $data = [
            'name'         => apps_post_str('name'),
            'description'  => apps_post_str('description'),
            'version'      => apps_post_str('version', '1.0.0'),
            'announcement' => apps_post_str('announcement'),
            'free_mode'    => isset($_POST['free_mode']) ? 1 : 0,
            'force_update' => isset($_POST['force_update']) ? 1 : 0,
        ];
        if ($hasCrypto) {
            $data['enc_mode']    = $mode;
            $data['require_enc'] = isset($_POST['require_enc']) ? 1 : 0;
        }
        $db->update('applications', $data, 'id = ?', [$appId]);
        setFlash('success', '应用已更新' . ($hasCrypto ? '（若修改了加密方式或强制加密开关，请重新下载 C++ 示例）' : ''));
        redirect('apps.php');
    }

    // -------- 轮换密钥 --------
    if ($action === 'rotate' && isset($_POST['app_id'])) {
        $appId = (int)$_POST['app_id'];
        $newSecret = bin2hex(random_bytes(32));
        $db->update('applications', ['app_secret' => $newSecret], 'id = ?', [$appId]);
        setFlash('success', '密钥已轮换，请重新下载 C++ 示例并替换到客户端。新 Secret: ' . $newSecret);
        redirect('apps.php');
    }

    // -------- 删除应用 --------
    if ($action === 'delete' && isset($_POST['app_id'])) {
        $appId = (int)$_POST['app_id'];
        $db->query("DELETE FROM applications WHERE id = ?", [$appId]);
        setFlash('success', '应用已删除');
        redirect('apps.php');
    }
}

$apps = $db->fetchAll("SELECT * FROM applications ORDER BY created_at DESC");

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$siteBase = defined('SITE_URL') && SITE_URL
    ? rtrim(SITE_URL, '/')
    : $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
?>
<!DOCTYPE html>
<html lang="zh">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>应用管理 - Tpsno</title><link rel="stylesheet" href="../static/style.css"></head>
<body>
<div class="navbar"><h2>应用管理</h2><a href="index.php">← 返回</a></div>
<div class="container">
    <?php if ($msg): ?><div class="flash-msg flash-<?= $msgType ?>"><?= h($msg) ?></div><?php endif; ?>

    <div class="card">
        <h3>通讯加密 · 数据库状态</h3>
        <?php if ($hasCrypto): ?>
            <p class="text-muted">加密字段已就绪：<code>applications.enc_mode</code>、<code>applications.require_enc</code>，协议版本 v2。</p>
        <?php else: ?>
            <p class="text-muted">检测到数据库还缺少通讯加密字段，创建应用前请先执行一键升级（不会改动已有数据）。</p>
            <?php if ($auth->isOwner()): ?>
                <form method="POST" style="margin-top:10px;">
                    <input type="hidden" name="action" value="upgrade_db">
                    <button class="btn btn-primary" type="submit">一键安装 / 升级数据库</button>
                </form>
            <?php else: ?>
                <p class="text-muted">请让站长在后台执行此升级。</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3>创建新应用</h3>
        <form method="POST">
            <input type="hidden" name="action" value="create">
            <input class="form-input" name="name" placeholder="应用名称" required>
            <textarea class="form-input" name="description" placeholder="描述"></textarea>
            <input class="form-input" name="version" placeholder="版本号" value="1.0.0">
            <textarea class="form-input" name="announcement" placeholder="公告"></textarea>

            <div class="form-group" style="margin-top:12px;">
                <label>通讯加密方式</label>
                <select class="form-input" name="enc_mode">
                    <?php foreach ($modes as $key => $meta): ?>
                        <?php $supported = tpsno_crypto_supported($key); ?>
                        <option value="<?= h($key) ?>" <?= $key === 'aes-256-gcm' ? 'selected' : '' ?> <?= $supported ? '' : 'disabled' ?>>
                            <?= h($meta['label']) ?><?= $supported ? '' : '（服务器不支持）' ?> · 强度<?= h($meta['strength']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted">推荐 AES-256-GCM：密文与完整性校验一体，抓包也无法还原明文；RC4 仅用于旧客户端兼容。</small>
            </div>

            <label><input type="checkbox" name="require_enc" value="1" checked> 强制加密通讯（明文请求将被拒绝）</label>
            <label><input type="checkbox" name="free_mode" value="1"> 免费模式</label>
            <label><input type="checkbox" name="force_update" value="1"> 强制更新</label>
            <button class="btn btn-primary" type="submit" style="margin-top:10px;">创建</button>
            <p class="text-muted" style="margin-top:10px;">创建后可在应用列表一键下载与该加密方式匹配的 C++ 对接示例。</p>
        </form>
    </div>

    <h3>应用列表 (<?= count($apps) ?>)</h3>
    <?php foreach ($apps as $app): ?>
    <?php
        $modeKey  = $app['enc_mode'] ?? '';
        if (!isset($modes[$modeKey])) {
            $modeKey = 'aes-256-gcm';
        }
        $modeMeta = $modes[$modeKey];
        $requireEnc = !empty($app['require_enc']);
    ?>
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:14px; flex-wrap:wrap;">
            <div style="min-width:0; flex:1;">
                <strong><?= h($app['name']) ?></strong>
                <?= $app['free_mode'] ? '<span class="badge bg-green">免费</span>' : '' ?>
                <?= $app['force_update'] ? '<span class="badge bg-red">强制更新</span>' : '' ?>
                <?php if ($hasCrypto): ?>
                    <span class="badge bg-blue"><?= h($modeMeta['strength']) ?>强度</span>
                    <?= $requireEnc ? '<span class="badge bg-green">强制加密</span>' : '<span class="badge">允许明文兼容</span>' ?>
                <?php else: ?>
                    <span class="badge bg-red">加密字段未升级</span>
                <?php endif; ?>
                <div style="margin-top:6px;">App ID: <code><?= h($app['app_id']) ?></code> Secret: <code><?= h($app['app_secret']) ?></code></div>
                <div class="text-muted" style="font-size:0.9em;">
                    版本: <?= h($app['version']) ?> · 加密: <?= $hasCrypto ? h($modeMeta['label']) : '未启用' ?>
                </div>
                <div class="text-muted" style="font-size:0.9em;">公告: <?= h($app['announcement'] ?? '') ?></div>
            </div>
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                <a class="btn btn-sm btn-primary" href="download_client.php?id=<?= (int)$app['id'] ?>">下载 C++ 示例</a>
                <button onclick="toggleEdit(<?= (int)$app['id'] ?>)" class="btn btn-sm">编辑</button>
                <form method="POST" style="display:inline" onsubmit="return confirm('轮换后旧客户端会立即失效，确定继续？')">
                    <input type="hidden" name="action" value="rotate">
                    <input type="hidden" name="app_id" value="<?= (int)$app['id'] ?>">
                    <button class="btn btn-sm btn-warning">轮换密钥</button>
                </form>
                <form method="POST" style="display:inline" onsubmit="return confirm('确定删除应用？')">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="app_id" value="<?= (int)$app['id'] ?>">
                    <button class="btn btn-sm btn-danger">删除</button>
                </form>
            </div>
        </div>

        <details style="margin-top:10px;">
            <summary style="cursor:pointer; color:var(--brand); font-weight:500;">对接信息 / 接口地址</summary>
            <div style="margin-top:8px; font-size:0.9em; line-height:1.9; word-break:break-all;">
                <div>验证 / 心跳接口：<code><?= h($siteBase) ?>/api/validate.php</code>（加密 JSON）</div>
                <div>账号登录接口：<code><?= h($siteBase) ?>/api/login.php</code>（加密 JSON，兼容 HTTPS 表单）</div>
                <div>卡密激活接口：<code><?= h($siteBase) ?>/api/activate.php</code>（Bearer api_token）</div>
                <div>加密方式：<code><?= h($modeKey) ?></code> · 协议：<code>v2</code>（HKDF-SHA256 派生密钥 + HMAC 信封 + nonce 防重放）</div>
                <div>请求字段：<code>app_id, enc, ts, nonce, iv, data, tag, sig</code>；响应结构相同。</div>
            </div>
        </details>

        <div id="edit-<?= (int)$app['id'] ?>" style="display:none; margin-top:10px;">
            <form method="POST">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="app_id" value="<?= (int)$app['id'] ?>">
                <input class="form-input" name="name" value="<?= h($app['name']) ?>" required>
                <textarea class="form-input" name="description"><?= h($app['description'] ?? '') ?></textarea>
                <input class="form-input" name="version" value="<?= h($app['version']) ?>">
                <textarea class="form-input" name="announcement"><?= h($app['announcement'] ?? '') ?></textarea>
                <?php if ($hasCrypto): ?>
                <div class="form-group" style="margin-top:10px;">
                    <label>通讯加密方式</label>
                    <select class="form-input" name="enc_mode">
                        <?php foreach ($modes as $key => $meta): ?>
                            <option value="<?= h($key) ?>" <?= $modeKey === $key ? 'selected' : '' ?>>
                                <?= h($meta['label']) ?> · 强度<?= h($meta['strength']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label><input type="checkbox" name="require_enc" value="1" <?= $requireEnc ? 'checked' : '' ?>> 强制加密通讯</label>
                <?php endif; ?>
                <label><input type="checkbox" name="free_mode" value="1" <?= $app['free_mode'] ? 'checked' : '' ?>> 免费模式</label>
                <label><input type="checkbox" name="force_update" value="1" <?= $app['force_update'] ? 'checked' : '' ?>> 强制更新</label>
                <button class="btn btn-sm btn-success" type="submit">保存</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<script>function toggleEdit(id){ var d=document.getElementById('edit-'+id); d.style.display = d.style.display==='none'?'block':'none'; }</script>
</body>
</html>

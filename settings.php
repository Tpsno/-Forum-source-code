<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';

$auth = new Auth();
$auth->requireAdmin();
$db = Database::getInstance();
$auth->requirePermission('manage_settings');

$msg = '';
$error = '';

// 默认配置
$defaults = [
    'site_name'                 => 'Tpsno',
    'require_invite'            => '1',
    'allow_register'            => '1',
    'maintenance_mode'          => '0',
    'invite_prefix'             => '',
    'smtp_host'                 => '',
    'smtp_port'                 => '587',
    'smtp_user'                 => '',
    'smtp_pass'                 => 'REDACTED_CONFIG_VALUE',
    'smtp_name'                 => 'Tpsno',
    'email_subject'             => 'Tpsno 邮箱验证码',
    'email_body'                => '<h1>Tpsno</h1><p>您的验证码：{code}，5 分钟内有效。</p>',
    'allow_upload_files'        => '1',
    'allow_upload_images'       => '1',
    'require_register_approval' => '0',
    'login_2fa'                 => '1',
    'remember_me_days'          => '30',
    'reg_notify_subject'        => '新用户注册待审核',
    'reg_notify_body'           => '用户 {username} ({email}) 已注册，请前往后台审核。',
    'ticket_notify_subject'     => '新工单通知：{subject}',
    'ticket_notify_body'        => "用户 {username} 提交了工单\n类型：{type}\n主题：{subject}\n内容：{message}\n请登录后台查看。",
    'trial_apps'                => '',
    'trial_days'                => '3',
    'trial_max_count'           => '1',
    'message_allow_html'        => '1',
    'message_format'            => '{content}',
    'message_email_subject'     => '您有一条新信息：{title}',
    'message_email_body'        => '<p>您好 {username}，您收到一条新信息：</p><h3>{title}</h3><div>{content}</div>'
];

// ========== 保存设置 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['test_email'])) {
    foreach ($defaults as $key => $default) {
        $value = $_POST[$key] ?? $default;
        // 试用应用多选处理：数组转逗号分隔字符串
        if ($key === 'trial_apps' && is_array($value)) {
            $value = implode(',', array_map('intval', $value));
        }
        $db->query(
            "INSERT INTO settings (`key`, `value`) VALUES (?, ?) 
             ON DUPLICATE KEY UPDATE `value` = ?",
            [$key, $value, $value]
        );
    }
    $msg = '所有设置已保存';
}

// ========== 测试邮件（不修改设置） ==========
$testResult = '';
if (isset($_POST['test_email'])) {
    $recipient = trim($_POST['test_recipient'] ?? '');
    if ($recipient) {
        $sent = send_email_smtp($recipient, 'Tpsno 测试邮件', '这是一封来自 Tpsno 的测试邮件。');
        $testResult = $sent ? '✅ 测试邮件已发送至 ' . h($recipient) : '❌ 发送失败，请检查配置和日志';
    } else {
        $testResult = '请输入收件邮箱';
    }
}

// 读取当前设置
$settings = [];
$rows = $db->fetchAll("SELECT * FROM settings");
foreach ($rows as $r) $settings[$r['key']] = $r['value'];
$settings = array_merge($defaults, $settings);
?>
<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统设置 - Tpsno</title>
    <link rel="stylesheet" href="../static/style.css">
</head>
<body>
<div class="navbar"><h2>系统设置</h2><div><a href="index.php">← 返回</a></div></div>
<div class="container">
    <?php if ($msg): ?><div class="card" style="background:#dcfce7;"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="card" style="background:rgba(252,165,165,.1);"><?= h($error) ?></div><?php endif; ?>
    <?php if ($testResult): ?><div class="card" style="background:<?= strpos($testResult,'✅')!==false?'#dcfce7':'#fee2e2' ?>;"><?= $testResult ?></div><?php endif; ?>

    <!-- 主保存表单 -->
    <form method="POST">
        <div class="card">
            <h3>基本设置</h3>
            <div class="form-group"><label>站点名称</label><input type="text" name="site_name" class="form-input" value="<?= h($settings['site_name']) ?>"></div>
            <div class="form-group"><label>注册需邀请码</label><select name="require_invite" class="form-input"><option value="1" <?= $settings['require_invite']=='1'?'selected':'' ?>>是</option><option value="0" <?= $settings['require_invite']=='0'?'selected':'' ?>>否</option></select></div>
            <div class="form-group"><label>允许注册</label><select name="allow_register" class="form-input"><option value="1" <?= $settings['allow_register']=='1'?'selected':'' ?>>是</option><option value="0" <?= $settings['allow_register']=='0'?'selected':'' ?>>否</option></select></div>
            <div class="form-group"><label>维护模式</label><select name="maintenance_mode" class="form-input"><option value="0" <?= $settings['maintenance_mode']=='0'?'selected':'' ?>>关闭</option><option value="1" <?= $settings['maintenance_mode']=='1'?'selected':'' ?>>开启</option></select></div>
            <div class="form-group"><label>邀请码前缀</label><input type="text" name="invite_prefix" class="form-input" value="<?= h($settings['invite_prefix']) ?>" placeholder="如 TPS-"></div>
        </div>

        <div class="card" style="margin-top:20px;">
            <h3>邮箱验证设置（SMTP）</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;">
                <div class="form-group"><label>SMTP 服务器</label><input type="text" name="smtp_host" class="form-input" value="<?= h($settings['smtp_host']) ?>" placeholder="smtp.qq.com"></div>
                <div class="form-group"><label>端口</label><input type="number" name="smtp_port" class="form-input" value="<?= h($settings['smtp_port']) ?>"></div>
            </div>
            <div class="form-group"><label>发件人邮箱</label><input type="email" name="smtp_user" class="form-input" value="<?= h($settings['smtp_user']) ?>" placeholder="your@qq.com"></div>
            <div class="form-group"><label>邮箱授权码</label><input type="text" name="smtp_pass" class="form-input" value="<?= h($settings['smtp_pass']) ?>" placeholder="输入授权码"></div>
            <div class="form-group"><label>发件人名称</label><input type="text" name="smtp_name" class="form-input" value="<?= h($settings['smtp_name']) ?>" placeholder="Tpsno"></div>
            <div class="form-group"><label>邮件主题</label><input type="text" name="email_subject" class="form-input" value="<?= h($settings['email_subject']) ?>"></div>
            <div class="form-group"><label>邮件正文模板（支持HTML）</label><textarea name="email_body" class="form-input" rows="6"><?= h($settings['email_body']) ?></textarea><small>变量：<code>{code}</code> 验证码</small></div>
        </div>

        <div class="card" style="margin-top:20px;">
            <h3>注册审核与通知</h3>
            <div class="form-group"><label>注册审核</label><select name="require_register_approval" class="form-input"><option value="1" <?= $settings['require_register_approval']=='1'?'selected':'' ?>>需要审核</option><option value="0" <?= $settings['require_register_approval']=='0'?'selected':'' ?>>直接通过</option></select></div>
            <div class="form-group"><label>审核通知邮件主题</label><input type="text" name="reg_notify_subject" class="form-input" value="<?= h($settings['reg_notify_subject']) ?>"></div>
            <div class="form-group"><label>审核通知邮件正文</label><textarea name="reg_notify_body" class="form-input" rows="3"><?= h($settings['reg_notify_body']) ?></textarea><small>变量：<code>{username}</code> <code>{email}</code></small></div>
        </div>

        <div class="card" style="margin-top:20px;">
            <h3>工单通知</h3>
            <div class="form-group"><label>工单通知邮件主题</label><input type="text" name="ticket_notify_subject" class="form-input" value="<?= h($settings['ticket_notify_subject']) ?>"></div>
            <div class="form-group"><label>工单通知邮件正文</label><textarea name="ticket_notify_body" class="form-input" rows="4"><?= h($settings['ticket_notify_body']) ?></textarea><small>变量：<code>{username}</code> <code>{subject}</code> <code>{message}</code> <code>{type}</code></small></div>
        </div>

        <div class="card" style="margin-top:20px;">
            <h3>信息箱设置</h3>
            <div class="form-group"><label>允许信息内容使用 HTML</label><select name="message_allow_html" class="form-input"><option value="1" <?= $settings['message_allow_html']=='1'?'selected':'' ?>>是（按 HTML 渲染）</option><option value="0" <?= $settings['message_allow_html']=='0'?'selected':'' ?>>否（纯文本，自动转义换行）</option></select><small>关闭后用户信息内容中的 HTML 标签会被转义显示</small></div>
            <div class="form-group"><label>信息展示格式模板</label><textarea name="message_format" class="form-input" rows="4"><?= h($settings['message_format']) ?></textarea><small>必须包含 <code>{content}</code>，例如：<code>&lt;div class="msg-body"&gt;{content}&lt;/div&gt;</code></small></div>
            <div class="form-group"><label>新信息邮件主题</label><input type="text" name="message_email_subject" class="form-input" value="<?= h($settings['message_email_subject']) ?>"><small>变量：<code>{title}</code> <code>{username}</code> <code>{site_name}</code></small></div>
            <div class="form-group"><label>新信息邮件正文（支持 HTML）</label><textarea name="message_email_body" class="form-input" rows="5"><?= h($settings['message_email_body']) ?></textarea><small>变量：<code>{title}</code> <code>{content}</code> <code>{username}</code> <code>{site_name}</code>；仅当用户在个人设置中开启邮件通知时发送</small></div>
        </div>

        <div class="card" style="margin-top:20px;">
            <h3>试用设置</h3>
            <div class="form-group">
                <label>可试用应用（多选，按住Ctrl选择）</label>
                <select name="trial_apps" class="form-input" multiple style="height:150px;">
                    <?php 
                    $trialApps = array_filter(explode(',', $settings['trial_apps'] ?? ''));
                    $allApps = $db->fetchAll("SELECT id, name FROM applications ORDER BY name");
                    foreach ($allApps as $app): 
                    ?>
                    <option value="<?= $app['id'] ?>" <?= in_array($app['id'], $trialApps) ? 'selected' : '' ?>>
                        <?= h($app['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <small>选择哪些应用允许用户试用（逗号分隔的ID列表）</small>
            </div>
            <div class="form-group"><label>试用天数</label><input type="number" name="trial_days" class="form-input" value="<?= h($settings['trial_days']) ?>" min="1"><small>用户试用获得的天数</small></div>
            <div class="form-group"><label>每用户最多试用次数</label><input type="number" name="trial_max_count" class="form-input" value="<?= h($settings['trial_max_count']) ?>" min="1"><small>每个用户总共可以试用几次（默认1次）</small></div>
        </div>

        <div class="card" style="margin-top:20px;">
            <h3>安全与上传</h3>
            <div class="form-group"><label>登录两步验证（管理员/普通用户）</label><select name="login_2fa" class="form-input"><option value="1" <?= $settings['login_2fa']=='1'?'selected':'' ?>>开启</option><option value="0" <?= $settings['login_2fa']=='0'?'selected':'' ?>>关闭</option></select><small>站长始终无需验证</small></div>
            <div class="form-group"><label>记住我天数</label><input type="number" name="remember_me_days" class="form-input" value="<?= h($settings['remember_me_days']) ?>"></div>
            <div class="form-group"><label><input type="checkbox" name="allow_upload_files" value="1" <?= $settings['allow_upload_files']=='1'?'checked':'' ?>> 允许上传文件</label></div>
            <div class="form-group"><label><input type="checkbox" name="allow_upload_images" value="1" <?= $settings['allow_upload_images']=='1'?'checked':'' ?>> 允许上传图片</label></div>
        </div>

        <button type="submit" class="btn btn-primary" style="margin-top:20px;">保存所有设置</button>
    </form>

    <!-- 测试邮件独立表单 -->
    <div class="card" style="margin-top:20px;">
        <h4>📬 发送测试邮件</h4>
        <form method="POST">
            <input type="hidden" name="test_email" value="1">
            <div style="display:flex; gap:10px; align-items:end;">
                <div style="flex:1;"><label>收件邮箱</label><input type="email" name="test_recipient" class="form-input" placeholder="test@qq.com" required></div>
                <button type="submit" class="btn btn-sm btn-primary">发送测试</button>
            </div>
        </form>
    </div>
</div>
</body>
</html>
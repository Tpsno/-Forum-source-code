<?php
require_once '../sys/auth.php';
require_once '../sys/functions.php';
require_once '../sys/pay.php';
$auth = new Auth();
$loggedIn = $auth->isLoggedIn();
$db = Database::getInstance();
$flash = getFlash();
$msg = $flash['message'] ?? '';
$msgType = $flash['type'] ?? '';

$payEnabled = epay_config()['enabled'] === '1';

$siteRow = $db->fetch("SELECT value FROM settings WHERE `key`='site_name'");
$siteName = $siteRow['value'] ?? 'Tpsno';

$categories = $db->fetchAll("SELECT * FROM shop_categories ORDER BY sort_order, id");
$products = $db->fetchAll("SELECT p.*, c.name AS cat_name, a.name AS app_name FROM shop_products p LEFT JOIN shop_categories c ON p.category_id=c.id LEFT JOIN applications a ON p.app_id=a.id WHERE p.status='on' ORDER BY p.category_id, p.sort_order, p.id");

// 组装：分类 -> 商品；游客只保留可购买卡密的商品（充值类仅登录可见）
$grouped = [];
$buyableCount = 0;
foreach ($products as $p) {
    $isCardProduct = ($p['type'] === 'virtual') || !empty($p['allow_card']);
    if (!$loggedIn && !$isCardProduct) continue; // 游客隐藏仅充值类商品
    $grouped[$p['category_id']][] = $p;
    $buyableCount++;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<title><?= h($siteName) ?> · <?= h(t('store_title')) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<meta name="theme-color" content="#0b0b0d"/>
<style>
:root{
    color-scheme:dark;
    --bg:#0b0b0d; --bg-soft:rgba(255,255,255,.045); --card:rgba(0,0,0,.45); --card-hover:rgba(255,255,255,.055);
    --border:rgba(255,255,255,.12); --border-soft:rgba(255,255,255,.10);
    --text:rgba(255,255,255,.85); --muted:rgba(150,150,150,.8); --dim:rgba(255,255,255,.25);
    --brand:#4e7dff; --brand-soft:rgba(78,125,255,.14);
    --warning:#fbbf24; --danger:#fca5a5;
    --radius:10px; --radius-lg:16px;
}
*{box-sizing:border-box}
html,body{margin:0;padding:0}
body{
    background:var(--bg); color:var(--text);
    font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",Roboto,Helvetica,Arial,sans-serif;
    font-size:15px; line-height:1.6; -webkit-font-smoothing:antialiased;
}
a{color:inherit;text-decoration:none}
h1,h2,h3,h4{font-weight:600;letter-spacing:-.01em}
.numeric,.price-font{font-variant-numeric:tabular-nums}

/* 顶部导航 */
.navbar{
    position:sticky; top:0; z-index:50; display:flex; align-items:center; justify-content:space-between;
    gap:16px; padding:0 28px; height:64px;
    background:rgba(11,11,13,.72); backdrop-filter:blur(18px) saturate(1.15); -webkit-backdrop-filter:blur(18px) saturate(1.15);
    border-bottom:1px solid var(--border-soft);
}
.navbar .logo{display:flex;align-items:center;gap:9px;font-weight:600;font-size:15px}
.navbar .logo .dot{width:9px;height:9px;border-radius:50%;background:var(--brand);box-shadow:0 0 12px var(--brand)}
.navbar nav{display:flex;align-items:center;gap:20px;font-size:14px;color:var(--muted)}
.navbar nav a:hover{color:var(--text)}
.navbar nav a.ghost{display:inline-flex;align-items:center;height:34px;padding:0 15px;border:1px solid rgba(255,255,255,.12);border-radius:9999px;color:var(--text);transition:.15s}
.navbar nav a.ghost:hover{border-color:rgba(78,125,255,.5);color:#f2f2f4}
.navbar nav a.solid{display:inline-flex;align-items:center;height:34px;padding:0 16px;border-radius:9999px;background:var(--brand);color:#fff;font-weight:500;transition:.15s}
.navbar nav a.solid:hover{filter:brightness(1.08)}

/* Hero */
.hero{position:relative;overflow:hidden;border-bottom:1px solid var(--border-soft);padding:54px 28px;background:
    radial-gradient(900px 360px at 78% -60%, rgba(10,122,214,.10), transparent 62%),
    radial-gradient(700px 320px at 12% 120%, rgba(91,108,249,.06), transparent 60%),
    linear-gradient(180deg, rgba(255,255,255,.03), var(--bg));
}
.hero::after{content:"";position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,.03) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.03) 1px,transparent 1px);background-size:42px 42px;mask-image:radial-gradient(620px 320px at 30% 0,#000,transparent 75%);pointer-events:none}
.hero-inner{position:relative;z-index:1;max-width:1180px;margin:0 auto}
.hero .eyebrow{display:flex;align-items:center;gap:10px;font-size:11px;font-weight:600;letter-spacing:.16em;text-transform:uppercase;color:var(--muted)}
.hero .eyebrow::before{content:"";width:20px;height:2px;background:var(--brand)}
.hero h1{margin:16px 0 6px;font-size:56px;line-height:1.02;font-weight:600;letter-spacing:-.055em;color:var(--text)}
.hero p.sub{margin:0;font-size:16px;line-height:1.8;color:var(--muted)}
.hero p.sub strong{color:var(--text)}

/* 布局 */
.layout{max-width:1180px;margin:0 auto;padding:28px;display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:44px;align-items:start}
@media (max-width:1023px){ .layout{grid-template-columns:1fr;padding:20px 16px 132px} }

/* 左侧标题 */
.head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:14px}
.head h2{margin:0;font-size:24px;letter-spacing:-.02em}
.head .sub{margin:6px 0 0;font-size:13px;color:var(--muted)}
.head .step{font-size:12px;color:var(--muted);white-space:nowrap;padding-top:4px}
.head .step strong{color:var(--text)}

/* 公告 */
.notice{display:flex;gap:10px;align-items:flex-start;padding:12px 16px;border:1px solid rgba(217,119,6,.22);background:rgba(217,119,6,.07);border-radius:var(--radius);margin-bottom:18px;font-size:13px;color:#92400e}
.notice::before{content:"! ";font-weight:700}
.notice a{color:#b45309;text-decoration:underline}

/* 分类 Tab */
.tabs{display:flex;gap:8px;overflow-x:auto;margin-bottom:20px;padding-bottom:4px}
.tab{flex:0 0 auto;height:38px;padding:0 18px;display:inline-flex;align-items:center;border:1px solid var(--border);border-radius:999px;font-size:14px;color:var(--muted);cursor:pointer;background:transparent;transition:.15s;white-space:nowrap}
.tab:hover{color:var(--text);border-color:#cfd8d4}
.tab.is-active{color:#fff;background:var(--brand);border-color:var(--brand);font-weight:600}

/* 商品列表 */
.plist{border-top:1px solid var(--border);border-bottom:1px solid var(--border)}
.item{
    display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;gap:16px;
    padding:20px 16px;cursor:pointer;border-left:2px solid transparent;transition:.15s;
}
.item+.item{border-top:1px solid var(--border-soft)}
.item:hover{background:var(--card-hover)}
.item.is-selected{background:var(--card);border-left-color:var(--brand)}
.item .radio{width:20px;height:20px;border-radius:50%;border:1.5px solid #cfd8d4;flex:0 0 auto;position:relative;transition:.15s}
.item.is-selected .radio{border-color:var(--brand)}
.item.is-selected .radio::after{content:"";position:absolute;inset:4px;border-radius:50%;background:var(--brand)}
.item .info{min-width:0}
.item .name{display:flex;flex-wrap:wrap;align-items:center;gap:8px;font-size:15px}
.item .name strong{font-weight:600}
.badge{display:inline-flex;align-items:center;height:20px;padding:0 8px;border-radius:999px;font-size:11px;font-weight:600}
.badge.sel{background:var(--brand-soft);color:var(--brand)}
.badge.recharge{background:rgba(10,122,214,.10);color:#0762ab}
.badge.card{background:rgba(99,102,241,.10);color:#4f46e5}
.badge.virtual{background:rgba(217,119,6,.12);color:#b45309}
.item .desc{margin:4px 0 0;font-size:13px;color:var(--muted)}
.item .price{text-align:right;font-size:20px;font-weight:600;font-variant-numeric:tabular-nums}
.item .price small{display:block;font-size:11px;font-weight:400;color:var(--dim);margin-top:2px}

/* 空态 */
.empty{padding:40px 16px;text-align:center;color:var(--muted);font-size:14px}
.empty a{color:var(--brand)}

/* 右侧订单面板 */
.sidebar{position:sticky;top:88px;border:1px solid var(--border);border-radius:var(--radius-lg);background:var(--card);overflow:hidden}
@media (max-width:1023px){ .sidebar{display:none} }
.sidebar-head{padding:20px 22px;border-bottom:1px solid var(--border-soft)}
.sidebar-head h3{margin:0;font-size:20px}
.sidebar-head p{margin:4px 0 0;font-size:13px;color:var(--muted)}
.sidebar-body{padding:22px}
.order-empty{color:var(--dim);font-size:14px;text-align:center;padding:12px 0}
.order-name{font-weight:600;font-size:16px}
.order-desc{margin:6px 0 0;font-size:13px;color:var(--muted)}
.order-price{margin:16px 0;font-size:15px;color:var(--muted)}
.order-price b{display:block;font-size:32px;font-weight:600;color:var(--text);margin-top:2px;font-variant-numeric:tabular-nums}
.order-actions{display:flex;flex-direction:column;gap:10px}
.order-actions .fp-btn{width:100%}
.order-hint{display:flex;gap:8px;margin:16px 0 0;font-size:12px;line-height:1.5;color:var(--muted)}
.order-hint::before{content:"✓";width:16px;height:16px;flex:0 0 auto;border-radius:50%;background:var(--brand-soft);display:inline-flex;align-items:center;justify-content:center;color:var(--brand);text-align:center;font-size:11px}

/* 按钮 */
.fp-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;height:44px;padding:0 20px;border-radius:10px;font-size:15px;font-weight:500;border:1px solid transparent;cursor:pointer;transition:.15s}
.fp-btn-primary{background:var(--brand);color:#fff;font-weight:600}
.fp-btn-primary:hover{filter:brightness(1.08)}
.fp-btn-outline{background:transparent;color:var(--text);border-color:var(--border)}
.fp-btn-outline:hover{border-color:var(--brand);color:var(--brand)}

/* 移动端底部栏（仅移动端显示，桌面端始终隐藏） */
.mobilebar{display:none}
@media (max-width:1023px){
    .mobilebar.is-visible{
        position:fixed;left:12px;right:12px;bottom:calc(12px + env(safe-area-inset-bottom));z-index:40;
        display:grid;grid-template-columns:1fr auto;align-items:center;gap:14px;
        padding:10px 12px 10px 16px;border-radius:16px;border:1px solid var(--border);
        background:rgba(16,16,19,.96);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);box-shadow:0 -8px 40px rgba(10,10,10,.45);
    }
    .mobilebar .mb-info{min-width:0}
    .mobilebar .mb-name{display:block;font-size:13px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .mobilebar .mb-price{display:block;font-size:20px;font-weight:600;font-variant-numeric:tabular-nums}
}

/* 移动端抽屉 */
.drawer{display:none}
@media (max-width:1023px){
    .drawer.is-open{display:block}
    .drawer-mask{position:fixed;inset:0;z-index:60;background:rgba(17,24,22,.45)}
    .drawer-panel{position:fixed;z-index:61;left:0;right:0;bottom:0;max-height:82vh;overflow-y:auto;background:var(--card);border-top:1px solid var(--border);border-radius:20px 20px 0 0;padding:20px 22px calc(20px + env(safe-area-inset-bottom))}
    .drawer-panel::before{content:"";display:block;width:44px;height:5px;border-radius:999px;background:var(--border-soft);margin:0 auto 16px}
    .drawer-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px}
    .drawer-head h3{margin:0;font-size:20px}
    .drawer-close{width:32px;height:32px;border-radius:9px;border:1px solid var(--border);background:transparent;color:var(--muted);font-size:18px;line-height:1;cursor:pointer}
}

.flash{max-width:1180px;margin:16px auto 0;padding:0 28px}
.flash-msg{padding:11px 16px;border-radius:10px;font-size:14px}
.flash-success{background:var(--brand-soft);color:#0762ab}
.flash-error{background:rgba(220,38,38,.10);color:#b91c1c}
@media (max-width:768px){
    .navbar{padding:0 16px}
    .navbar nav{gap:12px;font-size:13px}
    .hero{padding:40px 18px}
    .hero h1{font-size:32px;letter-spacing:-.04em}
    .hero p.sub{font-size:14px}
}
</style>
</head>
<body>

<header class="navbar">
    <div class="logo"><span class="dot"></span><?= h($siteName) ?></div>
    <nav>
        <a href="../index.php"><?= h(t('nav_home')) ?></a>
        <?php if ($loggedIn): ?>
            <a href="index.php"><?= h(t('nav_member')) ?></a>
            <a href="orders.php"><?= h(t('nav_orders')) ?></a>
            <a class="ghost" href="../logout.php"><?= h(t('nav_logout')) ?></a>
        <?php else: ?>
            <a class="ghost" href="../login.php"><?= h(t('nav_login')) ?></a>
            <a class="solid" href="../register.php"><?= h(t('nav_register')) ?></a>
        <?php endif; ?>
    </nav>
</header>

<section class="hero">
    <div class="hero-inner">
        <p class="eyebrow"><?= h(t('store_eyebrow')) ?></p>
        <h1><?= h(t('store_hero')) ?></h1>
        <p class="sub">
            <?php if ($loggedIn): ?><?= h(t('store_member_notice')) ?><?php else: ?><?= h(t('store_guest_notice')) ?><?php endif; ?>
        </p>
    </div>
</section>

<?php if ($msg): ?>
<div class="flash"><div class="flash-msg flash-<?= $msgType === 'error' ? 'error' : 'success' ?>"><?= h($msg) ?></div></div>
<?php endif; ?>

<div class="layout">

    <!-- 左侧：商品 -->
    <div>
        <?php if (!$payEnabled): ?>
        <div class="notice"><?= h(t('store_pay_disabled')) ?></div>
        <?php endif; ?>

        <?php if ($buyableCount === 0): ?>
        <div class="empty"><?= h(t('store_no_products')) ?><?= !$loggedIn ? ' <a href="../login.php">' . h(t('store_login_more')) . ' →</a>' : '' ?></div>
        <?php endif; ?>

        <div class="head">
            <div>
                <h2><?= h(t('store_choose')) ?></h2>
                <p class="sub"><?= h(t('store_choose_sub')) ?></p>
            </div>
            <span class="step"><strong>01</strong> / 03</span>
        </div>

        <?php if (!empty($categories)): ?>
        <div class="tabs" id="tabs">
            <?php $firstCat = null; foreach ($categories as $c): if (empty($grouped[$c['id']])) continue; if ($firstCat === null) $firstCat = $c; ?>
            <button type="button" class="tab" data-target="cat-<?= $c['id'] ?>"><?= h($c['name']) ?></button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php foreach ($categories as $c): if (empty($grouped[$c['id']])) continue; ?>
        <section class="plist" id="cat-<?= $c['id'] ?>" style="<?= ($firstCat && $firstCat['id'] === $c['id']) ? '' : 'display:none;' ?>">
            <?php foreach ($grouped[$c['id']] as $p):
                $isApp = ($p['type'] === 'app');
                $desc = $p['description'] ?: ($isApp ? t('store_app_desc') : t('store_card_desc'));
                $duration = $p['days'] > 0 ? t('store_days', ['n' => $p['days']]) : t('store_permanent');
            ?>
            <div class="item" role="button" tabindex="0">
                <span class="radio"></span>
                <div class="info">
                    <div class="name">
                        <strong class="fp-item-name"><?= h($p['name']) ?></strong>
                        <?php if ($p['type'] === 'app'): ?>
                            <?php if ($p['allow_direct'] && $p['allow_card']): ?><span class="badge recharge"><?= h(t('store_badge_app')) ?></span>
                            <?php elseif ($p['allow_card']): ?><span class="badge card"><?= h(t('store_badge_card')) ?></span>
                            <?php else: ?><span class="badge recharge"><?= h(t('store_badge_recharge')) ?></span><?php endif; ?>
                        <?php else: ?><span class="badge virtual"><?= h(t('store_badge_auto')) ?></span><?php endif; ?>
                    </div>
                    <p class="desc fp-item-desc"><?= h($desc) ?><?= $isApp && $p['app_name'] ? ' ｜ ' . h($p['app_name']) : '' ?> ｜ <?= h($duration) ?></p>
                </div>
                <div class="price">
                    <span class="fp-item-price">¥<?= number_format((float)$p['price'], 2, '.', '') ?></span>
                    <small><?= $p['type']==='app' ? h(t('store_recharge_card')) : h(t('store_card_product')) ?></small>
                </div>
                <div class="fp-actions-source" style="display:none;">
                    <?php if ($p['type'] === 'app'): ?>
                        <?php if ($p['allow_direct'] && $loggedIn): ?>
                            <a class="fp-btn fp-btn-primary" href="pay.php?product_id=<?= $p['id'] ?>&kind=direct"><?= h(t('store_direct')) ?></a>
                        <?php elseif ($p['allow_direct'] && !$loggedIn): ?>
                            <a class="fp-btn fp-btn-primary" href="../login.php"><?= h(t('store_login_recharge')) ?></a>
                        <?php endif; ?>
                        <?php if ($p['allow_card']): ?>
                            <?php if ($loggedIn): ?><a class="fp-btn fp-btn-outline" href="pay.php?product_id=<?= $p['id'] ?>&kind=card"><?= h(t('store_buy_card')) ?></a>
                            <?php else: ?><a class="fp-btn fp-btn-outline" href="../login.php"><?= h(t('store_login_card')) ?></a><?php endif; ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ($loggedIn): ?><a class="fp-btn fp-btn-primary" href="pay.php?product_id=<?= $p['id'] ?>&kind=virtual"><?= h(t('store_buy_now')) ?></a>
                        <?php else: ?><a class="fp-btn fp-btn-primary" href="../login.php"><?= h(t('store_login_buy')) ?></a><?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </section>
        <?php endforeach; ?>
    </div>

    <!-- 右侧：订单面板 -->
    <aside class="sidebar">
        <div class="sidebar-head">
            <h3><?= h(t('store_order_title')) ?></h3>
            <p><?= h(t('store_order_auto')) ?></p>
        </div>
        <div class="sidebar-body" id="sidebar-body">
            <div class="order-empty"><?= h(t('store_select_first')) ?></div>
        </div>
    </aside>

</div>

<!-- 移动端底部栏 -->
<div class="mobilebar" id="mobilebar">
    <div class="mb-info">
        <span class="mb-name" id="mb-name"></span>
        <span class="mb-price" id="mb-price"></span>
    </div>
    <button type="button" class="fp-btn fp-btn-primary" id="open-drawer"><?= h(t('store_continue')) ?></button>
</div>

<!-- 移动端抽屉 -->
<div class="drawer" id="drawer">
    <div class="drawer-mask" id="drawer-close"></div>
    <div class="drawer-panel">
        <span id="handle"></span>
        <div class="drawer-head">
            <h3><?= h(t('store_order_title')) ?></h3>
            <button type="button" class="drawer-close" id="drawer-close-x" aria-label="<?= h(t('common_close')) ?>">&times;</button>
        </div>
        <div id="drawer-body">
            <div class="order-empty"><?= h(t('store_select_first')) ?></div>
        </div>
    </div>
</div>

<script>
(function () {
    var L = {
        amount: <?= json_encode(t('store_amount'), JSON_UNESCAPED_UNICODE) ?>,
        hint: <?= json_encode(t('store_hint'), JSON_UNESCAPED_UNICODE) ?>
    };
    var items = document.querySelectorAll('.item');
    var tabs = document.querySelectorAll('.tab');
    var sections = document.querySelectorAll('.plist');
    var sidebarBody = document.getElementById('sidebar-body');
    var drawerBody = document.getElementById('drawer-body');
    var mobilebar = document.getElementById('mobilebar');

    function selectItem(item) {
        var cat = item.closest('.plist');
        if (!cat) return;
        cat.querySelectorAll('.item').forEach(function (x) { x.classList.remove('is-selected'); });
        item.classList.add('is-selected');

        var actions = item.querySelector('.fp-actions-source').innerHTML;
        var name = item.querySelector('.fp-item-name').textContent;
        var price = item.querySelector('.fp-item-price').textContent;
        var descEl = item.querySelector('.fp-item-desc');
        var desc = descEl ? descEl.textContent : '';

        var html = '<div class="order-name">' + name + '</div>'
            + (desc ? '<p class="order-desc">' + desc + '</p>' : '')
            + '<div class="order-price">' + L.amount + '<b>' + price + '</b></div>'
            + '<div class="order-actions">' + actions + '</div>'
            + '<div class="order-hint">' + L.hint + '</div>';

        if (sidebarBody) sidebarBody.innerHTML = html;
        if (drawerBody) drawerBody.innerHTML = html;
        if (mobilebar) {
            mobilebar.classList.add('is-visible');
            mobilebar.querySelector('#mb-name').textContent = name;
            mobilebar.querySelector('#mb-price').textContent = price;
        }
    }

    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            var target = document.getElementById(tab.getAttribute('data-target'));
            tabs.forEach(function (t) { t.classList.remove('is-active'); });
            tab.classList.add('is-active');
            sections.forEach(function (s) { s.style.display = 'none'; });
            if (target) {
                target.style.display = '';
                var first = target.querySelector('.item');
                if (first) selectItem(first);
            }
        });
    });

    items.forEach(function (item) {
        item.addEventListener('click', function () { selectItem(item); });
        item.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); selectItem(item); } });
    });

    var drawer = document.getElementById('drawer');
    function openDrawer() { drawer.classList.add('is-open'); }
    function closeDrawer() { drawer.classList.remove('is-open'); }
    document.getElementById('open-drawer').addEventListener('click', openDrawer);
    document.getElementById('drawer-close').addEventListener('click', closeDrawer);
    document.getElementById('drawer-close-x').addEventListener('click', closeDrawer);

    // 初始化：激活第一个 tab / 选中第一个商品
    if (sections.length) {
        var firstSec = sections[0];
        firstSec.style.display = '';
        var firstTab = document.querySelector('.tab[data-target="' + firstSec.id + '"]');
        if (firstTab) firstTab.classList.add('is-active');
        var firstItem = firstSec.querySelector('.item');
        if (firstItem) selectItem(firstItem);
    }
})();
</script>
</body>
</html>
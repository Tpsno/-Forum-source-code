<?php
// 直接访问本文件时返回 404，避免核心文件被直连探测
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}
/**
 * Tpsno 多语言模块（zh 中文 / en English / ru Русский）
 *
 * 语言优先级：?lang= 参数 > cookie(site_lang) > 默认中文（雷霆浏览器语言默认是英文）
 * 本文件被 sys/functions.php 加载，全站页面自动获得：
 *   - t($key, $replace) 翻译函数
 *   - 页面右上角自动注入语言切换器（无需逐页修改）
 */

// ========== 语言检测 & 持久化 ==========
function lang_current() {
    static $lang = null;
    if ($lang !== null) return $lang;

    $allowed = ['zh', 'en', 'ru'];
    if (isset($_GET['lang']) && in_array($_GET['lang'], $allowed, true)) {
        $lang = $_GET['lang'];
        if (!headers_sent()) {
            setcookie('site_lang', $lang, time() + 31536000, '/');
        }
        $_COOKIE['site_lang'] = $lang;
    } elseif (isset($_COOKIE['site_lang']) && in_array($_COOKIE['site_lang'], $allowed, true)) {
        $lang = $_COOKIE['site_lang'];
    } else {
        // 默认中文：仅当用户主动切换（?lang= / cookie）时才使用其它语言
        $lang = 'zh';
    }
    return $lang;
}

function lang_list() {
    return [
        'zh' => '简体中文',
        'en' => 'English',
        'ru' => 'Русский',
    ];
}

function lang_short($code = null) {
    $code = $code ?: lang_current();
    return ['zh' => '中文', 'en' => 'EN', 'ru' => 'RU'][$code] ?? '中文';
}

// 切换语言链接：保留当前页面路径与其它 query 参数
function lang_switch_url($code) {
    $uri  = $_SERVER['REQUEST_URI'] ?? '/';
    $parts = parse_url($uri);
    $path = $parts['path'] ?? '/';
    $query = [];
    if (!empty($parts['query'])) parse_str($parts['query'], $query);
    $query['lang'] = $code;
    return $path . '?' . http_build_query($query);
}

// ========== 翻译函数 ==========
function t($key, $replace = []) {
    static $dict = null;
    if ($dict === null) $dict = lang_dict();
    $lang = lang_current();
    $text = $dict[$key][$lang] ?? $dict[$key]['zh'] ?? $key;
    if ($replace) {
        foreach ($replace as $k => $v) {
            $text = str_replace('{' . $k . '}', (string)$v, $text);
        }
    }
    return $text;
}

// ========== 字典 ==========
function lang_dict() {
    return [
        // ---- 通用导航 ----
        'nav_home'      => ['zh' => '首页',       'en' => 'Home',        'ru' => 'Главная'],
        'nav_forum'     => ['zh' => '论坛',       'en' => 'Forum',       'ru' => 'Форум'],
        'nav_intro'     => ['zh' => '人物介绍',   'en' => 'People',      'ru' => 'Команда'],
        'nav_store'     => ['zh' => '商城',       'en' => 'Store',       'ru' => 'Магазин'],
        'nav_member'    => ['zh' => '用户中心',   'en' => 'Account',     'ru' => 'Кабинет'],
        'nav_admin'     => ['zh' => '管理',       'en' => 'Admin',       'ru' => 'Админ'],
        'nav_logout'    => ['zh' => '退出',       'en' => 'Logout',      'ru' => 'Выйти'],
        'nav_login'     => ['zh' => '登录',       'en' => 'Sign in',     'ru' => 'Войти'],
        'nav_register'  => ['zh' => '注册',       'en' => 'Register',    'ru' => 'Регистрация'],
        'nav_orders'    => ['zh' => '我的订单',   'en' => 'My Orders',   'ru' => 'Мои заказы'],
        'site_brand'    => ['zh' => 'Tpsno',   'en' => 'Tpsno', 'ru' => 'Tpsno'],
        'common_close'  => ['zh' => '关闭',       'en' => 'Close',        'ru' => 'Закрыть'],

        // ---- 首页 ----
        'home_title'    => ['zh' => 'Tpsno', 'en' => 'Tpsno', 'ru' => 'Tpsno'],
        'home_tagline' => ['zh' => '分享经验，发现同好，让交流更有价值', 'en' => 'Share ideas. Find your people. Start a conversation.', 'ru' => 'Делитесь опытом, находите единомышленников, общайтесь.'],
        'home_promise1' => ['zh' => 'Tpsno 社区论坛', 'en' => 'Tpsno Community Forum', 'ru' => 'Форум сообщества Tpsno'],
        'home_promise2' => ['zh' => '自由讨论 · 经验分享 · 社区互助', 'en' => 'Discussions · Shared experience · Community support', 'ru' => 'Обсуждения · Обмен опытом · Взаимопомощь'],

        // ---- 登录 / 注册 ----
        'auth_login'        => ['zh' => '登录',          'en' => 'Sign In',        'ru' => 'Вход'],
        'auth_register'     => ['zh' => '注册账号',      'en' => 'Create Account', 'ru' => 'Регистрация'],
        'auth_email'        => ['zh' => '邮箱',          'en' => 'Email',          'ru' => 'Email'],
        'auth_email_ph'     => ['zh' => '邮箱地址',      'en' => 'Email address',  'ru' => 'Адрес email'],
        'auth_password'     => ['zh' => '密码',          'en' => 'Password',       'ru' => 'Пароль'],
        'auth_username'     => ['zh' => '用户名',        'en' => 'Username',       'ru' => 'Имя пользователя'],
        'auth_email_code'   => ['zh' => '邮箱验证码',    'en' => 'Email code',     'ru' => 'Код из email'],
        'auth_invite'       => ['zh' => '邀请码',        'en' => 'Invite code',    'ru' => 'Инвайт-код'],
        'auth_remember'     => ['zh' => '保持登录30天',  'en' => 'Keep me signed in for 30 days', 'ru' => 'Запомнить меня на 30 дней'],
        'auth_login_btn'    => ['zh' => '登录账号',      'en' => 'Sign In',        'ru' => 'Войти'],
        'auth_verify_btn'   => ['zh' => '验证',          'en' => 'Verify',         'ru' => 'Подтвердить'],
        'auth_send_code'    => ['zh' => '发送验证码',    'en' => 'Send Code',      'ru' => 'Отправить код'],
        'auth_register_btn' => ['zh' => '注册',          'en' => 'Register',       'ru' => 'Зарегистрироваться'],
        'auth_no_account'   => ['zh' => '没有账号？注册', 'en' => 'No account? Register', 'ru' => 'Нет аккаунта? Регистрация'],
        'auth_has_account'  => ['zh' => '已有账号？登录', 'en' => 'Have an account? Sign in', 'ru' => 'Уже есть аккаунт? Войти'],
        'auth_go_login'     => ['zh' => '去登录',        'en' => 'Go to Sign In',  'ru' => 'Перейти ко входу'],
        'auth_reg_ok'       => ['zh' => '注册成功，请登录', 'en' => 'Registration successful, please sign in', 'ru' => 'Регистрация успешна, войдите в аккаунт'],
        'auth_err_cred'     => ['zh' => '用户名或密码错误', 'en' => 'Wrong username or password', 'ru' => 'Неверное имя пользователя или пароль'],
        'auth_err_code'     => ['zh' => '验证码错误',    'en' => 'Invalid verification code', 'ru' => 'Неверный код подтверждения'],
        'auth_captcha_err'  => ['zh' => '验证码错误，请重试', 'en' => 'Incorrect captcha, please try again', 'ru' => 'Неверная капча, попробуйте снова'],
        'reg_enter_email'   => ['zh' => '请输入邮箱', 'en' => 'Please enter your email', 'ru' => 'Пожалуйста, введите email'],
        'reg_email_used'    => ['zh' => '该邮箱已被注册', 'en' => 'This email is already registered', 'ru' => 'Этот email уже зарегистрирован'],
        'reg_mail_fail'     => ['zh' => '邮件发送失败，请联系管理员', 'en' => 'Failed to send the email, please contact the administrator', 'ru' => 'Не удалось отправить письмо, обратитесь к администратору'],
        'reg_code_expired'  => ['zh' => '验证码已过期，请重新获取', 'en' => 'Verification code expired, please request a new one', 'ru' => 'Срок действия кода истёк, запросите новый'],
        'reg_code_sent'     => ['zh' => '验证码已发送至 ', 'en' => 'Verification code sent to ', 'ru' => 'Код подтверждения отправлен на '],
        'reg_invite_invalid'=> ['zh' => '邀请码无效或已使用', 'en' => 'Invalid or already used invite code', 'ru' => 'Инвайт-код недействителен или уже использован'],
        'reg_user_exists'   => ['zh' => '用户名或邮箱已存在', 'en' => 'Username or email already exists', 'ru' => 'Имя пользователя или email уже существуют'],
        'reg_success'       => ['zh' => '注册成功', 'en' => 'Registration successful', 'ru' => 'Регистрация успешна'],
        'reg_pending'       => ['zh' => '注册成功，等待管理员审核', 'en' => 'Registration successful, pending administrator approval', 'ru' => 'Регистрация успешна, ожидается одобрение администратора'],

        // ---- 商城 ----
        'store_title'        => ['zh' => '在线商城',       'en' => 'Store',          'ru' => 'Магазин'],
        'store_eyebrow'      => ['zh' => 'Access Store',   'en' => 'Access Store',   'ru' => 'Access Store'],
        'store_hero'         => ['zh' => '选择合适的通行方案', 'en' => 'Choose the right access plan', 'ru' => 'Выберите подходящий план доступа'],
        'store_guest_notice' => [
            'zh' => '游客仅可购买卡密类商品，充值账户类商品需登录后购买。',
            'en' => 'Guests can only buy card-type products. Sign in to recharge your account.',
            'ru' => 'Гости могут покупать только карточные товары. Войдите, чтобы пополнять аккаунт.',
        ],
        'store_member_notice' => [
            'zh' => '欢迎回来，可购买直接充值与卡密类商品。',
            'en' => 'Welcome back! Direct recharge and card products are available.',
            'ru' => 'С возвращением! Доступны прямое пополнение и карточные товары.',
        ],
        'store_choose'       => ['zh' => '选择套餐',       'en' => 'Choose a plan',  'ru' => 'Выберите план'],
        'store_choose_sub'   => ['zh' => '先选择用途，再挑选合适的时长。', 'en' => 'Pick a category, then choose a duration.', 'ru' => 'Выберите категорию, затем подходящий срок.'],
        'store_pay_disabled' => ['zh' => '支付功能尚未启用或未配置，暂时无法下单。', 'en' => 'Payment is not enabled or configured yet. Orders are temporarily unavailable.', 'ru' => 'Оплата пока не включена или не настроена. Заказы временно недоступны.'],
        'store_no_products'  => ['zh' => '暂无在售商品。', 'en' => 'No products available.', 'ru' => 'Товаров пока нет.'],
        'store_login_more'   => ['zh' => '登录后查看更多商品', 'en' => 'Sign in to see more products', 'ru' => 'Войдите, чтобы увидеть больше товаров'],
        'store_order_title'  => ['zh' => '确认订单',       'en' => 'Confirm Order',  'ru' => 'Подтверждение заказа'],
        'store_order_auto'   => ['zh' => '通行信息将在付款后自动发放', 'en' => 'Access details are delivered automatically after payment', 'ru' => 'Доступ выдаётся автоматически после оплаты'],
        'store_select_first' => ['zh' => '请选择左侧商品', 'en' => 'Please select a product', 'ru' => 'Пожалуйста, выберите товар'],
        'store_amount'       => ['zh' => '应付金额',       'en' => 'Amount payable', 'ru' => 'Сумма к оплате'],
        'store_direct'       => ['zh' => '直接充值',       'en' => 'Direct Recharge', 'ru' => 'Прямое пополнение'],
        'store_buy_card'     => ['zh' => '购买卡密',       'en' => 'Buy Card',       'ru' => 'Купить карту'],
        'store_buy_now'      => ['zh' => '立即购买',       'en' => 'Buy Now',        'ru' => 'Купить сейчас'],
        'store_login_recharge' => ['zh' => '登录后充值',   'en' => 'Sign in to recharge', 'ru' => 'Войдите для пополнения'],
        'store_login_card'   => ['zh' => '登录购买卡密',   'en' => 'Sign in to buy a card', 'ru' => 'Войдите, чтобы купить карту'],
        'store_login_buy'    => ['zh' => '登录后购买',     'en' => 'Sign in to buy', 'ru' => 'Войдите, чтобы купить'],
        'store_badge_app'    => ['zh' => '应用充值',       'en' => 'App Recharge',   'ru' => 'Пополнение приложения'],
        'store_badge_card'   => ['zh' => '购买卡密',       'en' => 'Buy Card',       'ru' => 'Карта'],
        'store_badge_recharge' => ['zh' => '充值',         'en' => 'Recharge',       'ru' => 'Пополнение'],
        'store_badge_auto'   => ['zh' => '自动发货',       'en' => 'Auto Delivery',  'ru' => 'Автовыдача'],
        'store_card_product' => ['zh' => '卡密商品',       'en' => 'Card Product',   'ru' => 'Карточный товар'],
        'store_recharge_card'=> ['zh' => '充值/卡密',      'en' => 'Recharge/Card',  'ru' => 'Пополнение/карта'],
        'store_permanent'    => ['zh' => '永久',           'en' => 'Lifetime',       'ru' => 'Навсегда'],
        'store_days'         => ['zh' => '{n}天',          'en' => '{n} days',       'ru' => '{n} дн.'],
        'store_continue'     => ['zh' => '继续购买',       'en' => 'Continue',       'ru' => 'Продолжить'],
        'store_hint'         => [
            'zh' => '付款完成后自动交付。请保存订单号，遇到问题可用于快速查询。',
            'en' => 'Auto-delivered after payment. Keep your order number for support queries.',
            'ru' => 'Автовыдача после оплаты. Сохраните номер заказа для обращений в поддержку.',
        ],
        'store_app_desc'     => ['zh' => '购买后自动发放到账户或卡密', 'en' => 'Delivered to your account or as a card after purchase', 'ru' => 'Выдаётся на аккаунт или картой после покупки'],
        'store_card_desc'    => ['zh' => '购买后自动发放卡密', 'en' => 'A card is delivered automatically after purchase', 'ru' => 'Карта выдаётся автоматически после покупки'],

        // ---- 支付 ----
        'pay_title'         => ['zh' => '确认支付',        'en' => 'Confirm Payment', 'ru' => 'Подтверждение оплаты'],
        'pay_back_store'    => ['zh' => '← 返回商城',      'en' => '← Back to Store', 'ru' => '← Назад в магазин'],
        'pay_buy_kind'      => ['zh' => '购买方式',        'en' => 'Purchase type',   'ru' => 'Тип покупки'],
        'pay_duration'      => ['zh' => '时长',            'en' => 'Duration',        'ru' => 'Срок'],
        'pay_amount_due'    => ['zh' => '应付：',          'en' => 'Amount due: ',    'ru' => 'К оплате: '],
        'pay_method'        => ['zh' => '支付方式',        'en' => 'Payment method',  'ru' => 'Способ оплаты'],
        'pay_alipay'        => ['zh' => '支付宝',          'en' => 'Alipay',          'ru' => 'Alipay'],
        'pay_wxpay'         => ['zh' => '微信支付',        'en' => 'WeChat Pay',      'ru' => 'WeChat Pay'],
        'pay_qqpay'         => ['zh' => 'QQ钱包',          'en' => 'QQ Wallet',       'ru' => 'QQ Кошелёк'],
        'pay_bank'          => ['zh' => '云闪付',          'en' => 'UnionPay',        'ru' => 'UnionPay'],
        'pay_btn'           => ['zh' => '立即支付',        'en' => 'Pay Now',         'ru' => 'Оплатить'],
        'pay_not_ready'     => ['zh' => '支付功能尚未启用或未配置', 'en' => 'Payment is not enabled or configured', 'ru' => 'Оплата не включена или не настроена'],
        'pay_product_off'   => ['zh' => '商品不存在或已下架', 'en' => 'Product not found or removed', 'ru' => 'Товар не найден или снят с продажи'],
        'pay_no_direct'     => ['zh' => '该商品不支持直接充值', 'en' => 'This product does not support direct recharge', 'ru' => 'Этот товар не поддерживает прямое пополнение'],
        'pay_no_card'       => ['zh' => '该商品不支持购买卡密', 'en' => 'This product does not support card purchase', 'ru' => 'Этот товар не поддерживает покупку карты'],
        'pay_invalid_kind'  => ['zh' => '无效的购买方式',  'en' => 'Invalid purchase type', 'ru' => 'Недопустимый тип покупки'],
        'pay_launch_fail'   => ['zh' => '发起支付失败：',  'en' => 'Failed to launch payment: ', 'ru' => 'Не удалось запустить оплату: '],
        'pay_kind_direct'   => ['zh' => '直接充值到账',    'en' => 'Direct recharge to account', 'ru' => 'Прямое пополнение аккаунта'],
        'pay_kind_card'     => ['zh' => '购买卡密',        'en' => 'Purchase a card', 'ru' => 'Покупка карты'],
        'pay_kind_virtual'  => ['zh' => '购买商品',        'en' => 'Purchase product', 'ru' => 'Покупка товара'],

        // ---- 支付结果 ----
        'pr_title'          => ['zh' => '支付结果',        'en' => 'Payment Result',  'ru' => 'Результат оплаты'],
        'pr_not_found'      => ['zh' => '未找到订单',      'en' => 'Order not found', 'ru' => 'Заказ не найден'],
        'pr_success'        => ['zh' => '支付成功',        'en' => 'Payment Successful', 'ru' => 'Оплата прошла успешно'],
        'pr_processing'     => ['zh' => '支付处理中',      'en' => 'Payment Processing', 'ru' => 'Оплата обрабатывается'],
        'pr_order_no'       => ['zh' => '订单号：',        'en' => 'Order No.: ',     'ru' => 'Номер заказа: '],
        'pr_view_orders'    => ['zh' => '查看我的订单 / 卡密', 'en' => 'View My Orders / Cards', 'ru' => 'Мои заказы / карты'],
        'pr_pending_hint'   => [
            'zh' => '如已付款，请稍后到「我的订单」查看发货结果。',
            'en' => 'If you have already paid, please check "My Orders" later for the delivery.',
            'ru' => 'Если вы уже оплатили, позже проверьте раздел «Мои заказы» для получения товара.',
        ],

        // ---- 订单 ----
        'o_title'           => ['zh' => '我的订单',        'en' => 'My Orders',       'ru' => 'Мои заказы'],
        'o_records'         => ['zh' => '订单记录（{n}）', 'en' => 'Order records ({n})', 'ru' => 'Записи заказов ({n})'],
        'o_empty'           => ['zh' => '暂无订单。',      'en' => 'No orders yet.',  'ru' => 'Заказов пока нет.'],
        'o_paid'            => ['zh' => '已支付',          'en' => 'Paid',            'ru' => 'Оплачен'],
        'o_pending'         => ['zh' => '待支付',          'en' => 'Pending',         'ru' => 'Ожидает оплаты'],
        'o_failed'          => ['zh' => '失败',            'en' => 'Failed',          'ru' => 'Ошибка'],
        'o_no_label'        => ['zh' => '订单号：',        'en' => 'Order No.: ',     'ru' => 'Номер заказа: '],
        'o_amount_label'    => ['zh' => '金额：',          'en' => 'Amount: ',        'ru' => 'Сумма: '],

        // ---- 人机验证 bot.php ----
        'bot_page_title'  => ['zh' => '人机验证', 'en' => 'Human Verification', 'ru' => 'Проверка на робота'],
        'bot_verify'      => ['zh' => '验证', 'en' => 'Verification', 'ru' => 'Подтверждение'],
        'bot_enter_code'  => ['zh' => '请输入图片中的验证码', 'en' => 'Enter the code from the image', 'ru' => 'Введите код с картинки'],
        'bot_captcha_alt' => ['zh' => '验证码', 'en' => 'Captcha', 'ru' => 'Капча'],
        'bot_refresh_hint'=> ['zh' => '点击图片可刷新验证码', 'en' => 'Click the image to refresh the captcha', 'ru' => 'Нажмите на картинку, чтобы обновить код'],

        // ---- forum.php ----
        'forum_no_sections'   => ['zh' => '暂无分区。', 'en' => 'No sections yet.', 'ru' => 'Разделов пока нет.'],
        'forum_no_boards'     => ['zh' => '该分区暂无分组', 'en' => 'No groups in this section', 'ru' => 'В этом разделе пока нет групп'],
        'forum_latest_posts'  => ['zh' => '📌 最新帖子', 'en' => '📌 Latest Posts', 'ru' => '📌 Последние посты'],
        'forum_no_posts'      => ['zh' => '暂无帖子', 'en' => 'No posts yet', 'ru' => 'Постов пока нет'],
        'forum_anonymous'     => ['zh' => '匿名用户', 'en' => 'Anonymous', 'ru' => 'Аноним'],
        'forum_need_login'    => ['zh' => '请先登录后再操作。', 'en' => 'Please log in first.', 'ru' => 'Пожалуйста, сначала войдите.'],
        'forum_create_board'         => ['zh' => '创建分组', 'en' => 'Create Group', 'ru' => 'Создать группу'],
        'forum_board_name_ph'        => ['zh' => '分组名称', 'en' => 'Group name', 'ru' => 'Название группы'],
        'forum_board_desc_ph'        => ['zh' => '分组描述（可选）', 'en' => 'Description (optional)', 'ru' => 'Описание (необязательно)'],
        'forum_allow_user_post'      => ['zh' => '普通用户可发帖', 'en' => 'Regular users can post', 'ru' => 'Обычные пользователи могут писать'],
        'forum_allow_vip_post'       => ['zh' => 'VIP可发帖', 'en' => 'VIP can post', 'ru' => 'VIP могут писать'],
        'forum_create_btn'           => ['zh' => '创建', 'en' => 'Create', 'ru' => 'Создать'],
        'forum_create_success'       => ['zh' => '分组创建成功', 'en' => 'Group created successfully', 'ru' => 'Группа успешно создана'],
        'forum_create_no_permission' => ['zh' => '您没有在该分类下创建分组的权限。', 'en' => 'You do not have permission to create groups in this section.', 'ru' => 'У вас нет прав на создание групп в этом разделе.'],
        'forum_board_name_required'  => ['zh' => '分组名称不能为空', 'en' => 'Group name is required', 'ru' => 'Название группы обязательно'],
        'forum_board_created_by'     => ['zh' => '由 {name} 创建', 'en' => 'Created by {name}', 'ru' => 'Создано: {name}'],
        'forum_creator_admin'        => ['zh' => '管理员', 'en' => 'Admin', 'ru' => 'Админ'],

        // ---- board.php ----
        'board_not_found'             => ['zh' => '板块不存在', 'en' => 'Board not found', 'ru' => 'Форум не найден'],
        'board_post_deleted'          => ['zh' => '帖子已删除', 'en' => 'Post deleted', 'ru' => 'Пост удалён'],
        'board_post_published'        => ['zh' => '帖子发布成功', 'en' => 'Post published successfully', 'ru' => 'Пост успешно опубликован'],
        'board_title_content_required'=> ['zh' => '标题和内容不能为空', 'en' => 'Title and content are required', 'ru' => 'Заголовок и содержание не могут быть пустыми'],
        'board_admin_panel'           => ['zh' => '管理后台', 'en' => 'Admin Panel', 'ru' => 'Админ-панель'],
        'board_new_post'              => ['zh' => '发布新帖', 'en' => 'New Post', 'ru' => 'Новый пост'],
        'board_title_ph'              => ['zh' => '标题', 'en' => 'Title', 'ru' => 'Заголовок'],
        'board_content_ph'            => ['zh' => '内容', 'en' => 'Content', 'ru' => 'Содержание'],
        'board_attachment_optional'   => ['zh' => '附件（可选）', 'en' => 'Attachment (optional)', 'ru' => 'Вложение (необязательно)'],
        'board_submit'                => ['zh' => '发布', 'en' => 'Post', 'ru' => 'Опубликовать'],
        'board_no_permission'         => ['zh' => '您当前权限无法在此分区发帖。', 'en' => 'You do not have permission to post in this section.', 'ru' => 'У вас нет прав для создания постов в этом разделе.'],
        'board_post_list'             => ['zh' => '帖子列表', 'en' => 'Post List', 'ru' => 'Список постов'],
        'board_pinned'                => ['zh' => '置顶', 'en' => 'Pinned', 'ru' => 'Закреплено'],
        'board_confirm_delete_post'   => ['zh' => '确定删除该帖子？', 'en' => 'Delete this post?', 'ru' => 'Удалить этот пост?'],
        'board_delete_post'           => ['zh' => '删除帖子', 'en' => 'Delete post', 'ru' => 'Удалить пост'],
        'board_no_posts'              => ['zh' => '暂无帖子。', 'en' => 'No posts yet.', 'ru' => 'Постов пока нет.'],
        'board_anonymous_post'        => ['zh' => '匿名发帖（使用系统默认头像）', 'en' => 'Post anonymously (uses default avatar)', 'ru' => 'Анонимная публикация (системный аватар)'],

        // ---- post.php ----
        'post_not_found'            => ['zh' => '帖子不存在', 'en' => 'Post not found', 'ru' => 'Пост не найден'],
        'post_deleted'              => ['zh' => '帖子已删除', 'en' => 'Post deleted', 'ru' => 'Пост удалён'],
        'post_reply_deleted'        => ['zh' => '回复已删除', 'en' => 'Reply deleted', 'ru' => 'Ответ удалён'],
        'post_reply_success'        => ['zh' => '回复成功', 'en' => 'Reply posted successfully', 'ru' => 'Ответ успешно опубликован'],
        'post_nav_board'            => ['zh' => '板块', 'en' => 'Board', 'ru' => 'Форум'],
        'post_nav_post'             => ['zh' => '帖子', 'en' => 'Post', 'ru' => 'Пост'],
        'post_confirm_delete_post'  => ['zh' => '确定删除该帖子？', 'en' => 'Delete this post?', 'ru' => 'Удалить этот пост?'],
        'post_delete_post'          => ['zh' => '删除帖子', 'en' => 'Delete post', 'ru' => 'Удалить пост'],
        'post_confirm_delete_reply' => ['zh' => '确定删除该回复？', 'en' => 'Delete this reply?', 'ru' => 'Удалить этот ответ?'],
        'post_delete_reply'         => ['zh' => '删除回复', 'en' => 'Delete reply', 'ru' => 'Удалить ответ'],
        'post_attachments_label'    => ['zh' => '附件：', 'en' => 'Attachments: ', 'ru' => 'Вложения: '],
        'post_replies_count'        => ['zh' => '回复 ({n})', 'en' => 'Replies ({n})', 'ru' => 'Ответы ({n})'],
        'post_reply_ph'             => ['zh' => '输入回复...', 'en' => 'Write a reply...', 'ru' => 'Напишите ответ...'],
        'post_attachment_optional'  => ['zh' => '附件（可选）', 'en' => 'Attachment (optional)', 'ru' => 'Вложение (необязательно)'],
        'post_reply_btn'            => ['zh' => '回复', 'en' => 'Reply', 'ru' => 'Ответить'],
        'post_reply_login_prefix'   => ['zh' => '请 ', 'en' => 'Please ', 'ru' => 'Чтобы оставить ответ, нажмите '],
        'post_reply_login_suffix'   => ['zh' => ' 后参与回复。', 'en' => 'to reply.', 'ru' => '.'],
        'post_replies_closed'       => ['zh' => '该板块禁止回复。', 'en' => 'Replies are disabled in this board.', 'ru' => 'В этом форуме ответы запрещены.'],

        // ---- trial_tutorial.php ----
        'tut_title'             => ['zh' => '试用教程', 'en' => 'Trial Tutorial', 'ru' => 'Руководство по пробному периоду'],
        'tut_default_site_name' => ['zh' => '德国作弊验证系统', 'en' => 'German Cheat Verification System', 'ru' => 'Система верификации «Немецкий чит»'],
        'tut_info_title'        => ['zh' => '试用说明', 'en' => 'Trial Information', 'ru' => 'Информация о пробном периоде'],
        'tut_info_a'            => ['zh' => '系统提供 ', 'en' => 'The system offers a free ', 'ru' => 'Система предоставляет бесплатный пробный период на '],
        'tut_info_b'            => ['zh' => ' 天免费试用，每个应用最多可试用 ', 'en' => '-day trial. Trials available per application: ', 'ru' => ' дн. Количество проб для каждого приложения: '],
        'tut_info_c'            => ['zh' => ' 次。试用期间可正常使用所有功能。', 'en' => '. All features are available during the trial.', 'ru' => '. В течение пробного периода доступны все функции.'],
        'tut_current_apps'      => ['zh' => '当前可试用应用：', 'en' => 'Applications available for trial: ', 'ru' => 'Приложения, доступные для пробного периода: '],
        'tut_apps_sep'          => ['zh' => '、', 'en' => ', ', 'ru' => ', '],
        'tut_step1_title'       => ['zh' => '注册/登录账户', 'en' => 'Register or Sign In', 'ru' => 'Регистрация или вход'],
        'tut_step1_p1'          => ['zh' => '首先，您需要在官网注册一个账户。', 'en' => 'First, you need to register an account on our website.', 'ru' => 'Для начала зарегистрируйте аккаунт на нашем сайте.'],
        'tut_step1_p2a'         => ['zh' => '如果已有账户，直接 ', 'en' => 'If you already have an account, just ', 'ru' => 'Если у вас уже есть аккаунт, просто '],
        'tut_step1_login_link'  => ['zh' => '点击登录', 'en' => 'sign in here', 'ru' => 'войдите'],
        'tut_step1_p2b'         => ['zh' => '。', 'en' => '.', 'ru' => '.'],
        'tut_step1_note'        => ['zh' => '注册时可能需要邀请码，请联系管理员获取。', 'en' => 'An invite code may be required for registration. Please contact the administrator to get one.', 'ru' => 'Для регистрации может потребоваться инвайт-код. Обратитесь к администратору, чтобы получить его.'],
        'tut_step2_title'       => ['zh' => '进入试用中心', 'en' => 'Go to the Trial Center', 'ru' => 'Перейдите в центр пробных периодов'],
        'tut_step2_p1a'         => ['zh' => '登录后，进入 ', 'en' => 'After signing in, open the ', 'ru' => 'После входа откройте '],
        'tut_step2_p1b'         => ['zh' => '，在左侧菜单中点击 ', 'en' => ' and click ', 'ru' => ' и нажмите '],
        'tut_trial_center'      => ['zh' => '试用中心', 'en' => 'Trial Center', 'ru' => 'Центр пробных периодов'],
        'tut_step2_p1c'         => ['zh' => '。', 'en' => '.', 'ru' => '.'],
        'tut_step2_p2a'         => ['zh' => '或者直接访问：', 'en' => 'Or go directly to: ', 'ru' => 'Или перейдите напрямую: '],
        'tut_step3_title'       => ['zh' => '选择试用应用', 'en' => 'Choose an Application to Trial', 'ru' => 'Выберите приложение для пробного периода'],
        'tut_step3_p1'          => ['zh' => '在试用中心页面，您可以看到所有可试用的应用列表。每个应用卡片会显示：', 'en' => 'On the Trial Center page, you will see the list of all applications available for trial. Each application card displays:', 'ru' => 'На странице центра пробных периодов вы увидите список всех приложений, доступных для пробного использования. На карточке каждого приложения отображается:'],
        'tut_step3_li1'         => ['zh' => '应用名称和描述', 'en' => 'Application name and description', 'ru' => 'Название и описание приложения'],
        'tut_step3_li2'         => ['zh' => '已试用次数 / 最大试用次数', 'en' => 'Trials used / maximum trials', 'ru' => 'Использовано проб / максимум проб'],
        'tut_trial_days_label'  => ['zh' => '试用天数：', 'en' => 'Trial duration: ', 'ru' => 'Срок пробного периода: '],
        'tut_days_unit'         => ['zh' => '{n} 天', 'en' => '{n} days', 'ru' => '{n} дн.'],
        'tut_step3_p2a'         => ['zh' => '点击 ', 'en' => 'Click the ', 'ru' => 'Нажмите кнопку '],
        'tut_btn_try_now'       => ['zh' => '立即试用', 'en' => 'Try Now', 'ru' => 'Попробовать'],
        'tut_step3_p2b'         => ['zh' => ' 按钮申请试用。', 'en' => ' button to request a trial.', 'ru' => ', чтобы подать заявку на пробный период.'],
        'tut_step4_title'       => ['zh' => '在客户端中使用试用', 'en' => 'Use the Trial in the Client', 'ru' => 'Использование пробного периода в клиенте'],
        'tut_step4_p1a'         => ['zh' => '在客户端程序中，验证方式选择 ', 'en' => 'In the client application, select the ', 'ru' => 'В клиентской программе выберите вариант проверки '],
        'tut_mode_trial'        => ['zh' => '试用', 'en' => 'Trial', 'ru' => 'Пробный период'],
        'tut_step4_p1b'         => ['zh' => ' 选项，系统会自动打开浏览器跳转到试用页面。', 'en' => ' option. The system will automatically open your browser and redirect you to the trial page.', 'ru' => '. Система автоматически откроет браузер и перенаправит вас на страницу пробного периода.'],
        'tut_step4_p2a'         => ['zh' => '试用通过后，您可以使用 ', 'en' => 'Once the trial is verified, you can authenticate using ', 'ru' => 'После активации пробного периода вы можете пройти проверку с помощью '],
        'tut_login_method'      => ['zh' => '账号登录', 'en' => 'Account Login', 'ru' => 'логина и пароля'],
        'tut_step4_p2b'         => ['zh' => ' 方式进行验证，系统会自动识别您的试用状态。', 'en' => '. The system will automatically recognize your trial status.', 'ru' => '. Система автоматически распознает ваш пробный статус.'],
        'tut_note_title'        => ['zh' => '注意：', 'en' => 'Note: ', 'ru' => 'Внимание: '],
        'tut_note_li1'          => ['zh' => '试用绑定设备，一台设备只能绑定一个试用', 'en' => 'The trial is bound to a device; one device can only have one trial', 'ru' => 'Пробный период привязан к устройству: одно устройство может иметь только одну пробу'],
        'tut_note_li2'          => ['zh' => '试用到期后需要重新申请或购买正式VIP', 'en' => 'After the trial expires, apply again or purchase a full VIP', 'ru' => 'После окончания пробного периода нужно подать заявку снова или купить полноценный VIP'],
        'tut_note_li3'          => ['zh' => '试用期间功能与正式VIP一致', 'en' => 'During the trial, features are identical to full VIP', 'ru' => 'В течение пробного периода функции те же, что и у полноценного VIP'],
        'tut_step5_title'       => ['zh' => '查看试用状态', 'en' => 'Check Your Trial Status', 'ru' => 'Проверка статуса пробного периода'],
        'tut_step5_p1a'         => ['zh' => '在试用中心的 ', 'en' => 'In the ', 'ru' => 'В разделе '],
        'tut_trial_records'     => ['zh' => '试用记录', 'en' => 'Trial Records', 'ru' => 'Записи о пробах'],
        'tut_step5_p1b'         => ['zh' => ' 区域，您可以查看：', 'en' => ' section of the Trial Center, you can view:', 'ru' => ' центра пробных периодов можно посмотреть:'],
        'tut_step5_li1'         => ['zh' => '当前试用中的应用和到期时间', 'en' => 'Currently active trial and its expiry time', 'ru' => 'Активные пробные приложения и срок их окончания'],
        'tut_step5_li2'         => ['zh' => '历史试用记录', 'en' => 'Trial history', 'ru' => 'История проб'],
        'tut_step5_li3'         => ['zh' => '试用次数统计', 'en' => 'Trial usage statistics', 'ru' => 'Статистика использования проб'],
        'tut_cta_title'         => ['zh' => '准备开始试用？', 'en' => 'Ready to Start Your Trial?', 'ru' => 'Готовы начать пробный период?'],
        'tut_cta_text'          => ['zh' => '立即前往试用中心，选择您想要试用的应用！', 'en' => 'Go to the Trial Center now and choose the application you want to try!', 'ru' => 'Перейдите в центр пробных периодов и выберите приложение, которое хотите попробовать!'],
        'tut_cta_btn'           => ['zh' => '进入试用中心', 'en' => 'Enter the Trial Center', 'ru' => 'Перейти в центр пробных периодов'],

        // ---- intro.php ----
        'intro_title'        => ['zh' => '产品介绍', 'en' => 'Product Intro', 'ru' => 'О продуктах'],
        'intro_why_plague'   => ['zh' => '为什么选择 Plague？', 'en' => 'Why choose Plague?', 'ru' => 'Почему выбирают Plague?'],
        'intro_card1_title'  => ['zh' => '安全稳定', 'en' => 'Safe & Stable', 'ru' => 'Безопасность и стабильность'],
        'intro_card1_text'   => ['zh' => '传统梓喵方式搭配市面上最多的可调节参数做到极致稳定', 'en' => 'The traditional Zimiao method combined with the widest range of adjustable parameters on the market for ultimate stability', 'ru' => 'Классический метод Zimiao в сочетании с самым широким набором настраиваемых параметров на рынке — максимальная стабильность'],
        'intro_card2_title'  => ['zh' => '扩展插件', 'en' => 'Plugins & Extensions', 'ru' => 'Плагины и расширения'],
        'intro_card2_text'   => ['zh' => '可使用插件达到对内核底层的功能修改如ui样式X光样式等', 'en' => 'Plugins let you modify core-level features, such as UI styles, X-ray visuals and more', 'ru' => 'Плагины позволяют менять функции на уровне ядра: стили интерфейса, X-ray-режим и многое другое'],
        'intro_card3_title'  => ['zh' => '社区生态', 'en' => 'Community Ecosystem', 'ru' => 'Экосистема сообщества'],
        'intro_card3_text'   => ['zh' => '论坛、工坊、P币系统，云商城等等，只有你想不到没有我们做不到', 'en' => 'Forum, workshop, P-coin system, cloud store and more — if you can think of it, we can build it', 'ru' => 'Форум, мастерская, система P-монет, облачный магазин и многое другое — всё, что вы придумаете, мы сделаем'],
        'intro_cta'          => ['zh' => '立即体验', 'en' => 'Try It Now', 'ru' => 'Попробовать сейчас'],

        // ---- intro_add.php ----
        'introadd_title'               => ['zh' => '发布人物介绍', 'en' => 'Publish a People Intro', 'ru' => 'Новая запись'],
        'introadd_err_required'        => ['zh' => '标题和内容不能为空', 'en' => 'Title and content are required', 'ru' => 'Укажите название и содержание'],
        'introadd_success'             => ['zh' => '人物介绍发布成功', 'en' => 'People intro published successfully', 'ru' => 'Запись успешно опубликована'],
        'introadd_breadcrumb_publish'  => ['zh' => '发布', 'en' => 'Publish', 'ru' => 'Публикация'],
        'introadd_back_list'           => ['zh' => '返回列表', 'en' => 'Back to List', 'ru' => 'К списку'],
        'introadd_leaderboard'         => ['zh' => '排行榜', 'en' => 'Leaderboard', 'ru' => 'Рейтинг'],
        'introadd_label_name'          => ['zh' => '人物名称/标题 *', 'en' => 'Person name / title *', 'ru' => 'Имя человека / заголовок *'],
        'introadd_ph_name'             => ['zh' => '例如：张三', 'en' => 'e.g. John Doe', 'ru' => 'Например: Иван Иванов'],
        'introadd_label_desc'          => ['zh' => '简短描述', 'en' => 'Short description', 'ru' => 'Краткое описание'],
        'introadd_ph_desc'             => ['zh' => '一句话描述这个人物...', 'en' => 'Describe this person in one sentence...', 'ru' => 'Опишите человека одним предложением...'],
        'introadd_label_content'       => ['zh' => '详细介绍 *', 'en' => 'Detailed introduction *', 'ru' => 'Подробное описание *'],
        'introadd_ph_content'          => ['zh' => '详细介绍这个人物的事迹、特点等...', 'en' => 'Describe the deeds, traits and characteristics of this person...', 'ru' => 'Подробно опишите этого человека: заслуги, особенности и т.д.'],
        'introadd_anonymous'           => ['zh' => '匿名发布（其他用户将看不到你的用户名）', 'en' => 'Post anonymously (other users will not see your username)', 'ru' => 'Анонимная публикация (другие пользователи не увидят ваше имя)'],
        'introadd_submit'              => ['zh' => '发布', 'en' => 'Publish', 'ru' => 'Опубликовать'],
        'introadd_cancel'              => ['zh' => '取消', 'en' => 'Cancel', 'ru' => 'Отмена'],

        // ---- intro_view.php ----
        'introview_not_found'            => ['zh' => '人物介绍不存在或已被删除', 'en' => 'People intro not found or deleted', 'ru' => 'Запись не найдена или удалена'],
        'introview_deleted'              => ['zh' => '人物介绍已删除', 'en' => 'People intro deleted', 'ru' => 'Запись удалена'],
        'introview_review_deleted'       => ['zh' => '评价已删除', 'en' => 'Review deleted', 'ru' => 'Отзыв удалён'],
        'introview_need_login'           => ['zh' => '请先登录后再发表评价', 'en' => 'Please sign in before posting a review', 'ru' => 'Войдите, чтобы оставить отзыв'],
        'introview_already_reviewed'     => ['zh' => '你已经发表过评价了，每人仅限一条评论', 'en' => 'You have already posted a review — one review per person', 'ru' => 'Вы уже оставили отзыв — можно оставить только один'],
        'introview_err_empty'            => ['zh' => '评价内容不能为空', 'en' => 'Review content cannot be empty', 'ru' => 'Текст отзыва не может быть пустым'],
        'introview_review_posted'        => ['zh' => '评价发表成功', 'en' => 'Review posted successfully', 'ru' => 'Отзыв успешно опубликован'],
        'introview_back_list'            => ['zh' => '返回列表', 'en' => 'Back to List', 'ru' => 'К списку'],
        'introview_leaderboard'          => ['zh' => '排行榜', 'en' => 'Leaderboard', 'ru' => 'Рейтинг'],
        'introview_nav_publish'          => ['zh' => '发布介绍', 'en' => 'Publish Intro', 'ru' => 'Новая запись'],
        'introview_by'                   => ['zh' => '发布者：', 'en' => 'Posted by: ', 'ru' => 'Автор: '],
        'introview_anonymous'            => ['zh' => '匿名', 'en' => 'Anonymous', 'ru' => 'Анонимно'],
        'introview_user_deleted'         => ['zh' => '已注销用户', 'en' => 'Deactivated user', 'ru' => 'Удалённый пользователь'],
        'introview_confirm_delete_person'=> ['zh' => '确定删除该人物介绍？', 'en' => 'Delete this people intro?', 'ru' => 'Удалить эту запись?'],
        'introview_delete_person'        => ['zh' => '删除介绍', 'en' => 'Delete Intro', 'ru' => 'Удалить запись'],
        'introview_reviews_count'        => ['zh' => '评价 ({n})', 'en' => 'Reviews ({n})', 'ru' => 'Отзывы ({n})'],
        'introview_no_reviews'           => ['zh' => '暂无评价，来发表第一个评价吧', 'en' => 'No reviews yet — be the first to write one', 'ru' => 'Отзывов пока нет — оставьте первый'],
        'introview_good'                 => ['zh' => '好评', 'en' => 'Good review', 'ru' => 'Хороший отзыв'],
        'introview_bad'                  => ['zh' => '差评', 'en' => 'Bad review', 'ru' => 'Плохой отзыв'],
        'introview_anon_user'            => ['zh' => '匿名用户', 'en' => 'Anonymous user', 'ru' => 'Анонимный пользователь'],
        'introview_confirm_delete_review'=> ['zh' => '确定删除该评价？', 'en' => 'Delete this review?', 'ru' => 'Удалить этот отзыв?'],
        'introview_delete'               => ['zh' => '删除', 'en' => 'Delete', 'ru' => 'Удалить'],
        'introview_login_first'          => ['zh' => '请先 <a href="{url}">{login}</a> 后发表评价', 'en' => 'Please <a href="{url}">{login}</a> to post a review', 'ru' => 'Чтобы оставить отзыв, <a href="{url}">{login}</a>'],
        'introview_form_title'           => ['zh' => '发表评价', 'en' => 'Write a Review', 'ru' => 'Оставить отзыв'],
        'introview_rating_type'          => ['zh' => '评价类型', 'en' => 'Rating', 'ru' => 'Оценка'],
        'introview_content_label'        => ['zh' => '评价内容', 'en' => 'Your review', 'ru' => 'Текст отзыва'],
        'introview_ph_content'           => ['zh' => '写下你的评价...', 'en' => 'Write your review...', 'ru' => 'Напишите свой отзыв...'],
        'introview_anon_review'          => ['zh' => '匿名评价（其他用户将看不到你的用户名）', 'en' => 'Review anonymously (other users will not see your username)', 'ru' => 'Анонимный отзыв (другие пользователи не увидят ваше имя)'],
        'introview_submit'               => ['zh' => '发表评价', 'en' => 'Post Review', 'ru' => 'Отправить'],

        // ---- intro_people.php ----
        'intropeople_leaderboard'   => ['zh' => '排行榜', 'en' => 'Leaderboard', 'ru' => 'Рейтинг'],
        'intropeople_nav_publish'   => ['zh' => '发布介绍', 'en' => 'Publish Intro', 'ru' => 'Новая запись'],
        'intropeople_search_ph'     => ['zh' => '搜索人物...', 'en' => 'Search people...', 'ru' => 'Поиск...'],
        'intropeople_sort_newest'   => ['zh' => '最新发布', 'en' => 'Newest', 'ru' => 'Сначала новые'],
        'intropeople_sort_good'     => ['zh' => '好评最多', 'en' => 'Most liked', 'ru' => 'Больше хороших'],
        'intropeople_sort_bad'      => ['zh' => '差评最多', 'en' => 'Most disliked', 'ru' => 'Больше плохих'],
        'intropeople_search_btn'    => ['zh' => '搜索', 'en' => 'Search', 'ru' => 'Поиск'],
        'intropeople_empty'         => ['zh' => '暂无人物介绍', 'en' => 'No people intros yet', 'ru' => 'Записей пока нет'],
        'intropeople_anonymous'     => ['zh' => '匿名发布', 'en' => 'Anonymous', 'ru' => 'Анонимно'],
        'intropeople_user_deleted'  => ['zh' => '已注销用户', 'en' => 'Deactivated user', 'ru' => 'Удалённый пользователь'],
        'intropeople_prev'          => ['zh' => '上一页', 'en' => 'Previous', 'ru' => 'Назад'],
        'intropeople_next'          => ['zh' => '下一页', 'en' => 'Next', 'ru' => 'Вперёд'],

        // ---- intro_leaderboard.php ----
        'lead_title'        => ['zh' => '排行榜', 'en' => 'Leaderboard', 'ru' => 'Рейтинг'],
        'lead_nav_list'     => ['zh' => '人物列表', 'en' => 'People List', 'ru' => 'Список'],
        'lead_nav_publish'  => ['zh' => '发布介绍', 'en' => 'Publish Intro', 'ru' => 'Новая запись'],
        'lead_today'        => ['zh' => '今日排行榜', 'en' => 'Daily Leaderboard', 'ru' => 'Рейтинг за сегодня'],
        'lead_date_fmt'     => ['zh' => 'Y年m月d日', 'en' => 'F j, Y', 'ru' => 'd.m.Y'],
        'lead_top_good'     => ['zh' => '今日好评 TOP 10', 'en' => 'Top 10 Good Reviews Today', 'ru' => 'Топ-10 хороших отзывов за сегодня'],
        'lead_no_good'      => ['zh' => '今日暂无好评', 'en' => 'No good reviews today', 'ru' => 'Сегодня ещё нет хороших отзывов'],
        'lead_anonymous'    => ['zh' => '匿名', 'en' => 'Anonymous', 'ru' => 'Анонимно'],
        'lead_user_deleted' => ['zh' => '已注销', 'en' => 'Deactivated', 'ru' => 'Удалён'],
        'lead_top_bad'      => ['zh' => '今日差评 TOP 10', 'en' => 'Top 10 Bad Reviews Today', 'ru' => 'Топ-10 плохих отзывов за сегодня'],
        'lead_no_bad'       => ['zh' => '今日暂无差评', 'en' => 'No bad reviews today', 'ru' => 'Сегодня ещё нет плохих отзывов'],
        'lead_view_all'     => ['zh' => '查看所有人物介绍', 'en' => 'View all people intros', 'ru' => 'Смотреть все записи'],

        // ---- Personal space ----
        'account_personal' => ['zh' => '个人空间', 'en' => 'Personal Space', 'ru' => 'Личный раздел'],
        'account_overview' => ['zh' => '账户概览', 'en' => 'Overview', 'ru' => 'Обзор'],
        'account_community' => ['zh' => '社区互动', 'en' => 'Community', 'ru' => 'Сообщество'],
        'account_services' => ['zh' => '服务与支持', 'en' => 'Services & Support', 'ru' => 'Сервисы и поддержка'],
        'account_owner' => ['zh' => '站长', 'en' => 'Site Owner', 'ru' => 'Владелец'],
        'account_admin' => ['zh' => '管理员', 'en' => 'Administrator', 'ru' => 'Администратор'],
        'account_vip' => ['zh' => 'VIP 会员', 'en' => 'VIP Member', 'ru' => 'VIP-участник'],
        'account_member' => ['zh' => '社区成员', 'en' => 'Member', 'ru' => 'Участник'],
        'account_welcome' => ['zh' => '欢迎回来，查看你的社区动态与账户信息。', 'en' => 'Welcome back. Your community activity and account, in one place.', 'ru' => 'С возвращением! Здесь ваши события и данные аккаунта.'],
        'account_activity' => ['zh' => '社区数据', 'en' => 'Community Activity', 'ru' => 'Активность'],
        'account_topics' => ['zh' => '发布主题', 'en' => 'Topics', 'ru' => 'Темы'],
        'account_replies' => ['zh' => '参与回复', 'en' => 'Replies', 'ru' => 'Ответы'],
        'account_unread' => ['zh' => '未读消息', 'en' => 'Unread Messages', 'ru' => 'Непрочитанные'],
        'account_balance' => ['zh' => 'P 币余额', 'en' => 'P-Coin Balance', 'ru' => 'Баланс P-монет'],
        'account_role' => ['zh' => '社区身份', 'en' => 'Community Role', 'ru' => 'Роль'],
        'account_joined' => ['zh' => '加入时间', 'en' => 'Joined', 'ru' => 'Дата регистрации'],
        'account_status' => ['zh' => '账号状态', 'en' => 'Account Status', 'ru' => 'Статус аккаунта'],
        'account_inbox_hint' => ['zh' => '查看通知与站内消息', 'en' => 'Your notifications and messages', 'ru' => 'Уведомления и сообщения'],
        'account_support_hint' => ['zh' => '有问题，随时联系管理团队', 'en' => 'Get help from our team', 'ru' => 'Помощь команды форума'],
        'account_recent' => ['zh' => '最近发布的主题', 'en' => 'Your Recent Topics', 'ru' => 'Ваши последние темы'],
        'account_no_topics' => ['zh' => '还没有发布过主题', 'en' => 'No topics yet', 'ru' => 'У вас пока нет тем'],
        'account_join_discussion' => ['zh' => '去论坛发现感兴趣的讨论', 'en' => 'Find a conversation in the forum', 'ru' => 'Найдите интересное обсуждение'],
        'profile_intro' => ['zh' => '让社区认识你，管理头像、个人简介与通知偏好。', 'en' => 'Make yourself at home. Update your avatar, bio and preferences.', 'ru' => 'Расскажите о себе: настройте аватар, описание и уведомления.'],
        'profile_public_intro' => ['zh' => '认识社区成员，一起参与有意思的讨论。', 'en' => 'Meet a community member and join the conversation.', 'ru' => 'Знакомьтесь с участниками и присоединяйтесь к обсуждениям.'],
        'profile_identity' => ['zh' => '展示在社区的你', 'en' => 'Your Community Profile', 'ru' => 'Ваш профиль в сообществе'],
        'profile_avatar_hint' => ['zh' => '支持 JPG、PNG、GIF、WEBP，大小不超过 2 MB。', 'en' => 'JPG, PNG, GIF or WEBP. Maximum 2 MB.', 'ru' => 'JPG, PNG, GIF или WEBP. Не более 2 МБ.'],
        'profile_bio_placeholder' => ['zh' => '介绍一下自己，聊聊你的兴趣或正在关注的话题。', 'en' => 'A little about you, your interests or what you are exploring.', 'ru' => 'Расскажите о себе, своих интересах и любимых темах.'],
        'profile_bio_hint' => ['zh' => '这段简介会展示在你的个人资料页。', 'en' => 'This bio appears on your profile page.', 'ru' => 'Описание отображается на странице вашего профиля.'],
        'profile_color_hint' => ['zh' => '选择你在社区中的昵称颜色。', 'en' => 'Choose how your name appears in the community.', 'ru' => 'Выберите цвет имени в сообществе.'],
        'profile_notifications' => ['zh' => '通知偏好', 'en' => 'Notification Preferences', 'ru' => 'Настройки уведомлений'],
        'profile_save_hint' => ['zh' => '修改完成后，记得保存。', 'en' => 'Save when you are ready.', 'ru' => 'Не забудьте сохранить изменения.'],
        'profile_save' => ['zh' => '保存修改', 'en' => 'Save Changes', 'ru' => 'Сохранить изменения'],
        'profile_manage' => ['zh' => '前往管理', 'en' => 'Manage', 'ru' => 'Настроить'],
        'profile_security_hint' => ['zh' => '需要修改密码？前往账号安全页面完成验证与修改。', 'en' => 'Need a new password? Visit account security to verify and update it.', 'ru' => 'Для смены пароля перейдите в раздел безопасности аккаунта.'],

        // ---- member/index.php ----
        'mi_avatar_change'   => ['zh' => '点击更换头像', 'en' => 'Click to change avatar', 'ru' => 'Нажмите, чтобы сменить аватар'],
        'mi_avatar_set'      => ['zh' => '点击设置头像', 'en' => 'Click to set avatar', 'ru' => 'Нажмите, чтобы установить аватар'],
        'mi_avatar_alt'      => ['zh' => '头像', 'en' => 'Avatar', 'ru' => 'Аватар'],
        'mi_quick_actions'   => ['zh' => '快捷操作', 'en' => 'Quick Actions', 'ru' => 'Быстрые действия'],
        'mi_nav_profile'     => ['zh' => '个人资料', 'en' => 'Profile', 'ru' => 'Профиль'],
        'mi_nav_trial'       => ['zh' => '试用中心', 'en' => 'Trial Center', 'ru' => 'Центр пробных версий'],
        'mi_nav_activate'    => ['zh' => '激活VIP', 'en' => 'Activate VIP', 'ru' => 'Активация VIP'],
        'mi_nav_invite'      => ['zh' => '我的邀请码', 'en' => 'My Invite Codes', 'ru' => 'Мои инвайт-коды'],
        'mi_nav_tickets'     => ['zh' => '工单中心', 'en' => 'Support Tickets', 'ru' => 'Центр тикетов'],
        'mi_nav_forum_enter' => ['zh' => '进入论坛', 'en' => 'Go to Forum', 'ru' => 'Перейти на форум'],
        'mi_nav_roulette'    => ['zh' => '幸运轮盘', 'en' => 'Lucky Roulette', 'ru' => 'Колесо фортуны'],
        'mi_nav_wallet'      => ['zh' => 'P币钱包', 'en' => 'P-Coin Wallet', 'ru' => 'Кошелёк P-монет'],
        'mi_nav_shop'        => ['zh' => '工坊商店', 'en' => 'Workshop Store', 'ru' => 'Магазин мастерской'],
        'mi_my_vip'          => ['zh' => '我的VIP', 'en' => 'My VIP', 'ru' => 'Мой VIP'],
        'mi_vip_global'      => ['zh' => '全局VIP', 'en' => 'Global VIP', 'ru' => 'Глобальный VIP'],
        'mi_vip_until'       => ['zh' => '(至{date})', 'en' => '(until {date})', 'ru' => '(до {date})'],
        'mi_vip_lifetime'    => ['zh' => '(永久)', 'en' => '(Lifetime)', 'ru' => '(навсегда)'],
        'mi_vip_none'        => ['zh' => '无任何VIP', 'en' => 'No active VIP', 'ru' => 'Нет активного VIP'],
        'mi_account_info'    => ['zh' => '账户信息', 'en' => 'Account Info', 'ru' => 'Информация об аккаунте'],
        'mi_label_username'  => ['zh' => '用户名：', 'en' => 'Username: ', 'ru' => 'Имя пользователя: '],
        'mi_label_email'     => ['zh' => '邮箱：', 'en' => 'Email: ', 'ru' => 'Email: '],
        'mi_label_role'      => ['zh' => '角色：', 'en' => 'Role: ', 'ru' => 'Роль: '],
        'mi_label_registered'=> ['zh' => '注册时间：', 'en' => 'Registered: ', 'ru' => 'Дата регистрации: '],
        'mi_label_status'    => ['zh' => '状态：', 'en' => 'Status: ', 'ru' => 'Статус: '],
        'mi_status_active'   => ['zh' => '正常', 'en' => 'Active', 'ru' => 'Активен'],

        // ---- member/profile.php ----
        'mp_user_not_found'  => ['zh' => '用户不存在', 'en' => 'User not found', 'ru' => 'Пользователь не найден'],
        'mp_profile_updated' => ['zh' => '资料已更新', 'en' => 'Profile updated', 'ru' => 'Профиль обновлён'],
        'mp_profile'         => ['zh' => '个人资料', 'en' => 'Profile', 'ru' => 'Профиль'],
        'mp_mine'            => ['zh' => '我的资料', 'en' => 'My Profile', 'ru' => 'Мой профиль'],
        'mp_user'            => ['zh' => '用户资料', 'en' => 'User Profile', 'ru' => 'Профиль пользователя'],
        'mp_avatar_alt'      => ['zh' => '头像', 'en' => 'Avatar', 'ru' => 'Аватар'],
        'mp_no_bio'          => ['zh' => '暂无简介', 'en' => 'No bio yet', 'ru' => 'Описания пока нет'],
        'mp_joined'          => ['zh' => '加入时间：', 'en' => 'Joined: ', 'ru' => 'Дата регистрации: '],
        'mp_edit_profile'    => ['zh' => '编辑资料', 'en' => 'Edit Profile', 'ru' => 'Редактировать профиль'],
        'mp_label_avatar'    => ['zh' => '头像', 'en' => 'Avatar', 'ru' => 'Аватар'],
        'mp_label_bio'       => ['zh' => '个人简介', 'en' => 'Bio', 'ru' => 'О себе'],
        'mp_label_color'     => ['zh' => '用户名颜色', 'en' => 'Username Color', 'ru' => 'Цвет имени'],
        'mp_save'            => ['zh' => '保存', 'en' => 'Save', 'ru' => 'Сохранить'],

        // ---- member/tickets.php ----
        'mt_submitted'       => ['zh' => '工单已提交', 'en' => 'Ticket submitted', 'ru' => 'Тикет отправлен'],
        'mt_err_empty'       => ['zh' => '主题和内容不能为空', 'en' => 'Subject and message cannot be empty', 'ru' => 'Тема и сообщение не могут быть пустыми'],
        'mt_title'           => ['zh' => '工单中心 - PTR 社区', 'en' => 'Support Tickets - PTR Community', 'ru' => 'Центр тикетов - Сообщество PTR'],
        'mt_nav'             => ['zh' => '工单中心', 'en' => 'Support Tickets', 'ru' => 'Центр тикетов'],
        'mt_back'            => ['zh' => '← 返回', 'en' => '← Back', 'ru' => '← Назад'],
        'mt_create'          => ['zh' => '创建工单', 'en' => 'Create Ticket', 'ru' => 'Создать тикет'],
        'mt_subject_ph'      => ['zh' => '主题', 'en' => 'Subject', 'ru' => 'Тема'],
        'mt_type_support'    => ['zh' => '技术支持', 'en' => 'Technical Support', 'ru' => 'Техническая поддержка'],
        'mt_type_unbind'     => ['zh' => '申请解绑', 'en' => 'Unbind Request', 'ru' => 'Запрос на отвязку'],
        'mt_type_other'      => ['zh' => '其他', 'en' => 'Other', 'ru' => 'Другое'],
        'mt_all_admins'      => ['zh' => '所有管理员', 'en' => 'All administrators', 'ru' => 'Все администраторы'],
        'mt_submit'          => ['zh' => '提交', 'en' => 'Submit', 'ru' => 'Отправить'],
        'mt_my_tickets'      => ['zh' => '我的工单', 'en' => 'My Tickets', 'ru' => 'Мои тикеты'],
        'mt_empty'           => ['zh' => '暂无工单。', 'en' => 'No tickets yet.', 'ru' => 'Тикетов пока нет.'],

        // ---- member/shop.php ----
        'ms_buy_ok'          => ['zh' => '购买成功！获取码：<code>{code}</code>', 'en' => 'Purchase successful! Redemption code: <code>{code}</code>', 'ru' => 'Покупка успешна! Код получения: <code>{code}</code>'],
        'ms_err_balance'     => ['zh' => 'P币不足', 'en' => 'Not enough P-Coins', 'ru' => 'Недостаточно P-монет'],
        'ms_err_item'        => ['zh' => '商品不存在或未审核', 'en' => 'Item not found or not approved', 'ru' => 'Товар не найден или не одобрен'],
        'ms_title'           => ['zh' => '工坊商店', 'en' => 'Workshop Store', 'ru' => 'Магазин мастерской'],
        'ms_back'            => ['zh' => '← 返回', 'en' => '← Back', 'ru' => '← Назад'],
        'ms_price'           => ['zh' => '价格：{n} P币', 'en' => 'Price: {n} P-Coins', 'ru' => 'Цена: {n} P-монет'],
        'ms_is_author'       => ['zh' => '您是作者，内容如下：', 'en' => 'You are the author. Content:', 'ru' => 'Вы автор товара. Содержимое:'],
        'ms_purchased'       => ['zh' => '您已购买，获取码：', 'en' => 'Already purchased. Redemption code:', 'ru' => 'Уже куплено. Код получения:'],
        'ms_buy'             => ['zh' => '购买', 'en' => 'Buy', 'ru' => 'Купить'],

        // ---- member/invite.php ----
        'minv_title'         => ['zh' => '我的邀请码', 'en' => 'My Invite Codes', 'ru' => 'Мои инвайт-коды'],
        'minv_back'          => ['zh' => '← 返回', 'en' => '← Back', 'ru' => '← Назад'],
        'minv_received'      => ['zh' => '收到的专属邀请码', 'en' => 'Your Exclusive Invite Codes', 'ru' => 'Персональные инвайт-коды'],
        'minv_empty'         => ['zh' => '暂无邀请码', 'en' => 'No invite codes yet', 'ru' => 'Пока нет инвайт-кодов'],
        'minv_th_code'       => ['zh' => '邀请码', 'en' => 'Invite Code', 'ru' => 'Инвайт-код'],
        'minv_th_status'     => ['zh' => '状态', 'en' => 'Status', 'ru' => 'Статус'],
        'minv_th_used_by'    => ['zh' => '使用者', 'en' => 'Used By', 'ru' => 'Использовал'],
        'minv_th_issued'     => ['zh' => '下发时间', 'en' => 'Issued At', 'ru' => 'Дата выдачи'],
        'minv_unused'        => ['zh' => '未使用', 'en' => 'Unused', 'ru' => 'Не использован'],
        'minv_used'          => ['zh' => '已使用', 'en' => 'Used', 'ru' => 'Использован'],

        // ---- member/roulette.php ----
        'mr_no_prizes'    => ['zh' => '暂无奖项', 'en' => 'No prizes available', 'ru' => 'Призы отсутствуют'],
        'mr_win_empty'    => ['zh' => '很遗憾，本次未中奖', 'en' => 'Too bad, no win this time', 'ru' => 'Увы, в этот раз вы не выиграли'],
        'mr_win_vip'      => ['zh' => '恭喜！获得VIP奖励', 'en' => 'Congratulations! You won a VIP reward', 'ru' => 'Поздравляем! Вы получили VIP-награду'],
        'mr_win_invite'   => ['zh' => '恭喜！获得邀请码：{code}', 'en' => 'Congratulations! You won an invite code: {code}', 'ru' => 'Поздравляем! Вы получили инвайт-код: {code}'],
        'mr_win_pcoin'    => ['zh' => '恭喜！获得 {n} P币', 'en' => 'Congratulations! You won {n} P-Coins', 'ru' => 'Поздравляем! Вы получили {n} P-коинов'],
        'mr_title'        => ['zh' => '幸运轮盘', 'en' => 'Lucky Wheel', 'ru' => 'Колесо удачи'],
        'mr_back'         => ['zh' => '返回', 'en' => 'Back', 'ru' => 'Назад'],
        'mr_today_count'  => ['zh' => '今日已抽 {n} / {m} 次', 'en' => 'Spins today: {n} / {m}', 'ru' => 'Прокруток сегодня: {n} / {m}'],
        'mr_spin'         => ['zh' => '开始抽奖', 'en' => 'Spin Now', 'ru' => 'Крутить'],
        'mr_limit_reached'=> ['zh' => '今日抽奖次数已用完，明天再来吧！', 'en' => "You've used up all your spins today. Come back tomorrow!", 'ru' => 'Вы использовали все прокрутки на сегодня. Возвращайтесь завтра!'],

        // ---- member/coins.php ----
        'mc_title'         => ['zh' => '我的 P币', 'en' => 'My P-Coins', 'ru' => 'Мои P-коины'],
        'mc_wallet'        => ['zh' => 'P币钱包', 'en' => 'P-Coin Wallet', 'ru' => 'Кошелёк P-коинов'],
        'mc_back'          => ['zh' => '返回', 'en' => 'Back', 'ru' => 'Назад'],
        'mc_balance'       => ['zh' => '余额：{n} P币', 'en' => 'Balance: {n} P-Coins', 'ru' => 'Баланс: {n} P-коинов'],
        'mc_redeem_title'  => ['zh' => '兑换 P币卡', 'en' => 'Redeem a P-Coin Card', 'ru' => 'Обмен карты P-коинов'],
        'mc_card_ph'       => ['zh' => '输入兑换卡号', 'en' => 'Enter card number', 'ru' => 'Введите номер карты'],
        'mc_redeem_btn'    => ['zh' => '兑换', 'en' => 'Redeem', 'ru' => 'Обменять'],
        'mc_redeem_success'=> ['zh' => '成功兑换 {n} P币！', 'en' => 'Successfully redeemed {n} P-Coins!', 'ru' => 'Успешно обменяно: {n} P-коинов!'],
        'mc_invalid_card'  => ['zh' => '无效的兑换卡', 'en' => 'Invalid redemption card', 'ru' => 'Недействительная карта обмена'],

        // ---- member/trial.php ----
        'mtr_title'               => ['zh' => '试用中心', 'en' => 'Trial Center', 'ru' => 'Центр пробных периодов'],
        'mtr_back_member'         => ['zh' => '返回用户中心', 'en' => 'Back to Account', 'ru' => 'Вернуться в кабинет'],
        'mtr_days_label'          => ['zh' => '试用天数', 'en' => 'Trial length', 'ru' => 'Длительность пробы'],
        'mtr_max_label'           => ['zh' => '每应用最大试用次数', 'en' => 'Max trials per app', 'ru' => 'Максимум проб на приложение'],
        'mtr_available_label'     => ['zh' => '可试用应用', 'en' => 'Apps available for trial', 'ru' => 'Приложений доступно для пробы'],
        'mtr_current_trial'       => ['zh' => '当前试用中：', 'en' => 'Currently trialing:', 'ru' => 'Текущий пробный период:'],
        'mtr_expire_time'         => ['zh' => '到期时间', 'en' => 'Expiry', 'ru' => 'Действует до'],
        'mtr_device'              => ['zh' => '绑定设备：', 'en' => 'Bound device:', 'ru' => 'Привязка устройства:'],
        'mtr_bound'               => ['zh' => '已绑定', 'en' => 'Bound', 'ru' => 'привязано'],
        'mtr_unbound'             => ['zh' => '未绑定', 'en' => 'Not bound', 'ru' => 'не привязано'],
        'mtr_choose_app'          => ['zh' => '选择试用应用', 'en' => 'Choose an App to Trial', 'ru' => 'Выберите приложение для пробы'],
        'mtr_no_apps'             => ['zh' => '暂无可试用的应用，请联系管理员', 'en' => 'No apps available for trial. Please contact the administrator', 'ru' => 'Нет приложений для пробного периода. Обратитесь к администратору'],
        'mtr_active_notice'       => ['zh' => '您已有进行中的试用，请等待过期后再申请新的试用', 'en' => 'You already have an active trial. Please wait for it to expire before applying for a new one', 'ru' => 'У вас уже есть активный пробный период. Дождитесь его окончания, прежде чем подать новую заявку'],
        'mtr_no_desc'             => ['zh' => '暂无描述', 'en' => 'No description', 'ru' => 'Описание отсутствует'],
        'mtr_used_count'          => ['zh' => '已试用 {n}/{m} 次', 'en' => 'Trials used: {n}/{m}', 'ru' => 'Использовано проб: {n}/{m}'],
        'mtr_confirm_trial'       => ['zh' => '确认申请试用「{name}」？将获得 {n} 天试用期', 'en' => 'Start a {n}-day trial for "{name}"?', 'ru' => 'Запустить пробный период на {n} дн. для "{name}"?'],
        'mtr_start_btn'           => ['zh' => '立即试用', 'en' => 'Start Trial', 'ru' => 'Начать пробу'],
        'mtr_used_up'             => ['zh' => '次数已用完', 'en' => 'No trials left', 'ru' => 'Пробы закончились'],
        'mtr_history_title'       => ['zh' => '试用记录', 'en' => 'Trial History', 'ru' => 'История пробных периодов'],
        'mtr_no_history'          => ['zh' => '暂无试用记录', 'en' => 'No trial records yet', 'ru' => 'Записей пока нет'],
        'mtr_th_app'              => ['zh' => '应用', 'en' => 'App', 'ru' => 'Приложение'],
        'mtr_th_attempt'          => ['zh' => '第几次', 'en' => 'Attempt', 'ru' => 'Попытка'],
        'mtr_th_start'            => ['zh' => '开始时间', 'en' => 'Started at', 'ru' => 'Начало'],
        'mtr_th_status'           => ['zh' => '状态', 'en' => 'Status', 'ru' => 'Статус'],
        'mtr_attempt_n'           => ['zh' => '第 {n} 次', 'en' => 'Attempt {n}', 'ru' => 'Попытка {n}'],
        'mtr_status_active'       => ['zh' => '进行中', 'en' => 'Active', 'ru' => 'Активен'],
        'mtr_status_expired'      => ['zh' => '已过期', 'en' => 'Expired', 'ru' => 'Истёк'],
        'mtr_app_not_allowed'     => ['zh' => '该应用不在试用范围内', 'en' => 'This app is not available for trial', 'ru' => 'Это приложение недоступно для пробного периода'],
        'mtr_max_trials'          => ['zh' => '您已试用过该应用 {n} 次，无法再次试用', 'en' => 'You have already trialed this app {n} times and cannot trial it again', 'ru' => 'Вы уже использовали пробный период для этого приложения {n} раз, повторно он недоступен'],
        'mtr_active_trial_exists' => ['zh' => '您已有正在进行的试用（{name}），请等待过期后再试', 'en' => 'You already have an active trial ({name}). Please wait for it to expire', 'ru' => 'У вас уже есть активный пробный период ({name}). Дождитесь его окончания'],
        'mtr_trial_success'       => ['zh' => '试用申请成功！试用期至 {date}（{n}天）', 'en' => 'Trial activated! Valid until {date} ({n} days)', 'ru' => 'Пробный период активирован! Действует до {date} ({n} дн.)'],

        // ---- member/workshop.php ----
        'mw_title'           => ['zh' => '创意工坊', 'en' => 'Creative Workshop', 'ru' => 'Творческая мастерская'],
        'mw_back'            => ['zh' => '返回', 'en' => 'Back', 'ru' => 'Назад'],
        'mw_upload_title'    => ['zh' => '上传作品', 'en' => 'Upload a Work', 'ru' => 'Загрузить работу'],
        'mw_ph_title'        => ['zh' => '作品标题', 'en' => 'Work title', 'ru' => 'Название работы'],
        'mw_ph_desc'         => ['zh' => '描述', 'en' => 'Description', 'ru' => 'Описание'],
        'mw_ph_price'        => ['zh' => '售价 (P币)', 'en' => 'Price (P-Coins)', 'ru' => 'Цена (P-коины)'],
        'mw_ph_content'      => ['zh' => '明文内容', 'en' => 'Plain-text content', 'ru' => 'Содержимое (открытый текст)'],
        'mw_submit'          => ['zh' => '提交审核', 'en' => 'Submit for Review', 'ru' => 'Отправить на проверку'],
        'mw_submitted'       => ['zh' => '作品已提交审核', 'en' => 'Your work has been submitted for review', 'ru' => 'Работа отправлена на проверку'],
        'mw_required_fields' => ['zh' => '标题和内容不能为空', 'en' => 'Title and content cannot be empty', 'ru' => 'Заголовок и содержимое не могут быть пустыми'],

        // ---- member/activate.php ----
        'ma_title'         => ['zh' => '激活VIP', 'en' => 'Activate VIP', 'ru' => 'Активация VIP'],
        'ma_back'          => ['zh' => '返回', 'en' => 'Back', 'ru' => 'Назад'],
        'ma_enter_code'    => ['zh' => '输入激活码', 'en' => 'Enter activation code', 'ru' => 'Введите код активации'],
        'ma_activate_btn'  => ['zh' => '激活', 'en' => 'Activate', 'ru' => 'Активировать'],
        'ma_invalid_card'  => ['zh' => '激活码无效或已使用', 'en' => 'Invalid or already used activation code', 'ru' => 'Неверный или уже использованный код активации'],
        'ma_not_vip_card'  => ['zh' => '该卡密不是VIP卡', 'en' => 'This card is not a VIP card', 'ru' => 'Эта карта не является VIP-картой'],
        'ma_success'       => ['zh' => 'VIP激活成功！', 'en' => 'VIP activated successfully!', 'ru' => 'VIP успешно активирован!'],

        // ---- 信息箱 / 论坛公告 ----
        'msg_inbox'              => ['zh' => '信息箱', 'en' => 'Inbox', 'ru' => 'Сообщения'],
        'msg_title'              => ['zh' => '我的信息', 'en' => 'My Messages', 'ru' => 'Мои сообщения'],
        'msg_empty'              => ['zh' => '暂无信息', 'en' => 'No messages yet', 'ru' => 'Сообщений пока нет'],
        'msg_unread'             => ['zh' => '未读', 'en' => 'Unread', 'ru' => 'Непрочитано'],
        'msg_mark_all_read'      => ['zh' => '全部标为已读', 'en' => 'Mark all as read', 'ru' => 'Отметить все как прочитанные'],
        'msg_all_read_done'      => ['zh' => '已全部标为已读', 'en' => 'All messages marked as read', 'ru' => 'Все сообщения отмечены как прочитанные'],
        'msg_from_system'        => ['zh' => '系统消息', 'en' => 'System', 'ru' => 'Система'],
        'msg_back'               => ['zh' => '返回', 'en' => 'Back', 'ru' => 'Назад'],
        'msg_back_list'          => ['zh' => '返回信息箱', 'en' => 'Back to Inbox', 'ru' => 'Назад к сообщениям'],
        'msg_open'               => ['zh' => '查看', 'en' => 'View', 'ru' => 'Открыть'],
        'msg_related'            => ['zh' => '相关入口', 'en' => 'Related', 'ru' => 'Подробнее'],
        'msg_not_found'          => ['zh' => '信息不存在', 'en' => 'Message not found', 'ru' => 'Сообщение не найдено'],
        'msg_email_setting'      => ['zh' => '信息邮件通知', 'en' => 'Email notifications', 'ru' => 'Уведомления по почте'],
        'msg_email_setting_desc' => ['zh' => '开启后，收到站内信息时会同步发送邮件提醒', 'en' => 'Receive an email when you get a new in-site message', 'ru' => 'Получать письмо при новом сообщении на сайте'],
        'msg_saved'              => ['zh' => '设置已保存', 'en' => 'Settings saved', 'ru' => 'Настройки сохранены'],
        'msg_type_account'       => ['zh' => '账号', 'en' => 'Account', 'ru' => 'Аккаунт'],
        'msg_type_ticket'        => ['zh' => '工单', 'en' => 'Ticket', 'ru' => 'Тикет'],
        'msg_type_admin'         => ['zh' => '管理员', 'en' => 'Admin', 'ru' => 'Админ'],
        'forum_announcements'    => ['zh' => '论坛公告', 'en' => 'Announcements', 'ru' => 'Объявления'],
        'auth_err_csrf'          => ['zh' => '页面已过期，请刷新后重试', 'en' => 'Page expired, please refresh and retry', 'ru' => 'Страница устарела, обновите и повторите'],
        'auth_err_rate'          => ['zh' => '操作过于频繁，请稍后再试', 'en' => 'Too many attempts, please try again later', 'ru' => 'Слишком много попыток, попробуйте позже'],
        'auth_err_param'         => ['zh' => '参数格式错误', 'en' => 'Invalid request parameters', 'ru' => 'Некорректные параметры запроса'],
        'reg_username_invalid'   => ['zh' => '用户名需为 2-20 位字母、数字、下划线或中文', 'en' => 'Username must be 2-20 letters, numbers, underscore or Chinese', 'ru' => 'Имя: 2-20 букв, цифр, подчёркиваний или китайских символов'],
        'reg_password_weak'      => ['zh' => '密码至少 8 位，且需同时包含字母和数字', 'en' => 'Password must be at least 8 characters with letters and numbers', 'ru' => 'Пароль: не менее 8 символов, буквы и цифры'],

        // ---- 语言切换 ----
        'lang_switch'              => ['zh' => '切换语言', 'en' => 'Switch language', 'ru' => 'Сменить язык'],

        // ---- 邮箱验证码冷却 / 通用 ----
        'auth_forgot'              => ['zh' => '忘记密码？', 'en' => 'Forgot password?', 'ru' => 'Забыли пароль?'],
        'auth_code_cooldown'       => ['zh' => '验证码已发送，请 {s} 秒后再试', 'en' => 'Code sent, please wait {s}s before retrying', 'ru' => 'Код отправлен, повторите через {s} с.'],
        'auth_send_code_again'     => ['zh' => '重新发送验证码', 'en' => 'Resend code', 'ru' => 'Отправить код ещё раз'],
        'auth_send_code_countdown' => ['zh' => '重新发送（{s}秒）', 'en' => 'Resend ({s}s)', 'ru' => 'Ещё раз ({s} с)'],
        'auth_change_email'        => ['zh' => '更换邮箱', 'en' => 'Change email', 'ru' => 'Изменить email'],
        'auth_sending'             => ['zh' => '发送中...', 'en' => 'Sending...', 'ru' => 'Отправка...'],
        'auth_submitting'          => ['zh' => '提交中...', 'en' => 'Submitting...', 'ru' => 'Отправка...'],
        'auth_new_password'        => ['zh' => '新密码', 'en' => 'New password', 'ru' => 'Новый пароль'],
        'auth_confirm_password'    => ['zh' => '确认新密码', 'en' => 'Confirm new password', 'ru' => 'Подтвердите новый пароль'],
        'auth_pw_mismatch'         => ['zh' => '两次输入的密码不一致', 'en' => 'Passwords do not match', 'ru' => 'Пароли не совпадают'],

        // ---- 找回账号 / 重置密码 ----
        'forgot_title'             => ['zh' => '找回账号 / 重置密码', 'en' => 'Recover Account / Reset Password', 'ru' => 'Восстановление аккаунта / Сброс пароля'],
        'forgot_desc'              => ['zh' => '输入注册时绑定的邮箱，我们会向该邮箱发送验证码用于重置密码。', 'en' => 'Enter the email bound to your account and we will send a verification code to reset your password.', 'ru' => 'Укажите email аккаунта — мы отправим код для сброса пароля.'],
        'forgot_reset_btn'         => ['zh' => '重置密码', 'en' => 'Reset Password', 'ru' => 'Сбросить пароль'],
        'reset_email_not_found'    => ['zh' => '该邮箱未注册或未绑定账号', 'en' => 'This email is not registered', 'ru' => 'Этот email не зарегистрирован'],
        'reset_email_unavailable'  => ['zh' => '该邮箱对应的账号当前不可用，请联系管理员', 'en' => 'The account for this email is unavailable, please contact the administrator', 'ru' => 'Аккаунт с этим email недоступен, обратитесь к администратору'],
        'reset_done'               => ['zh' => '密码已重置，请使用新密码登录', 'en' => 'Password reset. Please sign in with your new password.', 'ru' => 'Пароль сброшен. Войдите с новым паролем.'],
        'reset_back_email'         => ['zh' => '返回重新输入邮箱', 'en' => 'Use another email', 'ru' => 'Указать другой email'],
        'reset_new_password_ph'    => ['zh' => '新密码（至少8位，含字母和数字）', 'en' => 'New password (8+ chars, letters & numbers)', 'ru' => 'Новый пароль (от 8 символов, буквы и цифры)'],

        // ---- 修改密码 member/security.php ----
        'sec_title'                => ['zh' => '修改密码', 'en' => 'Change Password', 'ru' => 'Смена пароля'],
        'sec_nav'                  => ['zh' => '修改密码', 'en' => 'Change password', 'ru' => 'Смена пароля'],
        'sec_desc'                 => ['zh' => '修改密码前需要通过账号绑定的邮箱验证身份。', 'en' => 'Verify your identity via your bound email before changing the password.', 'ru' => 'Перед сменой пароля подтвердите личность через привязанный email.'],
        'sec_email'                => ['zh' => '绑定邮箱', 'en' => 'Bound email', 'ru' => 'Привязанный email'],
        'sec_send'                 => ['zh' => '发送验证码到邮箱', 'en' => 'Send code to email', 'ru' => 'Отправить код на email'],
        'sec_sent'                 => ['zh' => '验证码已发送至 ', 'en' => 'Verification code sent to ', 'ru' => 'Код отправлен на '],
        'sec_submit'               => ['zh' => '确认修改密码', 'en' => 'Confirm New Password', 'ru' => 'Подтвердить смену пароля'],
        'sec_updated'              => ['zh' => '密码修改成功，请牢记新密码', 'en' => 'Password changed successfully', 'ru' => 'Пароль успешно изменён'],
        'sec_no_email'             => ['zh' => '当前账号未绑定邮箱，无法通过邮箱验证修改密码，请联系管理员。', 'en' => 'No email is bound to this account, so the password cannot be changed via email verification. Please contact the administrator.', 'ru' => 'К аккаунту не привязан email — смена пароля по коду недоступна. Обратитесь к администратору.'],
        'sec_need_code'            => ['zh' => '请先获取邮箱验证码（验证码 5 分钟内有效）', 'en' => 'Please request an email code first (valid for 5 minutes)', 'ru' => 'Сначала запросите код из email (действует 5 минут)'],
        'sec_cancel'               => ['zh' => '取消并返回', 'en' => 'Cancel', 'ru' => 'Отмена'],
        'sec_back_member'          => ['zh' => '返回用户中心', 'en' => 'Back to account', 'ru' => 'Назад в кабинет'],

        // ---- 官网首页 ----
        'home_eyebrow' => ['zh' => 'Tpsno 社区论坛', 'en' => 'Tpsno Community Forum', 'ru' => 'Форум сообщества Tpsno'],
        'home_desc' => ['zh' => '在 Tpsno，发现有价值的讨论，分享经验与资源，和志同道合的人保持交流。', 'en' => 'Discover thoughtful discussions, share experience and resources, and connect with people who share your interests.', 'ru' => 'Находите интересные обсуждения, делитесь опытом и ресурсами, общайтесь с единомышленниками.'],
        'home_cta_forum'           => ['zh' => '进入论坛', 'en' => 'Enter Forum', 'ru' => 'Перейти на форум'],
        'home_cta_register'        => ['zh' => '注册账号', 'en' => 'Create Account', 'ru' => 'Регистрация'],
        'home_cta_member'          => ['zh' => '进入用户中心', 'en' => 'Account Center', 'ru' => 'Личный кабинет'],
        'home_feat1_title' => ['zh' => '论坛公告', 'en' => 'Community Updates', 'ru' => 'Новости сообщества'],
        'home_feat1_desc' => ['zh' => '关注社区公告与最新动态，及时了解论坛的重要消息。', 'en' => 'Keep up with community announcements and the latest forum updates.', 'ru' => 'Следите за объявлениями сообщества и новостями форума.'],
        'home_feat2_title'         => ['zh' => '社区论坛', 'en' => 'Community Forum', 'ru' => 'Сообщество'],
        'home_feat2_desc'          => ['zh' => '分区与板块清晰分类，支持匿名发帖、附件与互动回复。', 'en' => 'Clear sections and boards with anonymous posting, attachments and replies.', 'ru' => 'Разделы и темы, анонимные посты, вложения и ответы.'],
        'home_feat3_title'         => ['zh' => '账号与验证', 'en' => 'Account & Verification', 'ru' => 'Аккаунт и проверка'],
        'home_feat3_desc'          => ['zh' => '邮箱验证码注册、找回密码与修改密码，保护你的账号安全。', 'en' => 'Email-code signup, password recovery and password change keep your account safe.', 'ru' => 'Регистрация и смена пароля по коду из email.'],
        'home_feat4_title'         => ['zh' => '在线商城', 'en' => 'Online Store', 'ru' => 'Магазин'],
        'home_feat4_desc'          => ['zh' => '卡密与会员套餐在线购买，支付后自动发货。', 'en' => 'Buy cards and VIP plans online with automatic delivery.', 'ru' => 'Карты и VIP-планы с автоматической выдачей.'],
        'home_forum_title'         => ['zh' => '最新讨论', 'en' => 'Latest Discussions', 'ru' => 'Последние обсуждения'],
        'home_forum_more'          => ['zh' => '查看全部 →', 'en' => 'View all →', 'ru' => 'Все обсуждения →'],
        'home_forum_empty'         => ['zh' => '论坛暂时还没有帖子，来发布第一篇吧。', 'en' => 'No posts yet — be the first to post.', 'ru' => 'Постов пока нет — напишите первый.'],
        'home_stat_members'        => ['zh' => '注册成员', 'en' => 'Members', 'ru' => 'Участники'],
        'home_stat_threads'        => ['zh' => '主题', 'en' => 'Threads', 'ru' => 'Темы'],
        'home_stat_posts'          => ['zh' => '帖子', 'en' => 'Posts', 'ru' => 'Сообщения'],
        'home_footer_note'         => ['zh' => '保留所有权利', 'en' => 'All rights reserved', 'ru' => 'Все права защищены'],

        // ---- 论坛 UI 优化 ----
        'forum_title'              => ['zh' => '社区论坛', 'en' => 'Community Forum', 'ru' => 'Форум сообщества'],
        'forum_subtitle'           => ['zh' => '分享经验、交流讨论，欢迎发帖参与。', 'en' => 'Share experience and join the discussion.', 'ru' => 'Делитесь опытом и участвуйте в обсуждениях.'],
        'forum_stat_boards'        => ['zh' => '板块', 'en' => 'Boards', 'ru' => 'Разделы'],
        'forum_stat_threads'       => ['zh' => '主题', 'en' => 'Threads', 'ru' => 'Темы'],
        'forum_stat_posts'         => ['zh' => '帖子', 'en' => 'Posts', 'ru' => 'Сообщения'],
        'forum_stat_members'       => ['zh' => '成员', 'en' => 'Members', 'ru' => 'Участники'],
        'forum_stat_replies'       => ['zh' => '回复', 'en' => 'Replies', 'ru' => 'Ответы'],
        'forum_board_threads'      => ['zh' => '主题', 'en' => 'Threads', 'ru' => 'Темы'],
        'forum_board_replies'      => ['zh' => '回复', 'en' => 'Replies', 'ru' => 'Ответы'],
        'forum_board_no_posts'     => ['zh' => '暂无主题', 'en' => 'No threads', 'ru' => 'Тем пока нет'],
        'forum_board_by'           => ['zh' => '创建者：{name}', 'en' => 'Created by {name}', 'ru' => 'Создано: {name}'],
        'forum_last_post'          => ['zh' => '最后发表', 'en' => 'Last post', 'ru' => 'Последнее'],
        'forum_quick_links'        => ['zh' => '快捷入口', 'en' => 'Quick Links', 'ru' => 'Быстрые ссылки'],
        'forum_link_profile'       => ['zh' => '个人资料', 'en' => 'Profile', 'ru' => 'Профиль'],
        'forum_link_security'      => ['zh' => '修改密码', 'en' => 'Change Password', 'ru' => 'Смена пароля'],
        'forum_guest_cta'          => ['zh' => '登录后即可发帖与回复', 'en' => 'Sign in to post and reply', 'ru' => 'Войдите, чтобы писать и отвечать'],
        'forum_section_empty'      => ['zh' => '该分区暂无板块', 'en' => 'No boards in this section', 'ru' => 'В этом разделе пока нет тем'],

        // ---- 板块 / 帖子 UI 优化 ----
        'board_new_thread_btn'     => ['zh' => '发布新帖', 'en' => 'New Thread', 'ru' => 'Новая тема'],
        'board_col_topic'          => ['zh' => '主题', 'en' => 'Topic', 'ru' => 'Тема'],
        'board_col_author'         => ['zh' => '作者', 'en' => 'Author', 'ru' => 'Автор'],
        'board_col_replies'        => ['zh' => '回复', 'en' => 'Replies', 'ru' => 'Ответы'],
        'board_col_views'          => ['zh' => '浏览', 'en' => 'Views', 'ru' => 'Просмотры'],
        'board_col_last'           => ['zh' => '最后活跃', 'en' => 'Last Activity', 'ru' => 'Активность'],
        'board_no_posts_title'     => ['zh' => '还没有主题', 'en' => 'No threads yet', 'ru' => 'Тем пока нет'],
        'board_no_posts_hint'      => ['zh' => '成为第一个发帖的人吧。', 'en' => 'Be the first to start a discussion.', 'ru' => 'Начните обсуждение первым.'],
        'post_back_board'          => ['zh' => '← 返回板块', 'en' => '← Back to board', 'ru' => '← Назад к разделу'],
        'board_back_forum'         => ['zh' => '← 返回论坛', 'en' => '← Back to forum', 'ru' => '← Назад на форум'],
        'post_views'               => ['zh' => '浏览', 'en' => 'Views', 'ru' => 'Просмотры'],
        'post_like'                => ['zh' => '赞', 'en' => 'Like', 'ru' => 'Нравится'],
        'post_floor'               => ['zh' => '#{n}', 'en' => '#{n}', 'ru' => '#{n}'],
        'post_floor_op'            => ['zh' => '楼主', 'en' => 'OP', 'ru' => 'Автор'],
        'post_reply_count_short'   => ['zh' => '回复', 'en' => 'Replies', 'ru' => 'Ответы'],
    ];
}

// ========== 语言切换器（自动注入） ==========
function lang_switcher_html() {
    $cur = lang_current();
    $list = lang_list();
    $links = '';
    foreach ($list as $code => $label) {
        $url = htmlspecialchars(lang_switch_url($code), ENT_QUOTES, 'UTF-8');
        $active = $code === $cur ? ' langsw-opt-active' : '';
        $check  = $code === $cur ? ' <span class="langsw-check">✓</span>' : '';
        $links .= '<a class="langsw-opt' . $active . '" href="' . $url . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . $check . '</a>';
    }
    $short = htmlspecialchars(lang_short($cur), ENT_QUOTES, 'UTF-8');
    $title = htmlspecialchars(t('lang_switch'), ENT_QUOTES, 'UTF-8');
    return <<<HTML
<style>
.langsw{--langsw-text:rgba(255,255,255,.85);position:relative;display:inline-block;font-size:13px;line-height:1;font-family:inherit;flex-shrink:0}
.langsw-btn{display:inline-flex;align-items:center;gap:6px;height:32px;padding:0 12px;border-radius:9999px;border:0;background:rgba(80,80,80,.10);color:var(--langsw-text);cursor:pointer;font-size:13px;line-height:1;transition:.15s;white-space:nowrap;box-shadow:0 0 0 1px rgba(255,255,255,.065);-webkit-tap-highlight-color:transparent}
.langsw-btn:hover{background:rgba(255,255,255,.045);color:#fff}
.langsw-globe{font-size:14px;line-height:1}
.langsw-caret{font-size:9px;opacity:.55}
.langsw-menu{display:none;position:fixed;top:0;left:0;min-width:148px;background:rgba(16,16,20,.96);border:1px solid rgba(255,255,255,.10);border-radius:14px;padding:6px;box-shadow:0 8px 40px rgba(0,0,0,.55);z-index:2147483000;backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px)}
.langsw-menu.langsw-open{display:block}
.langsw-opt{display:flex!important;align-items:center;justify-content:space-between;gap:14px;padding:10px 12px;border-radius:9px;color:var(--langsw-text);text-decoration:none;white-space:nowrap;margin:0!important;height:auto!important;text-transform:none;letter-spacing:normal;text-shadow:none;font-weight:400;background:transparent!important}
.langsw-opt:hover{background:rgba(255,255,255,.075)!important;color:#fff!important}
.langsw-opt-active{color:#9eb8ff!important;background:rgba(78,125,255,.14)!important}
.langsw-check{font-size:11px}
.langsw-in-nav{vertical-align:middle}
.langsw-float{position:fixed;top:14px;right:14px;z-index:99999}
@media (max-width:768px){
  .langsw-overlay-mobile{position:absolute;top:13px;right:13px;z-index:1002}
  .navbar h2{padding-right:82px}
  header.navbar{gap:8px}
  header.navbar>nav{gap:10px!important;min-width:0;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none}
  header.navbar>nav::-webkit-scrollbar{display:none}
}
</style>
<span id="langsw-widget" class="langsw" title="{$title}">
  <button type="button" class="langsw-btn" aria-haspopup="true" aria-expanded="false">
    <span class="langsw-globe">🌐</span><span class="langsw-label">{$short}</span><span class="langsw-caret">▼</span>
  </button>
</span>
<span id="langsw-menu" class="langsw-menu" role="menu">{$links}</span>
<script>
(function(){
  var w=document.getElementById('langsw-widget');
  var menu=document.getElementById('langsw-menu');
  if(!w||!menu)return;
  // 菜单挂到 body 并用 fixed 定位，避免被导航栏的 overflow / backdrop-filter 裁剪
  if(document.body&&menu.parentNode!==document.body){document.body.appendChild(menu);}
  var btn=w.querySelector('.langsw-btn');
  var opened=false;
  function closeMenu(){if(!opened)return;opened=false;menu.classList.remove('langsw-open');btn.setAttribute('aria-expanded','false');}
  function openMenu(){
    opened=true;
    menu.style.visibility='hidden';
    menu.classList.add('langsw-open');
    var r=btn.getBoundingClientRect();
    var mw=menu.offsetWidth||150,mh=menu.offsetHeight||140;
    var vw=document.documentElement.clientWidth||window.innerWidth;
    var left=Math.min(Math.max(8,r.right-mw),Math.max(8,vw-mw-8));
    var top=r.bottom+8;
    if(top+mh>window.innerHeight-8){top=Math.max(8,r.top-mh-8);}
    menu.style.left=left+'px';
    menu.style.top=top+'px';
    menu.style.visibility='visible';
    btn.setAttribute('aria-expanded','true');
  }
  function toggle(e){e.stopPropagation();e.preventDefault();if(opened){closeMenu();}else{openMenu();}}
  btn.addEventListener('click',toggle);
  btn.addEventListener('touchstart',function(e){e.stopPropagation();},{passive:true});
  menu.addEventListener('click',function(e){e.stopPropagation();});
  document.addEventListener('click',closeMenu);
  document.addEventListener('touchstart',function(e){if(opened&&!menu.contains(e.target)&&!w.contains(e.target))closeMenu();},{passive:true});
  document.addEventListener('keydown',function(e){if(e.key==='Escape')closeMenu();});
  window.addEventListener('resize',closeMenu);
  window.addEventListener('scroll',closeMenu,true);
  function mount(){
    var header=document.querySelector('header.navbar')||document.querySelector('.navbar');
    if(header){
      var nav=header.querySelector('nav');
      if(nav&&!header.querySelector('h2')){nav.insertBefore(w,nav.firstChild);}
      else{header.appendChild(w);}
      w.classList.add('langsw-in-nav');
      if(header.querySelector('h2')){w.classList.add('langsw-overlay-mobile');}
      return;
    }
    document.body.appendChild(w);
    w.classList.add('langsw-float');
  }
  if(document.body){mount();}else{document.addEventListener('DOMContentLoaded',mount);}
})();
</script>
HTML;
}

// 输出缓冲：页面渲染完成后自动注入切换器 + 修正 <html lang>
if (!ob_get_level()) {
    ob_start();
}
register_shutdown_function(function () {
    $html = ob_get_clean();
    if ($html === false || $html === '') return;

    $lang = lang_current();

    // 修正 <html lang="...">
    $html = preg_replace('/(<html[^>]*\slang=")[^"]*(")/i', '${1}' . $lang . '${2}', $html, 1);

    // 仅对 HTML 页面注入（含 </body> 且尚未注入过）
    if (stripos($html, '</body>') !== false) {
        $inject = '';
        if (strpos($html, 'langsw-widget') === false) {
            $inject .= lang_switcher_html() . "\n";
        }
        // 广告位：所有前台页面底部注入
        if (function_exists('ad_slot_html') && function_exists('ad_slot_enabled')
            && ad_slot_enabled() && strpos($html, 'class="ad-slot-wrap"') === false) {
            $inject .= ad_slot_html();
        }
        if ($inject !== '') {
            $html = preg_replace('/<\/body>/i', $inject . "\n</body>", $html, 1);
        }
    }

    echo $html;
});

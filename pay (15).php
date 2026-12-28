<?php
// 直接访问本文件时返回 404，避免核心文件被直连探测
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}
/**
 * 易支付 v2 (RSA) 网关封装 + 订单发货逻辑
 * 说明：本文件同时被用户端商城、支付回调使用，请勿在内部输出任何内容。
 */
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/functions.php';

// ========== 支付配置 ==========
function epay_config() {
    $db = Database::getInstance();
    $cfg = [
        'enabled'               => '0',
        'version'               => 'v2',
        'apiurl'                => '',
        'pid'                   => '',
        'key'                   => '',
        'platform_public_key'   => '',
        'merchant_private_key'  => 'REDACTED_CONFIG_VALUE'
    ];
    try {
        $rows = $db->fetchAll("SELECT `key`, `value` FROM settings WHERE `key` LIKE 'epay_%'");
    } catch (Exception $e) {
        return $cfg;
    }
    foreach ($rows as $r) {
        $k = substr($r['key'], 5); // epay_apiurl -> apiurl
        $cfg[$k] = $r['value'];
    }
    return $cfg;
}

// 当前站点基础 URL（自动识别协议）
function epay_base_url() {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host;
}

// ========== 易支付网关类（RSA 签名版，等价于 EpayCore） ==========
class PayGateway {
    private $apiurl;
    private $pid;
    private $key;
    private $platform_public_key;
    private $merchant_private_key;
    private $version;
    private $sign_type = 'RSA';

    public function __construct($config) {
        $this->apiurl              = rtrim($config['apiurl'] ?? '', '/');
        $this->pid                 = $config['pid'] ?? '';
        $this->key                 = $config['key'] ?? '';
        $this->platform_public_key = $config['platform_public_key'] ?? '';
        $this->merchant_private_key = $config['merchant_private_key'] ?? '';
        $this->version             = ($config['version'] ?? 'v2') === 'v1' ? 'v1' : 'v2';
    }

    // 支付配置是否已就绪（不含 enabled 判断）
    public function isConfigured() {
        if ($this->apiurl === '' || $this->pid === '') return false;
        return $this->version === 'v1' ? ($this->key !== '') : ($this->merchant_private_key !== '');
    }

    // 生成发起支付跳转链接（GET）
    public function getPayLink($params) {
        if ($this->version === 'v1') {
            $params['pid'] = $this->pid;
            $params['sign'] = $this->md5Sign($this->getSignContent($params));
            $params['sign_type'] = 'MD5';
            return $this->apiurl . '/submit.php?' . http_build_query($params);
        }
        $param = $this->buildRequestParam($params);
        return $this->apiurl . '/api/pay/submit?' . http_build_query($param);
    }

    // 回调/返回验签
    public function verify($arr) {
        if (empty($arr) || empty($arr['sign'])) return false;
        if ($this->version === 'v1') {
            $mysign = strtolower($this->md5Sign($this->getSignContent($arr)));
            return $mysign === strtolower((string)$arr['sign']);
        }
        if (empty($arr['timestamp']) || abs(time() - (int)$arr['timestamp']) > 300) return false;
        try {
            return $this->rsaPublicVerify($this->getSignContent($arr), $arr['sign']);
        } catch (Exception $e) {
            return false;
        }
    }

    // 查询订单
    public function queryOrder($trade_no) {
        if ($this->version === 'v1') {
            $url = $this->apiurl . '/api.php?act=order&pid=' . $this->pid
                 . '&key=' . urlencode($this->key) . '&trade_no=' . urlencode($trade_no);
            return json_decode($this->getHttpResponse($url), true);
        }
        $params = $this->buildRequestParam(['trade_no' => $trade_no]);
        $res = $this->getHttpResponse($this->apiurl . '/api/pay/query', http_build_query($params));
        return json_decode($res, true);
    }

    private function buildRequestParam($params) {
        $params['pid'] = $this->pid;
        $params['timestamp'] = (string)time();
        $params['sign'] = $this->rsaPrivateSign($this->getSignContent($params));
        $params['sign_type'] = $this->sign_type;
        return $params;
    }

    private function md5Sign($signstr) {
        return md5($signstr . $this->key);
    }

    private function getSignContent($params) {
        ksort($params);
        $signstr = '';
        foreach ($params as $k => $v) {
            if (is_array($v) || $v === null || trim((string)$v) === '' || $k === 'sign' || $k === 'sign_type') continue;
            $signstr .= '&' . $k . '=' . $v;
        }
        return substr($signstr, 1);
    }

    private function rsaPrivateSign($data) {
        $key = "-----BEGIN PRIVATE KEY-----\n" . wordwrap($this->merchant_private_key, 64, "\n", true) . "\n-----END PRIVATE KEY-----";
        $privatekey = openssl_get_privatekey($key);
        if (!$privatekey) throw new Exception('签名失败，商户私钥错误');
        openssl_sign($data, $sign, $privatekey, OPENSSL_ALGO_SHA256);
        return base64_encode($sign);
    }

    private function rsaPublicVerify($data, $sign) {
        $key = "-----BEGIN PUBLIC KEY-----\n" . wordwrap($this->platform_public_key, 64, "\n", true) . "\n-----END PUBLIC KEY-----";
        $publickey = openssl_get_publickey($key);
        if (!$publickey) throw new Exception('验签失败，平台公钥错误');
        $result = openssl_verify($data, base64_decode($sign), $publickey, OPENSSL_ALGO_SHA256);
        return $result === 1;
    }

    private function getHttpResponse($url, $post = false, $timeout = 10) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        if ($post) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        }
        $response = curl_exec($ch);
        curl_close($ch);
        return $response;
    }
}

// ========== 订单发货（幂等） ==========
function fulfill_order($db, $order, $trade_no = '') {
    // 原子地把订单从 pending 置为 paid，避免重复发货
    $stmt = $db->query(
        "UPDATE orders SET status='paid', trade_no=?, paid_at=NOW() WHERE id=? AND status='pending'",
        [$trade_no, $order['id']]
    );
    if ($stmt->rowCount() <= 0) return false; // 已被处理

    $order = $db->fetch("SELECT * FROM orders WHERE id=?", [$order['id']]);
    $product = $db->fetch("SELECT * FROM shop_products WHERE id=?", [$order['product_id']]);
    if (!$product) return true;

    if ($product['type'] === 'app') {
        $days = (int)$product['days'];
        if ($order['pay_kind'] === 'direct') {
            // 直接充值到当前账户
            $vipType = $days > 0 ? 'time' : 'permanent';
            $expire = $days > 0 ? date('Y-m-d H:i:s', time() + $days * 86400) : null;
            $existing = $db->fetch("SELECT * FROM user_app_vip WHERE user_id=? AND app_id=?", [$order['user_id'], $product['app_id']]);
            if ($existing) {
                if ($days > 0 && $existing['vip_type'] !== 'permanent') {
                    $base = max(time(), strtotime($existing['expire_at'] ?? 'now'));
                    $db->update('user_app_vip', ['vip_type' => 'time', 'expire_at' => date('Y-m-d H:i:s', $base + $days * 86400)], 'id=?', [$existing['id']]);
                } elseif ($days <= 0) {
                    $db->update('user_app_vip', ['vip_type' => 'permanent', 'expire_at' => null], 'id=?', [$existing['id']]);
                }
            } else {
                $db->insert('user_app_vip', ['user_id' => $order['user_id'], 'app_id' => $product['app_id'], 'vip_type' => $vipType, 'expire_at' => $expire]);
            }
            $label = $days > 0 ? ('已充值 ' . $days . ' 天到账户') : '已充值永久到账户';
            $db->insert('order_deliveries', ['order_id' => $order['id'], 'content' => $label]);
        } else {
            // 购买卡密：生成一张全新卡密给购买者
            $card = generateCardNumber(16, 'mixed', '');
            $cardType = ($product['card_kind'] === 'global_vip') ? 'global_vip' : 'vip';
            $appId = ($product['card_kind'] === 'global_vip') ? null : $product['app_id'];
            $db->insert('cards', [
                'card_number' => $card,
                'app_id'      => $appId,
                'type'        => $cardType,
                'duration'    => $days > 0 ? ($days * 86400) : 0,
                'max_devices' => 1,
                'created_by'  => null
            ]);
            $db->insert('order_deliveries', ['order_id' => $order['id'], 'content' => $card]);
        }
    } else {
        // 虚拟商品：自动发送一张库存卡密
        $stock = $db->fetch("SELECT * FROM shop_product_cards WHERE product_id=? AND status='unused' ORDER BY id ASC LIMIT 1", [$product['id']]);
        if ($stock) {
            $db->update('shop_product_cards', ['status' => 'sold', 'order_id' => $order['id'], 'sold_at' => date('Y-m-d H:i:s')], 'id=?', [$stock['id']]);
            $content = $stock['card_number'];
            if (!empty($stock['card_password'])) $content .= '　密码：' . $stock['card_password'];
            $db->insert('order_deliveries', ['order_id' => $order['id'], 'content' => $content]);
        } else {
            $db->insert('order_deliveries', ['order_id' => $order['id'], 'content' => '（库存不足，请联系管理员补发）']);
        }
    }
    return true;
}
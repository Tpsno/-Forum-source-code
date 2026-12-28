<?php
// 直接访问本文件时返回 404，避免核心文件被直连探测
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME'])
    && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}
/**
 * 数据库类 - 直接解析 config.php 内容，避免常量未定义错误
 */
class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        $config = self::parseConfig();
        
        $dsn = "mysql:host={$config['DB_HOST']};port={$config['DB_PORT']};dbname={$config['DB_NAME']};charset=utf8mb4";
        $this->pdo = new PDO($dsn, $config['DB_USER'], $config['DB_PASS'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]);
    }

    private static function parseConfig() {
        $configFile = __DIR__ . '/config.php';
        if (!file_exists($configFile)) {
            $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
            $basePath = preg_replace('#/(?:member/)?[^/]+\.php$#', '', $script);
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            $installUrl = ($isHttps ? 'https://' : 'http://')
                . ($_SERVER['HTTP_HOST'] ?? 'localhost')
                . $basePath . '/init.php';
            header('Location: ' . $installUrl);
            exit;
        }

        $content = file_get_contents($configFile);
        if ($content === false) {
            die('无法读取配置文件，请检查文件权限。');
        }

        $config = [
            'DB_HOST' => 'localhost',
            'DB_PORT' => '3306',
            'DB_NAME' => 'tpsno',
            'DB_USER' => 'root',
            'DB_PASS' => 'REDACTED_CONFIG_VALUE'
        ];

        $keys = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS'];
        foreach ($keys as $key) {
            if (preg_match("/define\s*\(\s*['\"]{$key}['\"]\s*,\s*['\"]([^'\"]*)['\"]\s*\)/i", $content, $matches)) {
                $config[$key] = $matches[1];
            }
        }

        return $config;
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function query($sql, $params = []) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function fetch($sql, $params = []) {
        return $this->query($sql, $params)->fetch();
    }

    public function fetchAll($sql, $params = []) {
        return $this->query($sql, $params)->fetchAll();
    }

    public function insert($table, $data) {
        $cols = implode('`,`', array_keys($data));
        $placeholders = implode(',', array_fill(0, count($data), '?'));
        $this->query("INSERT INTO `{$table}` (`{$cols}`) VALUES ({$placeholders})", array_values($data));
        return $this->pdo->lastInsertId();
    }

    public function update($table, $data, $where, $params = []) {
        $sets = [];
        foreach ($data as $k => $v) {
            $sets[] = "`{$k}` = ?";
        }
        return $this->query("UPDATE `{$table}` SET " . implode(',', $sets) . " WHERE {$where}", array_merge(array_values($data), $params));
    }
}

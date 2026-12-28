<?php
// Reference only. The installation wizard generates sys/config.php.
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'your_database');
define('DB_USER', 'your_database_user');
define('DB_PASS', 'replace_with_your_database_password');
define('SITE_URL', 'https://your-domain.example');
define('ENCRYPTION_KEY', 'replace_with_64_random_hex_characters');

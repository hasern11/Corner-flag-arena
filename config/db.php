<?php
/**
 * db.php — PDO MySQL connection supporting:
 *   1. Railway MYSQL_URL / MYSQLHOST / MYSQLPORT / MYSQLDATABASE / MYSQLUSER / MYSQLPASSWORD
 *   2. Standard DB_HOST / DB_PORT / DB_NAME / DB_USER / DB_PASS
 *   3. Local XAMPP defaults
 */

$mysqlUrl = $_ENV['MYSQL_URL'] ?? getenv('MYSQL_URL') ?: '';
if ($mysqlUrl !== '') {
    $parts   = parse_url($mysqlUrl);
    $host    = $parts['host'] ?? '127.0.0.1';
    $port    = (string) ($parts['port'] ?? '3306');
    $db      = ltrim($parts['path'] ?? 'railway', '/');
    $user    = isset($parts['user']) ? urldecode($parts['user']) : 'root';
    $pass    = isset($parts['pass']) ? urldecode($parts['pass']) : '';
} else {
    $host    = $_ENV['MYSQLHOST']     ?? getenv('MYSQLHOST')     ?: ($_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1');
    $port    = $_ENV['MYSQLPORT']     ?? getenv('MYSQLPORT')     ?: ($_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: '3306');
    $db      = $_ENV['MYSQLDATABASE'] ?? getenv('MYSQLDATABASE') ?: ($_ENV['DB_NAME'] ?? getenv('DB_NAME') ?: 'corner_flag_arena');
    $user    = $_ENV['MYSQLUSER']     ?? getenv('MYSQLUSER')     ?: ($_ENV['DB_USER'] ?? getenv('DB_USER') ?: 'root');
    $pass    = $_ENV['MYSQLPASSWORD'] ?? getenv('MYSQLPASSWORD') ?: ($_ENV['DB_PASS'] ?? getenv('DB_PASS') ?: '');
}

$charset = 'utf8mb4';
$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    $log_dir = __DIR__ . '/../logs';
    if (!is_dir($log_dir)) {
        @mkdir($log_dir, 0700, true);
    }
    @file_put_contents(
        $log_dir . '/db_errors.log',
        '[' . date('Y-m-d H:i:s') . '] ' . $e->getMessage() . PHP_EOL,
        FILE_APPEND
    );
    http_response_code(503);
    die('Service temporarily unavailable. Please try again later.');
}
?>

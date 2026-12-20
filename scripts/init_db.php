<?php
/**
 * init_db.php — Idempotent schema initializer for Railway / production containers.
 * Reads schema.sql, strips CREATE DATABASE / USE statements so it runs in the
 * configured target database (e.g. `railway`), and executes each statement safely.
 */

// Only allow CLI execution
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

$mysqlUrl = getenv('MYSQL_URL') ?: '';
if ($mysqlUrl !== '') {
    $parts = parse_url($mysqlUrl);
    $host  = $parts['host'] ?? '127.0.0.1';
    $port  = (string) ($parts['port'] ?? '3306');
    $db    = ltrim($parts['path'] ?? 'railway', '/');
    $user  = isset($parts['user']) ? urldecode($parts['user']) : 'root';
    $pass  = isset($parts['pass']) ? urldecode($parts['pass']) : '';
} else {
    $host  = getenv('MYSQLHOST')     ?: (getenv('DB_HOST') ?: '');
    $port  = getenv('MYSQLPORT')     ?: (getenv('DB_PORT') ?: '3306');
    $db    = getenv('MYSQLDATABASE') ?: (getenv('DB_NAME') ?: 'railway');
    $user  = getenv('MYSQLUSER')     ?: (getenv('DB_USER') ?: 'root');
    $pass  = getenv('MYSQLPASSWORD') ?: (getenv('DB_PASS') ?: '');
}

if ($host === '') {
    fwrite(STDERR, "[init_db] No MYSQLHOST/DB_HOST set — skipping DB migration.\n");
    exit(0);
}

$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";
$pdo = null;
for ($i = 1; $i <= 15; $i++) {
    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        break;
    } catch (PDOException $e) {
        fwrite(STDERR, "[init_db] Waiting for MySQL ($i/15): " . $e->getMessage() . "\n");
        sleep(2);
    }
}

if (!$pdo) {
    fwrite(STDERR, "[init_db] Could not connect to MySQL after 15 attempts.\n");
    exit(0);
}

$schemaPath = __DIR__ . '/../schema.sql';
if (!file_exists($schemaPath)) {
    fwrite(STDERR, "[init_db] schema.sql not found.\n");
    exit(0);
}

$sql = file_get_contents($schemaPath);
// Strip CREATE DATABASE and USE statements so it targets the connected database
$sql = preg_replace('/^\s*CREATE\s+DATABASE\b.*?;\s*$/mi', '', $sql);
$sql = preg_replace('/^\s*USE\s+`?[^`;]+`?\s*;\s*$/mi', '', $sql);
// Remove single-line SQL comments
$sql = preg_replace('/^\s*--.*$/m', '', $sql);

// Split on semicolons at end of lines
$statements = preg_split('/;\s*(?:\r?\n|$)/', $sql);
$executed = 0;
foreach ($statements as $stmt) {
    $stmt = trim($stmt);
    if ($stmt === '') {
        continue;
    }
    try {
        $pdo->exec($stmt);
        $executed++;
    } catch (PDOException $e) {
        fwrite(STDERR, "[init_db] Warning on statement: " . $e->getMessage() . "\n");
    }
}

echo "[init_db] Applied {$executed} SQL statement(s) to database '{$db}'.\n";

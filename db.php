<?php
/**
 * ConnectSphere — configuration + PDO connection (XAMPP defaults).
 * Change BASE_URL if the folder name under htdocs is different.
 */
define('BASE_URL', '/connectsphere');                 // app root URL path (no trailing slash)
define('APP_NAME', 'ConnectSphere');
define('UPLOAD_DIR', __DIR__ . '/../assets/uploads'); // filesystem path for uploads
define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024);          // 2 MB

$DB_HOST = 'localhost';
$DB_NAME = 'connectsphere';
$DB_USER = 'root';
$DB_PASS = '';

// Never show a stack trace to the browser; log instead.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // real prepared statements
        ]
    );
} catch (PDOException $e) {
    error_log('[ConnectSphere] DB connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Check that MySQL is running in XAMPP and config/db.php.');
}
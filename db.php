<?php
$HOST = 'localhost';
$DB   = 'connectsphere';
$USER = 'root';
$PASS = '';   // على XAMPP الافتراضي فاضي

try {
    $pdo = new PDO(
        "mysql:host=$HOST;dbname=$DB;charset=utf8mb4",
        $USER, $PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('DB connection failed: ' . $e->getMessage());
}
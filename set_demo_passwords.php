<?php
/**
 * Sets the demo password ("password123") for all seeded accounts using REAL
 * bcrypt hashes. Bcrypt hashes cannot be written by hand (every hash embeds a
 * random salt), so database.sql ships a known hash for "password" and this
 * one-time script switches the demo accounts to the required "password123".
 *
 * Run once after importing database.sql:
 *   C:\xampp\php\php.exe tools\set_demo_passwords.php      (Windows, full path)
 *   /opt/lampp/bin/php tools/set_demo_passwords.php        (Linux)
 */
require __DIR__ . '/../config/db.php';

$password = 'password123';
$hash = password_hash($password, PASSWORD_DEFAULT);

$emails = [
    'alice@example.com', 'bob@example.com', 'carol@example.com',
    'dave@example.com', 'erin@example.com', 'frank@example.com',
    'grace@example.com', 'heidi@example.com', 'ivan@example.com',
];

$ph = implode(',', array_fill(0, count($emails), '?'));
$st = $pdo->prepare("UPDATE users SET password_hash = ? WHERE email IN ($ph)");
$st->execute(array_merge([$hash], $emails));

echo "Updated {$st->rowCount()} demo users. Password for all demo accounts: {$password}\n";
echo "Hash generated with password_hash() = {$hash}\n";
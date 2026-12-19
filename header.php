<?php require_once __DIR__ . '/functions.php'; $u = current_user(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>ConnectSphere</title>
<link rel="stylesheet" href="/connectsphere/assets/style.css">
</head>
<body>
<nav class="nav">
  <a href="/connectsphere/index.php" class="brand">ConnectSphere</a>
  <?php if ($u): ?>
    <a href="/connectsphere/profile.php?id=<?= $u['user_id'] ?>">Profile</a>
    <a href="/connectsphere/friends.php">Friends</a>
    <a href="/connectsphere/groups.php">Groups</a>
    <a href="/connectsphere/auth/logout.php" class="right">Logout (<?= h($u['username']) ?>)</a>
  <?php else: ?>
    <a href="/connectsphere/auth/login.php">Login</a>
    <a href="/connectsphere/auth/register.php">Register</a>
  <?php endif; ?>
</nav>
<main class="container">
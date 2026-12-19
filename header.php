<?php
require_once __DIR__ . '/functions.php';

$viewer    = current_user();
$pageTitle = $pageTitle ?? 'ConnectSphere';
$activeNav = $activeNav ?? '';
$viewerRow = null;
$pendingRequests = 0;

if ($viewer !== null && isset($pdo) && $pdo instanceof PDO) {
    // Current avatar for the navbar.
    $st = $pdo->prepare("SELECT user_id, username, profile_photo FROM users WHERE user_id = ?");
    $st->execute([(int)$viewer['user_id']]);
    $viewerRow = $st->fetch() ?: null;

    // Badge count: pending incoming friend requests.
    $st = $pdo->prepare("SELECT COUNT(*) FROM friendships WHERE addressee_id = ? AND status = 'Pending'");
    $st->execute([(int)$viewer['user_id']]);
    $pendingRequests = (int)$st->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($pageTitle) ?> · <?= h(APP_NAME) ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Ccircle cx='16' cy='16' r='16' fill='%230f766e'/%3E%3Ccircle cx='11' cy='16' r='3' fill='%23fff'/%3E%3Ccircle cx='21' cy='11' r='3' fill='%23fff'/%3E%3Ccircle cx='21' cy='21' r='3' fill='%23fff'/%3E%3C/svg%3E">
<link rel="stylesheet" href="<?= h(url('assets/style.css')) ?>">
</head>
<body>
<header class="topbar">
  <div class="topbar-inner">
    <a class="brand" href="<?= h(url('index.php')) ?>">
      <span class="brand-mark"><?= icon('brand', 20) ?></span><span>ConnectSphere</span>
    </a>
    <button class="nav-toggle" id="navToggle" type="button" aria-label="Toggle navigation" aria-expanded="false" aria-controls="mainNav">
      <?= icon('menu', 22) ?>
    </button>
    <nav class="nav" id="mainNav" aria-label="Main">
      <?php if ($viewer): ?>
        <a class="nav-link<?= $activeNav === 'feed' ? ' active' : '' ?>" href="<?= h(url('index.php')) ?>">Feed</a>
        <a class="nav-link<?= $activeNav === 'friends' ? ' active' : '' ?>" href="<?= h(url('friends.php')) ?>">Friends<?php if ($pendingRequests > 0): ?><span class="nav-badge"><?= $pendingRequests ?></span><?php endif; ?></a>
        <a class="nav-link<?= $activeNav === 'groups' ? ' active' : '' ?>" href="<?= h(url('groups.php')) ?>">Groups</a>
        <form class="nav-search" action="<?= h(url('search.php')) ?>" method="get" role="search">
          <label class="sr-only" for="navQ">Search people</label>
          <span class="nav-search-icon"><?= icon('search', 16) ?></span>
          <input id="navQ" name="q" type="search" placeholder="Search people…" value="<?= h($_GET['q'] ?? '') ?>" maxlength="60">
        </form>
        <a class="nav-user" href="<?= h(url('profile.php?id=' . (int)$viewer['user_id'])) ?>" title="Your profile">
          <?= avatar($viewerRow ?? $viewer, 30) ?><span class="nav-username"><?= h($viewer['username']) ?></span>
        </a>
        <a class="nav-link nav-logout" href="<?= h(url('auth/logout.php')) ?>"><?= icon('logout', 16) ?><span>Logout</span></a>
      <?php else: ?>
        <a class="nav-link<?= $activeNav === 'login' ? ' active' : '' ?>" href="<?= h(url('auth/login.php')) ?>">Log in</a>
        <a class="nav-link<?= $activeNav === 'register' ? ' active' : '' ?>" href="<?= h(url('auth/register.php')) ?>">Register</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main class="page">
<?= flash_render() ?>
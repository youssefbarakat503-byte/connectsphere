<?php
/**
 * User search: partial match on username OR email (LIKE with bound parameters),
 * showing the relationship state and the right action button.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$viewer = require_login();
$me = (int)$viewer['user_id'];

// Friend actions triggered from the result cards.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');
    $target = (int)($_POST['target'] ?? 0);
    $back = safe_local_path($_POST['redirect'] ?? null, url('search.php'));
    if (!in_array($action, ['send', 'cancel', 'accept', 'decline', 'unfriend'], true) || $target <= 0 || $target === $me) {
        flash_set('error', 'Invalid request.');
        redirect($back);
    }
    $result = match ($action) {
        'send'     => send_friend_request($pdo, $me, $target),
        'cancel'   => cancel_friend_request($pdo, $me, $target),
        'accept'   => respond_friend_request($pdo, $me, $target, 'accept'),
        'decline'  => respond_friend_request($pdo, $me, $target, 'decline'),
        'unfriend' => unfriend($pdo, $me, $target),
    };
    flash_set($result[0] ? 'success' : 'error', $result[1]);
    redirect($back);
}

$q = trim((string)($_GET['q'] ?? ''));
$results = [];
$states = [];

if ($q !== '') {
    if (mb_strlen($q) > 60) $q = mb_substr($q, 0, 60);
    // Escape LIKE wildcards so a literal % or _ in the search text is not a wildcard.
    $like = '%' . addcslashes($q, '\\%_') . '%';
    // Partial match on username OR email; the search text is only ever a bound parameter.
    $st = $pdo->prepare("SELECT user_id, username, bio, profile_photo
                         FROM users
                         WHERE user_id <> ? AND (username LIKE ? OR email LIKE ?)
                         ORDER BY username ASC
                         LIMIT 30");
    $st->execute([$me, $like, $like]);
    $results = $st->fetchAll();
    // One query for every friendship state shown on this page.
    $states = friendship_states($pdo, $me, array_column($results, 'user_id'));
}

$pageTitle = 'Search';
$activeNav = '';
require __DIR__ . '/includes/header.php';
$currentUrl = safe_local_path($_SERVER['REQUEST_URI'] ?? null, url('search.php'));
?>
<div class="card">
  <h1>Search people</h1>
  <form method="get" action="<?= h(url('search.php')) ?>" class="search-form" role="search">
    <label class="sr-only" for="q">Search by username or email</label>
    <input id="q" name="q" type="search" placeholder="Search by username or email…" value="<?= h($q) ?>" maxlength="60">
    <button class="btn btn-primary" type="submit"><?= icon('search', 16) ?> Search</button>
  </form>
</div>

<?php if ($q === ''): ?>
  <div class="card empty-state"><?= icon('search', 40) ?><h3>Find your friends</h3><p>Type part of a username or email address.</p></div>
<?php elseif (!$results): ?>
  <div class="card empty-state"><?= icon('inbox', 40) ?><h3>No users found</h3><p>No account matches “<?= h($q) ?>”.</p></div>
<?php else: ?>
  <div class="card">
    <h2><?= count($results) ?> result<?= count($results) === 1 ? '' : 's' ?> for “<?= h($q) ?>”</h2>
    <div class="user-list">
      <?php foreach ($results as $u): $state = $states[(int)$u['user_id']] ?? 'none'; ?>
        <div class="user-card">
          <?= avatar($u, 44) ?>
          <div class="user-card-main">
            <a class="user-card-name" href="<?= h(url('profile.php?id=' . (int)$u['user_id'])) ?>"><?= h($u['username']) ?></a>
            <div class="user-card-meta">
              <span class="badge badge-state-<?= h($state) ?>"><?= h(friend_state_label($state)) ?></span>
            </div>
          </div>
          <div class="user-card-actions">
            <?= friend_action_html((int)$u['user_id'], $state, url('search.php'), $currentUrl) ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
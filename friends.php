<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$viewer = require_login();
$me = (int)$viewer['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');
    $target = (int)($_POST['target'] ?? 0);
    $back = safe_local_path($_POST['redirect'] ?? null, url('friends.php'));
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

// Incoming pending requests (I am the addressee).
$st = $pdo->prepare("SELECT u.user_id, u.username, u.profile_photo, f.created_at
                     FROM friendships f JOIN users u ON u.user_id = f.requester_id
                     WHERE f.addressee_id = ? AND f.status = 'Pending'
                     ORDER BY f.created_at DESC");
$st->execute([$me]);
$incoming = $st->fetchAll();

// Outgoing pending requests (I am the requester).
$st = $pdo->prepare("SELECT u.user_id, u.username, u.profile_photo, f.created_at
                     FROM friendships f JOIN users u ON u.user_id = f.addressee_id
                     WHERE f.requester_id = ? AND f.status = 'Pending'
                     ORDER BY f.created_at DESC");
$st->execute([$me]);
$outgoing = $st->fetchAll();

// Accepted friends — CASE normalises the recursive M:N relationship to one row per friend.
$st = $pdo->prepare("SELECT u.user_id, u.username, u.profile_photo
                     FROM users u
                     WHERE u.user_id IN (
                         SELECT CASE WHEN f.requester_id = ? THEN f.addressee_id ELSE f.requester_id END
                         FROM friendships f
                         WHERE f.status = 'Accepted' AND (f.requester_id = ? OR f.addressee_id = ?)
                     )
                     ORDER BY u.username ASC");
$st->execute([$me, $me, $me]);
$friends = $st->fetchAll();

// Suggestions: users with no friendship row (either direction) with me yet.
$st = $pdo->prepare("SELECT u.user_id, u.username, u.profile_photo
                     FROM users u
                     WHERE u.user_id <> ?
                       AND NOT EXISTS (
                           SELECT 1 FROM friendships f
                           WHERE (f.requester_id = ? AND f.addressee_id = u.user_id)
                              OR (f.requester_id = u.user_id AND f.addressee_id = ?)
                       )
                     ORDER BY u.username ASC
                     LIMIT 12");
$st->execute([$me, $me, $me]);
$suggestions = $st->fetchAll();

$pageTitle = 'Friends';
$activeNav = 'friends';
require __DIR__ . '/includes/header.php';
$here = url('friends.php');
?>
<div class="card">
  <h2><?= icon('users', 18) ?> Incoming requests (<?= count($incoming) ?>)</h2>
  <?php if (!$incoming): ?>
    <p class="muted">No pending requests right now.</p>
  <?php else: ?>
    <div class="user-list">
      <?php foreach ($incoming as $u): ?>
        <div class="user-card">
          <?= avatar($u, 44) ?>
          <div class="user-card-main">
            <a class="user-card-name" href="<?= h(url('profile.php?id=' . (int)$u['user_id'])) ?>"><?= h($u['username']) ?></a>
            <div class="user-card-meta">Requested <?= h(time_ago((string)$u['created_at'])) ?></div>
          </div>
          <div class="user-card-actions">
            <?= friend_action_html((int)$u['user_id'], 'pending_received', $here, $here) ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('clock', 18) ?> Sent requests (<?= count($outgoing) ?>)</h2>
  <?php if (!$outgoing): ?>
    <p class="muted">You have no outgoing requests.</p>
  <?php else: ?>
    <div class="user-list">
      <?php foreach ($outgoing as $u): ?>
        <div class="user-card">
          <?= avatar($u, 44) ?>
          <div class="user-card-main">
            <a class="user-card-name" href="<?= h(url('profile.php?id=' . (int)$u['user_id'])) ?>"><?= h($u['username']) ?></a>
            <div class="user-card-meta">Sent <?= h(time_ago((string)$u['created_at'])) ?></div>
          </div>
          <div class="user-card-actions">
            <?= friend_action_html((int)$u['user_id'], 'pending_sent', $here, $here) ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('check', 18) ?> Your friends (<?= count($friends) ?>)</h2>
  <?php if (!$friends): ?>
    <p class="muted">No friends yet — search for people to connect with.</p>
  <?php else: ?>
    <div class="user-list">
      <?php foreach ($friends as $u): ?>
        <div class="user-card">
          <?= avatar($u, 44) ?>
          <div class="user-card-main">
            <a class="user-card-name" href="<?= h(url('profile.php?id=' . (int)$u['user_id'])) ?>"><?= h($u['username']) ?></a>
          </div>
          <div class="user-card-actions">
            <?= friend_action_html((int)$u['user_id'], 'friends', $here, $here) ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('search', 18) ?> People you may know</h2>
  <?php if (!$suggestions): ?>
    <div class="empty-state"><?= icon('inbox', 36) ?><p>No suggestions left — you know everyone here.</p></div>
  <?php else: ?>
    <div class="user-list">
      <?php foreach ($suggestions as $u): ?>
        <div class="user-card">
          <?= avatar($u, 44) ?>
          <div class="user-card-main">
            <a class="user-card-name" href="<?= h(url('profile.php?id=' . (int)$u['user_id'])) ?>"><?= h($u['username']) ?></a>
          </div>
          <div class="user-card-actions">
            <?= friend_action_html((int)$u['user_id'], 'none', $here, $here) ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
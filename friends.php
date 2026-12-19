<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
$me = current_user()['user_id'];

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'send') {
        $target = (int)$_POST['target'];
        if ($target !== $me) {
            // منع طلب معاكس
            $check = $pdo->prepare("
              SELECT 1 FROM friendships
              WHERE (requester_id=? AND addressee_id=?) OR (requester_id=? AND addressee_id=?)
              LIMIT 1
            ");
            $check->execute([$me, $target, $target, $me]);
            if (!$check->fetch()) {
                try {
                    $pdo->prepare(
                      "INSERT INTO friendships (requester_id, addressee_id) VALUES (?,?)"
                    )->execute([$me, $target]);
                } catch (PDOException $e) { /* duplicate */ }
            }
        }
    } elseif ($action === 'accept' || $action === 'decline') {
        $fid = (int)$_POST['friendship_id'];
        $status = $action === 'accept' ? 'Accepted' : 'Declined';
        $pdo->prepare(
          "UPDATE friendships SET status=?, responded_at=NOW()
           WHERE friendship_id=? AND addressee_id=?"
        )->execute([$status, $fid, $me]);
    }
    header('Location: /connectsphere/friends.php');
    exit;
}

// Incoming
$incoming = $pdo->prepare("
  SELECT f.friendship_id, u.user_id, u.username FROM friendships f
  JOIN users u ON u.user_id = f.requester_id
  WHERE f.addressee_id = ? AND f.status = 'Pending'
");
$incoming->execute([$me]);
$incoming = $incoming->fetchAll();

// Outgoing
$outgoing = $pdo->prepare("
  SELECT f.friendship_id, u.user_id, u.username FROM friendships f
  JOIN users u ON u.user_id = f.addressee_id
  WHERE f.requester_id = ? AND f.status = 'Pending'
");
$outgoing->execute([$me]);
$outgoing = $outgoing->fetchAll();

// Accepted friends
$stmt = $pdo->prepare("
  SELECT u.user_id, u.username FROM users u
  WHERE u.user_id IN (
    SELECT CASE WHEN requester_id=? THEN addressee_id ELSE requester_id END
    FROM friendships
    WHERE status='Accepted' AND (requester_id=? OR addressee_id=?)
  )
");
$stmt->execute([$me, $me, $me]);
$accepted = $stmt->fetchAll();

// Suggestions (not friends and not pending)
$suggestions = $pdo->prepare("
  SELECT user_id, username FROM users
  WHERE user_id <> ?
    AND user_id NOT IN (
      SELECT CASE WHEN requester_id=? THEN addressee_id ELSE requester_id END
      FROM friendships
      WHERE requester_id=? OR addressee_id=?
    )
  LIMIT 20
");
$suggestions->execute([$me, $me, $me, $me]);
$suggestions = $suggestions->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h3>Incoming requests</h3>
  <?php if (!$incoming): ?><p class="meta">None.</p><?php endif; ?>
  <?php foreach ($incoming as $r): ?>
    <div class="row" style="margin-bottom:8px">
      <span><strong><?= h($r['username']) ?></strong></span>
      <form method="post" style="display:inline">
        <input type="hidden" name="action" value="accept">
        <input type="hidden" name="friendship_id" value="<?= $r['friendship_id'] ?>">
        <button class="btn" type="submit">Accept</button>
      </form>
      <form method="post" style="display:inline">
        <input type="hidden" name="action" value="decline">
        <input type="hidden" name="friendship_id" value="<?= $r['friendship_id'] ?>">
        <button class="btn btn-danger" type="submit">Decline</button>
      </form>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <h3>Outgoing requests</h3>
  <?php if (!$outgoing): ?><p class="meta">None.</p><?php endif; ?>
  <?php foreach ($outgoing as $r): ?>
    <div><strong><?= h($r['username']) ?></strong> <span class="meta">— pending</span></div>
  <?php endforeach; ?>
</div>

<div class="card">
  <h3>Your friends (<?= count($accepted) ?>)</h3>
  <?php foreach ($accepted as $f): ?>
    <div><a href="/connectsphere/profile.php?id=<?= $f['user_id'] ?>">
      <?= h($f['username']) ?>
    </a></div>
  <?php endforeach; ?>
</div>

<div class="card">
  <h3>People you may know</h3>
  <?php foreach ($suggestions as $s): ?>
    <div class="row" style="margin-bottom:6px">
      <span><?= h($s['username']) ?></span>
      <form method="post" style="display:inline">
        <input type="hidden" name="action" value="send">
        <input type="hidden" name="target" value="<?= $s['user_id'] ?>">
        <button class="btn" type="submit">Add friend</button>
      </form>
    </div>
  <?php endforeach; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
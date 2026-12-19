<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
$me = current_user()['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_bio') {
    $bio = trim($_POST['bio'] ?? '');
    $pdo->prepare("UPDATE users SET bio=? WHERE user_id=?")->execute([$bio, $me]);
    header('Location: /connectsphere/profile.php?id=' . $me);
    exit;
}

$id = (int)($_GET['id'] ?? $me);
$stmt = $pdo->prepare("SELECT * FROM users WHERE user_id=?");
$stmt->execute([$id]);
$user = $stmt->fetch();
if (!$user) { header('Location: /connectsphere/index.php'); exit; }

$isMe = ($id === $me);
$amIFriend = $isMe ? true : is_friend($pdo, $me, $id);

$stmt = $pdo->prepare("
  SELECT p.*,
    (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.post_id) AS reaction_count,
    (SELECT COUNT(*) FROM comments  c WHERE c.post_id = p.post_id) AS comment_count
  FROM posts p
  WHERE p.user_id = ?
    AND (? = 1 OR p.visibility = 'Public' OR ? = 1)
  ORDER BY p.created_at DESC
  LIMIT 30
");
$stmt->execute([$id, $isMe ? 1 : 0, $amIFriend ? 1 : 0]);
$posts = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h2><?= h($user['username']) ?></h2>
  <p class="meta">Joined <?= h($user['join_date']) ?></p>
  <p><?= nl2br(h($user['bio'] ?? '')) ?></p>
  <?php if ($isMe): ?>
    <form method="post">
      <input type="hidden" name="action" value="update_bio">
      <textarea name="bio"><?= h($user['bio'] ?? '') ?></textarea>
      <button class="btn" type="submit">Update bio</button>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <h3>Posts (<?= count($posts) ?>)</h3>
  <?php if (!$posts): ?><p class="meta">No visible posts.</p><?php endif; ?>
  <?php foreach ($posts as $p): ?>
    <div style="border-top:1px solid #eee; padding:10px 0">
      <p><?= nl2br(h($p['content'])) ?></p>
      <p class="meta"><?= h($p['created_at']) ?> · <?= $p['reaction_count'] ?> reactions · <?= $p['comment_count'] ?> comments</p>
    </div>
  <?php endforeach; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
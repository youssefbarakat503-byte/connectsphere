<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
$me = current_user()['user_id'];

// Reaction toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'react') {
    $pid = (int)$_POST['post_id'];
    $type = $_POST['type'];

    $stmt = $pdo->prepare("SELECT reaction_type FROM reactions WHERE user_id=? AND post_id=?");
    $stmt->execute([$me, $pid]);
    $cur = $stmt->fetchColumn();

    if ($cur === $type) {
        $pdo->prepare("DELETE FROM reactions WHERE user_id=? AND post_id=?")->execute([$me, $pid]);
    } elseif ($cur) {
        $pdo->prepare("UPDATE reactions SET reaction_type=? WHERE user_id=? AND post_id=?")
            ->execute([$type, $me, $pid]);
    } else {
        $pdo->prepare("INSERT INTO reactions (user_id, post_id, reaction_type) VALUES (?,?,?)")
            ->execute([$me, $pid, $type]);
    }
    header('Location: /connectsphere/post.php?id=' . $pid);
    exit;
}

// Comment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'comment') {
    $pid = (int)$_POST['post_id'];
    $content = trim($_POST['content'] ?? '');
    if ($content !== '') {
        $pdo->prepare("INSERT INTO comments (post_id, user_id, content) VALUES (?,?,?)")
            ->execute([$pid, $me, $content]);
    }
    header('Location: /connectsphere/post.php?id=' . $pid);
    exit;
}

$pid = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
  SELECT p.*, u.username,
    (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.post_id) AS reaction_count
  FROM posts p JOIN users u ON u.user_id = p.user_id
  WHERE p.post_id = ?
");
$stmt->execute([$pid]);
$post = $stmt->fetch();
if (!$post) { header('Location: /connectsphere/index.php'); exit; }

$stmt = $pdo->prepare("
  SELECT c.*, u.username FROM comments c
  JOIN users u ON u.user_id = c.user_id
  WHERE c.post_id = ?
  ORDER BY c.created_at ASC
");
$stmt->execute([$pid]);
$comments = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h3><?= h($post['username']) ?></h3>
  <p class="meta"><?= h($post['created_at']) ?></p>
  <p><?= nl2br(h($post['content'])) ?></p>
  <p class="meta"><?= $post['reaction_count'] ?> reactions</p>
</div>

<div class="card">
  <h3>Comments (<?= count($comments) ?>)</h3>
  <?php foreach ($comments as $c): ?>
    <div class="comment">
      <strong><?= h($c['username']) ?>:</strong> <?= nl2br(h($c['content'])) ?>
      <span class="meta">· <?= h($c['created_at']) ?></span>
    </div>
  <?php endforeach; ?>
  <form method="post" style="margin-top:12px">
    <input type="hidden" name="action" value="comment">
    <input type="hidden" name="post_id" value="<?= $pid ?>">
    <textarea name="content" required placeholder="Write a comment..."></textarea>
    <button class="btn" type="submit">Comment</button>
  </form>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
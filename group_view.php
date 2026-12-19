<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
$me = current_user()['user_id'];
$gid = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM groups WHERE group_id=?");
$stmt->execute([$gid]);
$group = $stmt->fetch();
if (!$group) { header('Location: /connectsphere/groups.php'); exit; }

// عضوية؟
$stmt = $pdo->prepare("SELECT role FROM group_members WHERE group_id=? AND user_id=?");
$stmt->execute([$gid, $me]);
$my_role = $stmt->fetchColumn();

// Join / Leave
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['action'] === 'join') {
        $pdo->prepare("INSERT IGNORE INTO group_members (group_id, user_id, role) VALUES (?,?,'Member')")
            ->execute([$gid, $me]);
    } elseif ($_POST['action'] === 'leave') {
        $pdo->prepare("DELETE FROM group_members WHERE group_id=? AND user_id=?")
            ->execute([$gid, $me]);
    } elseif ($_POST['action'] === 'post' && $my_role) {
        $content = trim($_POST['content'] ?? '');
        if ($content !== '') {
            $pdo->prepare("INSERT INTO posts (user_id, group_id, content, visibility) VALUES (?,?,?,'Public')")
                ->execute([$me, $gid, $content]);
        }
    }
    header("Location: /connectsphere/group_view.php?id=$gid");
    exit;
}

// posts in group
$stmt = $pdo->prepare("
  SELECT p.*, u.username,
    (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.post_id) AS reaction_count,
    (SELECT COUNT(*) FROM comments  c WHERE c.post_id = p.post_id) AS comment_count
  FROM posts p JOIN users u ON u.user_id = p.user_id
  WHERE p.group_id = ?
  ORDER BY p.created_at DESC
");
$stmt->execute([$gid]);
$posts = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h2><?= h($group['group_name']) ?></h2>
  <p><?= nl2br(h($group['description'] ?? '')) ?></p>
  <?php if ($my_role): ?>
    <p class="meta">You are a <?= h($my_role) ?></p>
    <form method="post">
      <input type="hidden" name="action" value="leave">
      <button class="btn btn-danger" type="submit">Leave group</button>
    </form>
  <?php else: ?>
    <form method="post">
      <input type="hidden" name="action" value="join">
      <button class="btn" type="submit">Join group</button>
    </form>
  <?php endif; ?>
</div>

<?php if ($my_role): ?>
<div class="card">
  <h3>Post in this group</h3>
  <form method="post">
    <input type="hidden" name="action" value="post">
    <textarea name="content" required></textarea>
    <button class="btn" type="submit">Post</button>
  </form>
</div>
<?php endif; ?>

<?php foreach ($posts as $p): ?>
  <div class="card">
    <h3><?= h($p['username']) ?></h3>
    <p class="meta"><?= h($p['created_at']) ?></p>
    <p><?= nl2br(h($p['content'])) ?></p>
    <p class="meta"><?= $p['reaction_count'] ?> reactions · <?= $p['comment_count'] ?> comments</p>
  </div>
<?php endforeach; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
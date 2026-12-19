<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
$me = current_user()['user_id'];

// معالجة نشر بوست جديد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'new_post') {
    $content = trim($_POST['content'] ?? '');
    $vis     = $_POST['visibility'] === 'Friends' ? 'Friends' : 'Public';
    if ($content !== '') {
        $stmt = $pdo->prepare(
            "INSERT INTO posts (user_id, content, visibility) VALUES (?, ?, ?)"
        );
        $stmt->execute([$me, $content, $vis]);
    }
    header('Location: /connectsphere/index.php');
    exit;
}

// جلب أصدقائي
$friends = get_friends($pdo, $me);
$friend_ids = $friends ?: [0];
$placeholders = implode(',', array_fill(0, count($friend_ids), '?'));

// Newsfeed query — JOINs + COUNT subqueries (Multi-table + Aggregates)
$sql = "
  SELECT p.*, u.username, u.profile_photo,
         (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.post_id) AS reaction_count,
         (SELECT COUNT(*) FROM comments  c WHERE c.post_id = p.post_id) AS comment_count,
         (SELECT reaction_type FROM reactions r
           WHERE r.post_id = p.post_id AND r.user_id = ?) AS my_reaction
  FROM posts p
  JOIN users u ON u.user_id = p.user_id
  WHERE p.group_id IS NULL
    AND (p.user_id = ? OR p.user_id IN ($placeholders))
  ORDER BY p.created_at DESC
  LIMIT 50
";
$params = array_merge([$me, $me], $friend_ids);
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$posts = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h3>What's on your mind?</h3>
  <form method="post">
    <input type="hidden" name="action" value="new_post">
    <textarea name="content" required placeholder="Write a post..."></textarea>
    <div class="row">
      <select name="visibility">
        <option value="Public">Public</option>
        <option value="Friends">Friends Only</option>
      </select>
      <button class="btn" type="submit">Post</button>
    </div>
  </form>
</div>

<?php if (!$posts): ?>
  <div class="card"><p>No posts yet. Add some friends or publish your own!</p></div>
<?php endif; ?>

<?php foreach ($posts as $p): ?>
  <div class="card">
    <h3><a href="/connectsphere/profile.php?id=<?= $p['user_id'] ?>">
      <?= h($p['username']) ?>
    </a></h3>
    <p class="meta"><?= h($p['created_at']) ?> · <?= h($p['visibility']) ?></p>
    <p><?= nl2br(h($p['content'])) ?></p>
    <div class="reactions">
      <?php foreach (['Like','Love','Insightful'] as $rt): ?>
        <form method="post" action="/connectsphere/post.php" style="display:inline">
          <input type="hidden" name="action" value="react">
          <input type="hidden" name="post_id" value="<?= $p['post_id'] ?>">
          <input type="hidden" name="type" value="<?= $rt ?>">
          <button class="btn-secondary <?= $p['my_reaction'] === $rt ? 'active' : '' ?>">
            <?= reaction_icon($rt) ?> <?= $rt ?>
          </button>
        </form>
      <?php endforeach; ?>
    </div>
    <p class="meta">
      <?= $p['reaction_count'] ?> reactions · <?= $p['comment_count'] ?> comments ·
      <a href="/connectsphere/post.php?id=<?= $p['post_id'] ?>">View / Comment</a>
    </p>
  </div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
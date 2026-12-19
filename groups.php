<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
$me = current_user()['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    if ($name !== '') {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO groups (group_name, description, creator_id) VALUES (?,?,?)")
                ->execute([$name, $desc, $me]);
            $gid = $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO group_members (group_id, user_id, role) VALUES (?,?,'Admin')")
                ->execute([$gid, $me]);
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
        }
    }
    header('Location: /connectsphere/groups.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'join') {
    $gid = (int)$_POST['group_id'];
    $pdo->prepare("INSERT IGNORE INTO group_members (group_id, user_id, role) VALUES (?,?,'Member')")
        ->execute([$gid, $me]);
    header('Location: /connectsphere/group_view.php?id=' . $gid);
    exit;
}

$groups = $pdo->query("
  SELECT g.*, u.username AS creator,
    (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.group_id) AS member_count
  FROM groups g JOIN users u ON u.user_id = g.creator_id
  ORDER BY g.created_at DESC
")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h3>Create a group</h3>
  <form method="post">
    <input type="hidden" name="action" value="create">
    <label>Name</label><input name="name" required>
    <label>Description</label><textarea name="description"></textarea>
    <button class="btn" type="submit">Create</button>
  </form>
</div>

<div class="card">
  <h3>All groups</h3>
  <?php foreach ($groups as $g): ?>
    <div style="border-top:1px solid #eee;padding:10px 0">
      <a href="/connectsphere/group_view.php?id=<?= $g['group_id'] ?>">
        <strong><?= h($g['group_name']) ?></strong>
      </a>
      <span class="meta">· <?= $g['member_count'] ?> members · by <?= h($g['creator']) ?></span>
      <p><?= nl2br(h($g['description'] ?? '')) ?></p>
    </div>
  <?php endforeach; ?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$viewer = require_login();
$me = (int)$viewer['user_id'];

// Create a group: group row + Admin membership in one transaction.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    csrf_verify();
    $name    = trim((string)($_POST['name'] ?? ''));
    $desc    = trim((string)($_POST['description'] ?? ''));
    $private = isset($_POST['is_private']) ? 1 : 0;

    $errors = [];
    if (mb_strlen($name) < 3 || mb_strlen($name) > 60) $errors[] = 'Group name must be 3–60 characters.';
    if (mb_strlen($desc) > 500) $errors[] = 'Description is too long (max 500 characters).';
    if ($errors) {
        foreach ($errors as $e) flash_set('error', $e);
        redirect('groups.php');
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO interest_groups (group_name, description, is_private, creator_id) VALUES (?, ?, ?, ?)")
            ->execute([$name, $desc !== '' ? $desc : null, $private, $me]);
        $gid = (int)$pdo->lastInsertId();
        // The creator is automatically Admin (BR18) — same transaction, so a group
        // can never exist without an Admin.
        $pdo->prepare("INSERT INTO group_members (group_id, user_id, role) VALUES (?, ?, 'Admin')")
            ->execute([$gid, $me]);
        $pdo->commit();
        flash_set('success', 'Group created — you are the Admin.');
        redirect('group_view.php?id=' . $gid);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode() === '23000') {
            flash_set('error', 'A group with that name already exists.'); // UNIQUE(group_name)
        } else {
            error_log('[ConnectSphere] create group: ' . $e->getMessage());
            flash_set('error', 'Could not create the group. Please try again.');
        }
        redirect('groups.php');
    }
}

// All groups + member count + my role (scalar subqueries on the group_members PK).
$st = $pdo->prepare("
  SELECT g.group_id, g.group_name, g.description, g.is_private, g.created_at,
         u.username AS creator_name,
         (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.group_id) AS member_count,
         (SELECT gm.role FROM group_members gm WHERE gm.group_id = g.group_id AND gm.user_id = ?) AS my_role
  FROM interest_groups g
  JOIN users u ON u.user_id = g.creator_id
  ORDER BY g.created_at DESC
");
$st->execute([$me]);
$groups = $st->fetchAll();

$pageTitle = 'Groups';
$activeNav = 'groups';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h2><?= icon('plus', 18) ?> Create a group</h2>
  <form method="post" action="<?= h(url('groups.php')) ?>" data-loading="1">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="field">
      <label for="gname">Group name (3–60 characters)</label>
      <input id="gname" name="name" type="text" required minlength="3" maxlength="60">
    </div>
    <div class="field">
      <label for="gdesc">Description (optional, max 500)</label>
      <textarea id="gdesc" name="description" maxlength="500"></textarea>
    </div>
    <div class="field">
      <label class="file-label" style="width:fit-content">
        <input type="checkbox" name="is_private" value="1" style="width:auto;margin:0">
        <span>Private group — only members can see the group's posts and member list</span>
      </label>
    </div>
    <button class="btn btn-primary" type="submit">Create group</button>
  </form>
</div>

<div class="card">
  <h2><?= icon('layers', 18) ?> All groups (<?= count($groups) ?>)</h2>
  <?php if (!$groups): ?>
    <div class="empty-state"><?= icon('inbox', 36) ?><p>No groups yet — create the first one above.</p></div>
  <?php else: ?>
    <div class="group-grid">
      <?php foreach ($groups as $g): ?>
        <div class="card group-card">
          <h3><a href="<?= h(url('group_view.php?id=' . (int)$g['group_id'])) ?>"><?= h($g['group_name']) ?></a></h3>
          <div class="group-meta">
            <span class="badge <?= (int)$g['is_private'] ? 'badge-private' : 'badge-public' ?>">
              <?= icon((int)$g['is_private'] ? 'lock' : 'globe', 12) ?> <?= (int)$g['is_private'] ? 'Private' : 'Public' ?>
            </span>
            <span><?= icon('users', 14) ?> <?= (int)$g['member_count'] ?></span>
            <?php if (!empty($g['my_role'])): ?>
              <span class="badge <?= $g['my_role'] === 'Admin' ? 'badge-admin' : 'badge-member' ?>"><?= h($g['my_role']) ?></span>
            <?php endif; ?>
          </div>
          <?php if (!empty($g['description'])): ?><p class="muted"><?= nl2br(h($g['description'])) ?></p><?php endif; ?>
          <p class="hint" style="margin:0">Created by <?= h($g['creator_name']) ?></p>
          <div class="user-card-actions">
            <a class="btn btn-secondary btn-sm" href="<?= h(url('group_view.php?id=' . (int)$g['group_id'])) ?>">Open</a>
            <?php if (empty($g['my_role'])): ?>
              <form method="post" action="<?= h(url('group_view.php?id=' . (int)$g['group_id'])) ?>" class="inline-form" data-loading="1">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="join">
                <input type="hidden" name="group_id" value="<?= (int)$g['group_id'] ?>">
                <input type="hidden" name="redirect" value="<?= h(url('groups.php')) ?>">
                <button class="btn btn-primary btn-sm" type="submit">Join</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
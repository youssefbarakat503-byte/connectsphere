<?php
/**
 * Group page: join/leave, post in the group, member list with roles,
 * admin actions (promote, remove member, delete group).
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$viewer = require_login();
$me = (int)$viewer['user_id'];

$gid = (int)($_GET['id'] ?? $_POST['group_id'] ?? 0);
$group = fetch_group($pdo, $gid);
if ($group === null) { flash_set('error', 'Group not found.'); redirect('groups.php'); }

$back = safe_local_path($_POST['redirect'] ?? null, url('group_view.php?id=' . $gid));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');
    $role = group_role($pdo, $gid, $me);

    if ($action === 'join') {
        // PK(group_id, user_id) prevents duplicates; INSERT IGNORE makes re-joining harmless.
        $pdo->prepare("INSERT IGNORE INTO group_members (group_id, user_id, role) VALUES (?, ?, 'Member')")->execute([$gid, $me]);
        flash_set('success', 'You joined the group.');
        redirect($back);
    }

    if ($action === 'leave') {
        if ($role === null) { flash_set('error', 'You are not a member of this group.'); redirect($back); }
        // The last Admin cannot leave (BR20) — promote another member first or delete the group.
        if ($role === 'Admin' && group_admin_count($pdo, $gid) <= 1) {
            flash_set('error', 'You are the last Admin — promote another member first, or delete the group.');
            redirect($back);
        }
        $pdo->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ?")->execute([$gid, $me]);
        flash_set('success', 'You left the group.');
        redirect($back);
    }

    if ($action === 'post') {
        $content = trim((string)($_POST['content'] ?? ''));
        if ($role === null) { flash_set('error', 'Join the group before posting.'); redirect($back); }
        if ($content === '' || mb_strlen($content) > 2000) { flash_set('error', 'Post text must be between 1 and 2000 characters.'); redirect($back); }
        // Group posts store visibility 'Public'; access is controlled by the group rule
        // in can_view_post() (public group → everyone, private group → members).
        $pdo->prepare("INSERT INTO posts (user_id, group_id, content, visibility) VALUES (?, ?, ?, 'Public')")->execute([$me, $gid, $content]);
        flash_set('success', 'Posted in the group.');
        redirect($back);
    }

    if (in_array($action, ['promote', 'remove_member', 'delete_group'], true)) {
        if ($role !== 'Admin') { flash_set('error', 'Only group Admins can do that.'); redirect($back); }

        if ($action === 'delete_group') {
            // FK posts.group_id ON DELETE CASCADE deletes the group's posts (BR21).
            $pdo->prepare("DELETE FROM interest_groups WHERE group_id = ?")->execute([$gid]);
            flash_set('success', 'Group deleted along with its posts.');
            redirect('groups.php');
        }

        $target = (int)($_POST['user_id'] ?? 0);
        if ($target <= 0) { flash_set('error', 'Invalid member.'); redirect($back); }

        if ($action === 'promote') {
            $st = $pdo->prepare("UPDATE group_members SET role = 'Admin' WHERE group_id = ? AND user_id = ? AND role = 'Member'");
            $st->execute([$gid, $target]);
            flash_set($st->rowCount() ? 'success' : 'error', $st->rowCount() ? 'Member promoted to Admin.' : 'Only regular members can be promoted.');
            redirect($back);
        }

        // remove_member: regular members only, never yourself (use "Leave group").
        if ($target === $me) { flash_set('error', 'Use "Leave group" to remove yourself.'); redirect($back); }
        $st = $pdo->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ? AND role = 'Member'");
        $st->execute([$gid, $target]);
        flash_set($st->rowCount() ? 'success' : 'error', $st->rowCount() ? 'Member removed.' : 'Only regular members can be removed.');
        redirect($back);
    }

    redirect($back);
}

// ---------------- GET ----------------
$role    = group_role($pdo, $gid, $me);
$isMember = ($role !== null);
$isAdmin  = ($role === 'Admin');
// Public group → everyone sees content; private group → members only.
$canSeeContent = ((int)$group['is_private'] === 0) || $isMember;

$posts = [];
$members = [];
if ($canSeeContent) {
    // Group feed: posts of this group with per-type reaction counts and comment count
    // (pre-aggregated derived tables + LEFT JOIN, same shape as the main feed).
    $st = $pdo->prepare("
      SELECT p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility, p.created_at,
             u.username, u.profile_photo,
             COALESCE(cc.cnt, 0)         AS comment_count,
             COALESCE(rb.like_cnt, 0)    AS like_cnt,
             COALESCE(rb.love_cnt, 0)    AS love_cnt,
             COALESCE(rb.insight_cnt, 0) AS insight_cnt,
             mr.reaction_type            AS my_reaction
      FROM posts p
      JOIN users u ON u.user_id = p.user_id
      LEFT JOIN (SELECT post_id, COUNT(*) AS cnt FROM comments GROUP BY post_id) cc ON cc.post_id = p.post_id
      LEFT JOIN (
          SELECT post_id,
                 SUM(CASE WHEN reaction_type = 'Like'       THEN 1 ELSE 0 END) AS like_cnt,
                 SUM(CASE WHEN reaction_type = 'Love'       THEN 1 ELSE 0 END) AS love_cnt,
                 SUM(CASE WHEN reaction_type = 'Insightful' THEN 1 ELSE 0 END) AS insight_cnt
          FROM reactions GROUP BY post_id
      ) rb ON rb.post_id = p.post_id
      LEFT JOIN reactions mr ON mr.post_id = p.post_id AND mr.user_id = ?
      WHERE p.group_id = ?
      GROUP BY p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility, p.created_at,
               u.username, u.profile_photo, mr.reaction_type
      ORDER BY p.created_at DESC, p.post_id DESC
      LIMIT 50
    ");
    $st->execute([$me, $gid]);
    $posts = $st->fetchAll();

    // Member list with roles, Admins first.
    $st = $pdo->prepare("SELECT gm.user_id, gm.role, gm.joined_at, u.username, u.profile_photo
                         FROM group_members gm JOIN users u ON u.user_id = gm.user_id
                         WHERE gm.group_id = ?
                         ORDER BY (gm.role = 'Admin') DESC, u.username ASC");
    $st->execute([$gid]);
    $members = $st->fetchAll();
}

$pageTitle = $group['group_name'];
$activeNav = 'groups';
require __DIR__ . '/includes/header.php';
$groupUrl = url('group_view.php?id=' . $gid);
?>
<div class="card group-head">
  <div class="group-head-main">
    <h1><?= h($group['group_name']) ?></h1>
    <div class="group-meta">
      <span class="badge <?= (int)$group['is_private'] ? 'badge-private' : 'badge-public' ?>">
        <?= icon((int)$group['is_private'] ? 'lock' : 'globe', 12) ?> <?= (int)$group['is_private'] ? 'Private' : 'Public' ?>
      </span>
      <span><?= icon('users', 14) ?> <?= (int)$group['member_count'] ?> members</span>
      <span>Created by <?= h($group['creator_name']) ?> · <?= h(fmt_date((string)$group['created_at'])) ?></span>
      <?php if ($isMember): ?>
        <span class="badge <?= $isAdmin ? 'badge-admin' : 'badge-member' ?>"><?= h($role) ?></span>
      <?php endif; ?>
    </div>
    <?php if (!empty($group['description'])): ?><p><?= nl2br(h($group['description'])) ?></p><?php endif; ?>
    <div class="user-card-actions">
      <?php if (!$isMember): ?>
        <form method="post" action="<?= h($groupUrl) ?>" class="inline-form" data-loading="1">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="join">
          <input type="hidden" name="group_id" value="<?= $gid ?>">
          <input type="hidden" name="redirect" value="<?= h($groupUrl) ?>">
          <button class="btn btn-primary btn-sm" type="submit">Join group</button>
        </form>
      <?php else: ?>
        <form method="post" action="<?= h($groupUrl) ?>" class="inline-form" data-confirm="Leave this group?" data-loading="1">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="leave">
          <input type="hidden" name="group_id" value="<?= $gid ?>">
          <input type="hidden" name="redirect" value="<?= h($groupUrl) ?>">
          <button class="btn btn-secondary btn-sm" type="submit">Leave group</button>
        </form>
      <?php endif; ?>
      <?php if ($isAdmin): ?>
        <form method="post" action="<?= h($groupUrl) ?>" class="inline-form" data-confirm="Delete the group and ALL its posts?" data-loading="1">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete_group">
          <input type="hidden" name="group_id" value="<?= $gid ?>">
          <input type="hidden" name="redirect" value="<?= h($groupUrl) ?>">
          <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 16) ?> Delete group</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if (!$canSeeContent): ?>
  <div class="card empty-state">
    <?= icon('lock', 40) ?>
    <h3>This group is private</h3>
    <p>Join the group to see its posts and members.</p>
  </div>
<?php else: ?>

  <?php if ($isMember): ?>
    <form class="card composer" method="post" action="<?= h($groupUrl) ?>" data-loading="1">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="post">
      <input type="hidden" name="group_id" value="<?= $gid ?>">
      <input type="hidden" name="redirect" value="<?= h($groupUrl) ?>">
      <label class="sr-only" for="groupPost">Post in this group</label>
      <textarea id="groupPost" name="content" required maxlength="2000" placeholder="Post something in <?= h($group['group_name']) ?>…"></textarea>
      <div class="composer-row">
        <button class="btn btn-primary" type="submit">Post in group</button>
        <span class="hint" style="margin:0">Group posts appear only in this group feed, not in the main newsfeed.</span>
      </div>
    </form>
  <?php endif; ?>

  <div class="card">
    <h2>Group posts (<?= count($posts) ?>)</h2>
    <?php if (!$posts): ?><p class="muted">No posts in this group yet.</p><?php endif; ?>
  </div>

  <?php foreach ($posts as $p): ?>
    <?= render_post_card($p, $me, $groupUrl) ?>
  <?php endforeach; ?>

  <div class="card">
    <h2><?= icon('users', 18) ?> Members (<?= count($members) ?>)</h2>
    <?php foreach ($members as $m): ?>
      <div class="member-row">
        <?= avatar($m, 36) ?>
        <span class="member-name">
          <a class="author" href="<?= h(url('profile.php?id=' . (int)$m['user_id'])) ?>"><?= h($m['username']) ?></a>
        </span>
        <span class="badge <?= $m['role'] === 'Admin' ? 'badge-admin' : 'badge-member' ?>"><?= h($m['role']) ?></span>
        <span class="muted" style="font-size:.78rem">joined <?= h(fmt_date((string)$m['joined_at'])) ?></span>
        <?php if ($isAdmin && (int)$m['user_id'] !== $me && $m['role'] === 'Member'): ?>
          <form method="post" action="<?= h($groupUrl) ?>" class="inline-form" data-loading="1">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="promote">
            <input type="hidden" name="group_id" value="<?= $gid ?>">
            <input type="hidden" name="user_id" value="<?= (int)$m['user_id'] ?>">
            <input type="hidden" name="redirect" value="<?= h($groupUrl) ?>">
            <button class="btn btn-secondary btn-sm" type="submit">Make admin</button>
          </form>
          <form method="post" action="<?= h($groupUrl) ?>" class="inline-form" data-confirm="Remove this member from the group?" data-loading="1">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove_member">
            <input type="hidden" name="group_id" value="<?= $gid ?>">
            <input type="hidden" name="user_id" value="<?= (int)$m['user_id'] ?>">
            <input type="hidden" name="redirect" value="<?= h($groupUrl) ?>">
            <button class="btn btn-danger btn-sm" type="submit">Remove</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
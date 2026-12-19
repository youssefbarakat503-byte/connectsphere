<?php
/**
 * Profile: avatar/bio (own only), counts, friendship state, visible posts.
 * Visibility is filtered with can_view_post() so the same rule is used everywhere.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$viewer = require_login();
$me = (int)$viewer['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_bio') {
        $bio = trim((string)($_POST['bio'] ?? ''));
        if (mb_strlen($bio) > 500) {
            flash_set('error', 'Bio is too long (max 500 characters).');
        } else {
            $pdo->prepare("UPDATE users SET bio = ? WHERE user_id = ?")->execute([$bio !== '' ? $bio : null, $me]);
            flash_set('success', 'Bio updated.');
        }
        redirect('profile.php?id=' . $me);
    }

    if ($action === 'upload_avatar') {
        $err = null;
        $path = handle_upload('avatar', 'avatars', $err);
        if ($err !== null)   { flash_set('error', $err); redirect('profile.php?id=' . $me); }
        if ($path === null)  { flash_set('error', 'Choose an image file first.'); redirect('profile.php?id=' . $me); }

        $old = $pdo->prepare("SELECT profile_photo FROM users WHERE user_id = ?");
        $old->execute([$me]);
        $oldPath = $old->fetchColumn();

        $pdo->prepare("UPDATE users SET profile_photo = ? WHERE user_id = ?")->execute([$path, $me]);
        if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $path) delete_upload($oldPath);
        $_SESSION['user']['profile_photo'] = $path;
        flash_set('success', 'Profile photo updated.');
        redirect('profile.php?id=' . $me);
    }

    if (in_array($action, ['send', 'cancel', 'accept', 'decline', 'unfriend'], true)) {
        $target = (int)($_POST['target'] ?? 0);
        $back = safe_local_path($_POST['redirect'] ?? null, url('profile.php?id=' . $target));
        if ($target <= 0 || $target === $me) { flash_set('error', 'Invalid user.'); redirect($back); }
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

    redirect('profile.php?id=' . $me);
}

$id = (int)($_GET['id'] ?? $me);
$st = $pdo->prepare("SELECT user_id, username, bio, profile_photo, join_date FROM users WHERE user_id = ?");
$st->execute([$id]);
$user = $st->fetch();
if ($user === null) { flash_set('error', 'User not found.'); redirect('index.php'); }

$isMe  = ($id === $me);
$state = $isMe ? 'self' : friendship_state($pdo, $me, $id);

// Counts for the header (three scalar subqueries, each an index lookup).
$st = $pdo->prepare("
  SELECT
    (SELECT COUNT(*) FROM posts p WHERE p.user_id = ? AND p.group_id IS NULL) AS post_count,
    (SELECT COUNT(*) FROM friendships f WHERE f.status = 'Accepted' AND (f.requester_id = ? OR f.addressee_id = ?)) AS friend_count,
    (SELECT COUNT(*) FROM group_members gm WHERE gm.user_id = ?) AS group_count
");
$st->execute([$id, $id, $id, $id]);
$counts = $st->fetch();

// This user's personal posts (group posts live in their group feed).
// Visibility is then filtered in PHP with can_view_post() — one rule for the whole app.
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
  WHERE p.user_id = ? AND p.group_id IS NULL
  GROUP BY p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility, p.created_at,
           u.username, u.profile_photo, mr.reaction_type
  ORDER BY p.created_at DESC, p.post_id DESC
  LIMIT 30
");
$st->execute([$me, $id]);
$posts = array_values(array_filter($st->fetchAll(), fn($p) => can_view_post($pdo, $me, $p)));

$pageTitle = $user['username'];
$activeNav = 'profile';
require __DIR__ . '/includes/header.php';
$currentUrl = safe_local_path($_SERVER['REQUEST_URI'] ?? null, url('profile.php?id=' . $id));
$profileUrl = url('profile.php?id=' . $id);
?>
<div class="card profile-head">
  <div class="profile-avatar-wrap">
    <?= avatar($user, 84) ?>
    <?php if ($isMe): ?>
      <form method="post" action="<?= h(url('profile.php')) ?>" enctype="multipart/form-data" class="avatar-form" data-loading="1">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload_avatar">
        <label class="btn btn-secondary btn-sm file-label">
          <?= icon('camera', 16) ?><span>Choose photo</span>
          <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif">
        </label>
        <button class="btn btn-primary btn-sm" type="submit">Upload</button>
      </form>
      <p class="hint">JPG, PNG, WEBP or GIF · max 2 MB</p>
    <?php endif; ?>
  </div>
  <div class="profile-info">
    <h1><?= h($user['username']) ?></h1>
    <p class="muted">Joined <?= h(fmt_date((string)$user['join_date'])) ?></p>
    <?php if (!empty($user['bio'])): ?><p><?= nl2br(h($user['bio'])) ?></p><?php endif; ?>
    <div class="stat-row">
      <span><strong><?= (int)$counts['post_count'] ?></strong> posts</span>
      <span><strong><?= (int)$counts['friend_count'] ?></strong> friends</span>
      <span><strong><?= (int)$counts['group_count'] ?></strong> groups</span>
    </div>
    <?php if (!$isMe): ?>
      <div class="profile-friend-state">
        <span class="badge badge-state-<?= h($state) ?>"><?= h(friend_state_label($state)) ?></span>
        <?= friend_action_html($id, $state, $profileUrl, $currentUrl) ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($isMe): ?>
  <details class="card">
    <summary>Edit bio</summary>
    <form method="post" action="<?= h(url('profile.php')) ?>" data-loading="1" style="margin-top:10px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_bio">
      <label for="bio">Bio (max 500 characters)</label>
      <textarea id="bio" name="bio" maxlength="500"><?= h($user['bio'] ?? '') ?></textarea>
      <button class="btn btn-primary btn-sm" type="submit">Save bio</button>
    </form>
  </details>
<?php endif; ?>

<div class="card">
  <h2>Posts (<?= count($posts) ?>)</h2>
  <?php if (!$posts): ?><p class="muted">No visible posts yet.</p><?php endif; ?>
</div>

<?php foreach ($posts as $p): ?>
  <?= render_post_card($p, $me, $currentUrl) ?>
<?php endforeach; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
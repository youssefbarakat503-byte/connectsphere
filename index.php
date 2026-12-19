<?php
/**
 * Main newsfeed: own posts + accepted friends' posts (non-group posts only).
 * Group posts live in their group feed (documented rule BR7).
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$viewer = require_login();
$me = (int)$viewer['user_id'];

// ---- Create post (Post/Redirect/Get) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_post') {
    csrf_verify();
    $content    = trim((string)($_POST['content'] ?? ''));
    $visibility = (($_POST['visibility'] ?? 'Public') === 'Friends') ? 'Friends' : 'Public';
    $errors = [];
    if ($content === '') $errors[] = 'Post text cannot be empty.';
    if (mb_strlen($content) > 2000) $errors[] = 'Post text is too long (max 2000 characters).';

    $uploadError = null;
    $imagePath = handle_upload('image', 'posts', $uploadError);
    if ($uploadError !== null) $errors[] = $uploadError;

    if ($errors) {
        foreach ($errors as $e) flash_set('error', $e);
    } else {
        try {
            $st = $pdo->prepare("INSERT INTO posts (user_id, content, image_path, visibility) VALUES (?, ?, ?, ?)");
            $st->execute([$me, $content, $imagePath, $visibility]);
            flash_set('success', 'Post published.');
        } catch (PDOException $e) {
            error_log('[ConnectSphere] create post: ' . $e->getMessage());
            flash_set('error', 'Could not publish the post. Please try again.');
        }
    }
    redirect('index.php');
}

// ---- Pagination ----
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset  = ($page - 1) * $perPage;

// Authors allowed in the feed: me + my accepted friends.
$authorIds = array_values(array_unique(array_merge([$me], friend_ids($pdo, $me))));
$inPh = implode(',', array_fill(0, count($authorIds), '?'));

/*
 * FEED QUERY — line by line:
 *  - posts p JOIN users u: author name/avatar for every card (FK join on PK).
 *  - LEFT JOIN (rb): one pre-aggregated row per post with the per-type reaction
 *    counts. Pre-aggregating prevents the classic fan-out (reactions × comments
 *    multiplying each other) that a direct JOIN + COUNT would cause.
 *  - LEFT JOIN (cc): one row per post with its comment count.
 *  - LEFT JOIN reactions mr: the viewer's own reaction for this post (the UNIQUE
 *    (user_id, post_id) key guarantees at most one row, so no duplicate posts).
 *  - WHERE p.group_id IS NULL: group posts belong to the group feed, not the feed.
 *  - p.user_id IN (...): own + accepted friends. Friends see both Public and
 *    Friends posts, so the visibility filter is exactly this author list.
 *  - GROUP BY lists every non-aggregated selected column: valid under
 *    ONLY_FULL_GROUP_BY on MySQL 8 and MariaDB, and with the pre-aggregated
 *    derived tables it keeps exactly one row per post.
 *  - ORDER BY created_at DESC, post_id DESC: newest first, stable tie-breaker.
 *  - LIMIT ? OFFSET ?: pagination (native prepared statement, bound as integers).
 */
$sql = "
  SELECT p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility, p.created_at,
         u.username, u.profile_photo,
         COALESCE(rb.like_cnt, 0)    AS like_cnt,
         COALESCE(rb.love_cnt, 0)    AS love_cnt,
         COALESCE(rb.insight_cnt, 0) AS insight_cnt,
         COALESCE(cc.cnt, 0)         AS comment_count,
         mr.reaction_type            AS my_reaction
  FROM posts p
  JOIN users u ON u.user_id = p.user_id
  LEFT JOIN (
      SELECT post_id,
             SUM(CASE WHEN reaction_type = 'Like'       THEN 1 ELSE 0 END) AS like_cnt,
             SUM(CASE WHEN reaction_type = 'Love'       THEN 1 ELSE 0 END) AS love_cnt,
             SUM(CASE WHEN reaction_type = 'Insightful' THEN 1 ELSE 0 END) AS insight_cnt
      FROM reactions
      GROUP BY post_id
  ) rb ON rb.post_id = p.post_id
  LEFT JOIN (
      SELECT post_id, COUNT(*) AS cnt
      FROM comments
      GROUP BY post_id
  ) cc ON cc.post_id = p.post_id
  LEFT JOIN reactions mr ON mr.post_id = p.post_id AND mr.user_id = ?
  WHERE p.group_id IS NULL
    AND p.user_id IN ($inPh)
  GROUP BY p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility, p.created_at,
           u.username, u.profile_photo, mr.reaction_type
  ORDER BY p.created_at DESC, p.post_id DESC
  LIMIT ? OFFSET ?
";
$st = $pdo->prepare($sql);
$i = 1;
$st->bindValue($i++, $me, PDO::PARAM_INT);
foreach ($authorIds as $aid) $st->bindValue($i++, (int)$aid, PDO::PARAM_INT);
$st->bindValue($i++, $perPage + 1, PDO::PARAM_INT); // fetch one extra row to detect "next page"
$st->bindValue($i++, $offset, PDO::PARAM_INT);
$st->execute();
$posts = $st->fetchAll();
$hasNext = count($posts) > $perPage;
if ($hasNext) array_pop($posts);

// Sidebar data: my profile row, pending requests, my groups.
$st = $pdo->prepare("SELECT user_id, username, bio, profile_photo, join_date FROM users WHERE user_id = ?");
$st->execute([$me]);
$meRow = $st->fetch();

$st = $pdo->prepare("SELECT COUNT(*) FROM friendships WHERE addressee_id = ? AND status = 'Pending'");
$st->execute([$me]);
$pendingCount = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT g.group_id, g.group_name, gm.role
                     FROM group_members gm JOIN interest_groups g ON g.group_id = gm.group_id
                     WHERE gm.user_id = ? ORDER BY g.group_name ASC LIMIT 5");
$st->execute([$me]);
$myGroups = $st->fetchAll();

$pageTitle = 'Feed';
$activeNav = 'feed';
require __DIR__ . '/includes/header.php';
$currentUrl = safe_local_path($_SERVER['REQUEST_URI'] ?? null, url('index.php'));
?>
<div class="layout">
  <section class="feed-col">
    <form class="card composer" method="post" action="<?= h(url('index.php')) ?>" enctype="multipart/form-data" data-loading="1">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_post">
      <label class="sr-only" for="postContent">Post text</label>
      <textarea id="postContent" name="content" required maxlength="2000" placeholder="Share something with your friends…"></textarea>
      <div class="composer-row">
        <label class="file-label">
          <?= icon('camera', 18) ?><span>Add photo</span>
          <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" data-preview="#composerPreview">
        </label>
        <label class="sr-only" for="postVisibility">Visibility</label>
        <select id="postVisibility" name="visibility" title="Who can see this post">
          <option value="Public">Public</option>
          <option value="Friends">Friends only</option>
        </select>
        <button class="btn btn-primary" type="submit">Post</button>
      </div>
      <img id="composerPreview" class="preview-img" alt="Selected image preview" hidden>
      <p class="hint">Images: JPG, PNG, WEBP or GIF, max 2 MB. Group posts are published inside their group page.</p>
    </form>

    <?php if (!$posts): ?>
      <div class="card empty-state">
        <?= icon('inbox', 40) ?>
        <h3>Your feed is empty</h3>
        <p>Add some friends or publish your first post above.</p>
        <a class="btn btn-primary" href="<?= h(url('search.php')) ?>">Find people</a>
      </div>
    <?php endif; ?>

    <?php foreach ($posts as $p): ?>
      <?= render_post_card($p, $me, $currentUrl) ?>
    <?php endforeach; ?>

    <div class="pagination">
      <?php if ($page > 1): ?>
        <a class="btn btn-secondary btn-sm" href="<?= h(url('index.php?page=' . ($page - 1))) ?>"><?= icon('arrow-left', 16) ?> Newer</a>
      <?php else: ?><span></span><?php endif; ?>
      <?php if ($hasNext): ?>
        <a class="btn btn-secondary btn-sm" href="<?= h(url('index.php?page=' . ($page + 1))) ?>">Older <?= icon('arrow-right', 16) ?></a>
      <?php endif; ?>
    </div>
  </section>

  <aside class="side-col">
    <div class="card">
      <div class="post-head">
        <?= avatar($meRow, 44) ?>
        <div class="post-head-meta">
          <a class="author" href="<?= h(url('profile.php?id=' . $me)) ?>"><?= h($meRow['username']) ?></a>
          <div class="post-sub">Joined <?= h(fmt_date((string)$meRow['join_date'])) ?></div>
        </div>
      </div>
      <?php if (!empty($meRow['bio'])): ?><p class="muted"><?= nl2br(h($meRow['bio'])) ?></p><?php endif; ?>
      <a class="btn btn-secondary btn-sm" href="<?= h(url('profile.php?id=' . $me)) ?>">View profile</a>
    </div>

    <div class="card">
      <h3><?= icon('users', 18) ?> Friend requests</h3>
      <?php if ($pendingCount > 0): ?>
        <p>You have <strong><?= $pendingCount ?></strong> pending request<?= $pendingCount === 1 ? '' : 's' ?>.</p>
        <a class="btn btn-primary btn-sm" href="<?= h(url('friends.php')) ?>">Review requests</a>
      <?php else: ?>
        <p class="muted">No pending requests.</p>
      <?php endif; ?>
    </div>

    <div class="card">
      <h3><?= icon('layers', 18) ?> Your groups</h3>
      <?php if (!$myGroups): ?>
        <p class="muted">You have not joined any group yet.</p>
      <?php else: ?>
        <ul class="plain-list">
          <?php foreach ($myGroups as $g): ?>
            <li>
              <a href="<?= h(url('group_view.php?id=' . (int)$g['group_id'])) ?>"><?= h($g['group_name']) ?></a>
              <span class="badge <?= $g['role'] === 'Admin' ? 'badge-admin' : 'badge-member' ?>"><?= h($g['role']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <a class="btn btn-secondary btn-sm" href="<?= h(url('groups.php')) ?>">Browse groups</a>
    </div>
  </aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
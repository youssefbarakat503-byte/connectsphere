<?php
/**
 * Post page: view one post, react, comment, edit/delete own post and comments.
 * Privacy is enforced with can_view_post() for viewing, reacting and commenting.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$viewer = require_login();
$me = (int)$viewer['user_id'];

// ---------------- POST actions (all PRG) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');
    $postId = (int)($_POST['post_id'] ?? 0);
    $back   = safe_local_path($_POST['redirect'] ?? null, url('index.php'));

    // ---- Reaction toggle: one reaction per user per post ----
    if ($action === 'react') {
        $type = (string)($_POST['type'] ?? '');
        if (!in_array($type, REACTION_TYPES, true)) { flash_set('error', 'Unknown reaction type.'); redirect($back); }

        $post = fetch_post($pdo, $postId);
        if ($post === null) { flash_set('error', 'That post no longer exists.'); redirect($back); }
        if (!can_view_post($pdo, $me, $post)) { flash_set('error', 'You are not allowed to react to this post.'); redirect($back); }

        try {
            // Transaction + FOR UPDATE on the UNIQUE(user_id, post_id) row:
            // same type → delete (toggle off), other type → update, none → insert.
            // The database keeps exactly one row per (user, post) in every case.
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT reaction_type FROM reactions WHERE user_id = ? AND post_id = ? FOR UPDATE");
            $st->execute([$me, $postId]);
            $current = $st->fetchColumn();
            if ($current === $type) {
                $pdo->prepare("DELETE FROM reactions WHERE user_id = ? AND post_id = ?")->execute([$me, $postId]);
            } elseif ($current !== false) {
                $pdo->prepare("UPDATE reactions SET reaction_type = ? WHERE user_id = ? AND post_id = ?")->execute([$type, $me, $postId]);
            } else {
                $pdo->prepare("INSERT INTO reactions (post_id, user_id, reaction_type) VALUES (?, ?, ?)")->execute([$postId, $me, $type]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[ConnectSphere] react: ' . $e->getMessage());
            flash_set('error', 'Could not save your reaction. Please try again.');
        }
        redirect($back);
    }

    // ---- Add comment ----
    if ($action === 'comment') {
        $content = trim((string)($_POST['content'] ?? ''));
        if ($content === '') { flash_set('error', 'Comment cannot be empty.'); redirect($back); }
        if (mb_strlen($content) > 1000) { flash_set('error', 'Comment is too long (max 1000 characters).'); redirect($back); }

        $post = fetch_post($pdo, $postId);
        if ($post === null) { flash_set('error', 'That post no longer exists.'); redirect($back); }
        if (!can_view_post($pdo, $me, $post)) { flash_set('error', 'You are not allowed to comment on this post.'); redirect($back); }

        try {
            $pdo->prepare("INSERT INTO comments (post_id, user_id, content) VALUES (?, ?, ?)")->execute([$postId, $me, $content]);
            flash_set('success', 'Comment added.');
        } catch (PDOException $e) {
            error_log('[ConnectSphere] comment: ' . $e->getMessage());
            flash_set('error', 'Could not add the comment. Please try again.');
        }
        redirect($back);
    }

    // ---- Edit own post ----
    if ($action === 'edit_post') {
        $content = trim((string)($_POST['content'] ?? ''));
        if ($content === '' || mb_strlen($content) > 2000) { flash_set('error', 'Post text must be between 1 and 2000 characters.'); redirect($back); }
        // Ownership check first (rowCount() is 0 when the text is unchanged).
        $own = $pdo->prepare("SELECT 1 FROM posts WHERE post_id = ? AND user_id = ?");
        $own->execute([$postId, $me]);
        if (!$own->fetch()) { flash_set('error', 'You can only edit your own posts.'); redirect($back); }
        $pdo->prepare("UPDATE posts SET content = ? WHERE post_id = ? AND user_id = ?")->execute([$content, $postId, $me]);
        flash_set('success', 'Post updated.');
        redirect($back);
    }

    // ---- Delete own post (comments + reactions cascade) ----
    if ($action === 'delete_post') {
        $post = fetch_post($pdo, $postId);
        if ($post === null || (int)$post['user_id'] !== $me) { flash_set('error', 'You can only delete your own posts.'); redirect($back); }
        // The WHERE clause enforces ownership in SQL as well.
        $st = $pdo->prepare("DELETE FROM posts WHERE post_id = ? AND user_id = ?");
        $st->execute([$postId, $me]);
        if ($st->rowCount() > 0) {
            delete_upload($post['image_path'] ?? null);
            flash_set('success', 'Post deleted.');
            redirect('profile.php?id=' . $me);
        }
        flash_set('error', 'Could not delete the post.');
        redirect($back);
    }

    // ---- Edit own comment ----
    if ($action === 'edit_comment') {
        $cid = (int)($_POST['comment_id'] ?? 0);
        $content = trim((string)($_POST['content'] ?? ''));
        if ($content === '' || mb_strlen($content) > 1000) { flash_set('error', 'Comment must be between 1 and 1000 characters.'); redirect($back); }
        $own = $pdo->prepare("SELECT 1 FROM comments WHERE comment_id = ? AND user_id = ?");
        $own->execute([$cid, $me]);
        if (!$own->fetch()) { flash_set('error', 'You can only edit your own comments.'); redirect($back); }
        $pdo->prepare("UPDATE comments SET content = ? WHERE comment_id = ? AND user_id = ?")->execute([$content, $cid, $me]);
        flash_set('success', 'Comment updated.');
        redirect($back);
    }

    // ---- Delete own comment ----
    if ($action === 'delete_comment') {
        $cid = (int)($_POST['comment_id'] ?? 0);
        $st = $pdo->prepare("DELETE FROM comments WHERE comment_id = ? AND user_id = ?");
        $st->execute([$cid, $me]);
        flash_set($st->rowCount() > 0 ? 'success' : 'error', $st->rowCount() > 0 ? 'Comment deleted.' : 'You can only delete your own comments.');
        redirect($back);
    }

    redirect($back);
}

// ---------------- GET: show the post ----------------
$pid = (int)($_GET['id'] ?? 0);
$post = fetch_post_with_counts($pdo, $pid, $me);
if ($post === null) { flash_set('error', 'Post not found.'); redirect('index.php'); }

$pageTitle = 'Post';
$activeNav = 'feed';
require __DIR__ . '/includes/header.php';

// The single privacy check for the whole page (view + comment + react).
if (!can_view_post($pdo, $me, $post)) {
    echo '<div class="card empty-state">' . icon('lock', 40)
       . '<h3>You cannot view this post</h3><p>It is limited to the author\'s accepted friends (or the group members).</p>'
       . '<a class="btn btn-primary" href="' . h(url('index.php')) . '">Back to feed</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$postUrl = url('post.php?id=' . $pid);
$isOwner = ((int)$post['user_id'] === $me);
$editing = $isOwner && (($_GET['edit'] ?? '') === '1');

// Comments for this post, oldest first (index (post_id, created_at)).
$st = $pdo->prepare("SELECT c.comment_id, c.user_id, c.content, c.created_at, u.username, u.profile_photo
                     FROM comments c JOIN users u ON u.user_id = c.user_id
                     WHERE c.post_id = ?
                     ORDER BY c.created_at ASC, c.comment_id ASC");
$st->execute([$pid]);
$comments = $st->fetchAll();
?>
<?= render_post_card($post, $me, $postUrl) ?>

<?php if ($isOwner): ?>
  <div class="card owner-bar">
    <?php if ($editing): ?>
      <a class="btn btn-secondary btn-sm" href="<?= h($postUrl) ?>">Cancel edit</a>
    <?php else: ?>
      <a class="btn btn-secondary btn-sm" href="<?= h($postUrl . '&edit=1') ?>"><?= icon('edit', 16) ?> Edit post</a>
    <?php endif; ?>
    <form method="post" action="<?= h(url('post.php')) ?>" class="inline-form" data-confirm="Delete this post and all its comments?">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete_post">
      <input type="hidden" name="post_id" value="<?= $pid ?>">
      <input type="hidden" name="redirect" value="<?= h($postUrl) ?>">
      <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 16) ?> Delete post</button>
    </form>
  </div>
<?php endif; ?>

<?php if ($editing): ?>
  <form class="card" method="post" action="<?= h(url('post.php')) ?>" data-loading="1">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="edit_post">
    <input type="hidden" name="post_id" value="<?= $pid ?>">
    <input type="hidden" name="redirect" value="<?= h($postUrl) ?>">
    <label for="editPost">Edit post text</label>
    <textarea id="editPost" name="content" required maxlength="2000"><?= h($post['content']) ?></textarea>
    <button class="btn btn-primary btn-sm" type="submit">Save changes</button>
  </form>
<?php endif; ?>

<div class="card comments">
  <h3><?= icon('comment', 18) ?> Comments (<?= count($comments) ?>)</h3>
  <?php if (!$comments): ?><p class="muted">No comments yet. Be the first to reply.</p><?php endif; ?>

  <?php foreach ($comments as $c): ?>
    <div class="comment">
      <?= avatar($c, 32) ?>
      <div class="comment-main">
        <div class="comment-head">
          <a class="author" href="<?= h(url('profile.php?id=' . (int)$c['user_id'])) ?>"><?= h($c['username']) ?></a>
          <?= time_tag((string)$c['created_at']) ?>
        </div>
        <p class="comment-text"><?= nl2br(h($c['content'])) ?></p>
        <?php if ((int)$c['user_id'] === $me): ?>
          <details class="comment-edit">
            <summary>Edit / Delete</summary>
            <form method="post" action="<?= h(url('post.php')) ?>" data-loading="1">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="edit_comment">
              <input type="hidden" name="comment_id" value="<?= (int)$c['comment_id'] ?>">
              <input type="hidden" name="post_id" value="<?= $pid ?>">
              <input type="hidden" name="redirect" value="<?= h($postUrl) ?>">
              <label class="sr-only" for="editC<?= (int)$c['comment_id'] ?>">Edit comment</label>
              <textarea id="editC<?= (int)$c['comment_id'] ?>" name="content" required maxlength="1000"><?= h($c['content']) ?></textarea>
              <button class="btn btn-primary btn-sm" type="submit">Save</button>
            </form>
            <form method="post" action="<?= h(url('post.php')) ?>" class="inline-form" data-confirm="Delete this comment?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_comment">
              <input type="hidden" name="comment_id" value="<?= (int)$c['comment_id'] ?>">
              <input type="hidden" name="post_id" value="<?= $pid ?>">
              <input type="hidden" name="redirect" value="<?= h($postUrl) ?>">
              <button class="btn btn-danger btn-sm" type="submit">Delete</button>
            </form>
          </details>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <form method="post" action="<?= h(url('post.php')) ?>" class="comment-form" data-loading="1">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="comment">
    <input type="hidden" name="post_id" value="<?= $pid ?>">
    <input type="hidden" name="redirect" value="<?= h($postUrl) ?>">
    <label class="sr-only" for="commentBox">Write a comment</label>
    <textarea id="commentBox" name="content" required maxlength="1000" placeholder="Write a comment…"></textarea>
    <button class="btn btn-primary btn-sm" type="submit">Comment</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
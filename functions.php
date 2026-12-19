<?php
if (session_status() === PHP_SESSION_NONE) session_start();

function h($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

function current_user() { return $_SESSION['user'] ?? null; }

function require_login() {
    if (!current_user()) {
        header('Location: /connectsphere/auth/login.php');
        exit;
    }
}

function get_friends($pdo, $uid) {
    $stmt = $pdo->prepare("
        SELECT CASE WHEN requester_id = ? THEN addressee_id ELSE requester_id END
        FROM friendships
        WHERE status = 'Accepted' AND (requester_id = ? OR addressee_id = ?)
    ");
    $stmt->execute([$uid, $uid, $uid]);
    return array_column($stmt->fetchAll(), 0);
}

function is_friend($pdo, $a, $b) {
    $stmt = $pdo->prepare("
        SELECT 1 FROM friendships
        WHERE status = 'Accepted'
          A<?php
/**
 * ConnectSphere — shared helpers.
 * Every SQL statement in the app is a prepared statement (PDO, emulation off).
 */

// ---------------------------------------------------------------- session
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ---------------------------------------------------------------- errors
// Safety net: unexpected exceptions are logged and the user gets a friendly page.
set_exception_handler(function (Throwable $e): void {
    error_log('[ConnectSphere] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Error</title>'
       . '<div style="font-family:system-ui;padding:48px 20px;max-width:560px;margin:0 auto">'
       . '<h1>Something went wrong</h1><p>Please go back and try again.</p></div></html>';
    exit;
});

// Reaction types allowed by the ENUM — also the PHP whitelist.
const REACTION_TYPES = ['Like', 'Love', 'Insightful'];

// ---------------------------------------------------------------- basics
function h($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

function url(string $path = ''): string { return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/'); }

function redirect(string $to): void {
    if (preg_match('~^https?://~i', $to) || str_starts_with($to, '/')) {
        header('Location: ' . $to);
    } else {
        header('Location: ' . url($to));
    }
    exit;
}

/** Only allow redirect targets that live inside this app (no open redirects). */
function safe_local_path(?string $path, string $fallback): string {
    if (!is_string($path) || $path === '') return $fallback;
    $prefix = rtrim(BASE_URL, '/') . '/';
    if (!str_starts_with($path, $prefix)) return $fallback;
    if (str_contains($path, '//') || str_contains($path, '\\') || str_contains($path, "\n") || str_contains($path, "\r")) return $fallback;
    return $path;
}

// ---------------------------------------------------------------- flash
function flash_set(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}
function flash_pull(): array {
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}
function flash_render(): string {
    $items = flash_pull();
    if (!$items) return '';
    $out = '<div class="flash-stack">';
    foreach ($items as $f) {
        $type = in_array($f['type'], ['success', 'error', 'info'], true) ? $f['type'] : 'info';
        $ic   = $type === 'success' ? 'check' : ($type === 'error' ? 'x' : 'inbox');
        $out .= '<div class="flash flash-' . $type . '" role="status">'
              . icon($ic, 16)
              . '<span>' . h($f['message']) . '</span>'
              . '<button class="flash-close" type="button" aria-label="Dismiss">' . icon('x', 14) . '</button>'
              . '</div>';
    }
    return $out . '</div>';
}

// ---------------------------------------------------------------- CSRF
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}
function csrf_verify(): void {
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || $sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Invalid request</title>'
           . '<div style="font-family:system-ui;padding:48px 20px;max-width:560px;margin:0 auto">'
           . '<h1>Invalid or missing security token</h1>'
           . '<p>Please go back, reload the page and try again.</p></div></html>';
        exit;
    }
}

// ---------------------------------------------------------------- auth
function current_user(): ?array { return $_SESSION['user'] ?? null; }

function require_login(): array {
    $u = current_user();
    if ($u === null) {
        flash_set('error', 'Please log in to continue.');
        redirect('auth/login.php');
    }
    return $u;
}

// ---------------------------------------------------------------- icons (inline SVG only)
function icon(string $name, int $size = 18): string {
    static $paths = [
        'menu'        => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'search'      => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.6-3.6"/>',
        'globe'       => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c2.5 3 2.5 15 0 18"/><path d="M12 3c-2.5 3-2.5 15 0 18"/>',
        'users'       => '<path d="M17 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 5 18.5V20"/><circle cx="11" cy="7.5" r="3.5"/><path d="M21 20v-1.5a3.5 3.5 0 0 0-2.5-3.35"/><path d="M16.5 4.2a3.5 3.5 0 0 1 0 6.6"/>',
        'user'        => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'thumb'       => '<path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/>',
        'heart'       => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21.3l7.8-7.8 1-1.1a5.5 5.5 0 0 0 0-7.8z"/>',
        'bulb'        => '<path d="M9 18h6"/><path d="M10 22h4"/><path d="M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2z"/>',
        'comment'     => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'plus'        => '<path d="M12 5v14M5 12h14"/>',
        'logout'      => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'layers'      => '<path d="M12 2 2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/>',
        'lock'        => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'trash'       => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/>',
        'edit'        => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'check'       => '<path d="M20 6 9 17l-5-5"/>',
        'x'           => '<path d="M18 6 6 18M6 6l12 12"/>',
        'clock'       => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'camera'      => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
        'inbox'       => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5h13l3.5 7v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6z"/>',
        'brand'       => '<circle cx="7" cy="12" r="3"/><circle cx="17" cy="6" r="3"/><circle cx="17" cy="18" r="3"/><path d="M9.7 10.7 14.3 7.3M9.7 13.3l4.6 3.4"/>',
        'arrow-left'  => '<path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="M12 5l7 7-7 7"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="icon" xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size
         . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
}

function reaction_icon_name(string $type): string {
    return ['Like' => 'thumb', 'Love' => 'heart', 'Insightful' => 'bulb'][$type] ?? 'thumb';
}

// ---------------------------------------------------------------- time
function time_ago(string $mysqlDatetime): string {
    $ts = strtotime($mysqlDatetime);
    if ($ts === false) return '';
    $diff = time() - $ts;
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return intdiv($diff, 60) . 'm ago';
    if ($diff < 86400) return intdiv($diff, 3600) . 'h ago';
    if ($diff < 604800) return intdiv($diff, 86400) . 'd ago';
    return date('M j', $ts);
}
function time_tag(string $mysqlDatetime): string {
    $ts = strtotime($mysqlDatetime) ?: time();
    return '<time datetime="' . h(date('c', $ts)) . '" title="' . h(date('M j, Y \a\t g:i a', $ts)) . '">'
         . h(time_ago($mysqlDatetime)) . '</time>';
}
function fmt_date(string $mysqlDatetime): string {
    $ts = strtotime($mysqlDatetime);
    return $ts ? date('F j, Y', $ts) : '';
}

// ---------------------------------------------------------------- avatar
function avatar(array $user, int $size = 36): string {
    $name  = (string)($user['username'] ?? '?');
    $photo = $user['profile_photo'] ?? null;
    if (is_string($photo) && $photo !== '' && is_file(__DIR__ . '/../' . $photo)) {
        return '<img class="avatar" src="' . h(url($photo)) . '" alt="' . h($name) . '" width="' . $size . '" height="' . $size
             . '" style="width:' . $size . 'px;height:' . $size . 'px">';
    }
    $initial = mb_strtoupper(mb_substr($name, 0, 1));
    $hue = (int)(crc32($name) % 360);
    return '<span class="avatar avatar-letter" aria-hidden="true" style="width:' . $size . 'px;height:' . $size
         . 'px;font-size:' . (int)round($size * 0.45) . 'px;background:hsl(' . $hue . ' 45% 38%)">' . h($initial) . '</span>';
}

// ---------------------------------------------------------------- uploads
/**
 * Validate + store an uploaded image. Returns the relative path stored in the DB
 * (assets/uploads/<subdir>/<random>.<ext>) or null when no file was sent.
 * Validation: real MIME via finfo, extension whitelist, 2 MB limit, random name.
 */
function handle_upload(string $field, string $subdir, ?string &$error): ?string {
    $error = null;
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) return null;
    $f = $_FILES[$field];
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) { $error = 'The upload failed (code ' . (int)$f['error'] . ').'; return null; }
    if (!is_uploaded_file($f['tmp_name'])) { $error = 'The upload could not be verified.'; return null; }
    if ((int)$f['size'] > MAX_UPLOAD_BYTES) { $error = 'The image is larger than 2 MB.'; return null; }
    if (!class_exists('finfo')) { $error = 'Server is missing the fileinfo extension.'; return null; }

    // 1) real MIME from file contents (a .php renamed to .jpg is detected here)
    $mimeToExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string)$finfo->file($f['tmp_name']);
    if (!isset($mimeToExt[$mime])) { $error = 'Only JPG, PNG, WEBP or GIF images are allowed.'; return null; }

    // 2) client extension must also be whitelisted
    $clientExt = strtolower((string)pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    if (!in_array($clientExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        $error = 'Only .jpg, .png, .webp or .gif files are allowed.';
        return null;
    }

    // 3) random stored name, extension derived from the real MIME type
    $dir = rtrim(UPLOAD_DIR, '/\\') . '/' . $subdir;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) { $error = 'Upload folder is not writable.'; return null; }
    $name = bin2hex(random_bytes(16)) . '.' . $mimeToExt[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { $error = 'Could not save the uploaded image.'; return null; }
    return 'assets/uploads/' . $subdir . '/' . $name;
}

function delete_upload(?string $relPath): void {
    if (!is_string($relPath) || !str_starts_with($relPath, 'assets/uploads/')) return;
    $full = __DIR__ . '/../' . $relPath;
    if (is_file($full)) @unlink($full);
}

// ---------------------------------------------------------------- friendships
function friendship_row(PDO $pdo, int $a, int $b): ?array {
    // One row exists per unordered pair (UNIQUE on the generated low/high columns),
    // so looking up either direction returns the same single row.
    $st = $pdo->prepare("SELECT friendship_id, requester_id, addressee_id, status, created_at, responded_at
                         FROM friendships
                         WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)
                         LIMIT 1");
    $st->execute([$a, $b, $b, $a]);
    $row = $st->fetch();
    return $row ?: null;
}

function friendship_state(PDO $pdo, int $viewer, int $other): string {
    static $cache = [];
    if ($viewer === $other) return 'self';
    $key = $viewer . ':' . $other;
    if (isset($cache[$key])) return $cache[$key];
    $row = friendship_row($pdo, $viewer, $other);
    if ($row === null)                            $state = 'none';
    elseif ($row['status'] === 'Accepted')        $state = 'friends';
    elseif ($row['status'] === 'Declined')        $state = 'declined';
    elseif ((int)$row['requester_id'] === $viewer) $state = 'pending_sent';
    else                                          $state = 'pending_received';
    return $cache[$key] = $state;
}

/** One query for all pairs between the viewer and the given user ids (either direction). */
function friendship_states(PDO $pdo, int $viewer, array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0 && $i !== $viewer)));
    if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT requester_id, addressee_id, status FROM friendships
            WHERE (requester_id = ? AND addressee_id IN ($ph))
               OR (addressee_id = ? AND requester_id IN ($ph))";
    $st = $pdo->prepare($sql);
    $st->execute(array_merge([$viewer], $ids, [$viewer], $ids));
    $out = [];
    foreach ($st->fetchAll() as $row) {
        $other = ((int)$row['requester_id'] === $viewer) ? (int)$row['addressee_id'] : (int)$row['requester_id'];
        if ($row['status'] === 'Accepted')      $out[$other] = 'friends';
        elseif ($row['status'] === 'Declined')  $out[$other] = 'declined';
        else $out[$other] = ((int)$row['requester_id'] === $viewer) ? 'pending_sent' : 'pending_received';
    }
    return $out;
}

function is_friend(PDO $pdo, int $a, int $b): bool { return friendship_state($pdo, $a, $b) === 'friends'; }

function friend_ids(PDO $pdo, int $uid): array {
    // Accepted friends in either direction; CASE normalises the recursive M:N relation
    // into one friend_id per row.
    $st = $pdo->prepare("SELECT CASE WHEN requester_id = ? THEN addressee_id ELSE requester_id END AS friend_id
                         FROM friendships
                         WHERE status = 'Accepted' AND (requester_id = ? OR addressee_id = ?)");
    $st->execute([$uid, $uid, $uid]);
    return array_map('intval', array_column($st->fetchAll(), 'friend_id'));
}

function send_friend_request(PDO $pdo, int $from, int $to): array {
    if ($from === $to) return [false, 'You cannot add yourself as a friend.'];
    $row = friendship_row($pdo, $from, $to);
    if ($row !== null) {
        if ($row['status'] === 'Accepted') return [false, 'You are already friends.'];
        if ($row['status'] === 'Pending') {
            return (int)$row['requester_id'] === $from
                ? [false, 'You already sent a request.']
                : [false, 'They already sent you a request — accept it in your incoming requests.'];
        }
        // Declined: re-use the same row (flip back to Pending, possibly swapping who asks).
        // The unordered-pair UNIQUE key stays valid, so no duplicate row can be created.
        $st = $pdo->prepare("UPDATE friendships
                             SET requester_id = ?, addressee_id = ?, status = 'Pending', created_at = NOW(), responded_at = NULL
                             WHERE friendship_id = ?");
        $st->execute([$from, $to, (int)$row['friendship_id']]);
        return [true, 'Friend request re-sent.'];
    }
    try {
        $pdo->prepare("INSERT INTO friendships (requester_id, addressee_id) VALUES (?, ?)")->execute([$from, $to]);
        return [true, 'Friend request sent.'];
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') return [false, 'A request already exists between you two.'];
        error_log('[ConnectSphere] send_friend_request: ' . $e->getMessage());
        return [false, 'Could not send the request. Please try again.'];
    }
}

function respond_friend_request(PDO $pdo, int $me, int $otherId, string $decision): array {
    $status = $decision === 'accept' ? 'Accepted' : 'Declined';
    // Only the addressee may accept/decline — enforced in the WHERE clause.
    $st = $pdo->prepare("UPDATE friendships SET status = ?, responded_at = NOW()
                         WHERE requester_id = ? AND addressee_id = ? AND status = 'Pending'");
    $st->execute([$status, $otherId, $me]);
    if ($st->rowCount() === 0) return [false, 'No pending request from that user.'];
    return [true, $decision === 'accept' ? 'Friend request accepted.' : 'Friend request declined.'];
}

function cancel_friend_request(PDO $pdo, int $me, int $otherId): array {
    // Only the requester can cancel (requester_id = me).
    $st = $pdo->prepare("DELETE FROM friendships WHERE requester_id = ? AND addressee_id = ? AND status = 'Pending'");
    $st->execute([$me, $otherId]);
    return $st->rowCount() ? [true, 'Request cancelled.'] : [false, 'No pending request to cancel.'];
}

function unfriend(PDO $pdo, int $me, int $otherId): array {
    $st = $pdo->prepare("DELETE FROM friendships
                         WHERE status = 'Accepted'
                           AND ((requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?))");
    $st->execute([$me, $otherId, $otherId, $me]);
    return $st->rowCount() ? [true, 'Removed from your friends.'] : [false, 'You are not friends with that user.'];
}

// ---------------------------------------------------------------- groups / privacy
function group_role(PDO $pdo, int $gid, int $uid): ?string {
    $st = $pdo->prepare("SELECT role FROM group_members WHERE group_id = ? AND user_id = ?");
    $st->execute([$gid, $uid]);
    $r = $st->fetchColumn();
    return $r === false ? null : (string)$r;
}
function group_admin_count(PDO $pdo, int $gid): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM group_members WHERE group_id = ? AND role = 'Admin'");
    $st->execute([$gid]);
    return (int)$st->fetchColumn();
}
function fetch_group(PDO $pdo, int $gid): ?array {
    // Group row + creator name + member count (one scalar subquery on PK(group_id, user_id)).
    $st = $pdo->prepare("SELECT g.group_id, g.group_name, g.description, g.is_private, g.creator_id, g.created_at,
                                u.username AS creator_name,
                                (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.group_id) AS member_count
                         FROM interest_groups g
                         JOIN users u ON u.user_id = g.creator_id
                         WHERE g.group_id = ?");
    $st->execute([$gid]);
    $row = $st->fetch();
    return $row ?: null;
}
function can_view_group(PDO $pdo, int $viewerId, int $groupId): bool {
    $g = fetch_group($pdo, $groupId);
    if ($g === null) return false;
    if ((int)$g['is_private'] === 0) return true;          // public group → any logged-in user
    return group_role($pdo, $groupId, $viewerId) !== null; // private group → members only
}
/**
 * The single privacy rule used everywhere (post page, comments, reactions,
 * feed/profile listings):
 *   - author always sees their own post
 *   - group post → group rule (public group: everyone, private group: members)
 *   - Public post → any logged-in user
 *   - Friends post → author + accepted friends only
 */
function can_view_post(PDO $pdo, int $viewerId, array $post): bool {
    if ((int)$post['user_id'] === $viewerId) return true;
    if (isset($post['group_id']) && $post['group_id'] !== null) {
        return can_view_group($pdo, $viewerId, (int)$post['group_id']);
    }
    if (($post['visibility'] ?? 'Public') === 'Public') return true;
    return is_friend($pdo, $viewerId, (int)$post['user_id']);
}

// ---------------------------------------------------------------- posts
function fetch_post(PDO $pdo, int $postId): ?array {
    // Raw post + author + group name (used for permission checks and edits).
    $st = $pdo->prepare("SELECT p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility, p.created_at,
                                u.username, u.profile_photo, g.group_name
                         FROM posts p
                         JOIN users u ON u.user_id = p.user_id
                         LEFT JOIN interest_groups g ON g.group_id = p.group_id
                         WHERE p.post_id = ?");
    $st->execute([$postId]);
    $row = $st->fetch();
    return $row ?: null;
}

function fetch_post_with_counts(PDO $pdo, int $postId, int $viewerId): ?array {
    // One post + per-type reaction counts + comment count + the viewer's reaction.
    // Correlated scalar subqueries are index lookups on post_id for exactly one post.
    $st = $pdo->prepare("SELECT p.post_id, p.user_id, p.group_id, p.content, p.image_path, p.visibility, p.created_at,
                                u.username, u.profile_photo, g.group_name,
                                (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.post_id AND r.reaction_type = 'Like')       AS like_cnt,
                                (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.post_id AND r.reaction_type = 'Love')       AS love_cnt,
                                (SELECT COUNT(*) FROM reactions r WHERE r.post_id = p.post_id AND r.reaction_type = 'Insightful') AS insight_cnt,
                                (SELECT COUNT(*) FROM comments  c WHERE c.post_id = p.post_id)                                     AS comment_count,
                                (SELECT r.reaction_type FROM reactions r WHERE r.post_id = p.post_id AND r.user_id = ? LIMIT 1)  AS my_reaction
                         FROM posts p
                         JOIN users u ON u.user_id = p.user_id
                         LEFT JOIN interest_groups g ON g.group_id = p.group_id
                         WHERE p.post_id = ?");
    $st->execute([$viewerId, $postId]);
    $row = $st->fetch();
    return $row ?: null;
}

function visibility_badge(string $visibility): string {
    if ($visibility === 'Friends') {
        return '<span class="badge badge-friends" title="Visible to the author and accepted friends">' . icon('users', 12) . ' Friends</span>';
    }
    return '<span class="badge badge-public" title="Visible to every logged-in user">' . icon('globe', 12) . ' Public</span>';
}

/** Post card used by the feed, group feed and profile list. */
function render_post_card(array $p, int $viewerId, string $redirectTo): string {
    $pid     = (int)$p['post_id'];
    $like    = (int)($p['like_cnt'] ?? 0);
    $love    = (int)($p['love_cnt'] ?? 0);
    $insight = (int)($p['insight_cnt'] ?? 0);
    $mine    = $p['my_reaction'] ?? null;
    $counts  = ['Like' => $like, 'Love' => $love, 'Insightful' => $insight];

    $html  = '<article class="card post-card" id="post-' . $pid . '">';
    $html .= '<header class="post-head">';
    $html .= avatar(['username' => $p['username'], 'profile_photo' => $p['profile_photo'] ?? null], 40);
    $html .= '<div class="post-head-meta">';
    $html .= '<a class="author" href="' . h(url('profile.php?id=' . (int)$p['user_id'])) . '">' . h($p['username']) . '</a>';
    $html .= '<div class="post-sub">' . time_tag((string)$p['created_at']) . ' · ' . visibility_badge((string)$p['visibility']);
    if (!empty($p['group_name'])) {
        $html .= ' · <a class="group-link" href="' . h(url('group_view.php?id=' . (int)$p['group_id'])) . '">' . icon('layers', 12) . ' ' . h($p['group_name']) . '</a>';
    }
    $html .= '</div></div></header>';

    $html .= '<div class="post-body"><p>' . nl2br(h($p['content'])) . '</p>';
    if (!empty($p['image_path'])) {
        $html .= '<img class="post-image" src="' . h(url($p['image_path'])) . '" alt="Photo attached to the post by ' . h($p['username']) . '" loading="lazy">';
    }
    $html .= '</div>';

    $html .= '<div class="post-actions">';
    $html .= '<form method="post" action="' . h(url('post.php')) . '" class="react-form" data-loading="1">';
    $html .= csrf_field();
    $html .= '<input type="hidden" name="action" value="react">';
    $html .= '<input type="hidden" name="post_id" value="' . $pid . '">';
    $html .= '<input type="hidden" name="redirect" value="' . h($redirectTo) . '">';
    foreach (REACTION_TYPES as $rt) {
        $cnt = $counts[$rt] ?? 0;
        $html .= '<button type="submit" name="type" value="' . h($rt) . '" class="react-btn' . ($mine === $rt ? ' active' : '') . '"'
               . ' aria-pressed="' . ($mine === $rt ? 'true' : 'false') . '" title="' . h($rt) . '">'
               . icon(reaction_icon_name($rt), 18) . '<span>' . h($rt) . '</span>'
               . ($cnt > 0 ? '<span class="count">' . $cnt . '</span>' : '') . '</button>';
    }
    $html .= '</form>';
    $html .= '<a class="comment-link" href="' . h(url('post.php?id=' . $pid)) . '">' . icon('comment', 18)
           . '<span>' . (int)($p['comment_count'] ?? 0) . ' comments</span></a>';
    $html .= '</div></article>';
    return $html;
}

// ---------------------------------------------------------------- friend UI helpers
function friend_state_label(string $state): string {
    return [
        'none'             => 'Not connected',
        'friends'          => 'Friends',
        'pending_sent'     => 'Request sent',
        'pending_received' => 'Request received',
        'declined'         => 'Declined',
    ][$state] ?? 'Not connected';
}

/** Buttons for the relationship state; every form posts to $actionUrl with CSRF + redirect. */
function friend_action_html(int $otherId, string $state, string $actionUrl, string $redirectTo): string {
    $hidden = '<input type="hidden" name="target" value="' . $otherId . '">'
            . '<input type="hidden" name="redirect" value="' . h($redirectTo) . '">'
            . csrf_field();

    $form = function (string $action, string $label, string $class, string $confirm = '') use ($actionUrl, $hidden): string {
        return '<form method="post" action="' . h($actionUrl) . '" class="inline-form" data-loading="1"'
             . ($confirm !== '' ? ' data-confirm="' . h($confirm) . '"' : '') . '>'
             . $hidden . '<input type="hidden" name="action" value="' . h($action) . '">'
             . '<button class="btn ' . $class . ' btn-sm" type="submit">' . h($label) . '</button></form>';
    };

    switch ($state) {
        case 'none':             return $form('send', 'Add friend', 'btn-primary');
        case 'declined':         return $form('send', 'Send request again', 'btn-primary');
        case 'pending_sent':     return $form('cancel', 'Cancel request', 'btn-secondary', 'Cancel your friend request?');
        case 'pending_received': return $form('accept', 'Accept', 'btn-primary') . $form('decline', 'Decline', 'btn-secondary');
        case 'friends':          return $form('unfriend', 'Unfriend', 'btn-secondary', 'Remove this friend?');
    }
    return '';
}ND ((requester_id = ? AND addressee_id = ?)
            OR (requester_id = ? AND addressee_id = ?))
        LIMIT 1
    ");
    $stmt->execute([$a, $b, $b, $a]);
    return (bool)$stmt->fetch();
}

function reaction_icon($type) {
    return match($type) {
        'Like'       => '👍',
        'Love'       => '❤️',
        'Insightful' => '💡',
        default      => '',
    };
}
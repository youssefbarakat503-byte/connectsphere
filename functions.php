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
          AND ((requester_id = ? AND addressee_id = ?)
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
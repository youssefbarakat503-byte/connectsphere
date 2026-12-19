<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailOrUser = trim($_POST['email'] ?? '');
    $password    = $_POST['password'] ?? '';

    $stmt = $pdo->prepare(
        "SELECT * FROM users WHERE email = ? OR username = ? LIMIT 1"
    );
    $stmt->execute([$emailOrUser, $emailOrUser]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user'] = [
            'user_id'  => $user['user_id'],
            'username' => $user['username'],
            'email'    => $user['email'],
        ];
        header('Location: /connectsphere/index.php');
        exit;
    }
    $err = 'Invalid credentials.';
}
require_once __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2>Login</h2>
  <?php if (!empty($_GET['registered'])): ?><div class="flash success">Account created — please log in.</div><?php endif; ?>
  <?php if ($err): ?><div class="flash error"><?= h($err) ?></div><?php endif; ?>
  <form method="post">
    <label>Email or Username</label><input name="email" required>
    <label>Password</label><input type="password" name="password" required>
    <button class="btn" type="submit">Log in</button>
  </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $bio      = trim($_POST['bio'] ?? '');

    if ($email === '' || $username === '' || strlen($password) < 6) {
        $err = 'Please fill all fields. Password must be 6+ characters.';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                "INSERT INTO users (email, username, password_hash, bio)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([$email, $username, $hash, $bio]);
            header('Location: /connectsphere/auth/login.php?registered=1');
            exit;
        } catch (PDOException $e) {
            $err = 'Email or username already exists.';
        }
    }
}
require_once __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2>Create account</h2>
  <?php if ($err): ?><div class="flash error"><?= h($err) ?></div><?php endif; ?>
  <form method="post">
    <label>Email</label><input type="email" name="email" required>
    <label>Username</label><input name="username" required minlength="3">
    <label>Password</label><input type="password" name="password" required minlength="6">
    <label>Bio (optional)</label><textarea name="bio"></textarea>
    <button class="btn" type="submit">Register</button>
  </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
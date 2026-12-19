<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$errors = [];
$oldLogin = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $oldLogin = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    // Look up by email OR username — one prepared statement, bound parameters.
    $st = $pdo->prepare("SELECT user_id, username, email, password_hash, profile_photo FROM users WHERE email = ? OR username = ? LIMIT 1");
    $st->execute([$oldLogin, $oldLogin]);
    $user = $st->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        // New session id after login (prevents session fixation).
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'user_id'       => (int)$user['user_id'],
            'username'      => $user['username'],
            'email'         => $user['email'],
            'profile_photo' => $user['profile_photo'],
        ];
        flash_set('success', 'Welcome back, ' . $user['username'] . '!');
        redirect('index.php');
    }
    $errors[] = 'Invalid email/username or password.';
}

$pageTitle = 'Log in';
$activeNav = 'login';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <div class="card auth-card">
    <div class="auth-brand"><span class="brand-mark"><?= icon('brand', 20) ?></span> ConnectSphere</div>
    <h1>Log in</h1>
    <?php if ($errors): ?>
      <div class="form-errors"><ul>
        <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
      </ul></div>
    <?php endif; ?>
    <form method="post" action="<?= h(url('auth/login.php')) ?>" data-loading="1">
      <?= csrf_field() ?>
      <div class="field">
        <label for="login">Email or username</label>
        <input id="login" name="login" type="text" required value="<?= h($oldLogin) ?>" autocomplete="username">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
      </div>
      <button class="btn btn-primary" type="submit">Log in</button>
    </form>
    <p class="hint" style="margin-top:12px">New here? <a href="<?= h(url('auth/register.php')) ?>">Create an account</a>.</p>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
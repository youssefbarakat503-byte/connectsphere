<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$errors = [];
$old = ['email' => '', 'username' => '', 'bio' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email    = trim((string)($_POST['email'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $bio      = trim((string)($_POST['bio'] ?? ''));
    $old = ['email' => $email, 'username' => $username, 'bio' => $bio];

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username)) $errors[] = 'Username must be 3–30 characters: letters, numbers, dot or underscore.';
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
    if (mb_strlen($bio) > 500) $errors[] = 'Bio is too long (max 500 characters).';

    if (!$errors) {
        try {
            // Passwords are stored as a bcrypt hash, never as plain text (BR2).
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $st = $pdo->prepare("INSERT INTO users (email, username, password_hash, bio) VALUES (?, ?, ?, ?)");
            $st->execute([$email, $username, $hash, $bio !== '' ? $bio : null]);
            flash_set('success', 'Account created — you can log in now.');
            redirect('auth/login.php');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = 'That email or username is already registered.'; // UNIQUE constraint in MySQL
            } else {
                error_log('[ConnectSphere] register: ' . $e->getMessage());
                $errors[] = 'Could not create the account. Please try again.';
            }
        }
    }
}

$pageTitle = 'Register';
$activeNav = 'register';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <div class="card auth-card">
    <div class="auth-brand"><span class="brand-mark"><?= icon('brand', 20) ?></span> ConnectSphere</div>
    <h1>Create your account</h1>
    <?php if ($errors): ?>
      <div class="form-errors"><ul>
        <?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
      </ul></div>
    <?php endif; ?>
    <form method="post" action="<?= h(url('auth/register.php')) ?>" data-loading="1" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" required value="<?= h($old['email']) ?>" autocomplete="email">
      </div>
      <div class="field">
        <label for="username">Username</label>
        <input id="username" name="username" type="text" required minlength="3" maxlength="30" value="<?= h($old['username']) ?>" autocomplete="username">
        <p class="hint">3–30 characters: letters, numbers, dot or underscore.</p>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
        <p class="hint">At least 8 characters. Stored as a bcrypt hash.</p>
      </div>
      <div class="field">
        <label for="bio">Bio (optional)</label>
        <textarea id="bio" name="bio" maxlength="500"><?= h($old['bio']) ?></textarea>
      </div>
      <button class="btn btn-primary" type="submit">Register</button>
    </form>
    <p class="hint" style="margin-top:12px">Already registered? <a href="<?= h(url('auth/login.php')) ?>">Log in</a>.</p>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
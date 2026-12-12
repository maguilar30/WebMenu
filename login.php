<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if ($user) {
    redirect(home_for($user));
}

$errors = [];
$email = '';
$next = safe_next((string) ($_GET['next'] ?? $_POST['next'] ?? '')) ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = normalize_email(post('email'));
    $password = (string) ($_POST['password'] ?? '');
    if ($email === '' || $password === '') {
        $errors['form'] = 'Enter your email and password.';
    } else {
        $result = attempt_login($email, $password);
        if ($result['ok']) {
            $destination = $next !== '' ? $next : home_for(current_user() ?? $result['user']);
            redirect($destination);
        }
        $errors['form'] = (string) ($result['error'] ?? 'Those credentials do not match an account.');
    }
}

render_header('Log in', ['active' => 'login', 'narrow' => true, 'noindex' => true]);
?>
<div class="auth-card stack">
  <div>
    <p class="kicker">Welcome back</p>
    <h1>Log in</h1>
    <p class="help">Restaurant owners, system admins, and registered guests all sign in here.</p>
  </div>
  <?php if (!empty($errors['form'])): ?>
    <div class="alert alert-error" role="alert"><?= h($errors['form']) ?></div>
  <?php endif; ?>
  <form method="post" class="stack" action="<?= h(url('/login.php')) ?>">
    <?= csrf_field() ?>
    <?php if ($next !== ''): ?>
      <input type="hidden" name="next" value="<?= h($next) ?>">
    <?php endif; ?>
    <div>
      <label for="email">Email</label>
      <input id="email" name="email" type="email" autocomplete="username" required maxlength="190" value="<?= h($email) ?>">
    </div>
    <div>
      <label for="password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <div class="btn-row">
      <button class="btn btn-primary" type="submit">Log in</button>
      <a href="<?= h(url('/forgot-password.php')) ?>">Forgot password</a>
    </div>
  </form>
  <p class="help">New here? <a href="<?= h(url('/register.php')) ?>">Create a guest account</a>. You can also browse menus without one.</p>
</div>
<?php render_footer(); ?>

<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$account = find_reset_user($token);
$errors = [];

if (!$account) {
    render_header('Reset link expired', ['narrow' => true, 'noindex' => true, 'i18n' => 'auth.resetExpired']);
    echo '<div class="auth-card stack"><h1 data-i18n="auth.resetInvalid">That reset link is not valid</h1>';
    echo '<p data-i18n="auth.resetInvalidHelp">It may have expired or already been used. Request a new one.</p>';
    echo '<p><a class="btn btn-primary" href="' . h(url('/forgot-password.php')) . '" data-i18n="auth.requestLink">Request a new link</a></p></div>';
    render_footer();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');
    $passwordError = validate_password($password);
    if ($passwordError !== null) {
        $errors['password'] = $passwordError;
    } elseif ($password !== $confirm) {
        $errors['confirm'] = 'Those passwords do not match.';
    }
    if (!$errors) {
        set_password((int) $account['id'], $password);
        consume_reset($token);
        flash('success', 'Your password is updated. Log in with the new one.');
        redirect(url('/login.php'));
    }
}

render_header('Choose a new password', ['narrow' => true, 'noindex' => true, 'i18n' => 'auth.newPassword']);
?>
<div class="auth-card stack">
  <div>
    <h1 data-i18n="auth.newPassword">Choose a new password</h1>
    <p class="help"<?= i18n('auth.forEmail', ['vars' => ['email' => (string) $account['email']]]) ?>>For <?= h((string) $account['email']) ?>.</p>
  </div>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= h($token) ?>">
    <div>
      <label for="password" data-i18n="auth.newPasswordLabel">New password</label>
      <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($errors, 'password') ?>>
      <?= field_error($errors, 'password') ?>
    </div>
    <div>
      <label for="confirm" data-i18n="auth.confirm">Confirm password</label>
      <input id="confirm" name="confirm" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($errors, 'confirm') ?>>
      <?= field_error($errors, 'confirm') ?>
    </div>
    <button class="btn btn-primary" type="submit" data-i18n="auth.savePassword">Save password</button>
  </form>
</div>
<?php render_footer(); ?>

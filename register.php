<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect(home_for(current_user()));
}

$errors = [];
$old = ['name' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $old['name'] = trim(strip_tags(post('name')));
    $old['email'] = normalize_email(post('email'));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    if ($old['name'] === '' || strlen($old['name']) > 120) {
        $errors['name'] = 'Enter your name (120 characters or fewer).';
    }
    $emailError = validate_email($old['email']);
    if ($emailError !== null) {
        $errors['email'] = $emailError;
    } elseif (email_taken($old['email'])) {
        $errors['email'] = 'An account with that email already exists.';
    }
    $passwordError = validate_password($password);
    if ($passwordError !== null) {
        $errors['password'] = $passwordError;
    } elseif ($password !== $confirm) {
        $errors['confirm'] = 'Those passwords do not match.';
    }

    if (!$errors) {
        $stmt = db()->prepare(
            'INSERT INTO users (restaurant_id, role, name, email, password_hash) VALUES (NULL, \'user\', ?, ?, ?)'
        );
        $stmt->execute([$old['name'], $old['email'], password_hash($password, PASSWORD_DEFAULT)]);
        $id = (int) db()->lastInsertId();
        $created = db()->prepare('SELECT * FROM users WHERE id = ?');
        $created->execute([$id]);
        $row = $created->fetch();
        if ($row) {
            login_user($row);
        }
        flash('success', 'Your account is ready. You can browse every published menu.');
        redirect(url('/index.php'));
    }
}

render_header('Register', ['active' => 'register', 'narrow' => true, 'noindex' => true, 'i18n' => 'auth.register']);
?>
<div class="auth-card stack">
  <div>
    <p class="kicker" data-i18n="auth.optional">Optional</p>
    <h1 data-i18n="auth.registerTitle">Create an account</h1>
    <p class="help" data-i18n="auth.registerHelp">Registration is for guests who want a saved login. Restaurant menus stay open without one. Restaurant owner accounts are created by a system admin.</p>
  </div>
  <form method="post" class="stack" action="<?= h(url('/register.php')) ?>">
    <?= csrf_field() ?>
    <div>
      <label for="name" data-i18n="auth.name">Name</label>
      <input id="name" name="name" required maxlength="120" value="<?= h($old['name']) ?>"<?= invalid_attr($errors, 'name') ?>>
      <?= field_error($errors, 'name') ?>
    </div>
    <div>
      <label for="email" data-i18n="auth.email">Email</label>
      <input id="email" name="email" type="email" autocomplete="username" required maxlength="190" value="<?= h($old['email']) ?>"<?= invalid_attr($errors, 'email') ?>>
      <?= field_error($errors, 'email') ?>
    </div>
    <div>
      <label for="password" data-i18n="auth.password">Password</label>
      <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($errors, 'password') ?>>
      <?= field_error($errors, 'password') ?>
    </div>
    <div>
      <label for="confirm" data-i18n="auth.confirm">Confirm password</label>
      <input id="confirm" name="confirm" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($errors, 'confirm') ?>>
      <?= field_error($errors, 'confirm') ?>
    </div>
    <button class="btn btn-primary" type="submit" data-i18n="auth.create">Create account</button>
  </form>
  <p class="help"><span data-i18n="auth.already">Already registered?</span> <a href="<?= h(url('/login.php')) ?>" data-i18n="nav.login">Log in</a>.</p>
</div>
<?php render_footer(); ?>

<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$restaurant = customer_restaurant_from_request();
$signedIn = current_user();
if ($signedIn) {
    if ($restaurant && ($signedIn['role'] ?? '') === 'user') {
        $joined = attach_restaurant_customer((int) $signedIn['id'], (int) $restaurant['id']);
        $message = $joined
            ? 'You are registered with ' . $restaurant['name'] . '.'
            : 'You are already registered with ' . $restaurant['name'] . '.';
        $key = $joined ? 'flash.joinedRestaurant' : 'flash.alreadyRestaurant';
        flash('success', $message, $key, ['name' => (string) $restaurant['name']]);
        redirect(url(menu_path((string) $restaurant['slug'])));
    }
    redirect(home_for($signedIn));
}

$errors = [];
$old = ['name' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $old['name'] = trim(strip_tags(post('name')));
    $old['email'] = normalize_email(post('email'));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');
    $restaurant = customer_restaurant_from_request();

    if ($old['name'] === '' || strlen($old['name']) > 120) {
        $errors['name'] = 'Enter your name (120 characters or fewer).';
    }
    $emailError = validate_email($old['email']);
    if ($emailError !== null) {
        $errors['email'] = $emailError;
    }
    $passwordError = validate_password($password);
    if ($passwordError !== null) {
        $errors['password'] = $passwordError;
    } elseif ($password !== $confirm) {
        $errors['confirm'] = 'Those passwords do not match.';
    }

    $existing = null;
    if (!isset($errors['email']) && email_taken($old['email'])) {
        $lookup = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $lookup->execute([$old['email']]);
        $existing = $lookup->fetch() ?: null;
        $canJoin = $restaurant
            && $existing
            && (string) $existing['role'] === 'user'
            && (int) $existing['is_active'] === 1
            && !isset($errors['password'])
            && !isset($errors['confirm'])
            && password_verify($password, (string) $existing['password_hash']);
        if (!$canJoin) {
            $errors['email'] = 'An account with that email already exists.';
        }
    }

    if (!$errors && $existing && $restaurant) {
        $joined = attach_restaurant_customer((int) $existing['id'], (int) $restaurant['id']);
        login_user($existing);
        $message = $joined
            ? 'You are registered with ' . $restaurant['name'] . '.'
            : 'You are already registered with ' . $restaurant['name'] . '.';
        $key = $joined ? 'flash.joinedRestaurant' : 'flash.alreadyRestaurant';
        flash('success', $message, $key, ['name' => (string) $restaurant['name']]);
        redirect(url(menu_path((string) $restaurant['slug'])));
    }

    if (!$errors) {
        $stmt = db()->prepare(
            'INSERT INTO users (restaurant_id, role, name, email, password_hash) VALUES (NULL, \'user\', ?, ?, ?)'
        );
        $stmt->execute([$old['name'], $old['email'], password_hash($password, PASSWORD_DEFAULT)]);
        $id = (int) db()->lastInsertId();
        if ($restaurant) {
            attach_restaurant_customer($id, (int) $restaurant['id']);
        }
        $created = db()->prepare('SELECT * FROM users WHERE id = ?');
        $created->execute([$id]);
        $row = $created->fetch();
        if ($row) {
            login_user($row);
        }
        $restaurantName = $restaurant ? (string) $restaurant['name'] : '';
        $restaurantLogo = $restaurant ? (string) ($restaurant['logo_path'] ?? '') : '';
        $welcome = build_welcome_mail($old['email'], $old['name'], $restaurantName, $restaurantLogo);
        if (config('env') === 'local' && $welcome !== null) {
            $_SESSION['local_welcome_mail'] = [
                'subject' => $welcome['plain_subject'],
                'html' => $welcome['html'],
            ];
        } elseif ($welcome === null || !send_welcome_email($old['email'], $old['name'], $restaurantName, $restaurantLogo)) {
            flash('info', 'Your account is ready, but the welcome email could not be sent.');
        } else {
            flash_mail_sent();
        }
        if ($restaurant) {
            flash('success', 'Your account is ready. You are registered with ' . $restaurant['name'] . '.', 'flash.registeredRestaurant', ['name' => (string) $restaurant['name']]);
            redirect(url(menu_path((string) $restaurant['slug'])));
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
    <?php if ($restaurant): ?>
      <p class="help"<?= i18n('auth.registerWith', ['vars' => ['name' => (string) $restaurant['name']]]) ?>>This account will be registered with <?= h((string) $restaurant['name']) ?>.</p>
      <p class="help" data-i18n="auth.registerWithExisting">If you already have an account, use the same email and password to add this restaurant.</p>
    <?php endif; ?>
  </div>
  <form method="post" class="stack" action="<?= h(url('/register.php')) ?>">
    <?= csrf_field() ?>
    <?php if ($restaurant): ?>
      <input type="hidden" name="restaurant" value="<?= h((string) $restaurant['slug']) ?>">
    <?php endif; ?>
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
  <p class="help"><span data-i18n="auth.already">Already registered?</span> <a href="<?= h(url('/login.php' . ($restaurant ? '?restaurant=' . rawurlencode((string) $restaurant['slug']) : ''))) ?>" data-i18n="nav.login">Log in</a>.</p>
</div>
<?php render_footer(); ?>

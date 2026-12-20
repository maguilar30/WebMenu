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
$restaurant = customer_restaurant_from_request();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = normalize_email(post('email'));
    $password = (string) ($_POST['password'] ?? '');
    $restaurant = customer_restaurant_from_request();
    if ($email === '' || $password === '') {
        $errors['form'] = 'Enter your email and password.';
    } else {
        $result = attempt_login($email, $password);
        if ($result['ok']) {
            $logged = current_user() ?? $result['user'];
            if ($restaurant && ($logged['role'] ?? '') === 'user') {
                $joined = attach_restaurant_customer((int) $logged['id'], (int) $restaurant['id']);
                $message = $joined
                    ? 'You are registered with ' . $restaurant['name'] . '.'
                    : 'You are already registered with ' . $restaurant['name'] . '.';
                $key = $joined ? 'flash.joinedRestaurant' : 'flash.alreadyRestaurant';
                flash('success', $message, $key, ['name' => (string) $restaurant['name']]);
            }
            if ($next !== '') {
                $destination = $next;
            } elseif ($restaurant && ($logged['role'] ?? '') === 'user') {
                $destination = url(menu_path((string) $restaurant['slug']));
            } else {
                $destination = home_for($logged);
            }
            redirect($destination);
        }
        $errors['form'] = (string) ($result['error'] ?? 'Those credentials do not match an account.');
    }
}

render_header('Log in', ['active' => 'login', 'narrow' => true, 'noindex' => true, 'i18n' => 'auth.login']);
?>
<div class="auth-card stack">
  <div>
    <p class="kicker" data-i18n="auth.welcome">Welcome back</p>
    <h1 data-i18n="auth.login">Log in</h1>
    <p class="help" data-i18n="auth.loginHelp">Restaurant owners, system admins, and registered guests all sign in here.</p>
  </div>
  <?php if (!empty($errors['form'])): ?>
    <div class="alert alert-error" role="alert"<?= i18n_for_message((string) $errors['form']) ?>><?= h($errors['form']) ?></div>
  <?php endif; ?>
  <form method="post" class="stack" action="<?= h(url('/login.php')) ?>">
    <?= csrf_field() ?>
    <?php if ($next !== ''): ?>
      <input type="hidden" name="next" value="<?= h($next) ?>">
    <?php endif; ?>
    <?php if ($restaurant): ?>
      <input type="hidden" name="restaurant" value="<?= h((string) $restaurant['slug']) ?>">
    <?php endif; ?>
    <div>
      <label for="email" data-i18n="auth.email">Email</label>
      <input id="email" name="email" type="email" autocomplete="username" required maxlength="190" value="<?= h($email) ?>">
    </div>
    <div>
      <label for="password" data-i18n="auth.password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <div class="btn-row">
      <button class="btn btn-primary" type="submit" data-i18n="auth.login">Log in</button>
      <a href="<?= h(url('/forgot-password.php')) ?>" data-i18n="auth.forgot">Forgot password</a>
    </div>
  </form>
  <p class="help"><span data-i18n="auth.newHere">New here?</span> <a href="<?= h(url('/register.php' . ($restaurant ? '?restaurant=' . rawurlencode((string) $restaurant['slug']) : ''))) ?>" data-i18n="auth.createGuest">Create a guest account</a>. <span data-i18n="auth.browse">You can also browse menus without one.</span></p>
</div>
<?php render_footer(); ?>

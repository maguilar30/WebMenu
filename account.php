<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');
    if ($action === 'profile') {
        $name = trim(strip_tags(post('name')));
        $email = normalize_email(post('email'));
        if ($name === '' || strlen($name) > 120) {
            $errors['name'] = 'Enter your name (120 characters or fewer).';
        }
        $emailError = validate_email($email);
        if ($emailError !== null) {
            $errors['email'] = $emailError;
        } elseif (email_taken($email, (int) $user['id'])) {
            $errors['email'] = 'Another account already uses that email.';
        }
        if (!$errors) {
            $stmt = db()->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?');
            $stmt->execute([$name, $email, (int) $user['id']]);
            current_user(true);
            flash('success', 'Account details saved.');
            redirect(url('/account.php'));
        }
        $user['name'] = $name;
        $user['email'] = $email;
    } elseif ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');
        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([(int) $user['id']]);
        $hash = (string) $stmt->fetchColumn();
        if (!password_verify($current, $hash)) {
            $errors['current_password'] = 'The current password is not right.';
        }
        $passwordError = validate_password($password);
        if ($passwordError !== null) {
            $errors['password'] = $passwordError;
        } elseif ($password !== $confirm) {
            $errors['confirm'] = 'Those passwords do not match.';
        }
        if (!$errors) {
            set_password((int) $user['id'], $password);
            flash('success', 'Password updated.');
            redirect(url('/account.php'));
        }
    } elseif ($action === 'join' && ($user['role'] ?? '') === 'user') {
        $restaurantId = (int) post('restaurant_id');
        $restaurant = $restaurantId > 0 ? find_restaurant($restaurantId) : null;
        if (!$restaurant || !restaurant_is_public($restaurant)) {
            $errors['restaurant_id'] = 'Choose an available restaurant.';
        } elseif (customer_belongs_to_restaurant((int) $user['id'], $restaurantId)) {
            flash('success', 'You are already registered with ' . $restaurant['name'] . '.', 'flash.alreadyRestaurant', ['name' => (string) $restaurant['name']]);
            redirect(url('/account.php'));
        } else {
            attach_restaurant_customer((int) $user['id'], $restaurantId);
            flash('success', 'You are registered with ' . $restaurant['name'] . '.', 'flash.joinedRestaurant', ['name' => (string) $restaurant['name']]);
            redirect(url('/account.php'));
        }
    } elseif ($action === 'leave' && ($user['role'] ?? '') === 'user') {
        $restaurantId = (int) post('restaurant_id');
        $restaurant = $restaurantId > 0 ? find_restaurant($restaurantId) : null;
        if ($restaurant && detach_restaurant_customer((int) $user['id'], $restaurantId)) {
            flash('success', 'You are no longer registered with ' . $restaurant['name'] . '.', 'flash.leftRestaurant', ['name' => (string) $restaurant['name']]);
        }
        redirect(url('/account.php'));
    }
}

render_header('Account', ['active' => 'account', 'noindex' => true, 'i18n' => 'account.title']);
?>
<div class="page-head">
  <h1 data-i18n="account.title">Account</h1>
  <p><?= role_html((string) $user['role']) ?><?php if (!empty($user['restaurant_name'])): ?> · <?= h((string) $user['restaurant_name']) ?><?php endif; ?></p>
</div>
<?php if (($user['role'] ?? '') === 'user'): ?>
  <?php
    $memberships = customer_restaurants((int) $user['id']);
    $memberIds = [];
    foreach ($memberships as $membership) {
        $memberIds[] = (int) $membership['id'];
    }
    $availableRestaurants = [];
    foreach (published_restaurants() as $restaurant) {
        if (!in_array((int) $restaurant['id'], $memberIds, true)) {
            $availableRestaurants[] = $restaurant;
        }
    }
  ?>
  <section class="card stack">
    <h2 data-i18n="account.restaurants">Restaurants</h2>
    <?php if (!$memberships): ?>
      <p class="help" data-i18n="account.noRestaurants">This account is not registered with a restaurant yet.</p>
    <?php else: ?>
      <ul class="account-restaurants">
        <?php foreach ($memberships as $membership): ?>
          <li>
            <a href="<?= h(url(menu_path((string) $membership['slug']))) ?>"><?= h((string) $membership['name']) ?></a>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="leave">
              <input type="hidden" name="restaurant_id" value="<?= (int) $membership['id'] ?>">
              <button class="btn btn-small btn-secondary" type="submit" data-i18n="account.leave">Unsubscribe</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?php if ($availableRestaurants): ?>
      <form method="post" class="stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="join">
        <div>
          <label for="restaurant_id" data-i18n="account.join">Add a restaurant</label>
          <select id="restaurant_id" name="restaurant_id" required<?= invalid_attr($errors, 'restaurant_id') ?>>
            <option value="" data-i18n="account.chooseRestaurant">Choose a restaurant</option>
            <?php foreach ($availableRestaurants as $restaurant): ?>
              <option value="<?= (int) $restaurant['id'] ?>"<?= selected((string) $restaurant['id'] === (string) post('restaurant_id')) ?>><?= h((string) $restaurant['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <?= field_error($errors, 'restaurant_id') ?>
        </div>
        <button class="btn btn-secondary" type="submit" data-i18n="account.joinButton">Register with this restaurant</button>
      </form>
    <?php elseif ($memberships): ?>
      <p class="help" data-i18n="account.allRestaurants">You are already registered with every available restaurant.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>

<div class="split">
  <form method="post" class="card stack">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="profile">
    <h2 data-i18n="account.profile">Profile</h2>
    <div>
      <label for="name" data-i18n="auth.name">Name</label>
      <input id="name" name="name" required maxlength="120" value="<?= h((string) $user['name']) ?>"<?= invalid_attr($errors, 'name') ?>>
      <?= field_error($errors, 'name') ?>
    </div>
    <div>
      <label for="email" data-i18n="account.signInEmail">Sign-in email</label>
      <input id="email" name="email" type="email" autocomplete="username" required maxlength="190" value="<?= h((string) $user['email']) ?>"<?= invalid_attr($errors, 'email') ?>>
      <?= field_error($errors, 'email') ?>
    </div>
    <button class="btn btn-primary" type="submit" data-i18n="account.saveProfile">Save profile</button>
  </form>

  <form method="post" class="card stack">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <h2 data-i18n="account.password">Password</h2>
    <p class="help" data-i18n="account.passwordHelp">Set a new password for this account. If you are locked out, use the reset link on the login page, or ask a system admin to set one.</p>
    <div>
      <label for="current_password" data-i18n="account.current">Current password</label>
      <input id="current_password" name="current_password" type="password" autocomplete="current-password" required<?= invalid_attr($errors, 'current_password') ?>>
      <?= field_error($errors, 'current_password') ?>
    </div>
    <div>
      <label for="password" data-i18n="auth.newPasswordLabel">New password</label>
      <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($errors, 'password') ?>>
      <?= field_error($errors, 'password') ?>
    </div>
    <div>
      <label for="confirm" data-i18n="account.confirmNew">Confirm new password</label>
      <input id="confirm" name="confirm" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($errors, 'confirm') ?>>
      <?= field_error($errors, 'confirm') ?>
    </div>
    <button class="btn btn-primary" type="submit" data-i18n="account.update">Update password</button>
  </form>
</div>
<?php render_footer(); ?>

<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$actor = require_role('system_admin');
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$target = null;
if ($id > 0) {
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $target = $stmt->fetch() ?: null;
    if (!$target) {
        flash('error', 'That user was not found.');
        redirect(url('/system/users.php'));
    }
    if ((int) $target['id'] === (int) $actor['id']) {
        redirect(url('/account.php'));
    }
}

$restaurantRows = db()->query('SELECT id, name FROM restaurants ORDER BY name')->fetchAll();
$errors = [];
$passwordErrors = [];
$customerRestaurantIds = [];
if ($target && (string) $target['role'] === 'user') {
    foreach (customer_restaurants((int) $target['id']) as $membership) {
        $customerRestaurantIds[] = (int) $membership['id'];
    }
}
$form = [
    'name' => (string) ($target['name'] ?? ''),
    'email' => (string) ($target['email'] ?? ''),
    'role' => (string) ($target['role'] ?? 'user'),
    'restaurant_id' => (string) ($target['restaurant_id'] ?? ''),
    'is_active' => $target ? (int) $target['is_active'] === 1 : true,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');

    if ($action === 'delete' && $target) {
        $isLast = $target['role'] === 'system_admin'
            && (int) $target['is_active'] === 1
            && count_active_system_admins((int) $target['id']) === 0;
        if ($isLast) {
            flash('error', 'Keep at least one active system admin.');
            redirect(url('/system/user.php?id=' . (int) $target['id']));
        }
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([(int) $target['id']]);
        flash('success', 'User deleted.');
        redirect(url('/system/users.php'));
    }

    if ($action === 'password' && $target) {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');
        $passwordError = validate_password($password);
        if ($passwordError !== null) {
            $passwordErrors['password'] = $passwordError;
        } elseif ($password !== $confirm) {
            $passwordErrors['confirm'] = 'Those passwords do not match.';
        }
        if (!$passwordErrors) {
            set_password((int) $target['id'], $password);
            flash('success', 'Password reset. Share the new password with that person.');
            redirect(url('/system/user.php?id=' . (int) $target['id']));
        }
    }

    if ($action === 'save') {
        $form['name'] = trim(strip_tags(post('name')));
        $form['email'] = normalize_email(post('email'));
        $form['role'] = post('role');
        $form['restaurant_id'] = (string) (int) post('restaurant_id');
        $form['is_active'] = post_bool('is_active');
        $password = (string) ($_POST['password'] ?? '');
        $postedRestaurants = $_POST['customer_restaurants'] ?? [];
        $customerRestaurantIds = [];
        if (is_array($postedRestaurants)) {
            foreach ($postedRestaurants as $postedId) {
                $customerRestaurantIds[] = (int) $postedId;
            }
        }

        if ($form['name'] === '' || strlen($form['name']) > 120) {
            $errors['name'] = 'Enter a name (120 characters or fewer).';
        }
        $emailError = validate_email($form['email']);
        if ($emailError !== null) {
            $errors['email'] = $emailError;
        } elseif (email_taken($form['email'], $target ? (int) $target['id'] : null)) {
            $errors['email'] = 'Another account already uses that email.';
        }
        if (!in_array($form['role'], ['system_admin', 'restaurant_admin', 'user'], true)) {
            $errors['role'] = 'Choose a role.';
        }
        $restaurantId = null;
        if ($form['role'] === 'restaurant_admin') {
            $restaurantId = (int) $form['restaurant_id'];
            if ($restaurantId < 1 || !find_restaurant($restaurantId)) {
                $errors['restaurant_id'] = 'Choose the restaurant this admin will manage.';
            }
        }
        if ($target) {
            $removesLast = $target['role'] === 'system_admin'
                && (int) $target['is_active'] === 1
                && !($form['role'] === 'system_admin' && $form['is_active'])
                && count_active_system_admins((int) $target['id']) === 0;
            if ($removesLast) {
                $errors['role'] = 'Keep at least one active system admin.';
            }
        } elseif (($passwordError = validate_password($password)) !== null) {
            $errors['password'] = $passwordError;
        }

        if (!$errors) {
            $active = $form['is_active'] ? 1 : 0;
            if ($target) {
                $savedId = (int) $target['id'];
                $stmt = db()->prepare(
                    'UPDATE users SET name = ?, email = ?, role = ?, restaurant_id = ?, is_active = ? WHERE id = ?'
                );
                $stmt->execute([$form['name'], $form['email'], $form['role'], $restaurantId, $active, $savedId]);
                flash('success', 'User saved.');
            } else {
                $stmt = db()->prepare(
                    'INSERT INTO users (restaurant_id, role, name, email, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$restaurantId, $form['role'], $form['name'], $form['email'], password_hash($password, PASSWORD_DEFAULT), $active]);
                $savedId = (int) db()->lastInsertId();
                flash('success', 'User created.');
            }
            if ($form['role'] === 'user') {
                replace_customer_restaurants($savedId, $customerRestaurantIds);
            } else {
                clear_customer_restaurants($savedId);
            }
            redirect(url('/system/user.php?id=' . $savedId));
        }
    }
}

render_header($target ? 'Edit user' : 'Add user', ['active' => 'users', 'i18n' => $target ? 'user.edit' : 'user.add']);
?>
<div class="page-head">
  <h1<?= $target ? '' : ' data-i18n="user.add"' ?>><?= $target ? h((string) $target['name']) : 'Add user' ?></h1>
  <p data-i18n="user.lead">Resetting a password here replaces it immediately. The person can change it again from their account page.</p>
</div>

<form method="post" class="card stack">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <?php if ($target): ?>
    <input type="hidden" name="id" value="<?= (int) $target['id'] ?>">
  <?php endif; ?>
  <div class="form-grid">
    <div>
      <label for="name" data-i18n="auth.name">Name</label>
      <input id="name" name="name" required maxlength="120" value="<?= h($form['name']) ?>"<?= invalid_attr($errors, 'name') ?>>
      <?= field_error($errors, 'name') ?>
    </div>
    <div>
      <label for="email" data-i18n="auth.email">Email</label>
      <input id="email" name="email" type="email" required maxlength="190" value="<?= h($form['email']) ?>"<?= invalid_attr($errors, 'email') ?>>
      <?= field_error($errors, 'email') ?>
    </div>
    <div>
      <label for="role" data-i18n="users.role">Role</label>
      <select id="role" name="role" data-user-role<?= invalid_attr($errors, 'role') ?>>
        <?php foreach (['system_admin' => 'System admin', 'restaurant_admin' => 'Restaurant admin', 'user' => 'Registered user'] as $value => $label): ?>
          <option value="<?= h($value) ?>" data-i18n="<?= h(role_key($value)) ?>"<?= selected($form['role'] === $value) ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
      <?= field_error($errors, 'role') ?>
    </div>
    <div data-role-admin<?= $form['role'] === 'restaurant_admin' ? '' : ' hidden' ?>>
      <label for="restaurant_id" data-i18n="user.restaurant">Restaurant</label>
      <select id="restaurant_id" name="restaurant_id"<?= invalid_attr($errors, 'restaurant_id') ?>>
        <option value="0" data-i18n="user.none">None</option>
        <?php foreach ($restaurantRows as $row): ?>
          <option value="<?= (int) $row['id'] ?>"<?= selected((string) $row['id'] === (string) $form['restaurant_id']) ?>><?= h((string) $row['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <p class="help" data-i18n="user.restaurantHelp">Required for a restaurant admin.</p>
      <?= field_error($errors, 'restaurant_id') ?>
    </div>
    <div class="wide" data-role-customer<?= $form['role'] === 'user' ? '' : ' hidden' ?>>
      <fieldset class="customer-restaurants">
        <legend data-i18n="user.customerRestaurants">Restaurants</legend>
        <p class="help" data-i18n="user.customerRestaurantsHelp">Check every restaurant this customer belongs to. Leave them unchecked to register the customer with none.</p>
        <?php foreach ($restaurantRows as $row): ?>
          <label class="checkline" for="customer-restaurant-<?= (int) $row['id'] ?>">
            <input id="customer-restaurant-<?= (int) $row['id'] ?>" name="customer_restaurants[]" type="checkbox" value="<?= (int) $row['id'] ?>"<?= checked(in_array((int) $row['id'], $customerRestaurantIds, true)) ?>>
            <span><?= h((string) $row['name']) ?></span>
          </label>
        <?php endforeach; ?>
      </fieldset>
    </div>
    <?php if (!$target): ?>
      <div>
        <label for="password" data-i18n="auth.password">Password</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($errors, 'password') ?>>
        <?= field_error($errors, 'password') ?>
      </div>
    <?php endif; ?>
    <div class="checkline">
      <input id="is_active" name="is_active" type="checkbox" value="1"<?= checked((bool) $form['is_active']) ?>>
      <label for="is_active" data-i18n="user.canSignIn">Account can sign in</label>
    </div>
  </div>
  <div class="btn-row">
    <button class="btn btn-primary" type="submit" data-i18n="<?= $target ? 'user.save' : 'user.create' ?>"><?= $target ? 'Save user' : 'Create user' ?></button>
    <a class="btn btn-secondary" href="<?= h(url('/system/users.php')) ?>" data-i18n="nav.back">Back</a>
  </div>
</form>

<?php if ($target): ?>
  <form method="post" class="card stack">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <input type="hidden" name="id" value="<?= (int) $target['id'] ?>">
    <h2 data-i18n="user.reset">Reset password</h2>
    <div class="form-grid">
      <div>
        <label for="new_password" data-i18n="auth.newPasswordLabel">New password</label>
        <input id="new_password" name="password" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($passwordErrors, 'password') ?>>
        <?= field_error($passwordErrors, 'password') ?>
      </div>
      <div>
        <label for="confirm" data-i18n="auth.confirm">Confirm password</label>
        <input id="confirm" name="confirm" type="password" autocomplete="new-password" required minlength="8"<?= invalid_attr($passwordErrors, 'confirm') ?>>
        <?= field_error($passwordErrors, 'confirm') ?>
      </div>
    </div>
    <button class="btn btn-secondary" type="submit" data-i18n="user.setPassword">Set password</button>
  </form>

  <form method="post"<?= i18n_confirm('confirm.deleteUser') ?>>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" value="<?= (int) $target['id'] ?>">
    <button class="btn btn-danger" type="submit" data-i18n="user.delete">Delete user</button>
  </form>
<?php endif; ?>
<?php render_footer(); ?>

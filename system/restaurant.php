<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$localOwnerMail = null;
if (!empty($_SESSION['local_owner_mail']) && is_array($_SESSION['local_owner_mail'])) {
    $localOwnerMail = $_SESSION['local_owner_mail'];
    unset($_SESSION['local_owner_mail']);
}

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$restaurant = $id > 0 ? find_restaurant($id) : null;
if ($id > 0 && !$restaurant) {
    flash('error', 'That restaurant was not found.');
    redirect(url('/system/restaurants.php'));
}

$errors = [];
$adminErrors = [];
$defaultPeriod = default_plan_period();
$form = [
    'name' => (string) ($restaurant['name'] ?? ''),
    'slug' => (string) ($restaurant['slug'] ?? ''),
    'tagline' => (string) ($restaurant['tagline'] ?? ''),
    'tagline_es' => (string) ($restaurant['tagline_es'] ?? ''),
    'description' => (string) ($restaurant['description'] ?? ''),
    'description_es' => (string) ($restaurant['description_es'] ?? ''),
    'phone' => (string) ($restaurant['phone'] ?? ''),
    'public_email' => (string) ($restaurant['public_email'] ?? ''),
    'address' => (string) ($restaurant['address'] ?? ''),
    'website' => (string) ($restaurant['website'] ?? ''),
    'currency_symbol' => (string) ($restaurant['currency_symbol'] ?? '₡'),
    'primary_color' => (string) ($restaurant['primary_color'] ?? '#9a3412'),
    'show_unavailable' => $restaurant ? (int) $restaurant['show_unavailable'] === 1 : true,
    'is_published' => $restaurant ? (int) $restaurant['is_published'] === 1 : true,
    'is_active' => $restaurant ? (int) $restaurant['is_active'] === 1 : true,
    'plan' => restaurant_plan(isset($restaurant['plan']) ? (string) $restaurant['plan'] : 'free'),
    'plan_starts_on' => $restaurant ? restaurant_plan_day($restaurant, 'plan_starts_on') : $defaultPeriod['start'],
    'plan_ends_on' => $restaurant ? restaurant_plan_day($restaurant, 'plan_ends_on') : $defaultPeriod['end'],
    'category_limit_mode' => in_array((string) ($restaurant['category_limit_mode'] ?? 'plan'), ['plan', 'custom', 'unlimited'], true) ? (string) $restaurant['category_limit_mode'] : 'plan',
    'category_limit' => isset($restaurant['category_limit']) && $restaurant['category_limit'] !== null ? (string) (int) $restaurant['category_limit'] : '',
    'dish_limit_mode' => in_array((string) ($restaurant['dish_limit_mode'] ?? 'plan'), ['plan', 'custom', 'unlimited'], true) ? (string) $restaurant['dish_limit_mode'] : 'plan',
    'dish_limit' => isset($restaurant['dish_limit']) && $restaurant['dish_limit'] !== null ? (string) (int) $restaurant['dish_limit'] : '',
    'suggestion_limit' => isset($restaurant['suggestion_limit']) && $restaurant['suggestion_limit'] !== null ? (string) (int) $restaurant['suggestion_limit'] : '',
    'import_enabled' => $restaurant ? (int) ($restaurant['import_enabled'] ?? 0) === 1 : false,
    'owner_name' => '',
    'owner_email' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');

    if ($action === 'delete' && $restaurant) {
        db()->prepare('DELETE FROM restaurants WHERE id = ?')->execute([(int) $restaurant['id']]);
        remove_restaurant_uploads((int) $restaurant['id']);
        flash('success', 'Restaurant deleted, including its menu and owner accounts.');
        redirect(url('/system/restaurants.php'));
    }

    if ($action === 'add_admin' && $restaurant) {
        $ownerName = trim(strip_tags(post('owner_name')));
        $ownerEmail = normalize_email(post('owner_email'));
        $password = (string) ($_POST['owner_password'] ?? '');
        if ($ownerName === '' || strlen($ownerName) > 120) {
            $adminErrors['owner_name'] = 'Enter the owner name.';
        }
        $emailError = validate_email($ownerEmail);
        if ($emailError !== null) {
            $adminErrors['owner_email'] = $emailError;
        } elseif (email_taken($ownerEmail)) {
            $adminErrors['owner_email'] = 'That email is already used.';
        }
        $passwordError = validate_password($password);
        if ($passwordError !== null) {
            $adminErrors['owner_password'] = $passwordError;
        }
        if (!$adminErrors) {
            $stmt = db()->prepare(
                'INSERT INTO users (restaurant_id, role, name, email, password_hash) VALUES (?, \'restaurant_admin\', ?, ?, ?)'
            );
            $stmt->execute([(int) $restaurant['id'], $ownerName, $ownerEmail, password_hash($password, PASSWORD_DEFAULT)]);
            flash('success', 'Restaurant admin created for ' . $ownerEmail . '. They can change the password after signing in.', 'flash.ownerCreated', ['email' => $ownerEmail]);
            redirect(url('/system/restaurant.php?id=' . (int) $restaurant['id']));
        }
        $form['owner_name'] = $ownerName;
        $form['owner_email'] = $ownerEmail;
    }

    if ($action === 'save') {
        $form['name'] = trim(strip_tags(post('name')));
        $form['slug'] = strtolower(trim(post('slug')));
        $form['tagline'] = trim(strip_tags(post('tagline')));
        $form['tagline_es'] = trim(strip_tags(post('tagline_es')));
        $form['description'] = trim((string) ($_POST['description'] ?? ''));
        $form['description_es'] = trim((string) ($_POST['description_es'] ?? ''));
        $form['phone'] = trim(strip_tags(post('phone')));
        $form['public_email'] = normalize_email(post('public_email'));
        $form['address'] = trim(strip_tags(post('address')));
        $form['website'] = trim(post('website'));
        $form['currency_symbol'] = trim(strip_tags(post('currency_symbol')));
        $form['primary_color'] = strtolower(trim(post('primary_color')));
        $form['show_unavailable'] = post_bool('show_unavailable');
        $form['is_published'] = post_bool('is_published');
        $form['is_active'] = post_bool('is_active');
        $form['plan'] = strtolower(trim(post('plan')));
        $form['plan_starts_on'] = trim(post('plan_starts_on'));
        $form['plan_ends_on'] = trim(post('plan_ends_on'));
        $form['category_limit_mode'] = post('category_limit_mode');
        $form['category_limit'] = trim(post('category_limit'));
        $form['dish_limit_mode'] = post('dish_limit_mode');
        $form['dish_limit'] = trim(post('dish_limit'));
        $form['suggestion_limit'] = trim(post('suggestion_limit'));
        $form['import_enabled'] = post_bool('import_enabled');
        $form['owner_name'] = trim(strip_tags(post('owner_name')));
        $form['owner_email'] = normalize_email(post('owner_email'));
        $ownerPassword = (string) ($_POST['owner_password'] ?? '');

        if ($form['slug'] === '') {
            $form['slug'] = slugify($form['name']);
        }
        if ($form['name'] === '' || strlen($form['name']) > 160) {
            $errors['name'] = 'Enter the restaurant name (160 characters or fewer).';
        }
        if (!valid_slug($form['slug'])) {
            $errors['slug'] = 'Use lowercase letters, numbers, and hyphens only.';
        } elseif (slug_taken($form['slug'], $restaurant ? (int) $restaurant['id'] : null)) {
            $errors['slug'] = 'That public link is already used.';
        }
        if (strlen($form['tagline']) > 200) {
            $errors['tagline'] = 'Keep the tagline to 200 characters or fewer.';
        }
        if (strlen($form['tagline_es']) > 200) {
            $errors['tagline_es'] = 'Keep the Spanish tagline to 200 characters or fewer.';
        }
        if (strlen($form['description']) > 4000) {
            $errors['description'] = 'Keep the description to 4000 characters or fewer.';
        }
        if (strlen($form['description_es']) > 4000) {
            $errors['description_es'] = 'Keep the Spanish description to 4000 characters or fewer.';
        }
        if (strlen($form['phone']) > 40) {
            $errors['phone'] = 'Keep the phone number to 40 characters or fewer.';
        }
        if ($form['public_email'] !== '' && validate_email($form['public_email']) !== null) {
            $errors['public_email'] = 'Enter a valid public email, or leave it blank.';
        }
        if (strlen($form['address']) > 255) {
            $errors['address'] = 'Keep the address to 255 characters or fewer.';
        }
        if ($form['website'] !== '' && safe_website($form['website']) === null) {
            $errors['website'] = 'Enter a full http:// or https:// address, or leave it blank.';
        }
        if ($form['currency_symbol'] === '' || strlen($form['currency_symbol']) > 8) {
            $errors['currency_symbol'] = 'Enter a symbol such as ₡ or $.';
        }
        if (!valid_hex_color($form['primary_color'])) {
            $errors['primary_color'] = 'Choose a color.';
        }
        if (!in_array($form['plan'], restaurant_plans(), true)) {
            $errors['plan'] = 'Choose Free, Basic, Advanced, or Premium.';
        }
        $planStart = parse_plan_date($form['plan_starts_on']);
        $planEnd = parse_plan_date($form['plan_ends_on']);
        if ($planStart === null) {
            $errors['plan_starts_on'] = 'Enter the date this plan begins.';
        } else {
            $form['plan_starts_on'] = $planStart;
        }
        if ($planEnd === null) {
            $errors['plan_ends_on'] = 'Enter the date this plan finishes.';
        } else {
            $form['plan_ends_on'] = $planEnd;
            if ($planStart !== null && $planEnd < $planStart) {
                $errors['plan_ends_on'] = 'The plan must finish on or after the day it begins.';
            }
        }
        foreach (['category' => 'category_limit', 'dish' => 'dish_limit'] as $prefix => $field) {
            $mode = (string) $form[$prefix . '_limit_mode'];
            if (!in_array($mode, ['plan', 'custom', 'unlimited'], true)) {
                $form[$prefix . '_limit_mode'] = 'plan';
                $mode = 'plan';
            }
            if ($mode === 'custom') {
                $parsed = parse_menu_cap((string) $form[$field], false);
                if ($parsed['error'] !== null) {
                    $errors[$field] = $parsed['error'];
                } else {
                    $form[$field] = (string) $parsed['value'];
                }
            }
        }
        $suggestionLimit = null;
        if ($form['suggestion_limit'] !== '') {
            $parsed = parse_menu_cap((string) $form['suggestion_limit'], false);
            if ($parsed['error'] !== null) {
                $errors['suggestion_limit'] = 'Enter a whole number from 0 to 100000, or leave it blank.';
            } else {
                $suggestionLimit = $parsed['value'];
                $form['suggestion_limit'] = (string) $parsed['value'];
            }
        }

        $wantsOwner = !$restaurant && ($form['owner_name'] !== '' || $form['owner_email'] !== '' || $ownerPassword !== '');
        if ($wantsOwner) {
            if ($form['owner_name'] === '' || strlen($form['owner_name']) > 120) {
                $errors['owner_name'] = 'Enter the owner name.';
            }
            $emailError = validate_email($form['owner_email']);
            if ($emailError !== null) {
                $errors['owner_email'] = $emailError;
            } elseif (email_taken($form['owner_email'])) {
                $errors['owner_email'] = 'That email is already used.';
            }
            $passwordError = validate_password($ownerPassword);
            if ($passwordError !== null) {
                $errors['owner_password'] = $passwordError;
            }
        }

        if (!$errors) {
            $values = [
                $form['name'],
                $form['slug'],
                $form['tagline'] !== '' ? $form['tagline'] : null,
                $form['tagline_es'] !== '' ? $form['tagline_es'] : null,
                $form['description'] !== '' ? $form['description'] : null,
                $form['description_es'] !== '' ? $form['description_es'] : null,
                $form['phone'] !== '' ? $form['phone'] : null,
                $form['public_email'] !== '' ? $form['public_email'] : null,
                $form['address'] !== '' ? $form['address'] : null,
                $form['website'] !== '' ? $form['website'] : null,
                $form['currency_symbol'],
                $form['primary_color'],
                $form['show_unavailable'] ? 1 : 0,
                $form['is_published'] ? 1 : 0,
                $form['is_active'] ? 1 : 0,
                $form['plan'],
                $form['category_limit_mode'],
                $form['category_limit_mode'] === 'custom' ? (int) $form['category_limit'] : null,
                $form['dish_limit_mode'],
                $form['dish_limit_mode'] === 'custom' ? (int) $form['dish_limit'] : null,
                $suggestionLimit,
                $form['import_enabled'] ? 1 : 0,
                $form['plan_starts_on'],
                $form['plan_ends_on'],
                actor_id(),
            ];
            if ($restaurant) {
                $stmt = db()->prepare(
                    'UPDATE restaurants
                     SET name = ?, slug = ?, tagline = ?, tagline_es = ?, description = ?, description_es = ?, phone = ?, public_email = ?, address = ?, website = ?,
                         currency_symbol = ?, primary_color = ?, show_unavailable = ?, is_published = ?, is_active = ?, plan = ?,
                         category_limit_mode = ?, category_limit = ?, dish_limit_mode = ?, dish_limit = ?, suggestion_limit = ?,
                         import_enabled = ?, plan_starts_on = ?, plan_ends_on = ?, updated_by = ?
                     WHERE id = ?'
                );
                $values[] = (int) $restaurant['id'];
                $stmt->execute($values);
                $savedId = (int) $restaurant['id'];
            } else {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare(
                        'INSERT INTO restaurants
                         (name, slug, tagline, tagline_es, description, description_es, phone, public_email, address, website, currency_symbol, primary_color, show_unavailable, is_published, is_active, plan, category_limit_mode, category_limit, dish_limit_mode, dish_limit, suggestion_limit, import_enabled, plan_starts_on, plan_ends_on, updated_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute($values);
                    $savedId = (int) $pdo->lastInsertId();
                    if ($wantsOwner) {
                        $owner = $pdo->prepare(
                            'INSERT INTO users (restaurant_id, role, name, email, password_hash) VALUES (?, \'restaurant_admin\', ?, ?, ?)'
                        );
                        $owner->execute([$savedId, $form['owner_name'], $form['owner_email'], password_hash($ownerPassword, PASSWORD_DEFAULT)]);
                    }
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
            }

            try {
                $uploaded = optional_upload('logo', (string) $savedId);
                if ($uploaded !== null) {
                    if ($restaurant && !empty($restaurant['logo_path'])) {
                        delete_upload((string) $restaurant['logo_path']);
                    }
                    db()->prepare('UPDATE restaurants SET logo_path = ?, updated_by = ? WHERE id = ?')->execute([$uploaded, actor_id(), $savedId]);
                } elseif ($restaurant && post_bool('remove_logo')) {
                    delete_upload((string) ($restaurant['logo_path'] ?? ''));
                    db()->prepare('UPDATE restaurants SET logo_path = NULL, updated_by = ? WHERE id = ?')->execute([actor_id(), $savedId]);
                }
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
            }

            record_config_change($savedId, 'restaurant', $restaurant ? 'updated' : 'created', $form['name']);
            if (!$restaurant && $wantsOwner) {
                $ownerMail = build_restaurant_owner_mail($form['owner_email'], $form['owner_name'], $form['name']);
                if (config('env') === 'local' && $ownerMail !== null) {
                    $_SESSION['local_owner_mail'] = [
                        'to' => $ownerMail['to'],
                        'subject' => $ownerMail['plain_subject'],
                        'html' => $ownerMail['html'],
                    ];
                } elseif ($ownerMail === null || !send_restaurant_owner_email($form['owner_email'], $form['owner_name'], $form['name'])) {
                    flash('info', 'The restaurant was created, but the email to the owner could not be sent.', 'flash.ownerMailFailed');
                } else {
                    flash_mail_sent();
                }
            }
            flash('success', $restaurant ? 'Restaurant saved.' : 'Restaurant created.');
            redirect(url('/system/restaurant.php?id=' . $savedId));
        }
    }
}

$owners = [];
if ($restaurant) {
    $ownerStmt = db()->prepare(
        "SELECT id, name, email, is_active FROM users WHERE restaurant_id = ? AND role = 'restaurant_admin' ORDER BY name"
    );
    $ownerStmt->execute([(int) $restaurant['id']]);
    $owners = $ownerStmt->fetchAll();
}

render_header($restaurant ? 'Edit restaurant' : 'Add restaurant', ['active' => 'restaurants', 'i18n' => $restaurant ? 'restaurant.edit' : 'restaurant.add']);
?>
<div class="page-head">
  <h1<?= $restaurant ? '' : ' data-i18n="restaurant.add"' ?>><?= $restaurant ? h((string) $restaurant['name']) : 'Add restaurant' ?></h1>
  <p data-i18n="restaurant.lead">Suspending a restaurant hides it from guests even if the owner has published the menu.</p>
</div>

<?php if (is_array($localOwnerMail) && isset($localOwnerMail['to'], $localOwnerMail['subject'], $localOwnerMail['html'])): ?>
  <div class="alert alert-info" role="status">
    <p data-i18n="restaurant.localOwnerMail">This copy is running locally, so the owner email is shown here instead of being sent.</p>
    <p><strong data-i18n="auth.mailTo">To</strong>: <?= h((string) $localOwnerMail['to']) ?></p>
    <p><strong data-i18n="auth.mailSubject">Subject</strong>: <?= h((string) $localOwnerMail['subject']) ?></p>
    <iframe class="mail-frame" title="Owner email"<?= i18n_title('restaurant.ownerPreview') ?><?= i18n_aria('restaurant.ownerPreview') ?> srcdoc="<?= h((string) $localOwnerMail['html']) ?>"></iframe>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card stack">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <?php if ($restaurant): ?>
    <input type="hidden" name="id" value="<?= (int) $restaurant['id'] ?>">
  <?php endif; ?>
  <div class="form-grid">
    <div>
      <label for="name" data-i18n="auth.name">Name</label>
      <input id="name" name="name" required maxlength="160" value="<?= h($form['name']) ?>"<?= invalid_attr($errors, 'name') ?>>
      <?= field_error($errors, 'name') ?>
    </div>
    <div>
      <label for="slug" data-i18n="brand.link">Public link</label>
      <input id="slug" name="slug" maxlength="80" value="<?= h($form['slug']) ?>" data-i18n-placeholder="restaurant.slugPlaceholder" placeholder="generated from the name if empty"<?= invalid_attr($errors, 'slug') ?>>
      <?= field_error($errors, 'slug') ?>
    </div>
    <?php $openEs = !isset($errors['tagline']) && !isset($errors['description']) && (isset($errors['tagline_es']) || isset($errors['description_es'])); ?>
    <div class="wide lang-tabs" data-lang-tabs>
      <div class="lang-tablist" role="tablist" data-i18n-aria="brand.langTabs" aria-label="Branding language">
        <button type="button" class="lang-tab<?= $openEs ? '' : ' is-active' ?>" role="tab" id="brand-tab-en" aria-selected="<?= $openEs ? 'false' : 'true' ?>" aria-controls="brand-panel-en"<?= $openEs ? ' tabindex="-1"' : '' ?> data-i18n="categories.tabEn">English</button>
        <button type="button" class="lang-tab<?= $openEs ? ' is-active' : '' ?>" role="tab" id="brand-tab-es" aria-selected="<?= $openEs ? 'true' : 'false' ?>" aria-controls="brand-panel-es"<?= $openEs ? '' : ' tabindex="-1"' ?> data-i18n="categories.tabEs">Spanish</button>
      </div>
      <div class="lang-panel" role="tabpanel" id="brand-panel-en" aria-labelledby="brand-tab-en"<?= $openEs ? ' hidden' : '' ?>>
        <div>
          <label for="tagline" data-i18n="brand.tagline">Tagline</label>
          <input id="tagline" name="tagline" maxlength="200" value="<?= h($form['tagline']) ?>"<?= invalid_attr($errors, 'tagline') ?>>
          <?= field_error($errors, 'tagline') ?>
        </div>
        <div>
          <label for="description" data-i18n="brand.description">Description</label>
          <textarea id="description" name="description" maxlength="4000"<?= invalid_attr($errors, 'description') ?>><?= h($form['description']) ?></textarea>
          <?= field_error($errors, 'description') ?>
        </div>
      </div>
      <div class="lang-panel" role="tabpanel" id="brand-panel-es" aria-labelledby="brand-tab-es"<?= $openEs ? '' : ' hidden' ?>>
        <div>
          <label for="tagline_es" data-i18n="brand.tagline">Tagline</label>
          <input id="tagline_es" name="tagline_es" maxlength="200" value="<?= h($form['tagline_es']) ?>"<?= invalid_attr($errors, 'tagline_es') ?>>
          <?= field_error($errors, 'tagline_es') ?>
        </div>
        <div>
          <label for="description_es" data-i18n="brand.description">Description</label>
          <textarea id="description_es" name="description_es" maxlength="4000"<?= invalid_attr($errors, 'description_es') ?>><?= h($form['description_es']) ?></textarea>
          <p class="help" data-i18n="categories.blankEs">Leave Spanish blank to show the English text.</p>
          <?= field_error($errors, 'description_es') ?>
        </div>
      </div>
    </div>
    <div>
      <label for="phone" data-i18n="brand.phone">Phone</label>
      <input id="phone" name="phone" maxlength="40" value="<?= h($form['phone']) ?>">
    </div>
    <div>
      <label for="public_email" data-i18n="brand.email">Public email</label>
      <input id="public_email" name="public_email" type="email" maxlength="190" value="<?= h($form['public_email']) ?>"<?= invalid_attr($errors, 'public_email') ?>>
      <?= field_error($errors, 'public_email') ?>
    </div>
    <div class="wide">
      <label for="address" data-i18n="brand.address">Address</label>
      <input id="address" name="address" maxlength="255" value="<?= h($form['address']) ?>">
    </div>
    <div>
      <label for="website" data-i18n="brand.website">Website</label>
      <input id="website" name="website" type="url" maxlength="255" value="<?= h($form['website']) ?>"<?= invalid_attr($errors, 'website') ?>>
      <?= field_error($errors, 'website') ?>
    </div>
    <div>
      <label for="currency_symbol" data-i18n="brand.currency">Currency symbol</label>
      <input id="currency_symbol" name="currency_symbol" maxlength="8" value="<?= h($form['currency_symbol']) ?>"<?= invalid_attr($errors, 'currency_symbol') ?>>
      <?= field_error($errors, 'currency_symbol') ?>
    </div>
    <div>
      <label for="primary_color" data-i18n="brand.color">Brand color</label>
      <input id="primary_color" name="primary_color" type="color" value="<?= h(valid_hex_color($form['primary_color']) ? $form['primary_color'] : '#9a3412') ?>">
    </div>
    <div class="wide">
      <label for="plan" data-i18n="restaurants.category">Category</label>
      <select id="plan" name="plan"<?= invalid_attr($errors, 'plan') ?>>
        <?php foreach (restaurant_plans() as $plan): ?>
          <option value="<?= h($plan) ?>" data-i18n="plan.<?= h($plan) ?>"<?= selected($form['plan'] === $plan) ?>><?= h(ucfirst($plan)) ?></option>
        <?php endforeach; ?>
      </select>
      <p class="help" data-i18n="restaurant.categoryHelp">Advanced and Premium include reviews. Category and dish limits follow this category unless this restaurant has its own.</p>
      <?= field_error($errors, 'plan') ?>
    </div>
    <div>
      <label for="plan_starts_on" data-i18n="restaurant.planStarts">Plan begins</label>
      <input id="plan_starts_on" name="plan_starts_on" type="date" value="<?= h($form['plan_starts_on']) ?>"<?= invalid_attr($errors, 'plan_starts_on') ?>>
      <?= field_error($errors, 'plan_starts_on') ?>
    </div>
    <div>
      <label for="plan_ends_on" data-i18n="restaurant.planEnds">Plan finishes</label>
      <input id="plan_ends_on" name="plan_ends_on" type="date" value="<?= h($form['plan_ends_on']) ?>"<?= invalid_attr($errors, 'plan_ends_on') ?>>
      <p class="help" data-i18n="restaurant.planHelp">Guests can open the menu only from the first date through the last. A new restaurant starts with one year.</p>
      <?= field_error($errors, 'plan_ends_on') ?>
    </div>
    <div>
      <label for="category_limit_mode" data-i18n="limits.categories">Categories</label>
      <select id="category_limit_mode" name="category_limit_mode">
        <option value="plan" data-i18n="limits.modePlan"<?= selected($form['category_limit_mode'] === 'plan') ?>>Use the category default</option>
        <option value="custom" data-i18n="limits.modeCustom"<?= selected($form['category_limit_mode'] === 'custom') ?>>Set a number for this restaurant</option>
        <option value="unlimited" data-i18n="limits.modeUnlimited"<?= selected($form['category_limit_mode'] === 'unlimited') ?>>No limit for this restaurant</option>
      </select>
      <input id="category_limit" name="category_limit" type="number" min="0" max="100000" inputmode="numeric" value="<?= h((string) $form['category_limit']) ?>"<?= invalid_attr($errors, 'category_limit') ?>>
      <?= field_error($errors, 'category_limit') ?>
    </div>
    <div>
      <label for="dish_limit_mode" data-i18n="limits.dishes">Dishes</label>
      <select id="dish_limit_mode" name="dish_limit_mode">
        <option value="plan" data-i18n="limits.modePlan"<?= selected($form['dish_limit_mode'] === 'plan') ?>>Use the category default</option>
        <option value="custom" data-i18n="limits.modeCustom"<?= selected($form['dish_limit_mode'] === 'custom') ?>>Set a number for this restaurant</option>
        <option value="unlimited" data-i18n="limits.modeUnlimited"<?= selected($form['dish_limit_mode'] === 'unlimited') ?>>No limit for this restaurant</option>
      </select>
      <input id="dish_limit" name="dish_limit" type="number" min="0" max="100000" inputmode="numeric" value="<?= h((string) $form['dish_limit']) ?>"<?= invalid_attr($errors, 'dish_limit') ?>>
      <?= field_error($errors, 'dish_limit') ?>
      <p class="help" data-i18n="limits.restaurantHelp">These numbers apply only to this restaurant. The category default uses the limits for Free, Basic, Advanced, or Premium.</p>
    </div>
    <div>
      <label for="suggestion_limit" data-i18n="limits.suggestions">Suggestions per day</label>
      <input id="suggestion_limit" name="suggestion_limit" type="number" min="0" max="100000" inputmode="numeric" value="<?= h((string) $form['suggestion_limit']) ?>"<?= invalid_attr($errors, 'suggestion_limit') ?>>
      <p class="help" data-i18n="limits.suggestionBlank">Leave blank to use the category limit.</p>
      <?= field_error($errors, 'suggestion_limit') ?>
    </div>
    <div class="checkline wide">
      <input id="import_enabled" name="import_enabled" type="checkbox" value="1"<?= checked((bool) $form['import_enabled']) ?><?= $restaurant ? '' : ' data-import-default' ?>>
      <label for="import_enabled" data-i18n="restaurant.importEnabled">Enable menu import</label>
    </div>
    <p class="help" data-i18n="restaurant.importHelp">Premium restaurants start with menu import on. Other restaurants start with it off. The owner sees Import menu only when this is on.</p>
    <div class="checkline">
      <input id="show_unavailable" name="show_unavailable" type="checkbox" value="1"<?= checked((bool) $form['show_unavailable']) ?>>
      <label for="show_unavailable" data-i18n="restaurant.showOff">Show unavailable dishes</label>
    </div>
    <div class="checkline">
      <input id="is_published" name="is_published" type="checkbox" value="1"<?= checked((bool) $form['is_published']) ?>>
      <label for="is_published" data-i18n="restaurant.published">Published by the restaurant</label>
    </div>
    <div class="checkline">
      <input id="is_active" name="is_active" type="checkbox" value="1"<?= checked((bool) $form['is_active']) ?>>
      <label for="is_active" data-i18n="restaurant.active">Active on the platform</label>
    </div>
    <div class="wide">
      <label for="logo" data-i18n="brand.logo">Logo</label>
      <input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
      <?php if ($restaurant && !empty($restaurant['logo_path'])): ?>
        <div class="logo-row">
          <img class="media-preview" src="<?= h(upload_url((string) $restaurant['logo_path'])) ?>" alt="">
          <label class="checkline" for="remove_logo"><input id="remove_logo" name="remove_logo" type="checkbox" value="1"> <span data-i18n="brand.removeLogo">Remove logo</span></label>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!$restaurant): ?>
    <fieldset>
      <legend data-i18n="restaurant.firstAdmin">First restaurant admin</legend>
      <p class="help" data-i18n="restaurant.firstAdminHelp">Optional. Leave blank to add the owner later. Tell them the password so they can sign in and change it.</p>
      <div class="form-grid">
        <div>
          <label for="owner_name" data-i18n="auth.name">Name</label>
          <input id="owner_name" name="owner_name" maxlength="120" value="<?= h($form['owner_name']) ?>"<?= invalid_attr($errors, 'owner_name') ?>>
          <?= field_error($errors, 'owner_name') ?>
        </div>
        <div>
          <label for="owner_email" data-i18n="auth.email">Email</label>
          <input id="owner_email" name="owner_email" type="email" maxlength="190" value="<?= h($form['owner_email']) ?>"<?= invalid_attr($errors, 'owner_email') ?>>
          <?= field_error($errors, 'owner_email') ?>
        </div>
        <div>
          <label for="owner_password" data-i18n="restaurant.tempPassword">Temporary password</label>
          <input id="owner_password" name="owner_password" type="password" autocomplete="new-password"<?= invalid_attr($errors, 'owner_password') ?>>
          <?= field_error($errors, 'owner_password') ?>
        </div>
      </div>
    </fieldset>
  <?php endif; ?>
  <div class="btn-row">
    <button class="btn btn-primary" type="submit" data-i18n="<?= $restaurant ? 'restaurant.save' : 'restaurant.create' ?>"><?= $restaurant ? 'Save restaurant' : 'Create restaurant' ?></button>
    <a class="btn btn-secondary" href="<?= h(url('/system/restaurants.php')) ?>" data-i18n="nav.back">Back</a>
  </div>
</form>
<?php if (!$restaurant): ?>
<script>
(function () {
  var plan = document.getElementById("plan");
  var flag = document.getElementById("import_enabled");
  if (!plan || !flag || !flag.hasAttribute("data-import-default")) return;
  plan.addEventListener("change", function () {
    flag.checked = plan.value === "premium";
  });
})();
</script>
<?php endif; ?>

<?php if ($restaurant): ?>
  <section class="card stack">
    <h2 data-i18n="restaurant.admins">Restaurant admins</h2>
    <?php if ($owners): ?>
      <ul>
        <?php foreach ($owners as $owner): ?>
          <li>
            <a href="<?= h(url('/system/user.php?id=' . (int) $owner['id'])) ?>"><?= h((string) $owner['name']) ?></a>
            · <?= h((string) $owner['email']) ?>
            · <?= (int) $owner['is_active'] === 1 ? '<span data-i18n="status.active">Active</span>' : '<span data-i18n="status.disabled">Disabled</span>' ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="help" data-i18n="restaurant.noOwner">No owner account yet.</p>
    <?php endif; ?>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_admin">
      <input type="hidden" name="id" value="<?= (int) $restaurant['id'] ?>">
      <div class="form-grid">
        <div>
          <label for="new_owner_name" data-i18n="auth.name">Name</label>
          <input id="new_owner_name" name="owner_name" maxlength="120" value="<?= h($adminErrors ? $form['owner_name'] : '') ?>"<?= invalid_attr($adminErrors, 'owner_name') ?>>
          <?= field_error($adminErrors, 'owner_name') ?>
        </div>
        <div>
          <label for="new_owner_email" data-i18n="auth.email">Email</label>
          <input id="new_owner_email" name="owner_email" type="email" maxlength="190" value="<?= h($adminErrors ? $form['owner_email'] : '') ?>"<?= invalid_attr($adminErrors, 'owner_email') ?>>
          <?= field_error($adminErrors, 'owner_email') ?>
        </div>
        <div>
          <label for="new_owner_password" data-i18n="restaurant.tempPassword">Temporary password</label>
          <input id="new_owner_password" name="owner_password" type="password" autocomplete="new-password"<?= invalid_attr($adminErrors, 'owner_password') ?>>
          <?= field_error($adminErrors, 'owner_password') ?>
        </div>
      </div>
      <button class="btn btn-secondary" type="submit" data-i18n="restaurant.addAdmin">Add restaurant admin</button>
    </form>
  </section>

  <form method="post"<?= i18n_confirm('confirm.deleteRestaurant') ?>>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" value="<?= (int) $restaurant['id'] ?>">
    <button class="btn btn-danger" type="submit" data-i18n="restaurant.delete">Delete restaurant</button>
  </form>
<?php endif; ?>
<?php render_footer(); ?>

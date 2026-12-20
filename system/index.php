<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$errors = [];
$socialValues = [];
foreach (site_social_networks() as $network => $meta) {
    $socialValues[$network] = site_setting('site_' . $network) ?? '';
}
$contact = [
    'phone' => site_setting('site_phone') ?? '',
    'address' => site_setting('site_address') ?? '',
    'email' => site_setting('site_email') ?? '',
    'website' => site_setting('site_website') ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = post('site_name');
    if (mb_strlen($name) > 40) {
        $errors['site_name'] = 'The site name must be 40 characters or fewer.';
    }
    $name = plain($name, 40);
    foreach (array_keys(site_social_networks()) as $network) {
        $socialValues[$network] = trim(post($network));
        if ($socialValues[$network] !== '' && safe_social_link($network, $socialValues[$network]) === null) {
            $errors[$network] = social_link_error($network);
        }
    }
    $contact = [
        'phone' => trim(strip_tags(post('phone'))),
        'address' => trim(strip_tags(post('address'))),
        'email' => normalize_email(post('email')),
        'website' => trim(post('website')),
    ];
    if (strlen($contact['phone']) > 40) {
        $errors['phone'] = 'Keep the phone number to 40 characters or fewer.';
    }
    if (strlen($contact['address']) > 255) {
        $errors['address'] = 'Keep the address to 255 characters or fewer.';
    }
    if ($contact['email'] !== '' && validate_email($contact['email']) !== null) {
        $errors['email'] = 'Enter a valid public email, or leave it blank.';
    }
    if ($contact['website'] !== '' && safe_website($contact['website']) === null) {
        $errors['website'] = 'Enter a full http:// or https:// address, or leave it blank.';
    }
    if (!$errors) {
        $logo = site_setting('logo_path');
        try {
            set_site_setting('site_name', $name === '' ? null : $name);
            foreach ($socialValues as $network => $value) {
                set_site_setting('site_' . $network, $value === '' ? null : safe_social_link($network, $value));
            }
            set_site_setting('site_phone', $contact['phone'] !== '' ? $contact['phone'] : null);
            set_site_setting('site_address', $contact['address'] !== '' ? $contact['address'] : null);
            set_site_setting('site_email', $contact['email'] !== '' ? $contact['email'] : null);
            set_site_setting('site_website', $contact['website'] !== '' ? safe_website($contact['website']) : null);
            $uploaded = optional_upload('logo', 'site');
            if ($uploaded !== null) {
                delete_upload($logo);
                set_site_setting('logo_path', $uploaded);
                flash('success', 'Site logo saved.', 'flash.siteLogo');
            } elseif (post_bool('remove_logo')) {
                delete_upload($logo);
                set_site_setting('logo_path', null);
                flash('success', 'Site logo removed.', 'flash.siteLogoRemoved');
            } else {
                flash('success', 'Site name saved.', 'flash.siteName');
            }
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirect(url('/system/index.php'));
    }
}

$logoPath = site_setting('logo_path');
$siteName = $_SERVER['REQUEST_METHOD'] === 'POST' ? plain(post('site_name'), 40) : (site_setting('site_name') ?? '');

$stats = db()->query(
    'SELECT
        (SELECT COUNT(*) FROM restaurants) AS restaurants,
        (SELECT COUNT(*) FROM users) AS users,
        (SELECT COUNT(*) FROM dishes) AS dishes,
        (SELECT COUNT(*) FROM restaurants WHERE is_active = 1 AND is_published = 1 AND plan_starts_on <= CURDATE() AND plan_ends_on >= CURDATE()) AS live,
        (SELECT COUNT(*) FROM advertisements WHERE is_active = 1) AS ads,
        (SELECT COUNT(*) FROM reviews) AS reviews,
        (SELECT COUNT(*) FROM dish_reviews) AS dish_reviews'
)->fetch() ?: ['restaurants' => 0, 'users' => 0, 'dishes' => 0, 'live' => 0];

$recent = db()->query(
    'SELECT id, name, slug, is_active, is_published, plan_starts_on, plan_ends_on FROM restaurants ORDER BY created_at DESC LIMIT 5'
)->fetchAll();

render_header('Overview', ['active' => 'overview', 'i18n' => 'nav.overview']);
?>
<div class="page-head">
  <h1 data-i18n="nav.overview">Overview</h1>
  <p data-i18n="overview.lead">Restaurants on this system do not share menus, branding, or owner accounts.</p>
</div>
<form method="post" enctype="multipart/form-data" class="card stack">
  <?= csrf_field() ?>
  <h2 data-i18n="overview.logo">Site logo</h2>
  <div>
    <label for="site_name" data-i18n="overview.siteName">Name</label>
    <input id="site_name" name="site_name" type="text" maxlength="40" value="<?= h($siteName) ?>"<?= invalid_attr($errors, 'site_name') ?>>
    <p class="help" data-i18n="overview.siteNameHelp">Shown next to the logo. Leave blank to use WebMenu.</p>
    <?= field_error($errors, 'site_name') ?>
  </div>
  <div>
    <h2 data-i18n="brand.social">Social networks</h2>
    <p class="help" data-i18n="overview.socialHelp">These icons appear on the home page. Leave one blank to hide it.</p>
  </div>
  <?php foreach (site_social_networks() as $network => $meta): ?>
    <div>
      <label for="<?= h($network) ?>" data-i18n="brand.<?= h($network) ?>"><?= h($meta['label']) ?></label>
      <input id="<?= h($network) ?>" name="<?= h($network) ?>" type="url" maxlength="255" placeholder="https://" value="<?= h($socialValues[$network]) ?>"<?= invalid_attr($errors, $network) ?>>
      <?= field_error($errors, $network) ?>
    </div>
  <?php endforeach; ?>
  <div>
    <h2 data-i18n="home.contact">Contact</h2>
    <p class="help" data-i18n="overview.contactHelp">Shown on the home page. Leave a field blank to hide it.</p>
  </div>
  <div>
    <label for="phone" data-i18n="brand.phone">Phone</label>
    <input id="phone" name="phone" maxlength="40" value="<?= h($contact['phone']) ?>"<?= invalid_attr($errors, 'phone') ?>>
    <?= field_error($errors, 'phone') ?>
  </div>
  <div>
    <label for="address" data-i18n="brand.address">Address</label>
    <input id="address" name="address" maxlength="255" value="<?= h($contact['address']) ?>"<?= invalid_attr($errors, 'address') ?>>
    <?= field_error($errors, 'address') ?>
  </div>
  <div>
    <label for="email" data-i18n="home.email">Email</label>
    <input id="email" name="email" type="email" maxlength="190" value="<?= h($contact['email']) ?>"<?= invalid_attr($errors, 'email') ?>>
    <?= field_error($errors, 'email') ?>
  </div>
  <div>
    <label for="website" data-i18n="brand.website">Website</label>
    <input id="website" name="website" type="url" maxlength="255" placeholder="https://" value="<?= h($contact['website']) ?>"<?= invalid_attr($errors, 'website') ?>>
    <?= field_error($errors, 'website') ?>
  </div>
  <div>
    <label for="logo" data-i18n="brand.logo">Logo</label>
    <input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp,image/gif">
    <p class="help" data-i18n="overview.logoHelp">Shown next to the site name on every page. Square images look best. JPG, PNG, WEBP, or GIF up to 5 MB.</p>
  </div>
  <?php if ($logoPath !== null): ?>
    <div class="logo-row">
      <img class="media-preview" src="<?= h(upload_url($logoPath)) ?>" alt="">
      <label class="checkline" for="remove_logo"><input id="remove_logo" name="remove_logo" type="checkbox" value="1"> <span data-i18n="brand.removeLogo">Remove logo</span></label>
    </div>
  <?php endif; ?>
  <button class="btn btn-primary" type="submit" data-i18n="overview.brandSave">Save</button>
</form>
<div class="grid-stats">
  <a class="stat" href="<?= h(url('/system/restaurants.php')) ?>">
    <span class="stat-value"><?= (int) $stats['restaurants'] ?></span>
    <span class="stat-label" data-i18n="nav.restaurants">Restaurants</span>
  </a>
  <a class="stat" href="<?= h(url('/system/restaurants.php')) ?>">
    <span class="stat-value"><?= (int) $stats['live'] ?></span>
    <span class="stat-label" data-i18n="overview.live">Live menus</span>
  </a>
  <a class="stat" href="<?= h(url('/system/users.php')) ?>">
    <span class="stat-value"><?= (int) $stats['users'] ?></span>
    <span class="stat-label" data-i18n="nav.users">Users</span>
  </a>
  <a class="stat" href="<?= h(url('/system/reviews.php')) ?>">
    <span class="stat-value"><?= (int) ($stats['reviews'] ?? 0) ?></span>
    <span class="stat-label" data-i18n="nav.reviews">Reviews</span>
  </a>
  <a class="stat" href="<?= h(url('/system/dish-reviews.php')) ?>">
    <span class="stat-value"><?= (int) ($stats['dish_reviews'] ?? 0) ?></span>
    <span class="stat-label" data-i18n="nav.dishReviews">Dish reviews</span>
  </a>
  <a class="stat" href="<?= h(url('/system/ads.php')) ?>">
    <span class="stat-value"><?= (int) $stats['ads'] ?></span>
    <span class="stat-label" data-i18n="overview.ads">Ads in carousel</span>
  </a>
</div>
<div class="card">
  <div class="card-head">
    <h2 data-i18n="overview.newest">Newest restaurants</h2>
    <a href="<?= h(url('/system/restaurant.php')) ?>" data-i18n="overview.add">Add restaurant</a>
  </div>
  <?php if (!$recent): ?>
    <p data-i18n="overview.empty">No restaurants yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th data-i18n="overview.name">Name</th><th data-i18n="categories.status">Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($recent as $restaurant): ?>
            <tr>
              <td><?= h((string) $restaurant['name']) ?></td>
              <td>
                <?php $state = restaurant_public_state($restaurant); ?>
                <?php if ($state === 'live'): ?>
                  <span class="badge badge-ok" data-i18n="status.live">Live</span>
                <?php elseif ($state === 'suspended'): ?>
                  <span class="badge badge-off" data-i18n="status.suspended">Suspended</span>
                <?php elseif ($state === 'unpublished'): ?>
                  <span class="badge badge-off" data-i18n="status.unpublished">Unpublished</span>
                <?php else: ?>
                  <span class="badge badge-off" data-i18n="status.outsidePlan">Outside the plan</span>
                <?php endif; ?>
              </td>
              <td><a href="<?= h(url('/system/restaurant.php?id=' . (int) $restaurant['id'])) ?>" data-i18n="nav.manage">Manage</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php render_footer(); ?>

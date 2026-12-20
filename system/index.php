<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = post('site_name');
    if (mb_strlen($name) > 40) {
        flash('error', 'The site name must be 40 characters or fewer.', 'err.siteName');
        redirect(url('/system/index.php'));
    }
    $name = plain($name, 40);
    $logo = site_setting('logo_path');
    try {
        set_site_setting('site_name', $name === '' ? null : $name);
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

$logoPath = site_setting('logo_path');
$siteName = site_setting('site_name') ?? '';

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
    <input id="site_name" name="site_name" type="text" maxlength="40" value="<?= h($siteName) ?>">
    <p class="help" data-i18n="overview.siteNameHelp">Shown next to the logo. Leave blank to use WebMenu.</p>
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

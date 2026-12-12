<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
$counts = restaurant_counts((int) $restaurant['id']);
$menu = url(menu_path((string) $restaurant['slug']));

render_header('Dashboard', ['active' => 'dashboard']);
?>
<div class="page-head">
  <h1><?= h((string) $restaurant['name']) ?></h1>
  <p>Manage this restaurant only. Other restaurants stay in their own accounts.</p>
</div>

<?php if (!(int) $restaurant['is_active']): ?>
  <div class="alert alert-error" role="alert">A system admin has suspended this restaurant, so guests cannot open the menu.</div>
<?php elseif (!(int) $restaurant['is_published']): ?>
  <div class="alert alert-info" role="status">The menu is unpublished. Guests cannot see it until you turn publishing back on in Branding.</div>
<?php endif; ?>

<div class="grid-stats">
  <a class="stat" href="<?= h(url('/admin/categories.php')) ?>">
    <span class="stat-value"><?= (int) $counts['categories'] ?></span>
    <span class="stat-label">Categories</span>
  </a>
  <a class="stat" href="<?= h(url('/admin/dishes.php')) ?>">
    <span class="stat-value"><?= (int) $counts['dishes'] ?></span>
    <span class="stat-label">Dishes</span>
  </a>
  <a class="stat" href="<?= h(url('/admin/dishes.php')) ?>">
    <span class="stat-value"><?= (int) $counts['available'] ?></span>
    <span class="stat-label">Available now</span>
  </a>
</div>

<div class="btn-row">
  <a class="btn btn-primary" href="<?= h(url('/admin/dishes.php')) ?>">Edit dishes</a>
  <a class="btn btn-secondary" href="<?= h(url('/admin/branding.php')) ?>">Branding</a>
  <a class="btn btn-secondary" href="<?= h(url('/admin/qr.php')) ?>">QR code</a>
  <a class="btn btn-secondary" href="<?= h($menu) ?>" target="_blank" rel="noopener">View menu</a>
</div>
<?php render_footer(); ?>

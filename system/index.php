<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$stats = db()->query(
    'SELECT
        (SELECT COUNT(*) FROM restaurants) AS restaurants,
        (SELECT COUNT(*) FROM users) AS users,
        (SELECT COUNT(*) FROM dishes) AS dishes,
        (SELECT COUNT(*) FROM restaurants WHERE is_active = 1 AND is_published = 1) AS live,
        (SELECT COUNT(*) FROM advertisements WHERE is_active = 1) AS ads'
)->fetch() ?: ['restaurants' => 0, 'users' => 0, 'dishes' => 0, 'live' => 0];

$recent = db()->query(
    'SELECT id, name, slug, is_active, is_published FROM restaurants ORDER BY created_at DESC LIMIT 5'
)->fetchAll();

render_header('Overview', ['active' => 'overview']);
?>
<div class="page-head">
  <h1>Overview</h1>
  <p>Restaurants on this system do not share menus, branding, or owner accounts.</p>
</div>
<div class="grid-stats">
  <a class="stat" href="<?= h(url('/system/restaurants.php')) ?>">
    <span class="stat-value"><?= (int) $stats['restaurants'] ?></span>
    <span class="stat-label">Restaurants</span>
  </a>
  <a class="stat" href="<?= h(url('/system/restaurants.php')) ?>">
    <span class="stat-value"><?= (int) $stats['live'] ?></span>
    <span class="stat-label">Live menus</span>
  </a>
  <a class="stat" href="<?= h(url('/system/users.php')) ?>">
    <span class="stat-value"><?= (int) $stats['users'] ?></span>
    <span class="stat-label">Users</span>
  </a>
  <a class="stat" href="<?= h(url('/system/ads.php')) ?>">
    <span class="stat-value"><?= (int) $stats['ads'] ?></span>
    <span class="stat-label">Ads in carousel</span>
  </a>
</div>
<div class="card">
  <div class="card-head">
    <h2>Newest restaurants</h2>
    <a href="<?= h(url('/system/restaurant.php')) ?>">Add restaurant</a>
  </div>
  <?php if (!$recent): ?>
    <p>No restaurants yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Name</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($recent as $restaurant): ?>
            <tr>
              <td><?= h((string) $restaurant['name']) ?></td>
              <td>
                <?php if ((int) $restaurant['is_active'] === 1 && (int) $restaurant['is_published'] === 1): ?>
                  <span class="badge badge-ok">Live</span>
                <?php else: ?>
                  <span class="badge badge-off">Hidden</span>
                <?php endif; ?>
              </td>
              <td><a href="<?= h(url('/system/restaurant.php?id=' . (int) $restaurant['id'])) ?>">Manage</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<?php render_footer(); ?>

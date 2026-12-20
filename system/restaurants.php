<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$rows = db()->query(
    'SELECT r.*,
        (SELECT COUNT(*) FROM dishes d WHERE d.restaurant_id = r.id) AS dish_count,
        (SELECT COUNT(*) FROM users u WHERE u.restaurant_id = r.id AND u.role = \'restaurant_admin\') AS owners
     FROM restaurants r
     ORDER BY r.name'
)->fetchAll();

render_header('Restaurants', ['active' => 'restaurants', 'i18n' => 'nav.restaurants']);
?>
<div class="page-head">
  <h1 data-i18n="nav.restaurants">Restaurants</h1>
  <p data-i18n="restaurants.lead">Create a place, then add the owner who will edit its menu.</p>
</div>
<p class="btn-row"><a class="btn btn-primary" href="<?= h(url('/system/restaurant.php')) ?>" data-i18n="overview.add">Add restaurant</a></p>
<div class="card table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th data-i18n="restaurants.restaurant">Restaurant</th>
        <th data-i18n="restaurants.category">Category</th>
        <th data-i18n="restaurants.owners">Owners</th>
        <th data-i18n="restaurants.dishes">Dishes</th>
        <th data-i18n="restaurants.period">Plan dates</th>
        <th data-i18n="restaurants.status">Status</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $restaurant): ?>
        <tr>
          <td>
            <strong><?= h((string) $restaurant['name']) ?></strong>
            <p class="meta"><?= h((string) $restaurant['slug']) ?></p>
          </td>
          <td><?php $plan = restaurant_plan(isset($restaurant['plan']) ? (string) $restaurant['plan'] : null); ?><span class="badge" data-i18n="plan.<?= h($plan) ?>"><?= h(ucfirst($plan)) ?></span></td>
          <td><?= (int) $restaurant['owners'] ?></td>
          <td><?= (int) $restaurant['dish_count'] ?></td>
          <td><?= h(restaurant_plan_day($restaurant, 'plan_starts_on')) ?> – <?= h(restaurant_plan_day($restaurant, 'plan_ends_on')) ?></td>
          <td>
            <?php $state = restaurant_public_state($restaurant); ?>
            <?php if ($state === 'suspended'): ?>
              <span class="badge badge-off" data-i18n="status.suspended">Suspended</span>
            <?php elseif ($state === 'unpublished'): ?>
              <span class="badge badge-off" data-i18n="status.unpublished">Unpublished</span>
            <?php elseif ($state === 'outside'): ?>
              <span class="badge badge-off" data-i18n="status.outsidePlan">Outside the plan</span>
            <?php else: ?>
              <span class="badge badge-ok" data-i18n="status.live">Live</span>
            <?php endif; ?>
          </td>
          <td class="table-actions">
            <a class="btn btn-small btn-secondary" href="<?= h(url('/system/restaurant.php?id=' . (int) $restaurant['id'])) ?>" data-i18n="nav.manage">Manage</a>
            <a class="btn btn-small btn-secondary" href="<?= h(url(menu_path((string) $restaurant['slug']))) ?>" target="_blank" rel="noopener" data-i18n="nav.menuLink">Menu</a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php render_footer(); ?>

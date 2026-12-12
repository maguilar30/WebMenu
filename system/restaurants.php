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

render_header('Restaurants', ['active' => 'restaurants']);
?>
<div class="page-head">
  <h1>Restaurants</h1>
  <p>Create a place, then add the owner who will edit its menu.</p>
</div>
<p class="btn-row"><a class="btn btn-primary" href="<?= h(url('/system/restaurant.php')) ?>">Add restaurant</a></p>
<div class="card table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Restaurant</th>
        <th>Owners</th>
        <th>Dishes</th>
        <th>Status</th>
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
          <td><?= (int) $restaurant['owners'] ?></td>
          <td><?= (int) $restaurant['dish_count'] ?></td>
          <td>
            <?php if (!(int) $restaurant['is_active']): ?>
              <span class="badge badge-off">Suspended</span>
            <?php elseif (!(int) $restaurant['is_published']): ?>
              <span class="badge badge-off">Unpublished</span>
            <?php else: ?>
              <span class="badge badge-ok">Live</span>
            <?php endif; ?>
          </td>
          <td class="table-actions">
            <a class="btn btn-small btn-secondary" href="<?= h(url('/system/restaurant.php?id=' . (int) $restaurant['id'])) ?>">Manage</a>
            <a class="btn btn-small btn-secondary" href="<?= h(url(menu_path((string) $restaurant['slug']))) ?>" target="_blank" rel="noopener">Menu</a>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php render_footer(); ?>

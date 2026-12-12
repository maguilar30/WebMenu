<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
$restaurantId = (int) $restaurant['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');
    $id = (int) post('id');
    $dish = $id > 0 ? find_dish($id, $restaurantId) : null;
    if ($dish && $action === 'delete') {
        delete_upload(isset($dish['image_path']) ? (string) $dish['image_path'] : null);
        db()->prepare('DELETE FROM dishes WHERE id = ? AND restaurant_id = ?')->execute([$id, $restaurantId]);
        flash('success', 'Dish deleted.');
    } elseif ($dish && $action === 'toggle') {
        db()->prepare('UPDATE dishes SET is_available = IF(is_available = 1, 0, 1) WHERE id = ? AND restaurant_id = ?')
            ->execute([$id, $restaurantId]);
    } elseif ($dish && $action === 'move') {
        reorder_sibling(
            'dishes',
            $restaurantId,
            $id,
            post('direction') === 'down' ? 'down' : 'up',
            (int) $dish['category_id']
        );
    }
    redirect(url('/admin/dishes.php'));
}

$categories = db()->prepare('SELECT * FROM categories WHERE restaurant_id = ? ORDER BY sort_order, id');
$categories->execute([$restaurantId]);
$categories = $categories->fetchAll();
$dishStmt = db()->prepare('SELECT * FROM dishes WHERE restaurant_id = ? ORDER BY sort_order, id');
$dishStmt->execute([$restaurantId]);
$byCategory = [];
foreach ($dishStmt->fetchAll() as $dish) {
    $byCategory[(int) $dish['category_id']][] = $dish;
}
$symbol = (string) ($restaurant['currency_symbol'] ?: '$');

render_header('Dishes', ['active' => 'dishes']);
?>
<div class="page-head">
  <h1>Dishes</h1>
  <p>Name, photo, description, price, and whether guests can order it right now.</p>
</div>

<?php if (!$categories): ?>
  <div class="empty">
    <h2>Add a category first</h2>
    <p>Dishes belong to a category so the public menu can group them.</p>
    <p><a class="btn btn-primary" href="<?= h(url('/admin/categories.php')) ?>">Add a category</a></p>
  </div>
<?php else: ?>
  <p class="btn-row"><a class="btn btn-primary" href="<?= h(url('/admin/dish.php')) ?>">Add a dish</a></p>
  <?php foreach ($categories as $category): ?>
    <section class="card">
      <div class="card-head">
        <h2><?= h((string) $category['name']) ?></h2>
        <a href="<?= h(url('/admin/dish.php?category=' . (int) $category['id'])) ?>">Add dish</a>
      </div>
      <?php $rows = $byCategory[(int) $category['id']] ?? []; ?>
      <?php if (!$rows): ?>
        <p class="help">No dishes in this category yet.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>Dish</th>
                <th>Price</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $dish): ?>
                <tr>
                  <td>
                    <strong><?= h((string) $dish['name']) ?></strong>
                    <?php if (!empty($dish['description'])): ?>
                      <p class="meta"><?= h((string) $dish['description']) ?></p>
                    <?php endif; ?>
                  </td>
                  <td><?= h(money($symbol, $dish['price'])) ?></td>
                  <td><?= (int) $dish['is_available'] === 1 ? '<span class="badge badge-ok">Available</span>' : '<span class="badge badge-off">Unavailable</span>' ?></td>
                  <td class="table-actions">
                    <a class="btn btn-small btn-secondary" href="<?= h(url('/admin/dish.php?id=' . (int) $dish['id'])) ?>">Edit</a>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int) $dish['id'] ?>">
                      <input type="hidden" name="action" value="move">
                      <button class="btn btn-small btn-secondary" name="direction" value="up" type="submit">Up</button>
                      <button class="btn btn-small btn-secondary" name="direction" value="down" type="submit">Down</button>
                    </form>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="id" value="<?= (int) $dish['id'] ?>">
                      <button class="btn btn-small btn-secondary" type="submit"><?= (int) $dish['is_available'] === 1 ? 'Mark unavailable' : 'Mark available' ?></button>
                    </form>
                    <form method="post" onsubmit="return confirm('Delete this dish?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $dish['id'] ?>">
                      <button class="btn btn-small btn-danger" type="submit">Delete</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
<?php endif; ?>
<?php render_footer(); ?>

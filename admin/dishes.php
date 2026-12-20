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
        record_config_change($restaurantId, 'dish', 'deleted', (string) $dish['name']);
        flash('success', 'Dish deleted.');
    } elseif ($dish && $action === 'toggle') {
        db()->prepare('UPDATE dishes SET is_available = IF(is_available = 1, 0, 1), updated_by = ? WHERE id = ? AND restaurant_id = ?')
            ->execute([actor_id(), $id, $restaurantId]);
        record_config_change($restaurantId, 'dish', 'toggled', (string) $dish['name']);
    } elseif ($dish && $action === 'move') {
        if (reorder_sibling(
            'dishes',
            $restaurantId,
            $id,
            post('direction') === 'down' ? 'down' : 'up',
            (int) $dish['category_id']
        )) {
            stamp_updated_by('dishes', $id);
            record_config_change($restaurantId, 'dish', 'moved', (string) $dish['name']);
        }
    }
    redirect(url('/admin/dishes.php'));
}

$categories = db()->prepare('SELECT * FROM categories WHERE restaurant_id = ? ORDER BY sort_order, id');
$categories->execute([$restaurantId]);
$categories = $categories->fetchAll();
$dishStmt = db()->prepare(
    'SELECT d.*, u.name AS updated_by_name
     FROM dishes d
     LEFT JOIN users u ON u.id = d.updated_by
     WHERE d.restaurant_id = ?
     ORDER BY d.sort_order, d.id'
);
$dishStmt->execute([$restaurantId]);
$byCategory = [];
foreach ($dishStmt->fetchAll() as $dish) {
    $byCategory[(int) $dish['category_id']][] = $dish;
}
$symbol = (string) ($restaurant['currency_symbol'] ?: '$');
$dishCapacity = menu_capacity($restaurant, 'dishes');

render_header('Dishes', ['active' => 'dishes', 'i18n' => 'nav.dishes']);
?>
<div class="page-head">
  <h1 data-i18n="nav.dishes">Dishes</h1>
  <p data-i18n="dishes.lead">Name and description follow the language guests choose. Photo, price, and availability stay the same.</p>
  <?= menu_capacity_html($dishCapacity) ?>
</div>

<?php if (!$categories): ?>
  <div class="empty">
    <h2 data-i18n="dishes.emptyTitle">Add a category first</h2>
    <p data-i18n="dishes.emptyHelp">Dishes belong to a category so the public menu can group them.</p>
    <p><a class="btn btn-primary" href="<?= h(url('/admin/categories.php')) ?>" data-i18n="dishes.addCategory">Add a category</a></p>
  </div>
<?php else: ?>
  <?php if ($dishCapacity['open']): ?>
    <p class="btn-row"><a class="btn btn-primary" href="<?= h(url('/admin/dish.php')) ?>" data-i18n="dishes.add">Add a dish</a></p>
  <?php else: ?>
    <p data-i18n="limits.dishFull">This restaurant already has the maximum number of dishes.</p>
  <?php endif; ?>
  <?php foreach ($categories as $category): ?>
    <section class="card">
      <div class="card-head">
        <h2<?= bilingual_attrs((string) $category['name'], isset($category['name_es']) ? (string) $category['name_es'] : null) ?>><?= h(bilingual_text((string) $category['name'], isset($category['name_es']) ? (string) $category['name_es'] : null)) ?></h2>
        <?php if ($dishCapacity['open']): ?><a href="<?= h(url('/admin/dish.php?category=' . (int) $category['id'])) ?>" data-i18n="dishes.addShort">Add dish</a><?php endif; ?>
      </div>
      <?php $rows = $byCategory[(int) $category['id']] ?? []; ?>
      <?php if (!$rows): ?>
        <p class="help" data-i18n="dishes.none">No dishes in this category yet.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th data-i18n="dishes.dish">Dish</th>
                <th data-i18n="dishes.price">Price</th>
                <th data-i18n="categories.status">Status</th>
                <th data-i18n="categories.actions">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $dish): ?>
                <tr>
                  <td>
                    <strong<?= bilingual_attrs((string) $dish['name'], isset($dish['name_es']) ? (string) $dish['name_es'] : null) ?>><?= h(bilingual_text((string) $dish['name'], isset($dish['name_es']) ? (string) $dish['name_es'] : null)) ?></strong>
                    <?php if (!empty($dish['description']) || !empty($dish['description_es'])): ?>
                      <p class="meta"<?= bilingual_attrs(isset($dish['description']) ? (string) $dish['description'] : null, isset($dish['description_es']) ? (string) $dish['description_es'] : null) ?> data-lang-breaks><?= nl2br(h(bilingual_text(isset($dish['description']) ? (string) $dish['description'] : null, isset($dish['description_es']) ? (string) $dish['description_es'] : null))) ?></p>
                    <?php endif; ?>
                    <?= editor_note_name(isset($dish['updated_by_name']) ? (string) $dish['updated_by_name'] : '') ?>
                  </td>
                  <td><?= h(money($symbol, $dish['price'])) ?></td>
                  <td><?= (int) $dish['is_available'] === 1 ? '<span class="badge badge-ok" data-i18n="status.available">Available</span>' : '<span class="badge badge-off" data-i18n="menu.unavailable">Unavailable</span>' ?></td>
                  <td class="table-actions">
                    <a class="btn btn-small btn-secondary" href="<?= h(url('/admin/dish.php?id=' . (int) $dish['id'])) ?>" data-i18n="nav.edit">Edit</a>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int) $dish['id'] ?>">
                      <input type="hidden" name="action" value="move">
                      <button class="btn btn-small btn-secondary" name="direction" value="up" type="submit" data-i18n="nav.up">Up</button>
                      <button class="btn btn-small btn-secondary" name="direction" value="down" type="submit" data-i18n="nav.down">Down</button>
                    </form>
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="id" value="<?= (int) $dish['id'] ?>">
                      <button class="btn btn-small btn-secondary" type="submit" data-i18n="<?= (int) $dish['is_available'] === 1 ? 'dishes.markOff' : 'dishes.markOn' ?>"><?= (int) $dish['is_available'] === 1 ? 'Mark unavailable' : 'Mark available' ?></button>
                    </form>
                    <form method="post"<?= i18n_confirm('confirm.deleteDish') ?>>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int) $dish['id'] ?>">
                      <button class="btn btn-small btn-danger" type="submit" data-i18n="nav.delete">Delete</button>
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

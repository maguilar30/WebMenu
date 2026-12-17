<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
$restaurantId = (int) $restaurant['id'];
$errors = [];
$form = ['id' => 0, 'name' => '', 'description' => '', 'is_active' => true];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');
    $id = (int) post('id');

    if ($action === 'delete' && $id > 0) {
        $category = find_category($id, $restaurantId);
        if ($category) {
            $images = db()->prepare('SELECT image_path FROM dishes WHERE category_id = ? AND restaurant_id = ? AND image_path IS NOT NULL');
            $images->execute([$id, $restaurantId]);
            foreach ($images->fetchAll() as $image) {
                delete_upload(isset($image['image_path']) ? (string) $image['image_path'] : null);
            }
            db()->prepare('DELETE FROM categories WHERE id = ? AND restaurant_id = ?')->execute([$id, $restaurantId]);
            flash('success', 'Category deleted.');
        }
        redirect(url('/admin/categories.php'));
    }

    if ($action === 'toggle' && $id > 0) {
        db()->prepare('UPDATE categories SET is_active = IF(is_active = 1, 0, 1) WHERE id = ? AND restaurant_id = ?')
            ->execute([$id, $restaurantId]);
        redirect(url('/admin/categories.php'));
    }

    if ($action === 'move' && $id > 0) {
        reorder_sibling('categories', $restaurantId, $id, post('direction') === 'down' ? 'down' : 'up');
        redirect(url('/admin/categories.php'));
    }

    if ($action === 'save') {
        $form['id'] = $id;
        $form['name'] = trim(strip_tags(post('name')));
        $form['description'] = trim(strip_tags(post('description')));
        $form['is_active'] = post_bool('is_active');
        if ($form['name'] === '' || strlen($form['name']) > 120) {
            $errors['name'] = 'Enter a category name (120 characters or fewer).';
        }
        if (strlen($form['description']) > 255) {
            $errors['description'] = 'Keep the description to 255 characters or fewer.';
        }
        if ($id > 0 && !find_category($id, $restaurantId)) {
            $errors['form'] = 'That category is not on this menu.';
        }
        if (!$errors) {
            $description = $form['description'] !== '' ? $form['description'] : null;
            $active = $form['is_active'] ? 1 : 0;
            if ($id > 0) {
                $stmt = db()->prepare('UPDATE categories SET name = ?, description = ?, is_active = ? WHERE id = ? AND restaurant_id = ?');
                $stmt->execute([$form['name'], $description, $active, $id, $restaurantId]);
                flash('success', 'Category saved.');
            } else {
                $stmt = db()->prepare('INSERT INTO categories (restaurant_id, name, description, sort_order, is_active) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$restaurantId, $form['name'], $description, next_sort('categories', $restaurantId), $active]);
                flash('success', 'Category added.');
            }
            redirect(url('/admin/categories.php'));
        }
    }
} elseif ((int) ($_GET['edit'] ?? 0) > 0) {
    $existing = find_category((int) $_GET['edit'], $restaurantId);
    if (!$existing) {
        flash('error', 'That category is not on this menu.');
        redirect(url('/admin/categories.php'));
    }
    $form = [
        'id' => (int) $existing['id'],
        'name' => (string) $existing['name'],
        'description' => (string) ($existing['description'] ?? ''),
        'is_active' => (int) $existing['is_active'] === 1,
    ];
}

$list = db()->prepare(
    'SELECT c.*, (SELECT COUNT(*) FROM dishes d WHERE d.category_id = c.id) AS dish_count
     FROM categories c WHERE c.restaurant_id = ? ORDER BY c.sort_order, c.id'
);
$list->execute([$restaurantId]);
$categories = $list->fetchAll();

render_header('Categories', ['active' => 'categories', 'i18n' => 'nav.categories']);
?>
<div class="page-head">
  <h1<?= $form['id'] ? ' data-i18n="categories.edit"' : ' data-i18n="nav.categories"' ?>><?= $form['id'] ? 'Edit category' : 'Categories' ?></h1>
  <p data-i18n="categories.lead">Groups such as starters, mains, and drinks. Guests only see categories that are visible and have dishes.</p>
</div>

<?php if (!empty($errors['form'])): ?>
  <div class="alert alert-error" role="alert"<?= i18n_for_message((string) $errors['form']) ?>><?= h($errors['form']) ?></div>
<?php endif; ?>

<form method="post" class="card stack">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
  <div class="form-grid">
    <div>
      <label for="name" data-i18n="categories.name">Name</label>
      <input id="name" name="name" required maxlength="120" value="<?= h($form['name']) ?>"<?= invalid_attr($errors, 'name') ?>>
      <?= field_error($errors, 'name') ?>
    </div>
    <div>
      <label for="description" data-i18n="categories.description">Description</label>
      <input id="description" name="description" maxlength="255" value="<?= h($form['description']) ?>"<?= invalid_attr($errors, 'description') ?>>
      <?= field_error($errors, 'description') ?>
    </div>
    <div class="checkline wide">
      <input id="is_active" name="is_active" type="checkbox" value="1"<?= checked($form['is_active']) ?>>
      <label for="is_active" data-i18n="categories.visibleCheck">Visible on the public menu</label>
    </div>
  </div>
  <div class="btn-row">
    <button class="btn btn-primary" type="submit" data-i18n="<?= $form['id'] ? 'categories.save' : 'categories.add' ?>"><?= $form['id'] ? 'Save category' : 'Add category' ?></button>
    <?php if ($form['id']): ?>
      <a class="btn btn-secondary" href="<?= h(url('/admin/categories.php')) ?>" data-i18n="nav.cancel">Cancel</a>
    <?php endif; ?>
  </div>
</form>

<?php if ($categories): ?>
  <div class="card table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th data-i18n="categories.category">Category</th>
          <th data-i18n="categories.dishes">Dishes</th>
          <th data-i18n="categories.status">Status</th>
          <th data-i18n="categories.actions">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($categories as $category): ?>
          <tr>
            <td>
              <strong><?= h((string) $category['name']) ?></strong>
              <?php if (!empty($category['description'])): ?>
                <p class="meta"><?= h((string) $category['description']) ?></p>
              <?php endif; ?>
            </td>
            <td><?= (int) $category['dish_count'] ?></td>
            <td><?= (int) $category['is_active'] === 1 ? '<span class="badge badge-ok" data-i18n="status.visible">Visible</span>' : '<span class="badge badge-off" data-i18n="status.hidden">Hidden</span>' ?></td>
            <td class="table-actions">
              <a class="btn btn-small btn-secondary" href="<?= h(url('/admin/categories.php?edit=' . (int) $category['id'])) ?>" data-i18n="nav.edit">Edit</a>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="move">
                <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                <button class="btn btn-small btn-secondary" name="direction" value="up" type="submit" data-i18n="nav.up">Up</button>
                <button class="btn btn-small btn-secondary" name="direction" value="down" type="submit" data-i18n="nav.down">Down</button>
              </form>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                <button class="btn btn-small btn-secondary" type="submit" data-i18n="<?= (int) $category['is_active'] === 1 ? 'nav.hide' : 'nav.show' ?>"><?= (int) $category['is_active'] === 1 ? 'Hide' : 'Show' ?></button>
              </form>
              <form method="post"<?= i18n_confirm('confirm.deleteCategory') ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                <button class="btn btn-small btn-danger" type="submit" data-i18n="nav.delete">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php render_footer(); ?>

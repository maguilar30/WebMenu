<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
$restaurantId = (int) $restaurant['id'];
$suggestionCap = suggestion_daily_cap($restaurant);
$showSuggest = $suggestionCap !== 0;
$errors = [];
$form = ['id' => 0, 'name' => '', 'name_es' => '', 'description' => '', 'description_es' => '', 'is_active' => true];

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
            record_config_change($restaurantId, 'category', 'deleted', (string) $category['name']);
            flash('success', 'Category deleted.');
        }
        redirect(url('/admin/categories.php'));
    }

    if ($action === 'toggle' && $id > 0) {
        $category = find_category($id, $restaurantId);
        if ($category) {
            db()->prepare('UPDATE categories SET is_active = IF(is_active = 1, 0, 1), updated_by = ? WHERE id = ? AND restaurant_id = ?')
                ->execute([actor_id(), $id, $restaurantId]);
            record_config_change($restaurantId, 'category', 'toggled', (string) $category['name']);
        }
        redirect(url('/admin/categories.php'));
    }

    if ($action === 'move' && $id > 0) {
        $category = find_category($id, $restaurantId);
        if ($category && reorder_sibling('categories', $restaurantId, $id, post('direction') === 'down' ? 'down' : 'up')) {
            stamp_updated_by('categories', $id);
            record_config_change($restaurantId, 'category', 'moved', (string) $category['name']);
        }
        redirect(url('/admin/categories.php'));
    }

    if ($action === 'save') {
        $form['id'] = $id;
        $form['name'] = trim(strip_tags(post('name')));
        $form['name_es'] = trim(strip_tags(post('name_es')));
        $form['description'] = trim(strip_tags(post('description')));
        $form['description_es'] = trim(strip_tags(post('description_es')));
        $form['is_active'] = post_bool('is_active');
        if ($form['name'] === '' || strlen($form['name']) > 120) {
            $errors['name'] = 'Enter a category name (120 characters or fewer).';
        }
        if (strlen($form['name_es']) > 120) {
            $errors['name_es'] = 'Keep the Spanish name to 120 characters or fewer.';
        }
        if (strlen($form['description']) > 255) {
            $errors['description'] = 'Keep the description to 255 characters or fewer.';
        }
        if (strlen($form['description_es']) > 255) {
            $errors['description_es'] = 'Keep the Spanish description to 255 characters or fewer.';
        }
        if ($id > 0 && !find_category($id, $restaurantId)) {
            $errors['form'] = 'That category is not on this menu.';
        }
        if ($id === 0 && !menu_capacity($restaurant, 'categories')['open']) {
            $errors['form'] = 'This restaurant already has the maximum number of categories.';
        }
        if (!$errors) {
            $description = $form['description'] !== '' ? $form['description'] : null;
            $nameEs = $form['name_es'] !== '' ? $form['name_es'] : null;
            $descriptionEs = $form['description_es'] !== '' ? $form['description_es'] : null;
            $active = $form['is_active'] ? 1 : 0;
            if ($id > 0) {
                $stmt = db()->prepare('UPDATE categories SET name = ?, name_es = ?, description = ?, description_es = ?, is_active = ?, updated_by = ? WHERE id = ? AND restaurant_id = ?');
                $stmt->execute([$form['name'], $nameEs, $description, $descriptionEs, $active, actor_id(), $id, $restaurantId]);
                record_config_change($restaurantId, 'category', 'updated', $form['name']);
                flash('success', 'Category saved.');
            } else {
                $stmt = db()->prepare('INSERT INTO categories (restaurant_id, name, name_es, description, description_es, sort_order, is_active, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$restaurantId, $form['name'], $nameEs, $description, $descriptionEs, next_sort('categories', $restaurantId), $active, actor_id()]);
                record_config_change($restaurantId, 'category', 'created', $form['name']);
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
        'name_es' => (string) ($existing['name_es'] ?? ''),
        'description' => (string) ($existing['description'] ?? ''),
        'description_es' => (string) ($existing['description_es'] ?? ''),
        'is_active' => (int) $existing['is_active'] === 1,
    ];
}

$categoryCapacity = menu_capacity($restaurant, 'categories');
$list = db()->prepare(
    'SELECT c.*, u.name AS updated_by_name, (SELECT COUNT(*) FROM dishes d WHERE d.category_id = c.id) AS dish_count
     FROM categories c
     LEFT JOIN users u ON u.id = c.updated_by
     WHERE c.restaurant_id = ? ORDER BY c.sort_order, c.id'
);
$list->execute([$restaurantId]);
$categories = $list->fetchAll();

render_header('Categories', ['active' => 'categories', 'i18n' => 'nav.categories']);
?>
<div class="page-head">
  <h1<?= $form['id'] ? ' data-i18n="categories.edit"' : ' data-i18n="nav.categories"' ?>><?= $form['id'] ? 'Edit category' : 'Categories' ?></h1>
  <p data-i18n="categories.lead">Groups such as starters, mains, and drinks. Guests see the name and description for the language they choose.</p>
  <?= menu_capacity_html($categoryCapacity) ?>
  <?php if ($showSuggest): ?><?= suggestion_usage_html(suggestion_usage_count($restaurantId), $suggestionCap) ?><?php endif; ?>
</div>

<?php if (!empty($errors['form'])): ?>
  <div class="alert alert-error" role="alert"<?= i18n_for_message((string) $errors['form']) ?>><?= h($errors['form']) ?></div>
<?php endif; ?>

<?php $openEs = !isset($errors['name']) && !isset($errors['description']) && (isset($errors['name_es']) || isset($errors['description_es'])); ?>
<?php if ($form['id'] || $categoryCapacity['open'] || $errors): ?>
<form method="post" class="card stack"<?php if ($showSuggest): ?> data-suggest-kind="category" data-suggest-url="<?= h(url('/admin/suggest.php')) ?>" data-suggest-restaurant="<?= h((string) $restaurant['name']) ?>"<?php endif; ?>>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
  <div class="lang-tabs" data-lang-tabs>
    <div class="lang-tablist" role="tablist" data-i18n-aria="categories.langTabs" aria-label="Category language">
      <button type="button" class="lang-tab<?= $openEs ? '' : ' is-active' ?>" role="tab" id="category-tab-en" aria-selected="<?= $openEs ? 'false' : 'true' ?>" aria-controls="category-panel-en"<?= $openEs ? ' tabindex="-1"' : '' ?> data-i18n="categories.tabEn">English</button>
      <button type="button" class="lang-tab<?= $openEs ? ' is-active' : '' ?>" role="tab" id="category-tab-es" aria-selected="<?= $openEs ? 'true' : 'false' ?>" aria-controls="category-panel-es"<?= $openEs ? '' : ' tabindex="-1"' ?> data-i18n="categories.tabEs">Spanish</button>
    </div>
    <div class="lang-panel" role="tabpanel" id="category-panel-en" aria-labelledby="category-tab-en"<?= $openEs ? ' hidden' : '' ?>>
      <div>
        <label for="name" data-i18n="categories.name">Name</label>
        <?php if ($showSuggest): ?><div class="suggest-name"><?php endif; ?>
          <input id="name" name="name" required maxlength="120" value="<?= h($form['name']) ?>"<?= invalid_attr($errors, 'name') ?>>
          <?php if ($showSuggest): ?><button class="btn btn-small btn-secondary" type="button" data-suggest="name"><span data-i18n="suggest.button">Suggest</span></button></div>
        <p class="help suggest-note" data-suggest-note hidden></p><?php endif; ?>
        <?= field_error($errors, 'name') ?>
      </div>
      <div>
        <label for="description" data-i18n="categories.description">Description</label>
        <input id="description" name="description" maxlength="255" value="<?= h($form['description']) ?>"<?= invalid_attr($errors, 'description') ?>>
        <?= field_error($errors, 'description') ?>
      </div>
    </div>
    <div class="lang-panel" role="tabpanel" id="category-panel-es" aria-labelledby="category-tab-es"<?= $openEs ? '' : ' hidden' ?>>
      <div>
        <label for="name_es" data-i18n="categories.name">Name</label>
        <?php if ($showSuggest): ?><div class="suggest-name"><?php endif; ?>
          <input id="name_es" name="name_es" maxlength="120" value="<?= h($form['name_es']) ?>"<?= invalid_attr($errors, 'name_es') ?>>
          <?php if ($showSuggest): ?><button class="btn btn-small btn-secondary" type="button" data-suggest="name_es"><span data-i18n="suggest.button">Suggest</span></button></div>
        <p class="help suggest-note" data-suggest-note hidden></p><?php endif; ?>
        <?= field_error($errors, 'name_es') ?>
      </div>
      <div>
        <label for="description_es" data-i18n="categories.description">Description</label>
        <input id="description_es" name="description_es" maxlength="255" value="<?= h($form['description_es']) ?>"<?= invalid_attr($errors, 'description_es') ?>>
        <p class="help" data-i18n="categories.blankEs">Leave Spanish blank to show the English text.</p>
        <?= field_error($errors, 'description_es') ?>
      </div>
    </div>
  </div>
  <div class="checkline">
    <input id="is_active" name="is_active" type="checkbox" value="1"<?= checked($form['is_active']) ?>>
    <label for="is_active" data-i18n="categories.visibleCheck">Visible on the public menu</label>
  </div>
  <div class="btn-row">
    <button class="btn btn-primary" type="submit" data-i18n="<?= $form['id'] ? 'categories.save' : 'categories.add' ?>"><?= $form['id'] ? 'Save category' : 'Add category' ?></button>
    <?php if ($form['id']): ?>
      <a class="btn btn-secondary" href="<?= h(url('/admin/categories.php')) ?>" data-i18n="nav.cancel">Cancel</a>
    <?php endif; ?>
  </div>
</form>
<?php elseif (!$categoryCapacity['open']): ?>
  <p data-i18n="limits.categoryFull">This restaurant already has the maximum number of categories.</p>
<?php endif; ?>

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
              <strong<?= bilingual_attrs((string) $category['name'], isset($category['name_es']) ? (string) $category['name_es'] : null) ?>><?= h(bilingual_text((string) $category['name'], isset($category['name_es']) ? (string) $category['name_es'] : null)) ?></strong>
              <?php if (!empty($category['description']) || !empty($category['description_es'])): ?>
                <p class="meta"<?= bilingual_attrs(isset($category['description']) ? (string) $category['description'] : null, isset($category['description_es']) ? (string) $category['description_es'] : null, true) ?>><?= h(bilingual_text(isset($category['description']) ? (string) $category['description'] : null, isset($category['description_es']) ? (string) $category['description_es'] : null)) ?></p>
              <?php endif; ?>
              <?= editor_note_name(isset($category['updated_by_name']) ? (string) $category['updated_by_name'] : '') ?>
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

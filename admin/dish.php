<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
$restaurantId = (int) $restaurant['id'];
$suggestionCap = suggestion_daily_cap($restaurant);
$showSuggest = $suggestionCap !== 0;
$categoryStmt = db()->prepare('SELECT id, name, name_es FROM categories WHERE restaurant_id = ? ORDER BY sort_order, id');
$categoryStmt->execute([$restaurantId]);
$categories = $categoryStmt->fetchAll();

if (!$categories) {
    flash('info', 'Add a category before adding dishes.');
    redirect(url('/admin/categories.php'));
}

$dishCapacity = menu_capacity($restaurant, 'dishes');

$dish = null;
$requestedId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($requestedId > 0) {
    $dish = find_dish($requestedId, $restaurantId);
    if (!$dish) {
        flash('error', 'That dish is not on this menu.');
        redirect(url('/admin/dishes.php'));
    }
} elseif (!$dishCapacity['open']) {
    flash('error', 'This restaurant already has the maximum number of dishes.', 'limits.dishFull');
    redirect(url('/admin/dishes.php'));
}

$errors = [];
$form = [
    'name' => $dish['name'] ?? '',
    'name_es' => $dish['name_es'] ?? '',
    'description' => $dish['description'] ?? '',
    'description_es' => $dish['description_es'] ?? '',
    'price' => $dish ? number_format((float) $dish['price'], 2, '.', '') : '',
    'category_id' => (string) ($dish['category_id'] ?? ($_GET['category'] ?? $categories[0]['id'])),
    'is_available' => $dish ? (int) $dish['is_available'] === 1 : true,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $form['name'] = trim(strip_tags(post('name')));
    $form['name_es'] = trim(strip_tags(post('name_es')));
    $form['description'] = trim((string) ($_POST['description'] ?? ''));
    $form['description_es'] = trim((string) ($_POST['description_es'] ?? ''));
    $form['price'] = post('price');
    $form['category_id'] = (string) (int) post('category_id');
    $form['is_available'] = post_bool('is_available');
    $price = null;

    if ($form['name'] === '' || strlen($form['name']) > 160) {
        $errors['name'] = 'Enter a dish name (160 characters or fewer).';
    }
    if (strlen($form['name_es']) > 160) {
        $errors['name_es'] = 'Keep the Spanish name to 160 characters or fewer.';
    }
    if (strlen($form['description']) > 4000) {
        $errors['description'] = 'Keep the description to 4000 characters or fewer.';
    }
    if (strlen($form['description_es']) > 4000) {
        $errors['description_es'] = 'Keep the Spanish description to 4000 characters or fewer.';
    }
    if ($form['price'] === '') {
        $errors['price'] = 'Enter a price.';
    } else {
        $price = parse_price($form['price']);
        if ($price === null) {
            $errors['price'] = 'Enter a price like 12.50.';
        }
    }
    $category = find_category((int) $form['category_id'], $restaurantId);
    if (!$category) {
        $errors['category_id'] = 'Choose a category from this restaurant.';
    }

    $uploaded = null;
    if (!$errors) {
        try {
            $uploaded = optional_upload('image', (string) $restaurantId);
        } catch (RuntimeException $e) {
            $errors['image'] = $e->getMessage();
        }
    }

    if (!$errors && $category && $price !== null) {
        $description = $form['description'] !== '' ? $form['description'] : null;
        $nameEs = $form['name_es'] !== '' ? $form['name_es'] : null;
        $descriptionEs = $form['description_es'] !== '' ? $form['description_es'] : null;
        $available = $form['is_available'] ? 1 : 0;
        $imagePath = $dish['image_path'] ?? null;
        if ($uploaded !== null) {
            if (is_string($imagePath) && $imagePath !== '') {
                delete_upload($imagePath);
            }
            $imagePath = $uploaded;
        } elseif (post_bool('remove_image')) {
            delete_upload(is_string($imagePath) ? $imagePath : null);
            $imagePath = null;
        }

        if (!$dish && !$dishCapacity['open']) {
            $errors['form'] = 'This restaurant already has the maximum number of dishes.';
            if ($uploaded !== null) {
                delete_upload($uploaded);
            }
        } elseif ($dish) {
            $sortOrder = (int) $dish['sort_order'];
            if ((int) $dish['category_id'] !== (int) $category['id']) {
                $sortOrder = next_sort('dishes', $restaurantId, (int) $category['id']);
            }
            $stmt = db()->prepare(
                'UPDATE dishes
                 SET category_id = ?, name = ?, name_es = ?, description = ?, description_es = ?, price = ?, image_path = ?, is_available = ?, sort_order = ?, updated_by = ?
                 WHERE id = ? AND restaurant_id = ?'
            );
            $stmt->execute([
                (int) $category['id'],
                $form['name'],
                $nameEs,
                $description,
                $descriptionEs,
                $price,
                $imagePath,
                $available,
                $sortOrder,
                actor_id(),
                (int) $dish['id'],
                $restaurantId,
            ]);
            record_config_change($restaurantId, 'dish', 'updated', $form['name']);
            flash('success', 'Dish saved.');
        } else {
            $stmt = db()->prepare(
                'INSERT INTO dishes (restaurant_id, category_id, name, name_es, description, description_es, price, image_path, is_available, sort_order, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $restaurantId,
                (int) $category['id'],
                $form['name'],
                $nameEs,
                $description,
                $descriptionEs,
                $price,
                $imagePath,
                $available,
                next_sort('dishes', $restaurantId, (int) $category['id']),
                actor_id(),
            ]);
            record_config_change($restaurantId, 'dish', 'created', $form['name']);
            flash('success', 'Dish added.');
        }
        redirect(url('/admin/dishes.php'));
    }
}

render_header($dish ? 'Edit dish' : 'Add dish', ['active' => 'dishes', 'i18n' => $dish ? 'dish.edit' : 'dish.add']);
?>
<div class="page-head">
  <h1 data-i18n="<?= $dish ? 'dish.edit' : 'dish.add' ?>"><?= $dish ? 'Edit dish' : 'Add dish' ?></h1>
  <p data-i18n="dish.lead">Guests see the name and description for the language they choose. The price is the same in both.</p>
  <?= menu_capacity_html($dishCapacity) ?>
  <?php if ($showSuggest): ?><?= suggestion_usage_html(suggestion_usage_count($restaurantId), $suggestionCap) ?><?php endif; ?>
</div>

<?php if (!empty($errors['form'])): ?>
  <div class="alert alert-error" role="alert"<?= i18n_for_message((string) $errors['form']) ?>><?= h($errors['form']) ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card stack"<?php if ($showSuggest): ?> data-suggest-kind="dish" data-suggest-url="<?= h(url('/admin/suggest.php')) ?>" data-suggest-restaurant="<?= h((string) $restaurant['name']) ?>"<?php endif; ?>>
  <?= csrf_field() ?>
  <?php if ($dish): ?>
    <input type="hidden" name="id" value="<?= (int) $dish['id'] ?>">
  <?php endif; ?>
  <?php $openEs = !isset($errors['name']) && !isset($errors['description']) && (isset($errors['name_es']) || isset($errors['description_es'])); ?>
  <div class="lang-tabs" data-lang-tabs>
    <div class="lang-tablist" role="tablist" data-i18n-aria="dish.langTabs" aria-label="Dish language">
      <button type="button" class="lang-tab<?= $openEs ? '' : ' is-active' ?>" role="tab" id="dish-tab-en" aria-selected="<?= $openEs ? 'false' : 'true' ?>" aria-controls="dish-panel-en"<?= $openEs ? ' tabindex="-1"' : '' ?> data-i18n="categories.tabEn">English</button>
      <button type="button" class="lang-tab<?= $openEs ? ' is-active' : '' ?>" role="tab" id="dish-tab-es" aria-selected="<?= $openEs ? 'true' : 'false' ?>" aria-controls="dish-panel-es"<?= $openEs ? '' : ' tabindex="-1"' ?> data-i18n="categories.tabEs">Spanish</button>
    </div>
    <div class="lang-panel" role="tabpanel" id="dish-panel-en" aria-labelledby="dish-tab-en"<?= $openEs ? ' hidden' : '' ?>>
      <div>
        <label for="name" data-i18n="categories.name">Name</label>
        <?php if ($showSuggest): ?><div class="suggest-name"><?php endif; ?>
          <input id="name" name="name" required maxlength="160" value="<?= h((string) $form['name']) ?>"<?= invalid_attr($errors, 'name') ?>>
          <?php if ($showSuggest): ?><button class="btn btn-small btn-secondary" type="button" data-suggest="name"><span data-i18n="suggest.button">Suggest</span></button></div>
        <p class="help suggest-note" data-suggest-note hidden></p><?php endif; ?>
        <?= field_error($errors, 'name') ?>
      </div>
      <div>
        <label for="description" data-i18n="categories.description">Description</label>
        <textarea id="description" name="description" maxlength="4000"<?= invalid_attr($errors, 'description') ?>><?= h((string) $form['description']) ?></textarea>
        <?= field_error($errors, 'description') ?>
      </div>
    </div>
    <div class="lang-panel" role="tabpanel" id="dish-panel-es" aria-labelledby="dish-tab-es"<?= $openEs ? '' : ' hidden' ?>>
      <div>
        <label for="name_es" data-i18n="categories.name">Name</label>
        <?php if ($showSuggest): ?><div class="suggest-name"><?php endif; ?>
          <input id="name_es" name="name_es" maxlength="160" value="<?= h((string) $form['name_es']) ?>"<?= invalid_attr($errors, 'name_es') ?>>
          <?php if ($showSuggest): ?><button class="btn btn-small btn-secondary" type="button" data-suggest="name_es"><span data-i18n="suggest.button">Suggest</span></button></div>
        <p class="help suggest-note" data-suggest-note hidden></p><?php endif; ?>
        <?= field_error($errors, 'name_es') ?>
      </div>
      <div>
        <label for="description_es" data-i18n="categories.description">Description</label>
        <textarea id="description_es" name="description_es" maxlength="4000"<?= invalid_attr($errors, 'description_es') ?>><?= h((string) $form['description_es']) ?></textarea>
        <p class="help" data-i18n="categories.blankEs">Leave Spanish blank to show the English text.</p>
        <?= field_error($errors, 'description_es') ?>
      </div>
    </div>
  </div>
  <div class="form-grid">
    <div>
      <label for="price" data-i18n="dishes.price">Price</label>
      <input id="price" name="price" inputmode="decimal" required value="<?= h((string) $form['price']) ?>"<?= invalid_attr($errors, 'price') ?>>
      <?= field_error($errors, 'price') ?>
    </div>
    <div>
      <label for="category_id" data-i18n="dish.category">Category</label>
      <select id="category_id" name="category_id"<?= invalid_attr($errors, 'category_id') ?>>
        <?php foreach ($categories as $category): ?>
          <option value="<?= (int) $category['id'] ?>"<?= bilingual_attrs((string) $category['name'], isset($category['name_es']) ? (string) $category['name_es'] : null) ?><?= selected((string) $category['id'] === (string) $form['category_id']) ?>><?= h(bilingual_text((string) $category['name'], isset($category['name_es']) ? (string) $category['name_es'] : null)) ?></option>
        <?php endforeach; ?>
      </select>
      <?= field_error($errors, 'category_id') ?>
    </div>
    <div class="checkline">
      <input id="is_available" name="is_available" type="checkbox" value="1"<?= checked((bool) $form['is_available']) ?>>
      <label for="is_available" data-i18n="dish.available">Available to order</label>
    </div>
    <div class="wide">
      <label for="image" data-i18n="dish.photo">Photo</label>
      <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-preview="#image-preview">
      <p class="help" data-i18n="dish.photoHelp">JPG, PNG, WEBP, or GIF up to 5 MB.</p>
      <?= field_error($errors, 'image') ?>
      <?php if ($dish && !empty($dish['image_path'])): ?>
        <div class="logo-row">
          <img id="image-preview" class="media-preview" src="<?= h(upload_url((string) $dish['image_path'])) ?>" alt="">
          <label class="checkline" for="remove_image"><input id="remove_image" name="remove_image" type="checkbox" value="1"> <span data-i18n="dish.removePhoto">Remove current photo</span></label>
        </div>
      <?php else: ?>
        <img id="image-preview" class="media-preview" alt="" hidden>
      <?php endif; ?>
    </div>
  </div>
  <div class="btn-row">
    <button class="btn btn-primary" type="submit" data-i18n="<?= $dish ? 'dish.save' : 'dish.add' ?>"><?= $dish ? 'Save dish' : 'Add dish' ?></button>
    <a class="btn btn-secondary" href="<?= h(url('/admin/dishes.php')) ?>" data-i18n="nav.cancel">Cancel</a>
  </div>
</form>
<?php render_footer(); ?>

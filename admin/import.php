<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
if (!restaurant_import_enabled($restaurant)) {
    flash('error', 'Menu import is turned off for this restaurant.', 'import.disabled');
    redirect(url('/admin/index.php'));
}
$restaurantId = (int) $restaurant['id'];
$suggestionCap = suggestion_daily_cap($restaurant);
$showImport = $suggestionCap !== 0;
$ai = config('ai');
$apiKey = is_array($ai) ? trim((string) ($ai['api_key'] ?? '')) : '';
$errors = [];
$existingCategories = menu_import_restaurant_categories($restaurantId);
$draft = menu_import_draft($restaurantId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');

    if ($action === 'cancel') {
        menu_import_clear_draft();
        redirect(url('/admin/import.php'));
    }

    if ($action === 'import') {
        if (!$showImport) {
            $errors['form'] = 'Menu import is turned off for this restaurant.';
        } else {
            $upload = menu_import_receive_upload('menu_file');
            if (!$upload['ok']) {
                $errors['form'] = $upload['error'];
            } elseif ($apiKey === '') {
                $errors['form'] = 'Add an OpenAI API key before using suggestions.';
            } elseif (suggestion_cap_reached($restaurantId, $suggestionCap)) {
                $errors['form'] = 'Too many suggestions today. Try again tomorrow.';
            } else {
                $extracted = menu_import_extract($upload['path'], $upload['ext']);
                if (!$extracted['ok']) {
                    $errors['form'] = $extracted['error'];
                } else {
                    set_time_limit(90);
                    $result = import_menu_from_upload(
                        ['text' => $extracted['text'], 'images' => $extracted['images']],
                        (string) $restaurant['name'],
                        $existingCategories
                    );
                    if (!$result['ok']) {
                        $errors['form'] = (string) ($result['error'] ?? 'The import could not be created. Try again.');
                    } else {
                        suggestion_record_use($restaurantId);
                        menu_import_store_draft(
                            $restaurantId,
                            $upload['name'],
                            menu_import_match_categories($result['categories'], $existingCategories)
                        );
                        redirect(url('/admin/import.php'));
                    }
                }
            }
        }
    }

    if ($action === 'save') {
        $saved = menu_import_save($restaurant, $_POST);
        if (!$saved['ok']) {
            $errors = $saved['errors'];
            $errors['form'] = $saved['error'];
            $draft = menu_import_draft($restaurantId);
            if ($draft !== null) {
                $draft['categories'] = menu_import_apply_review($draft['categories'], $_POST, $restaurantId);
                menu_import_store_draft($restaurantId, $draft['filename'], $draft['categories']);
            }
        } else {
            $message = 'Imported ' . $saved['created_categories'] . ' categories and ' . $saved['created_dishes'] . ' dishes.';
            if ($saved['skipped_duplicates'] > 0 || $saved['skipped_limits'] > 0) {
                $message .= ' Skipped ' . $saved['skipped_duplicates'] . ' duplicate dishes and ' . $saved['skipped_limits'] . ' items over the limit.';
            }
            flash('success', $message, 'flash.importSaved', [
                'categories' => (string) $saved['created_categories'],
                'dishes' => (string) $saved['created_dishes'],
                'duplicates' => (string) $saved['skipped_duplicates'],
                'limits' => (string) $saved['skipped_limits'],
            ]);
            redirect(url('/admin/dishes.php'));
        }
    }
}

$categoryCapacity = menu_capacity($restaurant, 'categories');
$dishCapacity = menu_capacity($restaurant, 'dishes');
$reviewDishes = [];
if ($draft !== null) {
    foreach ($draft['categories'] as $i => $category) {
        foreach ($category['dishes'] ?? [] as $dish) {
            if (!is_array($dish)) {
                continue;
            }
            $reviewDishes[] = [
                'category_ref' => ((int) ($category['existing_id'] ?? 0) > 0)
                    ? 'id:' . (int) $category['existing_id']
                    : 'new:' . $i,
                'name' => (string) ($dish['name'] ?? ''),
                'name_es' => (string) ($dish['name_es'] ?? ''),
                'description' => (string) ($dish['description'] ?? ''),
                'description_es' => (string) ($dish['description_es'] ?? ''),
                'price' => (string) ($dish['price'] ?? ''),
                'include' => array_key_exists('include', $dish) ? (bool) $dish['include'] : true,
            ];
        }
    }
}

render_header('Import menu', ['active' => 'import', 'i18n' => 'nav.import']);
?>
<div class="page-head">
  <h1 data-i18n="nav.import">Import menu</h1>
  <p data-i18n="import.lead">Upload a menu file. Review the English and Spanish names, then save the categories and dishes you want.</p>
  <p class="help" data-i18n="nav.categories">Categories</p>
  <?= menu_capacity_html($categoryCapacity) ?>
  <p class="help" data-i18n="nav.dishes">Dishes</p>
  <?= menu_capacity_html($dishCapacity) ?>
  <?php if ($showImport): ?><?= suggestion_usage_html(suggestion_usage_count($restaurantId), $suggestionCap) ?><?php endif; ?>
</div>

<?php if (!empty($errors['form'])): ?>
  <div class="alert alert-error" role="alert"<?= i18n_for_message((string) $errors['form']) ?>><?= h($errors['form']) ?></div>
<?php endif; ?>

<?php if (!$showImport): ?>
  <p data-i18n="import.disabled">Menu import is turned off for this restaurant.</p>
<?php elseif ($draft === null): ?>
  <form method="post" enctype="multipart/form-data" class="card stack" data-loader="import.reading">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="import">
    <div>
      <label for="menu_file" data-i18n="import.file">Menu file</label>
      <input id="menu_file" name="menu_file" type="file" required accept="<?= h(menu_import_accept_attr()) ?>">
      <p class="help" data-i18n="import.fileHelp">PDF, Word, text, CSV, spreadsheet, or image, up to 8 MB.</p>
    </div>
    <div class="btn-row">
      <button class="btn btn-primary" type="submit" data-i18n="import.read">Read file</button>
    </div>
  </form>
<?php else: ?>
  <form method="post" class="stack" data-loader="import.saving">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <p class="help"><?= h($draft['filename']) ?></p>
    <p class="help" data-i18n="import.reviewHelp">Uncheck anything you do not want. Existing categories keep their saved names. A blank price is saved as 0.00.</p>

    <?php foreach ($draft['categories'] as $i => $category): ?>
      <?php $existingId = (int) ($category['existing_id'] ?? 0); ?>
      <section class="card stack import-category">
        <div class="card-head">
          <h2><?= $existingId > 0 ? h((string) $category['name']) : h((string) ($category['name'] !== '' ? $category['name'] : 'New category')) ?></h2>
          <?php if ($existingId > 0): ?>
            <span class="badge badge-ok" data-i18n="import.existing">Existing category</span>
          <?php else: ?>
            <span class="badge" data-i18n="import.new">New category</span>
          <?php endif; ?>
        </div>
        <div class="checkline">
          <input id="category-include-<?= (int) $i ?>" name="categories[<?= (int) $i ?>][include]" type="checkbox" value="1"<?= checked(!empty($category['include'])) ?>>
          <label for="category-include-<?= (int) $i ?>" data-i18n="<?= $existingId > 0 ? 'import.useCategory' : 'import.createCategory' ?>"><?= $existingId > 0 ? 'Use this category' : 'Create this category' ?></label>
        </div>
        <?php if ($existingId > 0): ?>
          <input type="hidden" name="categories[<?= (int) $i ?>][name]" value="<?= h((string) $category['name']) ?>">
          <input type="hidden" name="categories[<?= (int) $i ?>][name_es]" value="<?= h((string) ($category['name_es'] ?? '')) ?>">
          <input type="hidden" name="categories[<?= (int) $i ?>][description]" value="<?= h((string) ($category['description'] ?? '')) ?>">
          <input type="hidden" name="categories[<?= (int) $i ?>][description_es]" value="<?= h((string) ($category['description_es'] ?? '')) ?>">
          <?php if (!empty($category['description']) || !empty($category['description_es'])): ?>
            <p class="meta"><?= h(bilingual_text(isset($category['description']) ? (string) $category['description'] : null, isset($category['description_es']) ? (string) $category['description_es'] : null)) ?></p>
          <?php endif; ?>
        <?php else: ?>
          <div class="form-grid">
            <div>
              <label for="category-name-<?= (int) $i ?>" data-i18n="categories.nameEn">Name in English</label>
              <input id="category-name-<?= (int) $i ?>" name="categories[<?= (int) $i ?>][name]" maxlength="120" value="<?= h((string) $category['name']) ?>"<?= invalid_attr($errors, 'category_' . $i) ?>>
              <?= field_error($errors, 'category_' . $i) ?>
            </div>
            <div>
              <label for="category-name-es-<?= (int) $i ?>" data-i18n="categories.nameEs">Name in Spanish</label>
              <input id="category-name-es-<?= (int) $i ?>" name="categories[<?= (int) $i ?>][name_es]" maxlength="120" value="<?= h((string) ($category['name_es'] ?? '')) ?>">
            </div>
            <div>
              <label for="category-description-<?= (int) $i ?>" data-i18n="categories.descriptionEn">Description in English</label>
              <input id="category-description-<?= (int) $i ?>" name="categories[<?= (int) $i ?>][description]" maxlength="255" value="<?= h((string) ($category['description'] ?? '')) ?>">
            </div>
            <div>
              <label for="category-description-es-<?= (int) $i ?>" data-i18n="categories.descriptionEs">Description in Spanish</label>
              <input id="category-description-es-<?= (int) $i ?>" name="categories[<?= (int) $i ?>][description_es]" maxlength="255" value="<?= h((string) ($category['description_es'] ?? '')) ?>">
            </div>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>

    <?php foreach ($reviewDishes as $d => $dish): ?>
      <section class="card stack import-dish">
        <div class="checkline">
          <input id="dish-include-<?= (int) $d ?>" name="dishes[<?= (int) $d ?>][include]" type="checkbox" value="1"<?= checked(!empty($dish['include'])) ?>>
          <label for="dish-include-<?= (int) $d ?>" data-i18n="import.includeDish">Include this dish</label>
        </div>
        <div class="form-grid">
          <div>
            <label for="dish-name-<?= (int) $d ?>" data-i18n="categories.nameEn">Name in English</label>
            <input id="dish-name-<?= (int) $d ?>" name="dishes[<?= (int) $d ?>][name]" maxlength="160" value="<?= h((string) $dish['name']) ?>"<?= invalid_attr($errors, 'dish_' . $d) ?>>
            <?= field_error($errors, 'dish_' . $d) ?>
          </div>
          <div>
            <label for="dish-name-es-<?= (int) $d ?>" data-i18n="categories.nameEs">Name in Spanish</label>
            <input id="dish-name-es-<?= (int) $d ?>" name="dishes[<?= (int) $d ?>][name_es]" maxlength="160" value="<?= h((string) $dish['name_es']) ?>">
          </div>
          <div class="wide">
            <label for="dish-description-<?= (int) $d ?>" data-i18n="categories.descriptionEn">Description in English</label>
            <textarea id="dish-description-<?= (int) $d ?>" name="dishes[<?= (int) $d ?>][description]" maxlength="4000"><?= h((string) $dish['description']) ?></textarea>
          </div>
          <div class="wide">
            <label for="dish-description-es-<?= (int) $d ?>" data-i18n="categories.descriptionEs">Description in Spanish</label>
            <textarea id="dish-description-es-<?= (int) $d ?>" name="dishes[<?= (int) $d ?>][description_es]" maxlength="4000"><?= h((string) $dish['description_es']) ?></textarea>
          </div>
          <div>
            <label for="dish-price-<?= (int) $d ?>" data-i18n="dishes.price">Price</label>
            <input id="dish-price-<?= (int) $d ?>" name="dishes[<?= (int) $d ?>][price]" inputmode="decimal" value="<?= h((string) $dish['price']) ?>">
          </div>
          <div>
            <label for="dish-category-<?= (int) $d ?>" data-i18n="dish.category">Category</label>
            <select id="dish-category-<?= (int) $d ?>" name="dishes[<?= (int) $d ?>][category_ref]">
              <?php foreach ($draft['categories'] as $i => $category): ?>
                <?php
                  $ref = ((int) ($category['existing_id'] ?? 0) > 0) ? 'id:' . (int) $category['existing_id'] : 'new:' . $i;
                  $label = (string) $category['name'];
                ?>
                <option value="<?= h($ref) ?>"<?= selected($ref === (string) $dish['category_ref']) ?>><?= h($label) ?></option>
              <?php endforeach; ?>
              <?php foreach ($existingCategories as $existing): ?>
                <?php
                  $already = false;
                  foreach ($draft['categories'] as $category) {
                      if ((int) ($category['existing_id'] ?? 0) === (int) $existing['id']) {
                          $already = true;
                          break;
                      }
                  }
                  if ($already) {
                      continue;
                  }
                ?>
                <option value="id:<?= (int) $existing['id'] ?>"<?= selected(('id:' . (int) $existing['id']) === (string) $dish['category_ref']) ?>><?= h((string) $existing['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </section>
    <?php endforeach; ?>

    <div class="btn-row">
      <button class="btn btn-primary" type="submit" data-i18n="import.save">Save import</button>
    </div>
  </form>
  <form method="post" class="btn-row">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="cancel">
    <button class="btn btn-secondary" type="submit" data-i18n="nav.cancel">Cancel</button>
  </form>
<?php endif; ?>
<?php render_footer(); ?>
<?php
/**
 * @param list<array<string, mixed>> $categories
 * @param array<string, mixed> $post
 * @return list<array<string, mixed>>
 */
function menu_import_apply_review(array $categories, array $post, int $restaurantId): array
{
    $postedCategories = is_array($post['categories'] ?? null) ? $post['categories'] : [];
    $postedDishes = is_array($post['dishes'] ?? null) ? $post['dishes'] : [];
    foreach ($categories as $i => $category) {
        $row = is_array($postedCategories[$i] ?? null) ? $postedCategories[$i] : [];
        $categories[$i]['include'] = isset($row['include']);
        if ((int) ($category['existing_id'] ?? 0) === 0) {
            $categories[$i]['name'] = import_menu_clean_text((string) ($row['name'] ?? ''), 120, true);
            $categories[$i]['name_es'] = import_menu_clean_text((string) ($row['name_es'] ?? ''), 120, true);
            $categories[$i]['description'] = import_menu_clean_text((string) ($row['description'] ?? ''), 255, false);
            $categories[$i]['description_es'] = import_menu_clean_text((string) ($row['description_es'] ?? ''), 255, false);
        }
        $categories[$i]['dishes'] = [];
    }
    foreach ($postedDishes as $row) {
        if (!is_array($row)) {
            continue;
        }
        $ref = trim((string) ($row['category_ref'] ?? ''));
        $target = null;
        foreach ($categories as $i => $category) {
            $categoryRef = ((int) ($category['existing_id'] ?? 0) > 0) ? 'id:' . (int) $category['existing_id'] : 'new:' . $i;
            if ($categoryRef === $ref) {
                $target = $i;
                break;
            }
        }
        if ($target === null && preg_match('/^id:(\d+)$/', $ref, $match) === 1) {
            $found = find_category((int) $match[1], $restaurantId);
            if ($found) {
                $categories[] = [
                    'key' => 'c' . count($categories),
                    'existing_id' => (int) $found['id'],
                    'include' => true,
                    'name' => (string) $found['name'],
                    'name_es' => (string) ($found['name_es'] ?? ''),
                    'description' => (string) ($found['description'] ?? ''),
                    'description_es' => (string) ($found['description_es'] ?? ''),
                    'dishes' => [],
                ];
                $target = count($categories) - 1;
            }
        }
        if ($target === null) {
            $target = 0;
        }
        $categories[$target]['dishes'][] = [
            'include' => isset($row['include']),
            'name' => import_menu_clean_text((string) ($row['name'] ?? ''), 160, true),
            'name_es' => import_menu_clean_text((string) ($row['name_es'] ?? ''), 160, true),
            'description' => import_menu_clean_text((string) ($row['description'] ?? ''), 4000, false),
            'description_es' => import_menu_clean_text((string) ($row['description_es'] ?? ''), 4000, false),
            'price' => trim((string) ($row['price'] ?? '')),
        ];
    }
    return $categories;
}

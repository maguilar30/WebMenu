<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$errors = [];
$limits = plan_menu_limits();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $next = [];
    foreach (restaurant_plans() as $plan) {
        $categories = parse_menu_cap((string) ($_POST['categories'][$plan] ?? ''), post_bool('categories_unlimited_' . $plan));
        $dishes = parse_menu_cap((string) ($_POST['dishes'][$plan] ?? ''), post_bool('dishes_unlimited_' . $plan));
        $suggestions = parse_menu_cap((string) ($_POST['suggestions'][$plan] ?? ''), post_bool('suggestions_unlimited_' . $plan));
        if ($categories['error'] !== null) {
            $errors['categories_' . $plan] = $categories['error'];
        }
        if ($dishes['error'] !== null) {
            $errors['dishes_' . $plan] = $dishes['error'];
        }
        if ($suggestions['error'] !== null) {
            $errors['suggestions_' . $plan] = $suggestions['error'];
        }
        $next[$plan] = [
            'categories' => $categories['value'],
            'dishes' => $dishes['value'],
            'suggestions' => $suggestions['value'],
        ];
    }
    $limits = $next;
    if (!$errors) {
        save_plan_menu_limits($limits);
        flash('success', 'Menu limits saved.', 'flash.limitsSaved');
        redirect(url('/system/limits.php'));
    }
}

render_header('Limits', ['active' => 'limits', 'i18n' => 'nav.limits']);
?>
<div class="page-head">
  <h1 data-i18n="nav.limits">Limits</h1>
  <p data-i18n="limits.lead">Set how many categories, dishes, and daily name suggestions each restaurant category allows. Choose no limit when a category should not have a cap. A restaurant can keep the category and dish numbers or use its own.</p>
</div>

<form method="post" class="card stack">
  <?= csrf_field() ?>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th data-i18n="restaurants.category">Category</th>
          <th data-i18n="limits.categories">Categories</th>
          <th data-i18n="limits.dishes">Dishes</th>
          <th data-i18n="limits.suggestions">Suggestions per day</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach (restaurant_plans() as $plan): ?>
          <?php
          $categoryCap = $limits[$plan]['categories'];
          $dishCap = $limits[$plan]['dishes'];
          $suggestionCap = $limits[$plan]['suggestions'];
          ?>
          <tr>
            <td data-i18n="plan.<?= h($plan) ?>"><?= h(ucfirst($plan)) ?></td>
            <td>
              <input id="categories-<?= h($plan) ?>" name="categories[<?= h($plan) ?>]" type="number" min="0" max="100000" inputmode="numeric" value="<?= $categoryCap === null ? '' : (int) $categoryCap ?>"<?= invalid_attr($errors, 'categories_' . $plan) ?>>
              <label class="checkline" for="categories-unlimited-<?= h($plan) ?>">
                <input id="categories-unlimited-<?= h($plan) ?>" name="categories_unlimited_<?= h($plan) ?>" type="checkbox" value="1"<?= checked($categoryCap === null) ?>>
                <span data-i18n="limits.none">No limit</span>
              </label>
              <?= field_error($errors, 'categories_' . $plan) ?>
            </td>
            <td>
              <input id="dishes-<?= h($plan) ?>" name="dishes[<?= h($plan) ?>]" type="number" min="0" max="100000" inputmode="numeric" value="<?= $dishCap === null ? '' : (int) $dishCap ?>"<?= invalid_attr($errors, 'dishes_' . $plan) ?>>
              <label class="checkline" for="dishes-unlimited-<?= h($plan) ?>">
                <input id="dishes-unlimited-<?= h($plan) ?>" name="dishes_unlimited_<?= h($plan) ?>" type="checkbox" value="1"<?= checked($dishCap === null) ?>>
                <span data-i18n="limits.none">No limit</span>
              </label>
              <?= field_error($errors, 'dishes_' . $plan) ?>
            </td>
            <td>
              <input id="suggestions-<?= h($plan) ?>" name="suggestions[<?= h($plan) ?>]" type="number" min="0" max="100000" inputmode="numeric" value="<?= $suggestionCap === null ? '' : (int) $suggestionCap ?>"<?= invalid_attr($errors, 'suggestions_' . $plan) ?>>
              <label class="checkline" for="suggestions-unlimited-<?= h($plan) ?>">
                <input id="suggestions-unlimited-<?= h($plan) ?>" name="suggestions_unlimited_<?= h($plan) ?>" type="checkbox" value="1"<?= checked($suggestionCap === null) ?>>
                <span data-i18n="limits.none">No limit</span>
              </label>
              <?= field_error($errors, 'suggestions_' . $plan) ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <button class="btn btn-primary" type="submit" data-i18n="limits.save">Save limits</button>
</form>
<?php render_footer(); ?>

<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$slug = strtolower(trim((string) ($_GET['slug'] ?? '')));
if (!valid_slug($slug)) {
    abort_page(404, 'Menu not found', 'That restaurant link does not match a menu.', 'page.menuMissing', 'err.menuMissing');
}

$restaurant = find_restaurant_by_slug($slug);
if (!$restaurant) {
    abort_page(404, 'Menu not found', 'That restaurant link does not match a menu.', 'page.menuMissing', 'err.menuMissing');
}

$user = current_user();
$visible = (int) $restaurant['is_active'] === 1 && (int) $restaurant['is_published'] === 1;
$canPreview = $user && (
    $user['role'] === 'system_admin'
    || ($user['role'] === 'restaurant_admin' && (int) $user['restaurant_id'] === (int) $restaurant['id'])
);
if (!$visible && !$canPreview) {
    abort_page(404, 'Menu not found', 'That menu is not available.', 'page.menuMissing', 'err.menuUnavailable');
}

$sections = menu_sections((int) $restaurant['id'], (int) $restaurant['show_unavailable'] === 1);
$symbol = (string) ($restaurant['currency_symbol'] ?: '$');

render_header((string) $restaurant['name'], [
    'variant' => 'menu',
    'restaurant' => $restaurant,
    'sections' => $sections,
    'preview' => !$visible,
]);
?>
<?php if (!$sections): ?>
  <div class="empty">
    <h2 data-i18n="menu.preparing">The menu is being prepared</h2>
    <p data-i18n="menu.preparingHelp">Dishes will show up here once the restaurant publishes them.</p>
  </div>
<?php endif; ?>

<?php foreach ($sections as $section): ?>
  <section class="menu-section" id="cat-<?= (int) $section['id'] ?>">
    <h2<?= bilingual_attrs((string) $section['name'], isset($section['name_es']) ? (string) $section['name_es'] : null) ?>><?= h(bilingual_text((string) $section['name'], isset($section['name_es']) ? (string) $section['name_es'] : null)) ?></h2>
    <?php if (!empty($section['description']) || !empty($section['description_es'])): ?>
      <p class="section-note"<?= bilingual_attrs(isset($section['description']) ? (string) $section['description'] : null, isset($section['description_es']) ? (string) $section['description_es'] : null, true) ?>><?= h(bilingual_text(isset($section['description']) ? (string) $section['description'] : null, isset($section['description_es']) ? (string) $section['description_es'] : null)) ?></p>
    <?php endif; ?>
    <?php foreach ($section['dishes'] as $dish): ?>
      <?php $available = (int) $dish['is_available'] === 1; ?>
      <article class="dish<?= $available ? '' : ' is-off' ?>">
        <div class="dish-media">
          <?php if (!empty($dish['image_path'])): ?>
            <img src="<?= h(upload_url((string) $dish['image_path'])) ?>" alt="">
          <?php else: ?>
            <span class="dish-fallback" aria-hidden="true"<?= bilingual_attrs(initial((string) $dish['name']), initial((string) (($dish['name_es'] ?? '') !== '' ? $dish['name_es'] : $dish['name']))) ?>><?= h(initial((string) $dish['name'])) ?></span>
          <?php endif; ?>
        </div>
        <div>
          <div class="dish-top">
            <h3<?= bilingual_attrs((string) $dish['name'], isset($dish['name_es']) ? (string) $dish['name_es'] : null) ?>><?= h(bilingual_text((string) $dish['name'], isset($dish['name_es']) ? (string) $dish['name_es'] : null)) ?></h3>
            <span class="leader" aria-hidden="true"></span>
            <p class="price"><?= h(money($symbol, $dish['price'])) ?></p>
          </div>
          <?php if (!empty($dish['description']) || !empty($dish['description_es'])): ?>
            <p class="dish-desc"<?= bilingual_attrs(isset($dish['description']) ? (string) $dish['description'] : null, isset($dish['description_es']) ? (string) $dish['description_es'] : null, true) ?> data-lang-breaks><?= nl2br(h(bilingual_text(isset($dish['description']) ? (string) $dish['description'] : null, isset($dish['description_es']) ? (string) $dish['description_es'] : null))) ?></p>
          <?php endif; ?>
          <?php if (!$available): ?>
            <p class="badge badge-off" data-i18n="menu.unavailable">Unavailable</p>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>

<?php
$updated = strtotime((string) $restaurant['updated_at']);
if ($updated !== false):
?>
  <p class="menu-updated"<?= i18n('menu.updated', ['date' => date('Y-m-d', $updated)]) ?>>Updated <?= h(date('M j, Y', $updated)) ?></p>
<?php endif; ?>
<?php render_footer(); ?>

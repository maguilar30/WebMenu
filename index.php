<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
$search = trim((string) ($_GET['q'] ?? ''));
if (strlen($search) > 80) {
    $search = substr($search, 0, 80);
}
$restaurants = published_restaurants($search);
$ads = (!$user || $user['role'] === 'user') ? active_advertisements() : [];

render_header('Restaurants', ['active' => 'restaurants', 'i18n' => 'nav.restaurants']);
?>
<?php if (!$user || $user['role'] === 'user'): ?>
  <section class="hero<?= $ads ? '' : ' hero-solo' ?>">
    <div class="hero-copy">
      <p class="kicker" data-i18n="home.kicker">Table-side menus</p>
      <h1 data-i18n="home.heroTitle">Guests scan a card. The menu opens on their phone.</h1>
      <p class="lead" data-i18n="home.lead">Each restaurant keeps its own dishes, prices, photos, and branding. Looking at a menu does not require an account.</p>
    </div>
    <?php if ($ads): ?>
      <section class="hero-carousel" data-carousel aria-roledescription="carousel" data-i18n-aria="home.ads" aria-label="Advertising">
        <?php foreach ($ads as $index => $ad): ?>
          <article class="hero-slide<?= $index === 0 ? ' is-active' : '' ?>" data-slide<?= $index === 0 ? '' : ' hidden' ?>>
            <img src="<?= h(upload_url((string) $ad['image_path'])) ?>" alt="">
            <div class="hero-slide-copy">
              <h2><?= h((string) $ad['title']) ?></h2>
              <?php if (!empty($ad['description'])): ?>
                <p><?= nl2br(h((string) $ad['description'])) ?></p>
              <?php endif; ?>
              <?php if ($ad['price'] !== null && $ad['price'] !== ''): ?>
                <p class="hero-price"><?= h(money('$', $ad['price'])) ?></p>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
        <?php if (count($ads) > 1): ?>
          <div class="hero-dots">
            <?php foreach ($ads as $index => $ad): ?>
              <button type="button" data-dot<?= i18n_aria('home.showAd', ['title' => (string) $ad['title']]) ?> aria-label="<?= h('Show ' . (string) $ad['title']) ?>"<?= $index === 0 ? ' class="is-active" aria-current="true"' : '' ?>></button>
            <?php endforeach; ?>
          </div>
          <div class="hero-nav">
            <button type="button" data-carousel-prev data-i18n-aria="home.prevAd" aria-label="Previous advertisement">‹</button>
            <button type="button" data-carousel-next data-i18n-aria="home.nextAd" aria-label="Next advertisement">›</button>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </section>
<?php else: ?>
  <div class="page-head">
    <h1 data-i18n="home.adminTitle">Restaurants</h1>
    <p data-i18n="home.adminLead">Published menus guests can open. Each restaurant stays separate.</p>
  </div>
<?php endif; ?>

<form class="search-bar" method="get" action="<?= h(url('/index.php')) ?>">
  <label class="sr-only" for="q" data-i18n="home.searchLabel">Search restaurants</label>
  <input id="q" name="q" value="<?= h($search) ?>" data-i18n-placeholder="home.searchPlaceholder" placeholder="Search by name or address" maxlength="80">
  <button class="btn btn-primary" type="submit" data-i18n="nav.search">Search</button>
</form>

<?php if (!$restaurants): ?>
  <div class="empty">
    <h2 data-i18n="home.emptyTitle">No menus match that search</h2>
    <p data-i18n="home.emptyHelp">Try another name, or clear the search to see every published restaurant.</p>
  </div>
<?php else: ?>
  <div class="restaurant-grid">
    <?php foreach ($restaurants as $restaurant): ?>
      <?php
        $color = (string) $restaurant['primary_color'];
        if (!valid_hex_color($color)) {
            $color = '#9a3412';
        }
      ?>
      <a class="restaurant-card" href="<?= h(url(menu_path((string) $restaurant['slug']))) ?>" style="--card-brand: <?= h($color) ?>">
        <div class="card-accent"></div>
        <div class="restaurant-card-body">
          <h2><?= h((string) $restaurant['name']) ?></h2>
          <?php if (!empty($restaurant['tagline']) || !empty($restaurant['tagline_es'])): ?>
            <p<?= bilingual_attrs(isset($restaurant['tagline']) ? (string) $restaurant['tagline'] : null, isset($restaurant['tagline_es']) ? (string) $restaurant['tagline_es'] : null, true) ?>><?= h(bilingual_text(isset($restaurant['tagline']) ? (string) $restaurant['tagline'] : null, isset($restaurant['tagline_es']) ? (string) $restaurant['tagline_es'] : null)) ?></p>
          <?php endif; ?>
          <?php if (!empty($restaurant['address'])): ?>
            <p class="meta"><?= h((string) $restaurant['address']) ?></p>
          <?php endif; ?>
          <p class="meta"<?= i18n('home.dishCount', ['count' => (int) $restaurant['dish_count']]) ?>><?= (int) $restaurant['dish_count'] ?> available <?= (int) $restaurant['dish_count'] === 1 ? 'dish' : 'dishes' ?></p>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php render_footer(); ?>

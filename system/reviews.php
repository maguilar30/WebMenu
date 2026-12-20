<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$stars = (int) ($_GET['stars'] ?? 0);
if ($stars < 1 || $stars > 5) {
    $stars = 0;
}
$sorts = [
    'newest' => 'Newest',
    'oldest' => 'Oldest',
    'stars_desc' => 'Highest stars',
    'stars_asc' => 'Lowest stars',
];
$sort = (string) ($_GET['sort'] ?? 'newest');
if (!isset($sorts[$sort])) {
    $sort = 'newest';
}

$restaurants = admin_review_restaurants();
$restaurantId = (int) ($_GET['restaurant'] ?? 0);
$restaurantOk = false;
foreach ($restaurants as $restaurant) {
    if ((int) $restaurant['id'] === $restaurantId) {
        $restaurantOk = true;
        break;
    }
}
if (!$restaurantOk) {
    $restaurantId = 0;
}

$authors = admin_review_authors($restaurantId > 0 ? $restaurantId : null);
$author = (string) ($_GET['user'] ?? '');
$authorId = null;
if ($author !== '' && ctype_digit($author)) {
    foreach ($authors as $named) {
        if ((int) $named['id'] === (int) $author) {
            $authorId = (int) $author;
            break;
        }
    }
}
if ($authorId === null) {
    $author = '';
}

$summary = admin_review_summary($restaurantId > 0 ? $restaurantId : null);
$reviews = admin_reviews(
    $restaurantId > 0 ? $restaurantId : null,
    $stars > 0 ? $stars : null,
    $sort,
    $authorId
);
$filtered = $stars > 0 || $authorId !== null || $restaurantId > 0;
$allTotal = (int) $summary['total'];
if ($filtered) {
    $matched = count($reviews);
    $sum = 0;
    foreach ($reviews as $review) {
        $sum += (int) $review['rating'];
    }
    $summary = [
        'total' => $matched,
        'average' => $matched > 0 ? round($sum / $matched, 1) : null,
    ];
}

render_header('Reviews', ['active' => 'reviews', 'i18n' => 'nav.reviews']);
?>
<div class="page-head">
  <h1 data-i18n="nav.reviews">Reviews</h1>
  <p data-i18n="reviews.adminLead">Read every review. Filter by restaurant, stars, or user, and order them by rating or date. The customer stays visible when a review was published anonymously.</p>
</div>

<form class="search-bar" method="get" data-auto-filter>
  <label class="sr-only" for="restaurant" data-i18n="reviews.restaurant">Restaurant</label>
  <select id="restaurant" name="restaurant">
    <option value="" data-i18n="reviews.allRestaurants"<?= selected($restaurantId === 0) ?>>All restaurants</option>
    <?php foreach ($restaurants as $restaurant): ?>
      <option value="<?= (int) $restaurant['id'] ?>"<?= selected($restaurantId === (int) $restaurant['id']) ?>><?= h((string) $restaurant['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="sr-only" for="stars" data-i18n="reviews.rating">Rating</label>
  <select id="stars" name="stars">
    <option value="" data-i18n="reviews.allStars"<?= selected($stars === 0) ?>>All stars</option>
    <?php for ($star = 5; $star >= 1; $star--): ?>
      <option value="<?= $star ?>"<?= i18n('reviews.starCount', ['count' => $star]) ?><?= selected($stars === $star) ?>><?= $star === 1 ? '1 star' : h((string) $star) . ' stars' ?></option>
    <?php endfor; ?>
  </select>
  <label class="sr-only" for="user" data-i18n="reviews.user">User</label>
  <select id="user" name="user">
    <option value="" data-i18n="reviews.allUsers"<?= selected($author === '') ?>>All users</option>
    <?php foreach ($authors as $named): ?>
      <option value="<?= (int) $named['id'] ?>"<?= selected($authorId === (int) $named['id']) ?>><?= h((string) $named['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="sr-only" for="sort" data-i18n="reviews.sort">Order</label>
  <select id="sort" name="sort">
    <?php foreach ($sorts as $value => $label): ?>
      <option value="<?= h($value) ?>" data-i18n="reviews.sort<?= $value === 'newest' ? 'Newest' : ($value === 'oldest' ? 'Oldest' : ($value === 'stars_desc' ? 'StarsHigh' : 'StarsLow')) ?>"<?= selected($sort === $value) ?>><?= h($label) ?></option>
    <?php endforeach; ?>
  </select>
</form>

<?php if ((int) $summary['total'] > 0 && $summary['average'] !== null): ?>
  <p class="review-summary">
    <span class="stars" aria-hidden="true"><?= h(str_repeat('★', (int) round((float) $summary['average'])) . str_repeat('☆', 5 - (int) round((float) $summary['average']))) ?></span>
    <span<?= i18n('reviews.average', ['vars' => ['n' => (string) $summary['average']]]) ?>><?= h((string) $summary['average']) ?> out of 5</span>
    <span<?= i18n('reviews.link', ['count' => (int) $summary['total']]) ?>><?= (int) $summary['total'] === 1 ? '1 review' : h((string) $summary['total']) . ' reviews' ?></span>
  </p>
<?php endif; ?>

<?php if (!$reviews): ?>
  <p data-i18n="<?= $filtered && $allTotal > 0 ? 'reviews.noneMatch' : 'reviews.empty' ?>"><?= $filtered && $allTotal > 0 ? 'No reviews match this filter.' : 'No reviews yet.' ?></p>
<?php else: ?>
  <div class="review-list">
    <?php foreach ($reviews as $review): ?>
      <?php
      $rating = (int) $review['rating'];
      $anonymous = (int) $review['is_anonymous'] === 1;
      $when = strtotime((string) $review['created_at']);
      $date = $when === false ? '' : date('Y-m-d', $when);
      ?>
      <article class="review">
        <div class="review-top">
          <p class="stars"<?= i18n_aria('reviews.stars', ['n' => (string) $rating]) ?> aria-label="<?= $rating ?> out of 5"><span aria-hidden="true"><?= h(str_repeat('★', $rating) . str_repeat('☆', 5 - $rating)) ?></span></p>
          <p class="review-author"><?= h((string) $review['name']) ?></p>
          <p class="review-email"><?= h((string) $review['email']) ?></p>
          <p class="review-place"><a href="<?= h(url('/system/restaurant.php?id=' . (int) $review['restaurant_id'])) ?>"><?= h((string) $review['restaurant_name']) ?></a></p>
          <p class="review-flag">
            <span data-i18n="reviews.anonymous">Anonymous</span>
            <span class="badge <?= $anonymous ? 'badge-off' : 'badge-ok' ?>" data-i18n="<?= $anonymous ? 'reviews.yes' : 'reviews.no' ?>"><?= $anonymous ? 'Yes' : 'No' ?></span>
          </p>
          <?php if ($date !== ''): ?>
            <p class="review-date"<?= i18n('reviews.when', ['date' => $date]) ?>><?= h(date('M j, Y', $when)) ?></p>
          <?php endif; ?>
        </div>
        <?php if (!empty($review['body'])): ?>
          <p><?= nl2br(h((string) $review['body'])) ?></p>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php render_footer(); ?>

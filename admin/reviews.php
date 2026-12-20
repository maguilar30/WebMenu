<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
$accepts = restaurant_accepts_reviews($restaurant);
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
$authors = $accepts ? review_authors((int) $restaurant['id']) : [];
$namedAuthors = [];
$hasAnonymous = false;
foreach ($authors as $author) {
    if ((int) $author['named_count'] > 0) {
        $namedAuthors[] = $author;
    }
    if ((int) $author['anonymous_count'] > 0) {
        $hasAnonymous = true;
    }
}
$author = (string) ($_GET['user'] ?? '');
$authorId = null;
$anonymousOnly = false;
if ($author === 'anonymous' && $hasAnonymous) {
    $anonymousOnly = true;
} elseif ($author !== '' && ctype_digit($author)) {
    foreach ($namedAuthors as $named) {
        if ((int) $named['id'] === (int) $author) {
            $authorId = (int) $author;
            break;
        }
    }
}
if (!$anonymousOnly && $authorId === null) {
    $author = '';
}

$summary = $accepts ? review_summary((int) $restaurant['id']) : ['total' => 0, 'average' => null];
$reviews = $accepts ? restaurant_reviews((int) $restaurant['id'], $stars > 0 ? $stars : null, $sort, $authorId, $anonymousOnly) : [];
$filtered = $stars > 0 || $authorId !== null || $anonymousOnly;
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
  <p data-i18n="reviews.ownerLead">Read the reviews customers published. Filter by stars or user, and order them by rating or date.</p>
</div>

<?php if (!$accepts): ?>
  <p data-i18n="reviews.unavailable">This restaurant is not accepting reviews.</p>
<?php else: ?>
  <form class="search-bar" method="get" data-auto-filter>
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
      <?php foreach ($namedAuthors as $named): ?>
        <option value="<?= (int) $named['id'] ?>"<?= selected($authorId === (int) $named['id']) ?>><?= h((string) $named['name']) ?></option>
      <?php endforeach; ?>
      <?php if ($hasAnonymous): ?>
        <option value="anonymous" data-i18n="reviews.anonymous"<?= selected($anonymousOnly) ?>>Anonymous</option>
      <?php endif; ?>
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
        $when = strtotime((string) $review['created_at']);
        $date = $when === false ? '' : date('Y-m-d', $when);
        ?>
        <article class="review">
          <div class="review-top">
            <p class="stars"<?= i18n_aria('reviews.stars', ['n' => (string) $rating]) ?> aria-label="<?= $rating ?> out of 5"><span aria-hidden="true"><?= h(str_repeat('★', $rating) . str_repeat('☆', 5 - $rating)) ?></span></p>
            <?php if ((int) $review['is_anonymous'] === 1): ?>
              <p class="review-author" data-i18n="reviews.anonymous">Anonymous</p>
            <?php else: ?>
              <p class="review-author"><?= h((string) $review['name']) ?></p>
            <?php endif; ?>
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
<?php endif; ?>
<?php render_footer(); ?>

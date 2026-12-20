<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$context = menu_context(strtolower(trim((string) ($_GET['slug'] ?? ''))));
$restaurant = $context['restaurant'];
$sections = $context['sections'];
$accepts = restaurant_accepts_reviews($restaurant);
$user = current_user();
$canWrite = user_can_write_review($user);
$rating = 0;
$body = '';
$anonymous = false;
$errors = [];

if ($accepts && $canWrite && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $rating = (int) post('rating');
    $body = post('body');
    $anonymous = post_bool('anonymous');
    if ($rating < 1 || $rating > 5) {
        $errors['rating'] = 'Choose a rating from 1 to 5.';
    }
    if (mb_strlen($body) > 1000) {
        $errors['body'] = 'Keep the comment to 1000 characters or fewer.';
    }
    if (!$errors) {
        $comment = plain($body, 1000);
        save_review(
            (int) $restaurant['id'],
            (int) $user['id'],
            $rating,
            $comment === '' ? null : $comment,
            $anonymous
        );
        flash('success', 'Review published.', 'flash.reviewSaved');
        redirect(url(reviews_path((string) $restaurant['slug'])));
    }
}

$reviews = $accepts ? restaurant_reviews((int) $restaurant['id']) : [];
$summary = $accepts ? review_summary((int) $restaurant['id']) : ['total' => 0, 'average' => null];

render_header((string) $restaurant['name'], [
    'variant' => 'menu',
    'restaurant' => $restaurant,
    'sections' => $sections,
    'preview' => $context['preview'],
]);
?>
<p><a href="<?= h(url(menu_path((string) $restaurant['slug']))) ?>" data-i18n="reviews.back">Back to the menu</a></p>
<h2 data-i18n="reviews.title">Reviews</h2>
<?php if (!$accepts): ?>
  <p data-i18n="reviews.unavailable">This restaurant is not accepting reviews.</p>
<?php else: ?>
  <?php if ((int) $summary['total'] > 0): ?>
    <p class="review-summary">
      <span class="stars" aria-hidden="true"><?= h(str_repeat('★', (int) round((float) $summary['average'])) . str_repeat('☆', 5 - (int) round((float) $summary['average']))) ?></span>
      <span<?= i18n('reviews.average', ['vars' => ['n' => (string) $summary['average']]]) ?>><?= h((string) $summary['average']) ?> out of 5</span>
      <span<?= i18n('reviews.link', ['count' => (int) $summary['total']]) ?>><?= (int) $summary['total'] === 1 ? '1 review' : h((string) $summary['total']) . ' reviews' ?></span>
    </p>
  <?php endif; ?>

  <?php if ($canWrite): ?>
    <form method="post" class="card stack review-form">
      <?= csrf_field() ?>
      <h3 data-i18n="reviews.write">Write a review</h3>
      <fieldset class="star-field">
        <legend data-i18n="reviews.rating">Rating</legend>
        <div class="star-pick">
          <?php for ($star = 5; $star >= 1; $star--): ?>
            <input id="star-<?= $star ?>" name="rating" type="radio" value="<?= $star ?>"<?= checked($rating === $star) ?><?= $star === 5 ? ' required' : '' ?><?= i18n_aria('reviews.stars', ['n' => (string) $star]) ?> aria-label="<?= $star ?> out of 5">
            <label for="star-<?= $star ?>"><span aria-hidden="true">★</span></label>
          <?php endfor; ?>
        </div>
        <?= field_error($errors, 'rating') ?>
      </fieldset>
      <div>
        <label for="body" data-i18n="reviews.comment">Comment</label>
        <textarea id="body" name="body" maxlength="1000" rows="4"<?= invalid_attr($errors, 'body') ?>><?= h($body) ?></textarea>
        <p class="help" data-i18n="reviews.commentHelp">Optional.</p>
        <?= field_error($errors, 'body') ?>
      </div>
      <label class="checkline" for="anonymous">
        <input id="anonymous" name="anonymous" type="checkbox" value="1"<?= checked($anonymous) ?>>
        <span data-i18n="reviews.anonymousHelp">Publish without your name</span>
      </label>
      <button class="btn btn-primary" type="submit" data-i18n="reviews.save">Publish review</button>
    </form>
  <?php elseif (!$user): ?>
    <div class="card stack">
      <h3 data-i18n="reviews.write">Write a review</h3>
      <p data-i18n="reviews.loginHelp">Reviews are saved to your account.</p>
      <p><a class="btn btn-primary" href="<?= h(url('/login.php?next=' . rawurlencode(url(reviews_path((string) $restaurant['slug']))))) ?>" data-i18n="reviews.login">Log in to write a review</a></p>
    </div>
  <?php else: ?>
    <p data-i18n="reviews.customersOnly">Only customers can write a review.</p>
  <?php endif; ?>

  <?php if (!$reviews): ?>
    <p data-i18n="reviews.empty">No reviews yet.</p>
  <?php else: ?>
    <div class="review-list">
      <?php foreach ($reviews as $review): ?>
        <?php
        $stars = (int) $review['rating'];
        $when = strtotime((string) $review['created_at']);
        $date = $when === false ? '' : date('Y-m-d', $when);
        $own = $user && (int) $review['user_id'] === (int) $user['id'];
        ?>
        <article class="review">
          <div class="review-top">
            <p class="stars"<?= i18n_aria('reviews.stars', ['n' => (string) $stars]) ?> aria-label="<?= $stars ?> out of 5"><span aria-hidden="true"><?= h(str_repeat('★', $stars) . str_repeat('☆', 5 - $stars)) ?></span></p>
            <?php if ((int) $review['is_anonymous'] === 1): ?>
              <p class="review-author" data-i18n="reviews.anonymous">Anonymous</p>
            <?php else: ?>
              <p class="review-author"><?= h((string) $review['name']) ?></p>
            <?php endif; ?>
            <?php if ($own): ?>
              <p class="badge" data-i18n="reviews.yours">Your review</p>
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

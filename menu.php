<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$context = menu_context(strtolower(trim((string) ($_GET['slug'] ?? ''))));
$restaurant = $context['restaurant'];
$sections = $context['sections'];
$symbol = (string) ($restaurant['currency_symbol'] ?: '$');
$accepts = restaurant_accepts_reviews($restaurant);
$user = current_user();
$canWrite = $accepts && user_can_write_review($user);
$dishId = 0;
$rating = 0;
$body = '';
$anonymous = false;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'join') {
    verify_csrf();
    if ($user && ($user['role'] ?? '') === 'user') {
        $restaurantId = (int) $restaurant['id'];
        if (customer_belongs_to_restaurant((int) $user['id'], $restaurantId)) {
            flash('success', 'You are already registered with ' . $restaurant['name'] . '.', 'flash.alreadyRestaurant', ['name' => (string) $restaurant['name']]);
        } else {
            attach_restaurant_customer((int) $user['id'], $restaurantId);
            flash('success', 'You are registered with ' . $restaurant['name'] . '.', 'flash.joinedRestaurant', ['name' => (string) $restaurant['name']]);
        }
    }
    redirect(url(menu_path((string) $restaurant['slug'])));
}

$commentErrors = [];
$commentForm = [
    'name' => '',
    'email' => '',
    'phone' => '',
    'message' => '',
];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'comment') {
    verify_csrf();
    $commentForm['name'] = trim(strip_tags(post('name')));
    $commentForm['email'] = normalize_email(post('email'));
    $commentForm['phone'] = trim(strip_tags(post('phone')));
    $commentForm['message'] = trim(strip_tags((string) ($_POST['message'] ?? '')));
    if ($commentForm['name'] === '' || mb_strlen($commentForm['name']) > 120) {
        $commentErrors['name'] = 'Enter your name (120 characters or fewer).';
    }
    if (validate_email($commentForm['email']) !== null) {
        $commentErrors['email'] = 'Enter a valid email address.';
    }
    if (strlen($commentForm['phone']) > 40) {
        $commentErrors['phone'] = 'Keep the phone number to 40 characters or fewer.';
    }
    if ($commentForm['message'] === '' || mb_strlen($commentForm['message']) > 2000) {
        $commentErrors['message'] = 'Enter a comment (2000 characters or fewer).';
    }
    $ip = substr(trim((string) ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 45);
    if (!$commentErrors && $ip !== '') {
        $recent = db()->prepare('SELECT COUNT(*) FROM comments WHERE restaurant_id = ? AND ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
        $recent->execute([(int) $restaurant['id'], $ip]);
        if ((int) $recent->fetchColumn() >= 5) {
            $commentErrors['message'] = 'Please wait before sending another comment.';
        }
    }
    if (!$commentErrors) {
        db()->prepare('INSERT INTO comments (restaurant_id, name, email, phone, message, ip_address) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([
                (int) $restaurant['id'],
                $commentForm['name'],
                $commentForm['email'],
                $commentForm['phone'] !== '' ? $commentForm['phone'] : null,
                $commentForm['message'],
                $ip !== '' ? $ip : null,
            ]);
        flash('success', 'Your comment was sent. The restaurant can reply by email.', 'flash.restaurantCommentSent');
        redirect(url(menu_path((string) $restaurant['slug'])) . '#comments');
    }
}

if ($canWrite && $_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === '') {
    verify_csrf();
    $dishId = (int) post('dish_id');
    $rating = (int) post('rating');
    $body = post('body');
    $anonymous = post_bool('anonymous');
    $dish = find_restaurant_dish((int) $restaurant['id'], $dishId);
    if (!$dish) {
        flash('error', 'That dish is not on this menu.', 'flash.dishMissing');
        redirect(url(menu_path((string) $restaurant['slug'])));
    }
    if ((int) $dish['is_available'] !== 1) {
        flash('error', 'That dish is unavailable.', 'flash.dishUnavailable');
        redirect(url(menu_path((string) $restaurant['slug'])) . '#dish-' . $dishId);
    }
    if ($rating < 1 || $rating > 5) {
        $errors['rating'] = 'Choose a rating from 1 to 5.';
    }
    if (mb_strlen($body) > 1000) {
        $errors['body'] = 'Keep the comment to 1000 characters or fewer.';
    }
    if (!$errors) {
        $comment = plain($body, 1000);
        save_dish_review(
            (int) $restaurant['id'],
            $dishId,
            (int) $user['id'],
            $rating,
            $comment === '' ? null : $comment,
            $anonymous
        );
        flash('success', 'Review published.', 'flash.reviewSaved');
        redirect(url(menu_path((string) $restaurant['slug'])) . '#dish-' . $dishId);
    }
}

$bundle = $accepts ? dish_review_bundle((int) $restaurant['id']) : ['summary' => [], 'reviews' => []];

$sharedDish = null;
$sharedDishId = (int) ($_GET['dish'] ?? 0);
if ($sharedDishId > 0) {
    foreach ($sections as $section) {
        foreach ($section['dishes'] as $candidate) {
            if ((int) $candidate['id'] === $sharedDishId) {
                $sharedDish = $candidate;
                break 2;
            }
        }
    }
}
$shareText = static function (?string $preferred, ?string $fallback): string {
    $preferred = trim((string) $preferred);
    return $preferred !== '' ? $preferred : trim((string) $fallback);
};
$sharePlain = static function (string $text): string {
    $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
    if (mb_strlen($text) > 200) {
        $text = rtrim(mb_substr($text, 0, 199)) . '…';
    }
    return $text;
};
$ogTitle = (string) $restaurant['name'];
$ogDescription = $sharePlain($shareText($restaurant['tagline_es'] ?? null, $restaurant['tagline'] ?? null));
if ($ogDescription === '') {
    $ogDescription = $sharePlain($shareText($restaurant['description_es'] ?? null, $restaurant['description'] ?? null));
}
$ogUrl = absolute_url(menu_path((string) $restaurant['slug']));
$ogImage = !empty($restaurant['logo_path']) ? absolute_url('/uploads/' . ltrim((string) $restaurant['logo_path'], '/')) : '';
if ($sharedDish) {
    $dishName = $shareText($sharedDish['name_es'] ?? null, $sharedDish['name'] ?? null);
    $ogTitle = $dishName . ' — ' . (string) $restaurant['name'];
    $dishDescription = $sharePlain($shareText($sharedDish['description_es'] ?? null, $sharedDish['description'] ?? null));
    $ogDescription = $dishDescription !== '' ? $dishDescription : $ogDescription;
    $ogUrl = absolute_url(menu_path((string) $restaurant['slug']) . '/dish/' . (int) $sharedDish['id']);
    if (!empty($sharedDish['image_path'])) {
        $ogImage = absolute_url('/uploads/' . ltrim((string) $sharedDish['image_path'], '/'));
    }
}

render_header((string) $restaurant['name'], [
    'variant' => 'menu',
    'restaurant' => $restaurant,
    'sections' => $sections,
    'categories' => true,
    'preview' => $context['preview'],
    'og' => [
        'title' => $ogTitle,
        'description' => $ogDescription,
        'url' => $ogUrl,
        'image' => $ogImage,
    ],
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
      <?php
      $available = (int) $dish['is_available'] === 1;
      $id = (int) $dish['id'];
      $summary = $bundle['summary'][$id] ?? null;
      $dishReviews = $bundle['reviews'][$id] ?? [];
      $open = $dishId === $id;
      ?>
      <article class="dish<?= $available ? '' : ' is-off' ?>" id="dish-<?= $id ?>">
        <div class="dish-media">
          <?php if (!empty($dish['image_path'])): ?>
            <img src="<?= h(upload_url((string) $dish['image_path'])) ?>" alt="">
          <?php else: ?>
            <span class="dish-fallback" aria-hidden="true"<?= bilingual_attrs(initial((string) $dish['name']), initial((string) (($dish['name_es'] ?? '') !== '' ? $dish['name_es'] : $dish['name']))) ?>><?= h(initial((string) $dish['name'])) ?></span>
          <?php endif; ?>
        </div>
        <div>
          <div class="dish-top">
            <div class="dish-name">
              <h3<?= bilingual_attrs((string) $dish['name'], isset($dish['name_es']) ? (string) $dish['name_es'] : null) ?>><?= h(bilingual_text((string) $dish['name'], isset($dish['name_es']) ? (string) $dish['name_es'] : null)) ?></h3>
              <?php if ($summary && $summary['average'] !== null): ?>
                <p class="dish-rating"<?= i18n_aria('reviews.average', ['n' => (string) $summary['average']]) ?> aria-label="<?= h((string) $summary['average']) ?> out of 5"><span aria-hidden="true">★ <?= h((string) $summary['average']) ?></span></p>
              <?php endif; ?>
            </div>
            <span class="leader" aria-hidden="true"></span>
            <p class="price"><?= h(money($symbol, $dish['price'])) ?></p>
          </div>
          <?php if (!empty($dish['description']) || !empty($dish['description_es'])): ?>
            <p class="dish-desc"<?= bilingual_attrs(isset($dish['description']) ? (string) $dish['description'] : null, isset($dish['description_es']) ? (string) $dish['description_es'] : null, true) ?> data-lang-breaks><?= nl2br(h(bilingual_text(isset($dish['description']) ? (string) $dish['description'] : null, isset($dish['description_es']) ? (string) $dish['description_es'] : null))) ?></p>
          <?php endif; ?>
          <?php if (!$available): ?>
            <p class="badge badge-off" data-i18n="menu.unavailable">Unavailable</p>
          <?php endif; ?>
          <?php render_dish_share($restaurant, $dish); ?>
          <?php if ($accepts && ($dishReviews || ($available && ($canWrite || !$user)))): ?>
            <details class="dish-review-panel"<?= $open ? ' open' : '' ?>>
              <summary class="btn btn-small btn-secondary" data-i18n="reviews.title">Reviews</summary>
              <?php if ($dishReviews): ?>
                <div class="dish-reviews">
                  <?php foreach ($dishReviews as $review): ?>
                    <?php
                    $stars = (int) $review['rating'];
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
                      </div>
                      <?php if (!empty($review['body'])): ?>
                        <p><?= nl2br(h((string) $review['body'])) ?></p>
                      <?php endif; ?>
                    </article>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if ($canWrite && $available): ?>
                <form method="post" class="stack dish-review-form" action="<?= h(url(menu_path((string) $restaurant['slug'])) . '#dish-' . $id) ?>">
                  <?= csrf_field() ?>
                  <input type="hidden" name="dish_id" value="<?= $id ?>">
                  <fieldset class="star-field">
                    <legend data-i18n="reviews.write">Write a review</legend>
                    <div class="star-pick">
                      <?php for ($star = 5; $star >= 1; $star--): ?>
                        <input id="star-<?= $id ?>-<?= $star ?>" name="rating" type="radio" value="<?= $star ?>"<?= checked($open && $rating === $star) ?><?= $star === 5 ? ' required' : '' ?><?= i18n_aria('reviews.stars', ['n' => (string) $star]) ?> aria-label="<?= $star ?> out of 5">
                        <label for="star-<?= $id ?>-<?= $star ?>"><span aria-hidden="true">★</span></label>
                      <?php endfor; ?>
                    </div>
                    <?php if ($open): ?><?= field_error($errors, 'rating') ?><?php endif; ?>
                  </fieldset>
                  <div>
                    <label class="sr-only" for="body-<?= $id ?>" data-i18n="reviews.comment">Comment</label>
                    <textarea id="body-<?= $id ?>" name="body" maxlength="1000" rows="2" data-i18n-placeholder="reviews.comment" placeholder="Comment"<?= $open ? invalid_attr($errors, 'body') : '' ?>><?= $open ? h($body) : '' ?></textarea>
                    <?php if ($open): ?><?= field_error($errors, 'body') ?><?php endif; ?>
                  </div>
                  <label class="checkline" for="anonymous-<?= $id ?>">
                    <input id="anonymous-<?= $id ?>" name="anonymous" type="checkbox" value="1"<?= checked($open && $anonymous) ?>>
                    <span data-i18n="reviews.anonymousHelp">Publish without your name</span>
                  </label>
                  <button class="btn btn-small btn-primary" type="submit" data-i18n="reviews.save">Publish review</button>
                </form>
              <?php elseif (!$user && $available): ?>
                <p class="dish-review-form"><a href="<?= h(url('/login.php?next=' . rawurlencode(url(menu_path((string) $restaurant['slug'])) . '#dish-' . $id))) ?>" data-i18n="menu.dishLogin">Log in to review this dish</a></p>
              <?php endif; ?>
            </details>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>

<section class="menu-comments card" id="comments">
  <h2 data-i18n="contact.form">Send a comment</h2>
  <p data-i18n="menu.commentLead">Send a comment to this restaurant. Name and email are required.</p>
  <form method="post" class="stack" action="<?= h(url(menu_path((string) $restaurant['slug'])) . '#comments') ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="comment">
    <div>
      <label for="comment-name" data-i18n="auth.name">Name</label>
      <input id="comment-name" name="name" required maxlength="120" value="<?= h($commentForm['name']) ?>"<?= invalid_attr($commentErrors, 'name') ?>>
      <?= field_error($commentErrors, 'name') ?>
    </div>
    <div>
      <label for="comment-email" data-i18n="auth.email">Email</label>
      <input id="comment-email" name="email" type="email" required maxlength="190" value="<?= h($commentForm['email']) ?>"<?= invalid_attr($commentErrors, 'email') ?>>
      <?= field_error($commentErrors, 'email') ?>
    </div>
    <div>
      <label for="comment-phone" data-i18n="contact.phone">Phone (optional)</label>
      <input id="comment-phone" name="phone" maxlength="40" value="<?= h($commentForm['phone']) ?>"<?= invalid_attr($commentErrors, 'phone') ?>>
      <?= field_error($commentErrors, 'phone') ?>
    </div>
    <div>
      <label for="comment-message" data-i18n="reviews.comment">Comment</label>
      <textarea id="comment-message" name="message" required maxlength="2000" rows="5"<?= invalid_attr($commentErrors, 'message') ?>><?= h($commentForm['message']) ?></textarea>
      <?= field_error($commentErrors, 'message') ?>
    </div>
    <button class="btn btn-comment" type="submit"><?= sidebar_icon('comments') ?><span data-i18n="contact.send">Send a comment</span></button>
  </form>
</section>
<?php
$updated = strtotime((string) $restaurant['updated_at']);
if ($updated !== false):
?>
  <p class="menu-updated"<?= i18n('menu.updated', ['date' => date('Y-m-d', $updated)]) ?>>Updated <?= h(date('M j, Y', $updated)) ?></p>
<?php endif; ?>
<?php render_footer(); ?>

<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
$counts = restaurant_counts((int) $restaurant['id']);
$acceptsReviews = restaurant_accepts_reviews($restaurant);
$reviewSummary = $acceptsReviews ? review_summary((int) $restaurant['id']) : ['total' => 0, 'average' => null];
$dishReviewSummary = $acceptsReviews ? owner_dish_review_summary((int) $restaurant['id'], null) : ['total' => 0, 'average' => null];
$menu = url(menu_path((string) $restaurant['slug']));

render_header('Dashboard', ['active' => 'dashboard', 'i18n' => 'nav.dashboard']);
?>
<div class="page-head">
  <h1><?= h((string) $restaurant['name']) ?></h1>
  <p data-i18n="dash.lead">Manage this restaurant only. Other restaurants stay in their own accounts.</p>
</div>

<?php if (!(int) $restaurant['is_active']): ?>
  <div class="alert alert-error" role="alert" data-i18n="dash.suspended">A system admin has suspended this restaurant, so guests cannot open the menu.</div>
<?php elseif (!(int) $restaurant['is_published']): ?>
  <div class="alert alert-info" role="status" data-i18n="dash.unpublished">The menu is unpublished. Guests cannot see it until you turn publishing back on in Branding.</div>
<?php elseif (!restaurant_plan_is_current($restaurant)): ?>
  <div class="alert alert-error" role="alert" data-i18n="dash.planDates">This restaurant's plan is outside its dates, so guests cannot open the menu.</div>
<?php endif; ?>

<?php
$planStatus = restaurant_plan_status($restaurant);
$plan = restaurant_plan(isset($restaurant['plan']) ? (string) $restaurant['plan'] : null);
?>
<section class="card plan-summary">
  <div class="card-head">
    <h2 data-i18n="dash.planTitle">Plan</h2>
    <?php if ($planStatus === 'current'): ?>
      <span class="badge badge-ok" data-i18n="dash.planCurrent">Current</span>
    <?php elseif ($planStatus === 'upcoming'): ?>
      <span class="badge badge-off" data-i18n="dash.planUpcoming">Has not begun</span>
    <?php else: ?>
      <span class="badge badge-off" data-i18n="dash.planFinished">Finished</span>
    <?php endif; ?>
  </div>
  <dl class="plan-facts">
    <div>
      <dt data-i18n="dash.planName">Name</dt>
      <dd data-i18n="plan.<?= h($plan) ?>"><?= h(ucfirst($plan)) ?></dd>
    </div>
    <div>
      <dt data-i18n="restaurant.planStarts">Plan begins</dt>
      <dd><?= h(restaurant_plan_day($restaurant, 'plan_starts_on')) ?></dd>
    </div>
    <div>
      <dt data-i18n="restaurant.planEnds">Plan finishes</dt>
      <dd><?= h(restaurant_plan_day($restaurant, 'plan_ends_on')) ?></dd>
    </div>
  </dl>
  <p class="help" data-i18n="dash.planReadOnly">A system admin sets the plan and these dates.</p>
</section>

<?php $customers = restaurant_customers((int) $restaurant['id']); ?>
<section class="card">
  <div class="card-head">
    <h2 data-i18n="dash.customers">Customers</h2>
    <span class="badge"><?= count($customers) ?></span>
  </div>
  <?php if (!$customers): ?>
    <p class="help" data-i18n="dash.noCustomers">No customer has registered from this menu yet.</p>
  <?php else: ?>
    <ul class="account-restaurants">
      <?php foreach ($customers as $customer): ?>
        <li><?= h((string) $customer['name']) ?> · <?= h((string) $customer['email']) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<div class="grid-stats">
  <a class="stat" href="<?= h(url('/admin/categories.php')) ?>">
    <span class="stat-value"><?= (int) $counts['categories'] ?></span>
    <span class="stat-label" data-i18n="nav.categories">Categories</span>
  </a>
  <a class="stat" href="<?= h(url('/admin/dishes.php')) ?>">
    <span class="stat-value"><?= (int) $counts['dishes'] ?></span>
    <span class="stat-label" data-i18n="nav.dishes">Dishes</span>
  </a>
  <a class="stat" href="<?= h(url('/admin/dishes.php')) ?>">
    <span class="stat-value"><?= (int) $counts['available'] ?></span>
    <span class="stat-label" data-i18n="dash.available">Available now</span>
  </a>
  <?php if ($acceptsReviews): ?>
    <a class="stat" href="<?= h(url('/admin/reviews.php')) ?>">
      <span class="stat-value"><?= (int) $reviewSummary['total'] ?></span>
      <span class="stat-label" data-i18n="nav.reviews">Reviews</span>
    </a>
    <a class="stat" href="<?= h(url('/admin/dish-reviews.php')) ?>">
      <span class="stat-value"><?= (int) $dishReviewSummary['total'] ?></span>
      <span class="stat-label" data-i18n="nav.dishReviews">Dish reviews</span>
    </a>
  <?php endif; ?>
</div>

<div class="btn-row">
  <a class="btn btn-primary" href="<?= h(url('/admin/dishes.php')) ?>" data-i18n="dash.editDishes">Edit dishes</a>
  <a class="btn btn-secondary" href="<?= h(url('/admin/branding.php')) ?>" data-i18n="nav.branding">Branding</a>
  <a class="btn btn-secondary" href="<?= h(url('/admin/qr.php')) ?>" data-i18n="nav.qr">QR code</a>
  <a class="btn btn-secondary" href="<?= h($menu) ?>" target="_blank" rel="noopener" data-i18n="nav.viewMenu">View menu</a>
</div>
<?php render_footer(); ?>

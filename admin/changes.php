<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[, $restaurant] = require_restaurant_admin();

render_header('Change log', ['active' => 'changes', 'i18n' => 'nav.changes']);
?>
<div class="page-head">
  <h1 data-i18n="nav.changes">Change log</h1>
  <p data-i18n="audit.lead">Changes to this restaurant, its branding, categories, and dishes.</p>
</div>
<?php render_change_log((int) $restaurant['id']); ?>
<?php render_footer(); ?>

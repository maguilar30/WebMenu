<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
$menuUrl = absolute_url(menu_path((string) $restaurant['slug']));
$filename = (string) $restaurant['slug'] . '-qr.png';

render_header('QR code', [
    'active' => 'qr',
    'scripts' => ['assets/js/qrcode.min.js'],
]);
?>
<div class="page-head">
  <h1>QR code</h1>
  <p>Print this for the table. Scanning it opens <?= h((string) $restaurant['name']) ?> only.</p>
</div>

<?php if (!(int) $restaurant['is_active'] || !(int) $restaurant['is_published']): ?>
  <div class="alert alert-info" role="status">Guests cannot open this link until the restaurant is active and the menu is published. You can still print the code.</div>
<?php endif; ?>

<div class="card qr-panel">
  <div class="qr-frame" data-qr="<?= h($menuUrl) ?>"></div>
  <div class="wide" style="width:min(100%, 36rem)">
    <label for="menu-url">Menu link</label>
    <input id="menu-url" readonly value="<?= h($menuUrl) ?>">
  </div>
  <div class="btn-row no-print">
    <button class="btn btn-secondary" type="button" data-copy="#menu-url">Copy link</button>
    <button class="btn btn-secondary" type="button" data-download-qr data-filename="<?= h($filename) ?>">Download PNG</button>
    <button class="btn btn-primary" type="button" data-print>Print</button>
    <a class="btn btn-secondary" href="<?= h($menuUrl) ?>" target="_blank" rel="noopener">Open menu</a>
  </div>
</div>
<?php render_footer(); ?>

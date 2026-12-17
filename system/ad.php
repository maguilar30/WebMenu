<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$ad = $id > 0 ? find_advertisement($id) : null;
if ($id > 0 && !$ad) {
    flash('error', 'That advertisement was not found.');
    redirect(url('/system/ads.php'));
}

$errors = [];
$form = [
    'title' => (string) ($ad['title'] ?? ''),
    'description' => (string) ($ad['description'] ?? ''),
    'price' => $ad && $ad['price'] !== null ? number_format((float) $ad['price'], 2, '.', '') : '',
    'is_active' => $ad ? (int) $ad['is_active'] === 1 : true,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $form['title'] = trim(strip_tags(post('title')));
    $form['description'] = trim((string) ($_POST['description'] ?? ''));
    $form['price'] = post('price');
    $form['is_active'] = post_bool('is_active');
    $price = null;

    if ($form['title'] === '' || strlen($form['title']) > 160) {
        $errors['title'] = 'Enter a title (160 characters or fewer).';
    }
    if (strlen($form['description']) > 4000) {
        $errors['description'] = 'Keep the description to 4000 characters or fewer.';
    }
    if ($form['price'] !== '') {
        $price = parse_price($form['price']);
        if ($price === null) {
            $errors['price'] = 'Enter a price like 12.50, or leave it blank.';
        }
    }
    $hasFile = isset($_FILES['image']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if (!$ad && !$hasFile) {
        $errors['image'] = 'Add an image.';
    }

    $uploaded = null;
    if (!$errors && $hasFile) {
        try {
            $uploaded = optional_upload('image', 'ads');
        } catch (RuntimeException $e) {
            $errors['image'] = $e->getMessage();
        }
    }

    if (!$errors) {
        $description = $form['description'] !== '' ? $form['description'] : null;
        $active = $form['is_active'] ? 1 : 0;
        $imagePath = $ad['image_path'] ?? null;
        if ($uploaded !== null) {
            if (is_string($imagePath) && $imagePath !== '') {
                delete_upload($imagePath);
            }
            $imagePath = $uploaded;
        }
        if ($ad) {
            $stmt = db()->prepare(
                'UPDATE advertisements SET title = ?, description = ?, price = ?, image_path = ?, is_active = ? WHERE id = ?'
            );
            $stmt->execute([$form['title'], $description, $price, $imagePath, $active, (int) $ad['id']]);
            flash('success', 'Advertisement saved.');
        } else {
            $stmt = db()->prepare(
                'INSERT INTO advertisements (title, description, price, image_path, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$form['title'], $description, $price, $imagePath, $active, next_ad_sort()]);
            flash('success', 'Advertisement added.');
        }
        redirect(url('/system/ads.php'));
    }
}

render_header($ad ? 'Edit advertisement' : 'Add advertisement', ['active' => 'ads', 'i18n' => $ad ? 'ad.edit' : 'ad.add']);
?>
<div class="page-head">
  <h1 data-i18n="<?= $ad ? 'ad.edit' : 'ad.add' ?>"><?= $ad ? 'Edit advertisement' : 'Add advertisement' ?></h1>
  <p data-i18n="ad.lead">Shown in the homepage carousel when “Show in the carousel” is on. Leave the price blank to hide it.</p>
</div>
<form method="post" enctype="multipart/form-data" class="card stack">
  <?= csrf_field() ?>
  <?php if ($ad): ?>
    <input type="hidden" name="id" value="<?= (int) $ad['id'] ?>">
  <?php endif; ?>
  <div class="form-grid">
    <div>
      <label for="title" data-i18n="ad.title">Title</label>
      <input id="title" name="title" required maxlength="160" value="<?= h($form['title']) ?>"<?= invalid_attr($errors, 'title') ?>>
      <?= field_error($errors, 'title') ?>
    </div>
    <div>
      <label for="price" data-i18n="ad.price">Price</label>
      <input id="price" name="price" inputmode="decimal" value="<?= h($form['price']) ?>" data-i18n-placeholder="ad.optional" placeholder="Optional"<?= invalid_attr($errors, 'price') ?>>
      <?= field_error($errors, 'price') ?>
    </div>
    <div class="wide">
      <label for="description" data-i18n="ad.description">Description</label>
      <textarea id="description" name="description" maxlength="4000"<?= invalid_attr($errors, 'description') ?>><?= h($form['description']) ?></textarea>
      <?= field_error($errors, 'description') ?>
    </div>
    <div class="wide">
      <label for="image" data-i18n="ad.image">Image</label>
      <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-preview="#image-preview"<?= $ad ? '' : ' required' ?>>
      <p class="help" data-i18n="ad.imageHelp">JPG, PNG, WEBP, or GIF up to 5 MB. A wide photo fills the carousel card.</p>
      <?= field_error($errors, 'image') ?>
      <?php if ($ad): ?>
        <img id="image-preview" class="media-preview" src="<?= h(upload_url((string) $ad['image_path'])) ?>" alt="">
      <?php else: ?>
        <img id="image-preview" class="media-preview" alt="" hidden>
      <?php endif; ?>
    </div>
    <div class="checkline wide">
      <input id="is_active" name="is_active" type="checkbox" value="1"<?= checked((bool) $form['is_active']) ?>>
      <label for="is_active" data-i18n="ad.show">Show in the carousel</label>
    </div>
  </div>
  <div class="btn-row">
    <button class="btn btn-primary" type="submit" data-i18n="<?= $ad ? 'ad.save' : 'ad.add' ?>"><?= $ad ? 'Save advertisement' : 'Add advertisement' ?></button>
    <a class="btn btn-secondary" href="<?= h(url('/system/ads.php')) ?>" data-i18n="nav.cancel">Cancel</a>
  </div>
</form>
<?php render_footer(); ?>

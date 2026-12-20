<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

[$user, $restaurant] = require_restaurant_admin();
$restaurantId = (int) $restaurant['id'];
$errors = [];

$fields = static function (array $source) : array {
    return [
        'name' => (string) ($source['name'] ?? ''),
        'slug' => (string) ($source['slug'] ?? ''),
        'tagline' => (string) ($source['tagline'] ?? ''),
        'tagline_es' => (string) ($source['tagline_es'] ?? ''),
        'description' => (string) ($source['description'] ?? ''),
        'description_es' => (string) ($source['description_es'] ?? ''),
        'phone' => (string) ($source['phone'] ?? ''),
        'public_email' => (string) ($source['public_email'] ?? ''),
        'address' => (string) ($source['address'] ?? ''),
        'website' => (string) ($source['website'] ?? ''),
        'facebook' => (string) ($source['social_facebook'] ?? ''),
        'instagram' => (string) ($source['social_instagram'] ?? ''),
        'tiktok' => (string) ($source['social_tiktok'] ?? ''),
        'waze' => (string) ($source['social_waze'] ?? ''),
        'whatsapp' => (string) ($source['social_whatsapp'] ?? ''),
        'ubereats' => (string) ($source['social_ubereats'] ?? ''),
        'currency_symbol' => (string) ($source['currency_symbol'] ?? '$'),
        'primary_color' => (string) ($source['primary_color'] ?? '#9a3412'),
        'show_unavailable' => (int) ($source['show_unavailable'] ?? 1) === 1,
        'is_published' => (int) ($source['is_published'] ?? 1) === 1,
    ];
};
$form = $fields($restaurant);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $form = [
        'name' => trim(strip_tags(post('name'))),
        'slug' => strtolower(trim(post('slug'))),
        'tagline' => trim(strip_tags(post('tagline'))),
        'tagline_es' => trim(strip_tags(post('tagline_es'))),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'description_es' => trim((string) ($_POST['description_es'] ?? '')),
        'phone' => trim(strip_tags(post('phone'))),
        'public_email' => normalize_email(post('public_email')),
        'address' => trim(strip_tags(post('address'))),
        'website' => trim(post('website')),
        'facebook' => trim(post('facebook')),
        'instagram' => trim(post('instagram')),
        'tiktok' => trim(post('tiktok')),
        'waze' => trim(post('waze')),
        'whatsapp' => trim(post('whatsapp')),
        'ubereats' => trim(post('ubereats')),
        'currency_symbol' => trim(strip_tags(post('currency_symbol'))),
        'primary_color' => strtolower(trim(post('primary_color'))),
        'show_unavailable' => post_bool('show_unavailable'),
        'is_published' => post_bool('is_published'),
    ];
    if ($form['slug'] === '') {
        $form['slug'] = slugify($form['name']);
    }
    if ($form['name'] === '' || strlen($form['name']) > 160) {
        $errors['name'] = 'Enter the restaurant name (160 characters or fewer).';
    }
    if (!valid_slug($form['slug'])) {
        $errors['slug'] = 'Use lowercase letters, numbers, and hyphens only.';
    } elseif (slug_taken($form['slug'], $restaurantId)) {
        $errors['slug'] = 'That public link is already used by another restaurant.';
    }
    if (strlen($form['tagline']) > 200) {
        $errors['tagline'] = 'Keep the tagline to 200 characters or fewer.';
    }
    if (strlen($form['tagline_es']) > 200) {
        $errors['tagline_es'] = 'Keep the Spanish tagline to 200 characters or fewer.';
    }
    if (strlen($form['description']) > 4000) {
        $errors['description'] = 'Keep the description to 4000 characters or fewer.';
    }
    if (strlen($form['description_es']) > 4000) {
        $errors['description_es'] = 'Keep the Spanish description to 4000 characters or fewer.';
    }
    if (strlen($form['phone']) > 40) {
        $errors['phone'] = 'Keep the phone number to 40 characters or fewer.';
    }
    if ($form['public_email'] !== '' && validate_email($form['public_email']) !== null) {
        $errors['public_email'] = 'Enter a valid public email, or leave it blank.';
    }
    if (strlen($form['address']) > 255) {
        $errors['address'] = 'Keep the address to 255 characters or fewer.';
    }
    if ($form['website'] !== '' && safe_website($form['website']) === null) {
        $errors['website'] = 'Enter a full http:// or https:// address, or leave it blank.';
    }
    foreach (array_keys(social_networks()) as $network) {
        if ($form[$network] !== '' && safe_social_link($network, $form[$network]) === null) {
            $errors[$network] = social_link_error($network);
        }
    }
    if ($form['currency_symbol'] === '' || strlen($form['currency_symbol']) > 8) {
        $errors['currency_symbol'] = 'Enter a symbol such as $ or €.';
    }
    if (!valid_hex_color($form['primary_color'])) {
        $errors['primary_color'] = 'Choose a color.';
    }

    $uploaded = null;
    if (!$errors) {
        try {
            $uploaded = optional_upload('logo', (string) $restaurantId);
        } catch (RuntimeException $e) {
            $errors['logo'] = $e->getMessage();
        }
    }

    if (!$errors) {
        $logo = $restaurant['logo_path'] ?? null;
        $slugChanged = $form['slug'] !== (string) $restaurant['slug'];
        if ($uploaded !== null) {
            delete_upload(is_string($logo) ? $logo : null);
            $logo = $uploaded;
        } elseif (post_bool('remove_logo')) {
            delete_upload(is_string($logo) ? $logo : null);
            $logo = null;
        }
        $stmt = db()->prepare(
            'UPDATE restaurants
             SET name = ?, slug = ?, tagline = ?, tagline_es = ?, description = ?, description_es = ?, phone = ?, public_email = ?, address = ?, website = ?,
                 social_facebook = ?, social_instagram = ?, social_tiktok = ?, social_waze = ?, social_whatsapp = ?, social_ubereats = ?,
                 currency_symbol = ?, primary_color = ?, show_unavailable = ?, is_published = ?, logo_path = ?, updated_by = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $form['name'],
            $form['slug'],
            $form['tagline'] !== '' ? $form['tagline'] : null,
            $form['tagline_es'] !== '' ? $form['tagline_es'] : null,
            $form['description'] !== '' ? $form['description'] : null,
            $form['description_es'] !== '' ? $form['description_es'] : null,
            $form['phone'] !== '' ? $form['phone'] : null,
            $form['public_email'] !== '' ? $form['public_email'] : null,
            $form['address'] !== '' ? $form['address'] : null,
            $form['website'] !== '' ? $form['website'] : null,
            $form['facebook'] !== '' ? safe_social_link('facebook', $form['facebook']) : null,
            $form['instagram'] !== '' ? safe_social_link('instagram', $form['instagram']) : null,
            $form['tiktok'] !== '' ? safe_social_link('tiktok', $form['tiktok']) : null,
            $form['waze'] !== '' ? safe_social_link('waze', $form['waze']) : null,
            $form['whatsapp'] !== '' ? safe_social_link('whatsapp', $form['whatsapp']) : null,
            $form['ubereats'] !== '' ? safe_social_link('ubereats', $form['ubereats']) : null,
            $form['currency_symbol'],
            $form['primary_color'],
            $form['show_unavailable'] ? 1 : 0,
            $form['is_published'] ? 1 : 0,
            $logo,
            actor_id(),
            $restaurantId,
        ]);
        record_config_change($restaurantId, 'branding', 'updated', $form['name']);
        current_user(true);
        flash('success', $slugChanged
            ? 'Branding saved. The public link changed, so print a new QR code.'
            : 'Branding saved.');
        redirect(url('/admin/branding.php'));
    }
}

render_header('Branding', ['active' => 'branding', 'i18n' => 'nav.branding']);
?>
<div class="page-head">
  <h1 data-i18n="nav.branding">Branding</h1>
  <p data-i18n="brand.lead">Guests see the tagline and description for the language they choose. The name, link, and QR code stay the same.</p>
  <?= editor_note($restaurant) ?>
</div>

<form method="post" enctype="multipart/form-data" class="card stack">
  <?= csrf_field() ?>
  <div class="form-grid">
    <div>
      <label for="name" data-i18n="brand.name">Restaurant name</label>
      <input id="name" name="name" required maxlength="160" value="<?= h($form['name']) ?>"<?= invalid_attr($errors, 'name') ?>>
      <?= field_error($errors, 'name') ?>
    </div>
    <div>
      <label for="slug" data-i18n="brand.link">Public link</label>
      <input id="slug" name="slug" required maxlength="80" value="<?= h($form['slug']) ?>"<?= invalid_attr($errors, 'slug') ?>>
      <p class="help"><?= h(absolute_url(menu_path($form['slug'] !== '' ? $form['slug'] : 'your-restaurant'))) ?></p>
      <?= field_error($errors, 'slug') ?>
    </div>
    <?php $openEs = !isset($errors['tagline']) && !isset($errors['description']) && (isset($errors['tagline_es']) || isset($errors['description_es'])); ?>
    <div class="wide lang-tabs" data-lang-tabs>
      <div class="lang-tablist" role="tablist" data-i18n-aria="brand.langTabs" aria-label="Branding language">
        <button type="button" class="lang-tab<?= $openEs ? '' : ' is-active' ?>" role="tab" id="brand-tab-en" aria-selected="<?= $openEs ? 'false' : 'true' ?>" aria-controls="brand-panel-en"<?= $openEs ? ' tabindex="-1"' : '' ?> data-i18n="categories.tabEn">English</button>
        <button type="button" class="lang-tab<?= $openEs ? ' is-active' : '' ?>" role="tab" id="brand-tab-es" aria-selected="<?= $openEs ? 'true' : 'false' ?>" aria-controls="brand-panel-es"<?= $openEs ? '' : ' tabindex="-1"' ?> data-i18n="categories.tabEs">Spanish</button>
      </div>
      <div class="lang-panel" role="tabpanel" id="brand-panel-en" aria-labelledby="brand-tab-en"<?= $openEs ? ' hidden' : '' ?>>
        <div>
          <label for="tagline" data-i18n="brand.tagline">Tagline</label>
          <input id="tagline" name="tagline" maxlength="200" value="<?= h($form['tagline']) ?>"<?= invalid_attr($errors, 'tagline') ?>>
          <?= field_error($errors, 'tagline') ?>
        </div>
        <div>
          <label for="description" data-i18n="brand.description">Description</label>
          <textarea id="description" name="description" maxlength="4000"<?= invalid_attr($errors, 'description') ?>><?= h($form['description']) ?></textarea>
          <?= field_error($errors, 'description') ?>
        </div>
      </div>
      <div class="lang-panel" role="tabpanel" id="brand-panel-es" aria-labelledby="brand-tab-es"<?= $openEs ? '' : ' hidden' ?>>
        <div>
          <label for="tagline_es" data-i18n="brand.tagline">Tagline</label>
          <input id="tagline_es" name="tagline_es" maxlength="200" value="<?= h($form['tagline_es']) ?>"<?= invalid_attr($errors, 'tagline_es') ?>>
          <?= field_error($errors, 'tagline_es') ?>
        </div>
        <div>
          <label for="description_es" data-i18n="brand.description">Description</label>
          <textarea id="description_es" name="description_es" maxlength="4000"<?= invalid_attr($errors, 'description_es') ?>><?= h($form['description_es']) ?></textarea>
          <p class="help" data-i18n="categories.blankEs">Leave Spanish blank to show the English text.</p>
          <?= field_error($errors, 'description_es') ?>
        </div>
      </div>
    </div>
    <div>
      <label for="phone" data-i18n="brand.phone">Phone</label>
      <input id="phone" name="phone" maxlength="40" value="<?= h($form['phone']) ?>"<?= invalid_attr($errors, 'phone') ?>>
      <?= field_error($errors, 'phone') ?>
    </div>
    <div>
      <label for="public_email" data-i18n="brand.email">Public email</label>
      <input id="public_email" name="public_email" type="email" maxlength="190" value="<?= h($form['public_email']) ?>"<?= invalid_attr($errors, 'public_email') ?>>
      <?= field_error($errors, 'public_email') ?>
    </div>
    <div class="wide">
      <label for="address" data-i18n="brand.address">Address</label>
      <input id="address" name="address" maxlength="255" value="<?= h($form['address']) ?>"<?= invalid_attr($errors, 'address') ?>>
      <?= field_error($errors, 'address') ?>
    </div>
    <div>
      <label for="website" data-i18n="brand.website">Website</label>
      <input id="website" name="website" type="url" maxlength="255" placeholder="https://" value="<?= h($form['website']) ?>"<?= invalid_attr($errors, 'website') ?>>
      <?= field_error($errors, 'website') ?>
    </div>
    <div class="wide">
      <h2 data-i18n="brand.social">Social networks</h2>
      <p class="help" data-i18n="brand.socialHelp">These icons appear on the menu. Leave one blank to hide it.</p>
    </div>
    <?php foreach (social_networks() as $network => $meta): ?>
      <div>
        <label for="<?= h($network) ?>" data-i18n="brand.<?= h($network) ?>"><?= h($meta['label']) ?></label>
        <input id="<?= h($network) ?>" name="<?= h($network) ?>" type="url" maxlength="255" placeholder="https://" value="<?= h($form[$network]) ?>"<?= invalid_attr($errors, $network) ?>>
        <?= field_error($errors, $network) ?>
      </div>
    <?php endforeach; ?>
    <div>
      <label for="currency_symbol" data-i18n="brand.currency">Currency symbol</label>
      <input id="currency_symbol" name="currency_symbol" maxlength="8" value="<?= h($form['currency_symbol']) ?>"<?= invalid_attr($errors, 'currency_symbol') ?>>
      <?= field_error($errors, 'currency_symbol') ?>
    </div>
    <div>
      <label for="primary_color" data-i18n="brand.color">Brand color</label>
      <input id="primary_color" name="primary_color" type="color" value="<?= h(valid_hex_color($form['primary_color']) ? $form['primary_color'] : '#9a3412') ?>">
      <?= field_error($errors, 'primary_color') ?>
    </div>
    <div class="checkline">
      <input id="show_unavailable" name="show_unavailable" type="checkbox" value="1"<?= checked($form['show_unavailable']) ?>>
      <label for="show_unavailable" data-i18n="brand.showOff">Show unavailable dishes, marked as unavailable</label>
    </div>
    <div class="checkline">
      <input id="is_published" name="is_published" type="checkbox" value="1"<?= checked($form['is_published']) ?>>
      <label for="is_published" data-i18n="brand.publish">Publish this menu for guests</label>
    </div>
    <div class="wide">
      <label for="logo" data-i18n="brand.logo">Logo</label>
      <input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-preview="#logo-preview">
      <p class="help" data-i18n="brand.logoHelp">Square images look best. JPG, PNG, WEBP, or GIF up to 5 MB.</p>
      <?= field_error($errors, 'logo') ?>
      <?php if (!empty($restaurant['logo_path']) && $restaurant['logo_path'] === ($form ? ($restaurant['logo_path']) : null)): ?>
        <div class="logo-row">
          <img id="logo-preview" class="media-preview" src="<?= h(upload_url((string) $restaurant['logo_path'])) ?>" alt="">
          <label class="checkline" for="remove_logo"><input id="remove_logo" name="remove_logo" type="checkbox" value="1"> <span data-i18n="brand.removeLogo">Remove logo</span></label>
        </div>
      <?php else: ?>
        <img id="logo-preview" class="media-preview" alt="" hidden>
      <?php endif; ?>
    </div>
  </div>
  <button class="btn btn-primary" type="submit" data-i18n="brand.save">Save branding</button>
</form>
<?php render_footer(); ?>

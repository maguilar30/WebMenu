<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$errors = [];
$form = [
    'name' => '',
    'email' => '',
    'phone' => '',
    'message' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $form['name'] = trim(strip_tags(post('name')));
    $form['email'] = normalize_email(post('email'));
    $form['phone'] = trim(strip_tags(post('phone')));
    $form['message'] = trim(strip_tags((string) ($_POST['message'] ?? '')));
    if ($form['name'] === '' || mb_strlen($form['name']) > 120) {
        $errors['name'] = 'Enter your name (120 characters or fewer).';
    }
    if (validate_email($form['email']) !== null) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (strlen($form['phone']) > 40) {
        $errors['phone'] = 'Keep the phone number to 40 characters or fewer.';
    }
    if ($form['message'] === '' || mb_strlen($form['message']) > 2000) {
        $errors['message'] = 'Enter a comment (2000 characters or fewer).';
    }
    $ip = substr(trim((string) ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 45);
    if (!$errors && $ip !== '') {
        $recent = db()->prepare('SELECT COUNT(*) FROM comments WHERE restaurant_id IS NULL AND ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)');
        $recent->execute([$ip]);
        if ((int) $recent->fetchColumn() >= 5) {
            $errors['message'] = 'Please wait before sending another comment.';
        }
    }
    if (!$errors) {
        db()->prepare('INSERT INTO comments (name, email, phone, message, ip_address) VALUES (?, ?, ?, ?, ?)')
            ->execute([
                $form['name'],
                $form['email'],
                $form['phone'] !== '' ? $form['phone'] : null,
                $form['message'],
                $ip !== '' ? $ip : null,
            ]);
        flash('success', 'Your comment was sent. A system admin can reply by email.', 'flash.commentSent');
        redirect(url('/contact.php'));
    }
}

$contact = site_contact();
$contactShown = array_filter($contact, static fn (string $value): bool => $value !== '');

render_header('Contact', ['active' => 'contact', 'i18n' => 'nav.contact']);
?>
<div class="page-head">
  <h1 data-i18n="nav.contact">Contact</h1>
  <p data-i18n="contact.lead">Send a comment to the people who run this site. Name and email are required.</p>
</div>
<?php if ($contactShown): ?>
  <section class="site-contact card">
    <h2 data-i18n="home.contact">Contact</h2>
    <ul class="site-contact-list">
      <?php if ($contact['phone'] !== ''): ?>
        <li><span data-i18n="brand.phone">Phone</span> <a href="<?= h(tel_href($contact['phone'])) ?>"><?= h($contact['phone']) ?></a></li>
      <?php endif; ?>
      <?php if ($contact['address'] !== ''): ?>
        <li><span data-i18n="brand.address">Address</span> <?= h($contact['address']) ?></li>
      <?php endif; ?>
      <?php if ($contact['email'] !== ''): ?>
        <li><span data-i18n="home.email">Email</span> <a href="mailto:<?= h($contact['email']) ?>"><?= h($contact['email']) ?></a></li>
      <?php endif; ?>
      <?php if ($contact['website'] !== ''): ?>
        <li><span data-i18n="brand.website">Website</span> <a href="<?= h($contact['website']) ?>" target="_blank" rel="noopener noreferrer"><?= h(preg_replace('#^https?://#', '', $contact['website']) ?? $contact['website']) ?></a></li>
      <?php endif; ?>
    </ul>
  </section>
<?php endif; ?>
<form method="post" class="card stack">
  <?= csrf_field() ?>
  <h2 data-i18n="contact.form">Send a comment</h2>
  <div>
    <label for="name" data-i18n="auth.name">Name</label>
    <input id="name" name="name" required maxlength="120" value="<?= h($form['name']) ?>"<?= invalid_attr($errors, 'name') ?>>
    <?= field_error($errors, 'name') ?>
  </div>
  <div>
    <label for="email" data-i18n="auth.email">Email</label>
    <input id="email" name="email" type="email" required maxlength="190" value="<?= h($form['email']) ?>"<?= invalid_attr($errors, 'email') ?>>
    <?= field_error($errors, 'email') ?>
  </div>
  <div>
    <label for="phone" data-i18n="contact.phone">Phone (optional)</label>
    <input id="phone" name="phone" maxlength="40" value="<?= h($form['phone']) ?>"<?= invalid_attr($errors, 'phone') ?>>
    <?= field_error($errors, 'phone') ?>
  </div>
  <div>
    <label for="message" data-i18n="reviews.comment">Comment</label>
    <textarea id="message" name="message" required maxlength="2000" rows="6"<?= invalid_attr($errors, 'message') ?>><?= h($form['message']) ?></textarea>
    <?= field_error($errors, 'message') ?>
  </div>
  <button class="btn btn-primary" type="submit" data-i18n="contact.send">Send a comment</button>
</form>
<?php render_footer(); ?>

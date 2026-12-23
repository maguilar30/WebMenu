<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$localMail = null;
if (!empty($_SESSION['local_admin_mail']) && is_array($_SESSION['local_admin_mail'])) {
    $localMail = $_SESSION['local_admin_mail'];
    unset($_SESSION['local_admin_mail']);
}

$admins = db()->query(
    "SELECT u.id, u.name, u.email, u.restaurant_id, r.name AS restaurant_name
     FROM users u
     INNER JOIN restaurants r ON r.id = u.restaurant_id
     WHERE u.role = 'restaurant_admin' AND u.is_active = 1
     ORDER BY r.name, u.name"
)->fetchAll();

$byRestaurant = [];
foreach ($admins as $admin) {
    $restaurantId = (int) $admin['restaurant_id'];
    if (!isset($byRestaurant[$restaurantId])) {
        $byRestaurant[$restaurantId] = [
            'id' => $restaurantId,
            'name' => (string) $admin['restaurant_name'],
            'admins' => [],
        ];
    }
    $byRestaurant[$restaurantId]['admins'][] = $admin;
}

$audience = 'all';
$restaurantId = 0;
$selected = [];
$subject = '';
$message = '';
$fromEmail = (string) (site_setting('owner_mail_from') ?? '');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $audience = (string) post('audience');
    if (!in_array($audience, ['all', 'restaurant', 'selected'], true)) {
        $audience = '';
        $errors['audience'] = 'Choose who should receive this email.';
    }
    $restaurantId = (int) post('restaurant_id');
    $rawIds = $_POST['admin_id'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = [];
    }
    foreach ($rawIds as $rawId) {
        $id = (int) $rawId;
        if ($id > 0) {
            $selected[$id] = $id;
        }
    }
    $fromEmail = normalize_email(post('from_email'));
    $subject = trim(preg_replace('/[\r\n\x00]+/', ' ', post('subject')) ?? '');
    $message = trim(str_replace("\0", '', post('message')));
    if (validate_email($fromEmail) !== null) {
        $errors['from_email'] = 'Enter a valid email address.';
    } else {
        set_site_setting('owner_mail_from', $fromEmail);
    }
    if ($subject === '' || mb_strlen($subject) > 160) {
        $errors['subject'] = 'Write a subject (160 characters or fewer).';
    }
    if ($message === '' || mb_strlen($message) > 4000) {
        $errors['message'] = 'Write a message (4000 characters or fewer).';
    }

    $recipients = [];
    if ($audience === 'all') {
        $recipients = $admins;
        if ($recipients === [] && !isset($errors['audience'])) {
            $errors['audience'] = 'There are no active restaurant admins.';
        }
    } elseif ($audience === 'restaurant') {
        if ($restaurantId > 0 && isset($byRestaurant[$restaurantId])) {
            $recipients = $byRestaurant[$restaurantId]['admins'];
        } elseif ($restaurantId > 0 && find_restaurant($restaurantId)) {
            $errors['restaurant_id'] = 'That restaurant has no active admins.';
        } else {
            $errors['restaurant_id'] = 'Choose a restaurant.';
        }
    } elseif ($audience === 'selected') {
        foreach ($admins as $admin) {
            if (isset($selected[(int) $admin['id']])) {
                $recipients[] = $admin;
            }
        }
        if ($recipients === [] && !isset($errors['audience'])) {
            $errors['audience'] = 'Choose at least one restaurant admin.';
        }
    }

    if (!$errors && $recipients !== []) {
        $bccEmails = [];
        $lines = [];
        foreach ($recipients as $recipient) {
            $bccEmails[] = (string) $recipient['email'];
            if (normalize_email((string) $recipient['email']) !== $fromEmail) {
                $lines[] = (string) $recipient['name'] . ' <' . (string) $recipient['email'] . '>';
            }
        }
        $sample = build_admin_notice_mail($subject, $message, $fromEmail, $bccEmails);
        if ($sample === null) {
            $errors['message'] = 'The email could not be sent.';
        } else {
            $bccList = implode("\n", $lines);
            $recipientCount = count($lines);
            if (config('env') === 'local') {
                store_sent_email($sample, $bccList, 'preview', $recipientCount);
                $_SESSION['local_admin_mail'] = [
                    'from' => $fromEmail,
                    'to' => $fromEmail,
                    'bcc' => implode(', ', $lines),
                    'subject' => $sample['plain_subject'],
                    'html' => $sample['html'],
                    'count' => $recipientCount,
                ];
                flash('info', 'This copy is running locally, so the email is shown here instead of being sent.', 'mail.local');
            } elseif (deliver_mail_message($sample)) {
                store_sent_email($sample, $bccList, 'sent', $recipientCount);
                flash(
                    'success',
                    'The email was sent to ' . $recipientCount . ' people. Check the spam folder.',
                    'flash.mailSentOwners',
                    ['count' => (string) $recipientCount]
                );
            } else {
                store_sent_email($sample, $bccList, 'failed', $recipientCount);
                flash('error', 'The email could not be sent.', 'flash.mailFailed');
            }
            redirect(url('/system/mail.php'));
        }
    }
}

$history = db()->query(
    'SELECT s.*, u.name AS sender_name
     FROM sent_emails s
     LEFT JOIN users u ON u.id = s.sent_by
     ORDER BY s.sent_at DESC, s.id DESC
     LIMIT 50'
)->fetchAll();

render_header('Email owners', ['active' => 'email', 'i18n' => 'nav.mailOwners']);
?>
<div class="page-head">
  <h1 data-i18n="nav.mailOwners">Email owners</h1>
  <p data-i18n="mail.lead">Send one message to active restaurant admins. They are hidden copies. The To address is the same as From.</p>
</div>

<?php if (is_array($localMail) && isset($localMail['to'], $localMail['subject'], $localMail['html'])): ?>
  <div class="alert alert-info" role="status">
    <p data-i18n="mail.local">This copy is running locally, so the email is shown here instead of being sent.</p>
    <p><strong data-i18n="mail.from">From address</strong>: <?= h((string) ($localMail['from'] ?? '')) ?></p>
    <p><strong data-i18n="auth.mailTo">To</strong>: <?= h((string) $localMail['to']) ?></p>
    <p><strong data-i18n="mail.bcc">Bcc</strong>: <?= h((string) ($localMail['bcc'] ?? '')) ?></p>
    <p><strong data-i18n="auth.mailSubject">Subject</strong>: <?= h((string) $localMail['subject']) ?></p>
    <iframe class="mail-frame" title="Owner email"<?= i18n_title('mail.preview') ?><?= i18n_aria('mail.preview') ?> srcdoc="<?= h((string) $localMail['html']) ?>"></iframe>
  </div>
<?php endif; ?>

<form method="post" class="card stack" data-owner-mail data-loader="mail.sending">
  <?= csrf_field() ?>
  <fieldset class="stack">
    <legend data-i18n="mail.who">Who receives it</legend>
    <div class="choice-list">
      <label>
        <input type="radio" name="audience" value="all"<?= $audience === 'all' ? ' checked' : '' ?>>
        <span data-i18n="mail.all">All restaurant admins</span>
      </label>
      <label>
        <input type="radio" name="audience" value="restaurant"<?= $audience === 'restaurant' ? ' checked' : '' ?>>
        <span data-i18n="mail.oneRestaurant">Admins of one restaurant</span>
      </label>
      <label>
        <input type="radio" name="audience" value="selected"<?= $audience === 'selected' ? ' checked' : '' ?>>
        <span data-i18n="mail.individuals">Individual admins</span>
      </label>
    </div>
    <?= field_error($errors, 'audience') ?>
    <div data-mail-panel="restaurant"<?= $audience === 'restaurant' ? '' : ' hidden' ?>>
      <label for="restaurant_id" data-i18n="users.restaurant">Restaurant</label>
      <select id="restaurant_id" name="restaurant_id">
        <option value="" data-i18n="mail.chooseRestaurantOption">Choose a restaurant</option>
        <?php foreach ($byRestaurant as $group): ?>
          <option value="<?= (int) $group['id'] ?>"<?= $restaurantId === (int) $group['id'] ? ' selected' : '' ?>><?= h((string) $group['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <?= field_error($errors, 'restaurant_id') ?>
    </div>
    <div data-mail-panel="selected"<?= $audience === 'selected' ? '' : ' hidden' ?>>
      <?php if ($admins === []): ?>
        <p class="help" data-i18n="mail.noAdmins">There are no active restaurant admins.</p>
      <?php else: ?>
        <div class="choice-list mail-recipients">
          <?php foreach ($admins as $admin): ?>
            <label>
              <input type="checkbox" name="admin_id[]" value="<?= (int) $admin['id'] ?>"<?= isset($selected[(int) $admin['id']]) ? ' checked' : '' ?>>
              <span><?= h((string) $admin['name']) ?> · <?= h((string) $admin['email']) ?> · <?= h((string) $admin['restaurant_name']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </fieldset>
  <div>
    <label for="from_email" data-i18n="mail.from">From address</label>
    <input id="from_email" name="from_email" type="email" maxlength="190" value="<?= h($fromEmail) ?>" autocomplete="off"<?= invalid_attr($errors, 'from_email') ?>>
    <?= field_error($errors, 'from_email') ?>
    <p class="help" data-i18n="mail.fromHelp">Owners see this address as the sender. Use a mailbox on this site's domain, or the host may reject the message.</p>
  </div>
  <div>
    <label for="subject" data-i18n="auth.mailSubject">Subject</label>
    <input id="subject" name="subject" maxlength="160" value="<?= h($subject) ?>"<?= invalid_attr($errors, 'subject') ?>>
    <?= field_error($errors, 'subject') ?>
  </div>
  <div>
    <label for="message" data-i18n="mail.message">Message</label>
    <textarea id="message" name="message" maxlength="4000"<?= invalid_attr($errors, 'message') ?>><?= h($message) ?></textarea>
    <?= field_error($errors, 'message') ?>
    <p class="help" data-i18n="mail.messageHelp">The message is sent as you write it, with the site name and logo.</p>
  </div>
  <button class="btn btn-primary" type="submit" data-i18n="mail.send">Send email</button>
</form>

<section class="stack">
  <div class="page-head">
    <h2 data-i18n="mail.history">Sent emails</h2>
    <p data-i18n="mail.historyLead">Each message is kept with its sender, addresses, subject, and text.</p>
  </div>
  <?php if ($history === []): ?>
    <p class="help" data-i18n="mail.historyEmpty">No emails have been stored yet.</p>
  <?php else: ?>
    <div class="card table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th data-i18n="mail.when">Sent</th>
            <th data-i18n="mail.sender">Sent by</th>
            <th data-i18n="mail.from">From address</th>
            <th data-i18n="auth.mailTo">To</th>
            <th data-i18n="mail.bcc">Bcc</th>
            <th data-i18n="auth.mailSubject">Subject</th>
            <th data-i18n="mail.status">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($history as $row): ?>
            <?php
              $status = (string) $row['status'];
              $statusKey = $status === 'sent' ? 'mail.statusSent' : ($status === 'failed' ? 'mail.statusFailed' : 'mail.statusPreview');
              $statusLabel = $status === 'sent' ? 'Sent' : ($status === 'failed' ? 'Not sent' : 'Local preview');
            ?>
            <tr>
              <td<?= i18n('audit.stamp', ['datetime' => (string) $row['sent_at']]) ?>><?= h((string) $row['sent_at']) ?></td>
              <td><?= h((string) ($row['sender_name'] ?? '')) ?></td>
              <td><?= h((string) $row['from_name']) ?> &lt;<?= h((string) $row['from_email']) ?>&gt;</td>
              <td><?= h((string) $row['to_email']) ?></td>
              <td><?= nl2br(h((string) $row['bcc_recipients'])) ?></td>
              <td>
                <?= h((string) $row['subject']) ?>
                <details>
                  <summary data-i18n="mail.storedMessage">Message</summary>
                  <p><?= nl2br(h((string) $row['body_text'])) ?></p>
                </details>
              </td>
              <td><span class="badge <?= $status === 'sent' ? 'badge-ok' : 'badge-off' ?>" data-i18n="<?= h($statusKey) ?>"><?= h($statusLabel) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
<?php render_footer(); ?>

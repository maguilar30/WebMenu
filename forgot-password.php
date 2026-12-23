<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect(home_for(current_user()));
}

$localMail = null;
if (!empty($_SESSION['local_reset_mail']) && is_array($_SESSION['local_reset_mail'])) {
    $localMail = $_SESSION['local_reset_mail'];
    unset($_SESSION['local_reset_mail']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = normalize_email(post('email'));
    if (validate_email($email) === null) {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if ($row) {
            $userId = (int) $row['id'];
            $token = create_password_reset($userId);
            $link = absolute_url('/reset-password.php?token=' . rawurlencode($token));
            $message = build_password_reset_mail($email, $link);
            if ($message === null) {
                delete_password_resets($userId);
                flash('error', 'The reset email could not be sent. Use a mailbox on this domain as the From address, or ask a system admin to set the password.');
                redirect(url('/forgot-password.php'));
            }
            if (config('env') === 'local') {
                $_SESSION['local_reset_mail'] = [
                    'subject' => $message['plain_subject'],
                    'html' => $message['html'],
                    'link' => $link,
                ];
            } elseif (!send_password_reset_email($email, $link)) {
                delete_password_resets($userId);
                flash('error', 'The reset email could not be sent. Use a mailbox on this domain as the From address, or ask a system admin to set the password.');
                redirect(url('/forgot-password.php'));
            }
        }
    }
    $notice = config('env') === 'local'
        ? 'If an account uses that email, a reset link is ready and expires in one hour.'
        : 'If an account uses that email, we sent a reset link. It expires in one hour. Check the spam folder.';
    flash('info', $notice);
    redirect(url('/forgot-password.php'));
}

render_header('Reset password', ['narrow' => true, 'noindex' => true, 'i18n' => 'auth.reset']);
?>
<div class="auth-card stack">
  <div>
    <h1 data-i18n="auth.reset">Reset password</h1>
    <p class="help" data-i18n="auth.resetHelp">Enter the email on the account. Owners, system admins, and registered guests can all reset from here.</p>
  </div>
  <?php if (config('env') === 'local'): ?>
    <p class="help" data-i18n="auth.resetLocal">This copy is running locally, so mail is not sent. When the email matches an account, the message is shown on this page.</p>
  <?php else: ?>
    <p class="help" data-i18n="auth.resetMail">We email a link that expires in one hour.</p>
  <?php endif; ?>
  <?php if (is_array($localMail) && isset($localMail['subject'], $localMail['html'], $localMail['link'])): ?>
    <div class="alert alert-info" role="status">
      <p data-i18n="auth.localResetMail">This copy is running locally, so the reset email is shown here instead of being sent.</p>
      <p><strong data-i18n="auth.mailSubject">Subject</strong>: <?= h((string) $localMail['subject']) ?></p>
      <p><a class="btn btn-small btn-primary" href="<?= h((string) $localMail['link']) ?>" data-i18n="auth.openReset">Open reset link</a></p>
      <iframe class="mail-frame"<?= i18n_aria('auth.resetPreview') ?> title="Reset email" srcdoc="<?= h((string) $localMail['html']) ?>"></iframe>
    </div>
  <?php endif; ?>
  <form method="post" class="stack" data-loader="auth.sending">
    <?= csrf_field() ?>
    <div>
      <label for="email" data-i18n="auth.email">Email</label>
      <input id="email" name="email" type="email" autocomplete="username" required maxlength="190">
    </div>
    <button class="btn btn-primary" type="submit" data-i18n="<?= config('env') === 'local' ? 'auth.createLink' : 'auth.emailLink' ?>"><?= config('env') === 'local' ? 'Create reset link' : 'Email me a reset link' ?></button>
  </form>
  <p class="help"><a href="<?= h(url('/login.php')) ?>" data-i18n="auth.backLogin">Back to log in</a></p>
</div>
<?php render_footer(); ?>

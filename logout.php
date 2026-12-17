<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    logout_user();
    redirect(url('/index.php'));
}

render_header('Log out', ['narrow' => true, 'noindex' => true, 'i18n' => 'nav.logout']);
?>
<div class="auth-card stack">
  <h1 data-i18n="nav.logout">Log out</h1>
  <p data-i18n="nav.logoutHelp">This ends your session on this browser.</p>
  <form method="post">
    <?= csrf_field() ?>
    <button class="btn btn-primary" type="submit" data-i18n="nav.logout">Log out</button>
  </form>
</div>
<?php render_footer(); ?>

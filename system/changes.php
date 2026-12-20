<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

render_header('Change log', ['active' => 'changes', 'i18n' => 'nav.changes']);
?>
<div class="page-head">
  <h1 data-i18n="nav.changes">Change log</h1>
  <p data-i18n="audit.leadAll">Changes across every restaurant.</p>
</div>
<?php render_change_log(null, true); ?>
<?php render_footer(); ?>

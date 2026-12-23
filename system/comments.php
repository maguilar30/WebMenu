<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$localMail = null;
if (!empty($_SESSION['local_comment_mail']) && is_array($_SESSION['local_comment_mail'])) {
    $localMail = $_SESSION['local_comment_mail'];
    unset($_SESSION['local_comment_mail']);
}

$status = (string) ($_GET['status'] ?? 'all');
if (!in_array($status, ['all', 'open', 'answered'], true)) {
    $status = 'all';
}
$restaurants = db()->query('SELECT id, name FROM restaurants ORDER BY name')->fetchAll();
$restaurantIds = [];
foreach ($restaurants as $restaurant) {
    $restaurantIds[(int) $restaurant['id']] = true;
}
$place = (string) ($_GET['place'] ?? 'all');
if ($place !== 'all' && $place !== 'site' && !(ctype_digit($place) && isset($restaurantIds[(int) $place]))) {
    $place = 'all';
}
$name = trim(strip_tags((string) ($_GET['name'] ?? '')));
$email = trim(strip_tags((string) ($_GET['email'] ?? '')));
if (mb_strlen($name) > 80) {
    $name = mb_substr($name, 0, 80);
}
if (mb_strlen($email) > 80) {
    $email = mb_substr($email, 0, 80);
}
$filterQuery = [];
if ($status !== 'all') {
    $filterQuery['status'] = $status;
}
if ($name !== '') {
    $filterQuery['name'] = $name;
}
if ($email !== '') {
    $filterQuery['email'] = $email;
}
if ($place !== 'all') {
    $filterQuery['place'] = $place;
}
$listUrl = url('/system/comments.php') . ($filterQuery === [] ? '' : '?' . http_build_query($filterQuery));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) post('comment_id');
    $reply = trim(strip_tags((string) ($_POST['reply'] ?? '')));
    $stmt = db()->prepare(
        'SELECT c.*, r.name AS restaurant_name, r.logo_path AS restaurant_logo
         FROM comments c
         LEFT JOIN restaurants r ON r.id = c.restaurant_id
         WHERE c.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $comment = $stmt->fetch();
    if (!$comment) {
        flash('error', 'That comment could not be found.', 'err.commentMissing');
        redirect($listUrl);
    }
    if ($reply === '' || mb_strlen($reply) > 4000) {
        flash('error', 'Write a reply (4000 characters or fewer).', 'err.commentReply');
        redirect($listUrl);
    }
    $fromLabel = $comment['restaurant_id'] !== null ? (string) $comment['restaurant_name'] : '';
    $logoPath = $comment['restaurant_id'] !== null ? (string) ($comment['restaurant_logo'] ?? '') : '';
    $message = build_comment_reply_mail(
        (string) $comment['email'],
        (string) $comment['name'],
        (string) $comment['message'],
        $reply,
        $fromLabel,
        $logoPath
    );
    if ($message === null) {
        flash('error', 'The reply email could not be sent.', 'err.commentMail');
        redirect($listUrl);
    }
    $local = config('env') === 'local';
    if (!$local && !send_comment_reply_email((string) $comment['email'], (string) $comment['name'], (string) $comment['message'], $reply, $fromLabel, $logoPath)) {
        flash('error', 'The reply email could not be sent.', 'err.commentMail');
        redirect($listUrl);
    }
    db()->prepare('UPDATE comments SET reply_message = ?, replied_at = NOW(), replied_by = ? WHERE id = ?')
        ->execute([$reply, actor_id(), $id]);
    if ($local) {
        $_SESSION['local_comment_mail'] = [
            'to' => (string) $comment['email'],
            'subject' => $message['plain_subject'],
            'html' => $message['html'],
        ];
        flash('info', 'This copy is running locally, so the reply is shown here instead of being sent.', 'flash.commentLocal');
    } else {
        flash('success', 'The reply was emailed. Check the spam folder.', 'flash.commentReplied');
    }
    redirect($listUrl);
}

$sql = 'SELECT c.*, u.name AS replied_name, r.name AS restaurant_name
        FROM comments c
        LEFT JOIN users u ON u.id = c.replied_by
        LEFT JOIN restaurants r ON r.id = c.restaurant_id
        WHERE 1 = 1';
$params = [];
if ($place === 'site') {
    $sql .= ' AND c.restaurant_id IS NULL';
} elseif ($place !== 'all') {
    $sql .= ' AND c.restaurant_id = ?';
    $params[] = (int) $place;
}
if ($name !== '') {
    $sql .= ' AND c.name LIKE ? ESCAPE \'\\\\\'';
    $params[] = '%' . like_escape($name) . '%';
}
if ($email !== '') {
    $sql .= ' AND c.email LIKE ? ESCAPE \'\\\\\'';
    $params[] = '%' . like_escape($email) . '%';
}
if ($status === 'open') {
    $sql .= ' AND c.replied_at IS NULL';
} elseif ($status === 'answered') {
    $sql .= ' AND c.replied_at IS NOT NULL';
}
$sql .= ' ORDER BY c.created_at DESC, c.id DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$comments = $stmt->fetchAll();
$filtering = $name !== '' || $email !== '' || $status !== 'all' || $place !== 'all';

render_header('Comments', ['active' => 'comments', 'i18n' => 'nav.comments']);
?>
<div class="page-head">
  <h1 data-i18n="nav.comments">Comments</h1>
  <p data-i18n="comments.lead">Comments sent to the site and to each restaurant. A reply is emailed to the address on the comment.</p>
</div>
<?php if (is_array($localMail) && isset($localMail['to'], $localMail['subject'], $localMail['html'])): ?>
  <div class="alert alert-info" role="status">
    <p data-i18n="comments.localPreview">This copy is running locally, so the reply email is shown here instead of being sent.</p>
    <p><strong data-i18n="auth.mailTo">To</strong>: <?= h((string) $localMail['to']) ?></p>
    <p><strong data-i18n="auth.mailSubject">Subject</strong>: <?= h((string) $localMail['subject']) ?></p>
    <iframe class="mail-frame" title="Reply email"<?= i18n_title('comments.preview') ?><?= i18n_aria('comments.preview') ?> srcdoc="<?= h((string) $localMail['html']) ?>"></iframe>
  </div>
<?php endif; ?>
<form class="search-bar" method="get" data-auto-filter>
  <label class="sr-only" for="place" data-i18n="comments.place">Place</label>
  <select id="place" name="place">
    <option value="all"<?= $place === 'all' ? ' selected' : '' ?> data-i18n="comments.all">All</option>
    <option value="site"<?= $place === 'site' ? ' selected' : '' ?> data-i18n="comments.admins">Administrators</option>
    <?php foreach ($restaurants as $restaurant): ?>
      <option value="<?= (int) $restaurant['id'] ?>"<?= $place === (string) $restaurant['id'] ? ' selected' : '' ?>><?= h((string) $restaurant['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="sr-only" for="filter-name" data-i18n="auth.name">Name</label>
  <input id="filter-name" name="name" type="search" value="<?= h($name) ?>" maxlength="80" data-i18n-placeholder="comments.namePlaceholder" placeholder="Filter by name">
  <label class="sr-only" for="filter-email" data-i18n="auth.email">Email</label>
  <input id="filter-email" name="email" type="search" value="<?= h($email) ?>" maxlength="80" data-i18n-placeholder="comments.emailPlaceholder" placeholder="Filter by email">
  <label class="sr-only" for="status" data-i18n="comments.status">Status</label>
  <select id="status" name="status">
    <option value="all"<?= $status === 'all' ? ' selected' : '' ?> data-i18n="comments.all">All</option>
    <option value="open"<?= $status === 'open' ? ' selected' : '' ?> data-i18n="comments.open">Waiting</option>
    <option value="answered"<?= $status === 'answered' ? ' selected' : '' ?> data-i18n="comments.answered">Answered</option>
  </select>
</form>
<?php if (!$comments): ?>
  <div class="empty">
    <h2 data-i18n="<?= $filtering ? 'comments.none' : 'comments.empty' ?>"><?= $filtering ? 'No comments match those filters.' : 'No comments yet.' ?></h2>
  </div>
<?php else: ?>
  <div class="comment-list">
    <?php foreach ($comments as $comment): ?>
      <article class="card comment-card">
        <div class="comment-top">
          <h2><?= h((string) $comment['name']) ?></h2>
          <?php if ($comment['replied_at'] === null): ?>
            <span class="badge badge-off" data-i18n="comments.open">Waiting</span>
          <?php else: ?>
            <span class="badge badge-ok" data-i18n="comments.answered">Answered</span>
          <?php endif; ?>
        </div>
        <?php if ($comment['restaurant_id'] === null): ?>
          <p class="meta" data-i18n="comments.admins">Administrators</p>
        <?php else: ?>
          <p class="meta"><?= h((string) $comment['restaurant_name']) ?></p>
        <?php endif; ?>
        <p class="meta"><a href="mailto:<?= h((string) $comment['email']) ?>"><?= h((string) $comment['email']) ?></a>
          <?php if (!empty($comment['phone'])): ?>
            · <a href="<?= h(tel_href((string) $comment['phone'])) ?>"><?= h((string) $comment['phone']) ?></a>
          <?php endif; ?>
        </p>
        <p class="meta"<?= i18n('comments.received', ['datetime' => (string) $comment['created_at']]) ?>>Received {when}</p>
        <p class="comment-body"><?= nl2br(h((string) $comment['message'])) ?></p>
        <?php if ($comment['reply_message'] !== null && $comment['reply_message'] !== ''): ?>
          <div class="comment-reply">
            <p class="meta"<?= i18n('comments.replied', ['datetime' => (string) $comment['replied_at']]) ?>>Replied {when}</p>
            <p><?= nl2br(h((string) $comment['reply_message'])) ?></p>
          </div>
        <?php endif; ?>
        <details class="comment-reply-panel">
          <summary<?= i18n_aria('comments.reply') ?> aria-label="Reply">
            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 6l6 6-6 6"/></svg>
          </summary>
          <form method="post" class="stack" data-loader="comments.sending">
            <?= csrf_field() ?>
            <input type="hidden" name="comment_id" value="<?= (int) $comment['id'] ?>">
            <div>
              <label for="reply-<?= (int) $comment['id'] ?>" data-i18n="comments.reply">Reply</label>
              <textarea id="reply-<?= (int) $comment['id'] ?>" name="reply" required maxlength="4000" rows="4"></textarea>
            </div>
            <button class="btn btn-primary" type="submit" data-i18n="<?= $comment['replied_at'] === null ? 'comments.send' : 'comments.sendAgain' ?>"><?= $comment['replied_at'] === null ? 'Email this reply' : 'Email another reply' ?></button>
          </form>
        </details>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php render_footer(); ?>

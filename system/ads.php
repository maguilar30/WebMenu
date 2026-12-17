<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');
    $id = (int) post('id');
    $ad = $id > 0 ? find_advertisement($id) : null;
    if ($ad && $action === 'delete') {
        delete_upload((string) $ad['image_path']);
        db()->prepare('DELETE FROM advertisements WHERE id = ?')->execute([$id]);
        flash('success', 'Advertisement deleted.');
    } elseif ($ad && $action === 'toggle') {
        db()->prepare('UPDATE advertisements SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?')->execute([$id]);
        flash('success', (int) $ad['is_active'] === 1 ? 'Removed from the carousel.' : 'Showing in the carousel.');
    } elseif ($ad && $action === 'move') {
        reorder_advertisement($id, post('direction') === 'down' ? 'down' : 'up');
    }
    $back = url('/system/ads.php');
    $query = [];
    foreach (['q', 'status', 'priced'] as $key) {
        $value = trim((string) ($_GET[$key] ?? ''));
        if ($value !== '') {
            $query[$key] = $value;
        }
    }
    if ($query) {
        $back .= '?' . http_build_query($query);
    }
    redirect($back);
}

$q = trim((string) ($_GET['q'] ?? ''));
if (strlen($q) > 80) {
    $q = substr($q, 0, 80);
}
$status = (string) ($_GET['status'] ?? '');
if (!in_array($status, ['', 'active', 'inactive'], true)) {
    $status = '';
}
$priced = (string) ($_GET['priced'] ?? '');
if (!in_array($priced, ['', 'yes', 'no'], true)) {
    $priced = '';
}

$sql = 'SELECT * FROM advertisements WHERE 1 = 1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (title LIKE ? ESCAPE \'\\\\\' OR description LIKE ? ESCAPE \'\\\\\')';
    $like = '%' . like_escape($q) . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($status === 'active') {
    $sql .= ' AND is_active = 1';
} elseif ($status === 'inactive') {
    $sql .= ' AND is_active = 0';
}
if ($priced === 'yes') {
    $sql .= ' AND price IS NOT NULL';
} elseif ($priced === 'no') {
    $sql .= ' AND price IS NULL';
}
$sql .= ' ORDER BY sort_order ASC, id ASC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$ads = $stmt->fetchAll();

render_header('Advertising', ['active' => 'ads', 'i18n' => 'nav.advertising']);
?>
<div class="page-head">
  <h1 data-i18n="nav.advertising">Advertising</h1>
  <p data-i18n="ads.lead">Active items appear in the carousel at the top of the public homepage. Price can be left blank.</p>
</div>
<p class="btn-row"><a class="btn btn-primary" href="<?= h(url('/system/ad.php')) ?>" data-i18n="ads.add">Add advertisement</a></p>
<form class="search-bar" method="get">
  <label class="sr-only" for="q" data-i18n="ads.search">Search advertisements</label>
  <input id="q" name="q" value="<?= h($q) ?>" data-i18n-placeholder="ads.searchPlaceholder" placeholder="Search title or description" maxlength="80">
  <label class="sr-only" for="status" data-i18n="ads.carousel">Carousel</label>
  <select id="status" name="status">
    <option value="" data-i18n="ads.all"<?= selected($status === '') ?>>All items</option>
    <option value="active" data-i18n="ads.inCarousel"<?= selected($status === 'active') ?>>In the carousel</option>
    <option value="inactive" data-i18n="status.hidden"<?= selected($status === 'inactive') ?>>Hidden</option>
  </select>
  <label class="sr-only" for="priced" data-i18n="ads.price">Price</label>
  <select id="priced" name="priced">
    <option value="" data-i18n="ads.anyPrice"<?= selected($priced === '') ?>>Any price</option>
    <option value="yes" data-i18n="ads.hasPrice"<?= selected($priced === 'yes') ?>>Has a price</option>
    <option value="no" data-i18n="ads.noPrice"<?= selected($priced === 'no') ?>>No price</option>
  </select>
  <button class="btn btn-primary" type="submit" data-i18n="nav.filter">Filter</button>
</form>

<?php if (!$ads): ?>
  <div class="empty">
    <h2 data-i18n="ads.emptyTitle">No advertisements match</h2>
    <p data-i18n="ads.emptyHelp">Clear the filters, or add an item for the homepage carousel.</p>
  </div>
<?php else: ?>
  <div class="card table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th data-i18n="ads.image">Image</th>
          <th data-i18n="ads.ad">Advertisement</th>
          <th data-i18n="ads.price">Price</th>
          <th data-i18n="ads.carousel">Carousel</th>
          <th data-i18n="categories.actions">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($ads as $ad): ?>
          <tr>
            <td><img class="ad-thumb" src="<?= h(upload_url((string) $ad['image_path'])) ?>" alt=""></td>
            <td>
              <strong><?= h((string) $ad['title']) ?></strong>
              <?php if (!empty($ad['description'])): ?>
                <p class="meta"><?= h((string) $ad['description']) ?></p>
              <?php endif; ?>
            </td>
            <td><?= $ad['price'] === null ? '—' : h(money('$', $ad['price'])) ?></td>
            <td><?= (int) $ad['is_active'] === 1 ? '<span class="badge badge-ok" data-i18n="ads.showing">Showing</span>' : '<span class="badge badge-off" data-i18n="status.hidden">Hidden</span>' ?></td>
            <td class="table-actions">
              <a class="btn btn-small btn-secondary" href="<?= h(url('/system/ad.php?id=' . (int) $ad['id'])) ?>" data-i18n="nav.edit">Edit</a>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="move">
                <input type="hidden" name="id" value="<?= (int) $ad['id'] ?>">
                <button class="btn btn-small btn-secondary" name="direction" value="up" type="submit" data-i18n="nav.up">Up</button>
                <button class="btn btn-small btn-secondary" name="direction" value="down" type="submit" data-i18n="nav.down">Down</button>
              </form>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= (int) $ad['id'] ?>">
                <button class="btn btn-small btn-secondary" type="submit" data-i18n="<?= (int) $ad['is_active'] === 1 ? 'nav.hide' : 'nav.show' ?>"><?= (int) $ad['is_active'] === 1 ? 'Hide' : 'Show' ?></button>
              </form>
              <form method="post"<?= i18n_confirm('confirm.deleteAd') ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $ad['id'] ?>">
                <button class="btn btn-small btn-danger" type="submit" data-i18n="nav.delete">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php render_footer(); ?>

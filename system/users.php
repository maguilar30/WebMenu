<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

require_role('system_admin');

$q = trim((string) ($_GET['q'] ?? ''));
if (strlen($q) > 80) {
    $q = substr($q, 0, 80);
}
$role = (string) ($_GET['role'] ?? '');
if (!in_array($role, ['', 'system_admin', 'restaurant_admin', 'user'], true)) {
    $role = '';
}

$sql = 'SELECT u.*, r.name AS restaurant_name
        FROM users u
        LEFT JOIN restaurants r ON r.id = u.restaurant_id
        WHERE 1 = 1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (u.name LIKE ? ESCAPE \'\\\\\' OR u.email LIKE ? ESCAPE \'\\\\\')';
    $like = '%' . like_escape($q) . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($role !== '') {
    $sql .= ' AND u.role = ?';
    $params[] = $role;
}
$sql .= ' ORDER BY u.role, u.name LIMIT 200';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

render_header('Users', ['active' => 'users']);
?>
<div class="page-head">
  <h1>Users</h1>
  <p>System admins run the platform. Restaurant admins edit one restaurant. Registered users only keep a login.</p>
</div>
<p class="btn-row"><a class="btn btn-primary" href="<?= h(url('/system/user.php')) ?>">Add user</a></p>
<form class="search-bar" method="get">
  <label class="sr-only" for="q">Search users</label>
  <input id="q" name="q" value="<?= h($q) ?>" placeholder="Search name or email" maxlength="80">
  <label class="sr-only" for="role">Role</label>
  <select id="role" name="role">
    <option value="">All roles</option>
    <?php foreach (['system_admin' => 'System admin', 'restaurant_admin' => 'Restaurant admin', 'user' => 'Registered user'] as $value => $label): ?>
      <option value="<?= h($value) ?>"<?= selected($role === $value) ?>><?= h($label) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-primary" type="submit">Filter</button>
</form>
<div class="card table-wrap">
  <table class="data-table">
    <thead>
      <tr><th>Name</th><th>Email</th><th>Role</th><th>Restaurant</th><th>Status</th><th></th></tr>
    </thead>
    <tbody>
      <?php foreach ($users as $row): ?>
        <tr>
          <td><?= h((string) $row['name']) ?></td>
          <td><?= h((string) $row['email']) ?></td>
          <td><?= h(role_label((string) $row['role'])) ?></td>
          <td><?= h((string) ($row['restaurant_name'] ?? '')) ?></td>
          <td><?= (int) $row['is_active'] === 1 ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-off">Disabled</span>' ?></td>
          <td><a href="<?= h(url('/system/user.php?id=' . (int) $row['id'])) ?>">Manage</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php render_footer(); ?>

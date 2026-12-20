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

$sql = 'SELECT u.*, r.name AS restaurant_name,
            (SELECT GROUP_CONCAT(rc_r.name ORDER BY rc_r.name SEPARATOR \', \')
             FROM restaurant_customers rc
             INNER JOIN restaurants rc_r ON rc_r.id = rc.restaurant_id
             WHERE rc.user_id = u.id) AS customer_restaurants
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

render_header('Users', ['active' => 'users', 'i18n' => 'nav.users']);
?>
<div class="page-head">
  <h1 data-i18n="nav.users">Users</h1>
  <p data-i18n="users.lead">System admins run the platform. Restaurant admins edit one restaurant. Registered customers can belong to several restaurants, or to none.</p>
</div>
<p class="btn-row"><a class="btn btn-primary" href="<?= h(url('/system/user.php')) ?>" data-i18n="users.add">Add user</a></p>
<form class="search-bar" method="get" data-auto-filter>
  <label class="sr-only" for="q" data-i18n="users.search">Search users</label>
  <input id="q" name="q" value="<?= h($q) ?>" data-i18n-placeholder="users.searchPlaceholder" placeholder="Search name or email" maxlength="80">
  <label class="sr-only" for="role" data-i18n="users.role">Role</label>
  <select id="role" name="role">
    <option value="" data-i18n="users.allRoles">All roles</option>
    <?php foreach (['system_admin' => 'System admin', 'restaurant_admin' => 'Restaurant admin', 'user' => 'Registered user'] as $value => $label): ?>
      <option value="<?= h($value) ?>" data-i18n="<?= h(role_key($value)) ?>"<?= selected($role === $value) ?>><?= h($label) ?></option>
    <?php endforeach; ?>
  </select>
</form>
<div class="card table-wrap">
  <table class="data-table">
    <thead>
      <tr><th data-i18n="users.name">Name</th><th data-i18n="users.email">Email</th><th data-i18n="users.role">Role</th><th data-i18n="users.restaurant">Restaurant</th><th data-i18n="users.status">Status</th><th></th></tr>
    </thead>
    <tbody>
      <?php foreach ($users as $row): ?>
        <tr>
          <td><?= h((string) $row['name']) ?></td>
          <td><?= h((string) $row['email']) ?></td>
          <td><?= role_html((string) $row['role']) ?></td>
          <td><?php
            $place = (string) $row['role'] === 'user'
                ? (string) ($row['customer_restaurants'] ?? '')
                : (string) ($row['restaurant_name'] ?? '');
            if ($place === '') {
                echo '<span class="meta" data-i18n="users.noRestaurant">None</span>';
            } else {
                echo h($place);
            }
          ?></td>
          <td><?= (int) $row['is_active'] === 1 ? '<span class="badge badge-ok" data-i18n="status.active">Active</span>' : '<span class="badge badge-off" data-i18n="status.disabled">Disabled</span>' ?></td>
          <td><a href="<?= h(url('/system/user.php?id=' . (int) $row['id'])) ?>" data-i18n="nav.manage">Manage</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php render_footer(); ?>

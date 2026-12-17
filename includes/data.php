<?php
declare(strict_types=1);

function find_restaurant(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM restaurants WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function find_restaurant_by_slug(string $slug): ?array
{
    $stmt = db()->prepare('SELECT * FROM restaurants WHERE slug = ? LIMIT 1');
    $stmt->execute([$slug]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function slug_taken(string $slug, ?int $ignoreId = null): bool
{
    $sql = 'SELECT id FROM restaurants WHERE slug = ?';
    $params = [$slug];
    if ($ignoreId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $ignoreId;
    }
    $sql .= ' LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (bool) $stmt->fetch();
}

function make_unique_slug(string $base, ?int $ignoreId = null): string
{
    $slug = slugify($base);
    $candidate = $slug;
    $n = 2;
    while (slug_taken($candidate, $ignoreId)) {
        $suffix = '-' . $n;
        $candidate = substr($slug, 0, 80 - strlen($suffix)) . $suffix;
        $n++;
        if ($n > 50) {
            break;
        }
    }
    return $candidate;
}

function find_category(int $id, int $restaurantId): ?array
{
    $stmt = db()->prepare('SELECT * FROM categories WHERE id = ? AND restaurant_id = ? LIMIT 1');
    $stmt->execute([$id, $restaurantId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function find_dish(int $id, int $restaurantId): ?array
{
    $stmt = db()->prepare('SELECT * FROM dishes WHERE id = ? AND restaurant_id = ? LIMIT 1');
    $stmt->execute([$id, $restaurantId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function site_setting(string $key): ?string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $stmt = db()->prepare('SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    $cache[$key] = is_string($value) && $value !== '' ? $value : null;
    return $cache[$key];
}

function set_site_setting(string $key, ?string $value): void
{
    if ($value === null || $value === '') {
        db()->prepare('DELETE FROM settings WHERE setting_key = ?')->execute([$key]);
    } else {
        db()->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        )->execute([$key, $value]);
    }
}

function restaurant_counts(int $restaurantId): array
{
    $stmt = db()->prepare(
        'SELECT
            (SELECT COUNT(*) FROM categories WHERE restaurant_id = ?) AS categories,
            (SELECT COUNT(*) FROM dishes WHERE restaurant_id = ?) AS dishes,
            (SELECT COUNT(*) FROM dishes WHERE restaurant_id = ? AND is_available = 1) AS available'
    );
    $stmt->execute([$restaurantId, $restaurantId, $restaurantId]);
    $row = $stmt->fetch();
    return $row ?: ['categories' => 0, 'dishes' => 0, 'available' => 0];
}

function published_restaurants(string $search = ''): array
{
    $sql = 'SELECT r.*,
                (SELECT COUNT(*) FROM dishes d WHERE d.restaurant_id = r.id AND d.is_available = 1) AS dish_count
            FROM restaurants r
            WHERE r.is_active = 1 AND r.is_published = 1';
    $params = [];
    if ($search !== '') {
        $sql .= ' AND (r.name LIKE ? ESCAPE \'\\\\\' OR r.tagline LIKE ? ESCAPE \'\\\\\' OR r.address LIKE ? ESCAPE \'\\\\\')';
        $like = '%' . like_escape($search) . '%';
        $params = [$like, $like, $like];
    }
    $sql .= ' ORDER BY r.name';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function menu_sections(int $restaurantId, bool $showUnavailable): array
{
    $categories = db()->prepare(
        'SELECT * FROM categories WHERE restaurant_id = ? AND is_active = 1 ORDER BY sort_order, id'
    );
    $categories->execute([$restaurantId]);
    $dishSql = 'SELECT * FROM dishes WHERE restaurant_id = ? AND category_id = ?';
    if (!$showUnavailable) {
        $dishSql .= ' AND is_available = 1';
    }
    $dishSql .= ' ORDER BY sort_order, id';
    $dishes = db()->prepare($dishSql);
    $sections = [];
    foreach ($categories->fetchAll() as $category) {
        $dishes->execute([$restaurantId, $category['id']]);
        $rows = $dishes->fetchAll();
        if (!$rows) {
            continue;
        }
        $category['dishes'] = $rows;
        $sections[] = $category;
    }
    return $sections;
}

function next_sort(string $table, int $restaurantId, ?int $categoryId = null): int
{
    if (!in_array($table, ['categories', 'dishes'], true)) {
        throw new InvalidArgumentException('Unknown table.');
    }
    $sql = "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$table} WHERE restaurant_id = ?";
    $params = [$restaurantId];
    if ($table === 'dishes') {
        $sql .= ' AND category_id = ?';
        $params[] = $categoryId ?? 0;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function reorder_sibling(string $table, int $restaurantId, int $id, string $direction, ?int $categoryId = null): void
{
    if (!in_array($table, ['categories', 'dishes'], true)) {
        throw new InvalidArgumentException('Unknown table.');
    }
    if (!in_array($direction, ['up', 'down'], true)) {
        return;
    }
    $sql = "SELECT id FROM {$table} WHERE restaurant_id = ?";
    $params = [$restaurantId];
    if ($table === 'dishes') {
        $sql .= ' AND category_id = ?';
        $params[] = $categoryId ?? 0;
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $ids = array_map(static fn (array $row): int => (int) $row['id'], $stmt->fetchAll());
    $index = array_search($id, $ids, true);
    if ($index === false) {
        return;
    }
    $swapWith = $direction === 'up' ? $index - 1 : $index + 1;
    if (!isset($ids[$swapWith])) {
        return;
    }
    $current = $ids[$index];
    $ids[$index] = $ids[$swapWith];
    $ids[$swapWith] = $current;

    $update = db()->prepare("UPDATE {$table} SET sort_order = ? WHERE id = ? AND restaurant_id = ?");
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($ids as $position => $rowId) {
            $update->execute([$position + 1, $rowId, $restaurantId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function remove_restaurant_uploads(int $restaurantId): void
{
    $base = realpath(APP_ROOT . '/uploads');
    $dir = APP_ROOT . '/uploads/' . $restaurantId;
    if ($base === false || !is_dir($dir)) {
        return;
    }
    $real = realpath($dir);
    if ($real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
        return;
    }
    foreach (scandir($real) ?: [] as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        $path = $real . DIRECTORY_SEPARATOR . $file;
        if (is_file($path)) {
            unlink($path);
        }
    }
    @rmdir($real);
}

function active_advertisements(): array
{
    return db()->query(
        'SELECT id, title, description, price, image_path
         FROM advertisements
         WHERE is_active = 1
         ORDER BY sort_order ASC, id ASC'
    )->fetchAll();
}

function find_advertisement(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM advertisements WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function next_ad_sort(): int
{
    return (int) db()->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM advertisements')->fetchColumn();
}

function reorder_advertisement(int $id, string $direction): void
{
    if (!in_array($direction, ['up', 'down'], true)) {
        return;
    }
    $ids = array_map(
        static fn (array $row): int => (int) $row['id'],
        db()->query('SELECT id FROM advertisements ORDER BY sort_order ASC, id ASC')->fetchAll()
    );
    $index = array_search($id, $ids, true);
    if ($index === false) {
        return;
    }
    $swapWith = $direction === 'up' ? $index - 1 : $index + 1;
    if (!isset($ids[$swapWith])) {
        return;
    }
    $current = $ids[$index];
    $ids[$index] = $ids[$swapWith];
    $ids[$swapWith] = $current;
    $update = db()->prepare('UPDATE advertisements SET sort_order = ? WHERE id = ?');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($ids as $position => $rowId) {
            $update->execute([$position + 1, $rowId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

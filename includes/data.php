<?php
declare(strict_types=1);

function default_plan_menu_limits(): array
{
    return [
        'free' => ['categories' => 1, 'dishes' => 5, 'suggestions' => 30],
        'basic' => ['categories' => 3, 'dishes' => 15, 'suggestions' => 30],
        'advanced' => ['categories' => 5, 'dishes' => null, 'suggestions' => 30],
        'premium' => ['categories' => null, 'dishes' => null, 'suggestions' => 30],
    ];
}

function plan_menu_limits(): array
{
    $limits = default_plan_menu_limits();
    foreach (db()->query('SELECT plan, max_categories, max_dishes, max_suggestions FROM plan_limits')->fetchAll() as $row) {
        $plan = restaurant_plan((string) $row['plan']);
        $limits[$plan] = [
            'categories' => $row['max_categories'] === null ? null : (int) $row['max_categories'],
            'dishes' => $row['max_dishes'] === null ? null : (int) $row['max_dishes'],
            'suggestions' => $row['max_suggestions'] === null ? null : (int) $row['max_suggestions'],
        ];
    }
    return $limits;
}

function save_plan_menu_limits(array $limits): void
{
    $stmt = db()->prepare(
        'INSERT INTO plan_limits (plan, max_categories, max_dishes, max_suggestions) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE max_categories = VALUES(max_categories), max_dishes = VALUES(max_dishes), max_suggestions = VALUES(max_suggestions)'
    );
    foreach (restaurant_plans() as $plan) {
        $row = $limits[$plan] ?? ['categories' => null, 'dishes' => null, 'suggestions' => 30];
        $stmt->execute([$plan, $row['categories'], $row['dishes'], $row['suggestions'] ?? 30]);
    }
}

function suggestion_usage_count(int $restaurantId): int
{
    $stmt = db()->prepare('SELECT request_count FROM suggestion_usage WHERE restaurant_id = ? AND used_on = CURDATE()');
    $stmt->execute([$restaurantId]);
    $count = $stmt->fetchColumn();
    return $count === false ? 0 : (int) $count;
}

function suggestion_daily_cap(array $restaurant): ?int
{
    if (isset($restaurant['suggestion_limit']) && $restaurant['suggestion_limit'] !== '') {
        return (int) $restaurant['suggestion_limit'];
    }
    $plan = restaurant_plan(isset($restaurant['plan']) ? (string) $restaurant['plan'] : null);
    $cap = plan_menu_limits()[$plan]['suggestions'] ?? 30;
    return $cap === null ? null : (int) $cap;
}

function restaurant_menu_cap(array $restaurant, string $kind): ?int
{
    $modeKey = $kind === 'dishes' ? 'dish_limit_mode' : 'category_limit_mode';
    $valueKey = $kind === 'dishes' ? 'dish_limit' : 'category_limit';
    $mode = (string) ($restaurant[$modeKey] ?? 'plan');
    if ($mode === 'unlimited') {
        return null;
    }
    if ($mode === 'custom') {
        return isset($restaurant[$valueKey]) && $restaurant[$valueKey] !== null ? (int) $restaurant[$valueKey] : 0;
    }
    $plan = restaurant_plan(isset($restaurant['plan']) ? (string) $restaurant['plan'] : null);
    $limits = plan_menu_limits();
    $cap = $limits[$plan][$kind === 'dishes' ? 'dishes' : 'categories'] ?? null;
    return $cap === null ? null : (int) $cap;
}

function restaurant_menu_count(int $restaurantId, string $kind): int
{
    $table = $kind === 'dishes' ? 'dishes' : 'categories';
    $stmt = db()->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE restaurant_id = ?');
    $stmt->execute([$restaurantId]);
    return (int) $stmt->fetchColumn();
}

function menu_capacity(array $restaurant, string $kind): array
{
    $cap = restaurant_menu_cap($restaurant, $kind);
    $used = restaurant_menu_count((int) $restaurant['id'], $kind);
    return [
        'cap' => $cap,
        'used' => $used,
        'open' => $cap === null || $used < $cap,
    ];
}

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

function customer_restaurant_from_request(): ?array
{
    $slug = strtolower(trim((string) ($_POST['restaurant'] ?? $_GET['restaurant'] ?? '')));
    if (!valid_slug($slug)) {
        return null;
    }
    return find_restaurant_by_slug($slug);
}

function attach_restaurant_customer(int $userId, int $restaurantId): bool
{
    $stmt = db()->prepare('INSERT IGNORE INTO restaurant_customers (restaurant_id, user_id) VALUES (?, ?)');
    $stmt->execute([$restaurantId, $userId]);
    return $stmt->rowCount() > 0;
}

function detach_restaurant_customer(int $userId, int $restaurantId): bool
{
    $stmt = db()->prepare('DELETE FROM restaurant_customers WHERE user_id = ? AND restaurant_id = ?');
    $stmt->execute([$userId, $restaurantId]);
    return $stmt->rowCount() > 0;
}

function replace_customer_restaurants(int $userId, array $restaurantIds): void
{
    $wanted = [];
    foreach ($restaurantIds as $restaurantId) {
        $restaurantId = (int) $restaurantId;
        if ($restaurantId > 0) {
            $wanted[$restaurantId] = $restaurantId;
        }
    }
    $valid = [];
    if ($wanted) {
        $marks = implode(',', array_fill(0, count($wanted), '?'));
        $stmt = db()->prepare('SELECT id FROM restaurants WHERE id IN (' . $marks . ')');
        $stmt->execute(array_values($wanted));
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $restaurantId) {
            $valid[] = (int) $restaurantId;
        }
    }
    db()->prepare('DELETE FROM restaurant_customers WHERE user_id = ?')->execute([$userId]);
    $insert = db()->prepare('INSERT INTO restaurant_customers (restaurant_id, user_id) VALUES (?, ?)');
    foreach ($valid as $restaurantId) {
        $insert->execute([$restaurantId, $userId]);
    }
}

function clear_customer_restaurants(int $userId): void
{
    db()->prepare('DELETE FROM restaurant_customers WHERE user_id = ?')->execute([$userId]);
}

function customer_belongs_to_restaurant(int $userId, int $restaurantId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM restaurant_customers WHERE user_id = ? AND restaurant_id = ? LIMIT 1');
    $stmt->execute([$userId, $restaurantId]);
    return (bool) $stmt->fetchColumn();
}

function customer_restaurants(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT r.id, r.name, r.slug
         FROM restaurant_customers rc
         INNER JOIN restaurants r ON r.id = rc.restaurant_id
         WHERE rc.user_id = ?
         ORDER BY r.name'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function restaurant_customers(int $restaurantId): array
{
    $stmt = db()->prepare(
        'SELECT u.id, u.name, u.email
         FROM restaurant_customers rc
         INNER JOIN users u ON u.id = rc.user_id
         WHERE rc.restaurant_id = ? AND u.role = \'user\'
         ORDER BY u.name, u.email'
    );
    $stmt->execute([$restaurantId]);
    return $stmt->fetchAll();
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

function review_summary(int $restaurantId): array
{
    $stmt = db()->prepare('SELECT COUNT(*) AS total, AVG(rating) AS average FROM reviews WHERE restaurant_id = ?');
    $stmt->execute([$restaurantId]);
    $row = $stmt->fetch() ?: ['total' => 0, 'average' => null];
    $total = (int) $row['total'];
    $average = $total > 0 && $row['average'] !== null ? round((float) $row['average'], 1) : null;
    return ['total' => $total, 'average' => $average];
}

function review_authors(int $restaurantId): array
{
    $stmt = db()->prepare(
        'SELECT u.id, u.name,
                SUM(CASE WHEN r.is_anonymous = 0 THEN 1 ELSE 0 END) AS named_count,
                SUM(CASE WHEN r.is_anonymous = 1 THEN 1 ELSE 0 END) AS anonymous_count
         FROM reviews r
         INNER JOIN users u ON u.id = r.user_id
         WHERE r.restaurant_id = ?
         GROUP BY u.id, u.name
         ORDER BY u.name, u.id'
    );
    $stmt->execute([$restaurantId]);
    return $stmt->fetchAll();
}

function restaurant_reviews(int $restaurantId, ?int $rating = null, string $sort = 'newest', ?int $userId = null, bool $anonymousOnly = false): array
{
    $orders = [
        'newest' => 'r.created_at DESC, r.id DESC',
        'oldest' => 'r.created_at ASC, r.id ASC',
        'stars_desc' => 'r.rating DESC, r.created_at DESC, r.id DESC',
        'stars_asc' => 'r.rating ASC, r.created_at DESC, r.id DESC',
    ];
    $order = $orders[$sort] ?? $orders['newest'];
    $sql = 'SELECT r.id, r.user_id, r.rating, r.body, r.is_anonymous, r.created_at, u.name
            FROM reviews r
            INNER JOIN users u ON u.id = r.user_id
            WHERE r.restaurant_id = ?';
    $params = [$restaurantId];
    if ($rating !== null && $rating >= 1 && $rating <= 5) {
        $sql .= ' AND r.rating = ?';
        $params[] = $rating;
    }
    if ($anonymousOnly) {
        $sql .= ' AND r.is_anonymous = 1';
    } elseif ($userId !== null && $userId > 0) {
        $sql .= ' AND r.user_id = ? AND r.is_anonymous = 0';
        $params[] = $userId;
    }
    $sql .= ' ORDER BY ' . $order;
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function admin_review_restaurants(): array
{
    return db()->query(
        'SELECT DISTINCT rest.id, rest.name
         FROM reviews r
         INNER JOIN restaurants rest ON rest.id = r.restaurant_id
         ORDER BY rest.name, rest.id'
    )->fetchAll();
}

function admin_review_authors(?int $restaurantId): array
{
    $sql = 'SELECT u.id, u.name, u.email
            FROM reviews r
            INNER JOIN users u ON u.id = r.user_id
            WHERE 1 = 1';
    $params = [];
    if ($restaurantId !== null && $restaurantId > 0) {
        $sql .= ' AND r.restaurant_id = ?';
        $params[] = $restaurantId;
    }
    $sql .= ' GROUP BY u.id, u.name, u.email ORDER BY u.name, u.id';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function admin_review_summary(?int $restaurantId): array
{
    $sql = 'SELECT COUNT(*) AS total, AVG(rating) AS average FROM reviews';
    $params = [];
    if ($restaurantId !== null && $restaurantId > 0) {
        $sql .= ' WHERE restaurant_id = ?';
        $params[] = $restaurantId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch() ?: ['total' => 0, 'average' => null];
    $total = (int) $row['total'];
    $average = $total > 0 && $row['average'] !== null ? round((float) $row['average'], 1) : null;
    return ['total' => $total, 'average' => $average];
}

function admin_reviews(?int $restaurantId, ?int $rating, string $sort, ?int $userId): array
{
    $orders = [
        'newest' => 'r.created_at DESC, r.id DESC',
        'oldest' => 'r.created_at ASC, r.id ASC',
        'stars_desc' => 'r.rating DESC, r.created_at DESC, r.id DESC',
        'stars_asc' => 'r.rating ASC, r.created_at DESC, r.id DESC',
    ];
    $order = $orders[$sort] ?? $orders['newest'];
    $sql = 'SELECT r.id, r.user_id, r.rating, r.body, r.is_anonymous, r.created_at,
                   u.name, u.email, rest.id AS restaurant_id, rest.name AS restaurant_name
            FROM reviews r
            INNER JOIN users u ON u.id = r.user_id
            INNER JOIN restaurants rest ON rest.id = r.restaurant_id
            WHERE 1 = 1';
    $params = [];
    if ($restaurantId !== null && $restaurantId > 0) {
        $sql .= ' AND r.restaurant_id = ?';
        $params[] = $restaurantId;
    }
    if ($rating !== null && $rating >= 1 && $rating <= 5) {
        $sql .= ' AND r.rating = ?';
        $params[] = $rating;
    }
    if ($userId !== null && $userId > 0) {
        $sql .= ' AND r.user_id = ?';
        $params[] = $userId;
    }
    $sql .= ' ORDER BY ' . $order;
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function owner_dish_review_dishes(int $restaurantId): array
{
    $stmt = db()->prepare(
        'SELECT DISTINCT d.id, d.name, d.name_es, d.is_available
         FROM dish_reviews r
         INNER JOIN dishes d ON d.id = r.dish_id
         WHERE r.restaurant_id = ?
         ORDER BY d.name, d.id'
    );
    $stmt->execute([$restaurantId]);
    return $stmt->fetchAll();
}

function owner_dish_review_authors(int $restaurantId, ?int $dishId): array
{
    $sql = 'SELECT u.id, u.name,
                   SUM(CASE WHEN r.is_anonymous = 0 THEN 1 ELSE 0 END) AS named_count,
                   SUM(CASE WHEN r.is_anonymous = 1 THEN 1 ELSE 0 END) AS anonymous_count
            FROM dish_reviews r
            INNER JOIN users u ON u.id = r.user_id
            WHERE r.restaurant_id = ?';
    $params = [$restaurantId];
    if ($dishId !== null && $dishId > 0) {
        $sql .= ' AND r.dish_id = ?';
        $params[] = $dishId;
    }
    $sql .= ' GROUP BY u.id, u.name ORDER BY u.name, u.id';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function owner_dish_review_summary(int $restaurantId, ?int $dishId): array
{
    $sql = 'SELECT COUNT(*) AS total, AVG(rating) AS average FROM dish_reviews WHERE restaurant_id = ?';
    $params = [$restaurantId];
    if ($dishId !== null && $dishId > 0) {
        $sql .= ' AND dish_id = ?';
        $params[] = $dishId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch() ?: ['total' => 0, 'average' => null];
    $total = (int) $row['total'];
    $average = $total > 0 && $row['average'] !== null ? round((float) $row['average'], 1) : null;
    return ['total' => $total, 'average' => $average];
}

function owner_dish_reviews(int $restaurantId, ?int $dishId, ?int $rating, string $sort, ?int $userId, bool $anonymousOnly): array
{
    $orders = [
        'newest' => 'r.created_at DESC, r.id DESC',
        'oldest' => 'r.created_at ASC, r.id ASC',
        'stars_desc' => 'r.rating DESC, r.created_at DESC, r.id DESC',
        'stars_asc' => 'r.rating ASC, r.created_at DESC, r.id DESC',
    ];
    $order = $orders[$sort] ?? $orders['newest'];
    $sql = 'SELECT r.id, r.user_id, r.rating, r.body, r.is_anonymous, r.created_at,
                   u.name, d.name AS dish_name, d.name_es AS dish_name_es, d.is_available
            FROM dish_reviews r
            INNER JOIN users u ON u.id = r.user_id
            INNER JOIN dishes d ON d.id = r.dish_id
            WHERE r.restaurant_id = ?';
    $params = [$restaurantId];
    if ($dishId !== null && $dishId > 0) {
        $sql .= ' AND r.dish_id = ?';
        $params[] = $dishId;
    }
    if ($rating !== null && $rating >= 1 && $rating <= 5) {
        $sql .= ' AND r.rating = ?';
        $params[] = $rating;
    }
    if ($anonymousOnly) {
        $sql .= ' AND r.is_anonymous = 1';
    } elseif ($userId !== null && $userId > 0) {
        $sql .= ' AND r.user_id = ? AND r.is_anonymous = 0';
        $params[] = $userId;
    }
    $sql .= ' ORDER BY ' . $order;
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function admin_dish_review_restaurants(): array
{
    return db()->query(
        'SELECT DISTINCT rest.id, rest.name
         FROM dish_reviews r
         INNER JOIN restaurants rest ON rest.id = r.restaurant_id
         ORDER BY rest.name, rest.id'
    )->fetchAll();
}

function admin_dish_review_dishes(?int $restaurantId): array
{
    $sql = 'SELECT DISTINCT d.id, d.name, d.name_es, rest.name AS restaurant_name
            FROM dish_reviews r
            INNER JOIN dishes d ON d.id = r.dish_id
            INNER JOIN restaurants rest ON rest.id = r.restaurant_id
            WHERE 1 = 1';
    $params = [];
    if ($restaurantId !== null && $restaurantId > 0) {
        $sql .= ' AND r.restaurant_id = ?';
        $params[] = $restaurantId;
    }
    $sql .= ' ORDER BY rest.name, d.name, d.id';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function admin_dish_review_authors(?int $restaurantId, ?int $dishId): array
{
    $sql = 'SELECT u.id, u.name, u.email
            FROM dish_reviews r
            INNER JOIN users u ON u.id = r.user_id
            WHERE 1 = 1';
    $params = [];
    if ($restaurantId !== null && $restaurantId > 0) {
        $sql .= ' AND r.restaurant_id = ?';
        $params[] = $restaurantId;
    }
    if ($dishId !== null && $dishId > 0) {
        $sql .= ' AND r.dish_id = ?';
        $params[] = $dishId;
    }
    $sql .= ' GROUP BY u.id, u.name, u.email ORDER BY u.name, u.id';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function admin_dish_review_summary(?int $restaurantId, ?int $dishId): array
{
    $sql = 'SELECT COUNT(*) AS total, AVG(rating) AS average FROM dish_reviews WHERE 1 = 1';
    $params = [];
    if ($restaurantId !== null && $restaurantId > 0) {
        $sql .= ' AND restaurant_id = ?';
        $params[] = $restaurantId;
    }
    if ($dishId !== null && $dishId > 0) {
        $sql .= ' AND dish_id = ?';
        $params[] = $dishId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch() ?: ['total' => 0, 'average' => null];
    $total = (int) $row['total'];
    $average = $total > 0 && $row['average'] !== null ? round((float) $row['average'], 1) : null;
    return ['total' => $total, 'average' => $average];
}

function admin_dish_reviews(?int $restaurantId, ?int $dishId, ?int $rating, string $sort, ?int $userId): array
{
    $orders = [
        'newest' => 'r.created_at DESC, r.id DESC',
        'oldest' => 'r.created_at ASC, r.id ASC',
        'stars_desc' => 'r.rating DESC, r.created_at DESC, r.id DESC',
        'stars_asc' => 'r.rating ASC, r.created_at DESC, r.id DESC',
    ];
    $order = $orders[$sort] ?? $orders['newest'];
    $sql = 'SELECT r.id, r.user_id, r.rating, r.body, r.is_anonymous, r.created_at,
                   u.name, u.email, rest.id AS restaurant_id, rest.name AS restaurant_name,
                   d.name AS dish_name, d.name_es AS dish_name_es, d.is_available
            FROM dish_reviews r
            INNER JOIN users u ON u.id = r.user_id
            INNER JOIN restaurants rest ON rest.id = r.restaurant_id
            INNER JOIN dishes d ON d.id = r.dish_id
            WHERE 1 = 1';
    $params = [];
    if ($restaurantId !== null && $restaurantId > 0) {
        $sql .= ' AND r.restaurant_id = ?';
        $params[] = $restaurantId;
    }
    if ($dishId !== null && $dishId > 0) {
        $sql .= ' AND r.dish_id = ?';
        $params[] = $dishId;
    }
    if ($rating !== null && $rating >= 1 && $rating <= 5) {
        $sql .= ' AND r.rating = ?';
        $params[] = $rating;
    }
    if ($userId !== null && $userId > 0) {
        $sql .= ' AND r.user_id = ?';
        $params[] = $userId;
    }
    $sql .= ' ORDER BY ' . $order;
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function dish_review_bundle(int $restaurantId): array
{
    $summaryStmt = db()->prepare(
        'SELECT dish_id, COUNT(*) AS total, AVG(rating) AS average
         FROM dish_reviews
         WHERE restaurant_id = ?
         GROUP BY dish_id'
    );
    $summaryStmt->execute([$restaurantId]);
    $summary = [];
    foreach ($summaryStmt->fetchAll() as $row) {
        $total = (int) $row['total'];
        $summary[(int) $row['dish_id']] = [
            'total' => $total,
            'average' => $total > 0 ? round((float) $row['average'], 1) : null,
        ];
    }
    $listStmt = db()->prepare(
        'SELECT r.id, r.dish_id, r.user_id, r.rating, r.body, r.is_anonymous, r.created_at, u.name
         FROM dish_reviews r
         INNER JOIN users u ON u.id = r.user_id
         WHERE r.restaurant_id = ?
         ORDER BY r.created_at DESC, r.id DESC'
    );
    $listStmt->execute([$restaurantId]);
    $reviews = [];
    foreach ($listStmt->fetchAll() as $row) {
        $reviews[(int) $row['dish_id']][] = $row;
    }
    return ['summary' => $summary, 'reviews' => $reviews];
}

function find_restaurant_dish(int $restaurantId, int $dishId): ?array
{
    $stmt = db()->prepare('SELECT id, is_available FROM dishes WHERE id = ? AND restaurant_id = ? LIMIT 1');
    $stmt->execute([$dishId, $restaurantId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function save_dish_review(int $restaurantId, int $dishId, int $userId, int $rating, ?string $body, bool $anonymous): void
{
    db()->prepare(
        'INSERT INTO dish_reviews (restaurant_id, dish_id, user_id, rating, body, is_anonymous)
         VALUES (?, ?, ?, ?, ?, ?)'
    )->execute([$restaurantId, $dishId, $userId, $rating, $body, $anonymous ? 1 : 0]);
}

function save_review(int $restaurantId, int $userId, int $rating, ?string $body, bool $anonymous): void
{
    db()->prepare(
        'INSERT INTO reviews (restaurant_id, user_id, rating, body, is_anonymous)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([$restaurantId, $userId, $rating, $body, $anonymous ? 1 : 0]);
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
            WHERE r.is_active = 1 AND r.is_published = 1 AND ' . restaurant_plan_window_sql('r');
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

function reorder_sibling(string $table, int $restaurantId, int $id, string $direction, ?int $categoryId = null): bool
{
    if (!in_array($table, ['categories', 'dishes'], true)) {
        throw new InvalidArgumentException('Unknown table.');
    }
    if (!in_array($direction, ['up', 'down'], true)) {
        return false;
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
        return false;
    }
    $swapWith = $direction === 'up' ? $index - 1 : $index + 1;
    if (!isset($ids[$swapWith])) {
        return false;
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
    return true;
}

function actor_id(): ?int
{
    $user = current_user();
    return $user ? (int) $user['id'] : null;
}

function stamp_updated_by(string $table, int $id): void
{
    if (!in_array($table, ['restaurants', 'categories', 'dishes'], true) || $id <= 0) {
        return;
    }
    $actor = actor_id();
    if ($actor === null) {
        return;
    }
    db()->prepare('UPDATE ' . $table . ' SET updated_by = ? WHERE id = ?')->execute([$actor, $id]);
}

function record_config_change(int $restaurantId, string $area, string $action, string $subject): void
{
    $sentences = [
        'restaurant.created' => 'Created the restaurant {name}',
        'restaurant.updated' => 'Updated the restaurant {name}',
        'branding.updated' => 'Updated branding for {name}',
        'category.created' => 'Added the category {name}',
        'category.updated' => 'Updated the category {name}',
        'category.deleted' => 'Deleted the category {name}',
        'category.toggled' => 'Changed visibility of the category {name}',
        'category.moved' => 'Reordered the category {name}',
        'dish.created' => 'Added the dish {name}',
        'dish.updated' => 'Updated the dish {name}',
        'dish.deleted' => 'Deleted the dish {name}',
        'dish.toggled' => 'Changed availability of the dish {name}',
        'dish.moved' => 'Reordered the dish {name}',
    ];
    $key = $area . '.' . $action;
    if (!isset($sentences[$key]) || $restaurantId <= 0) {
        return;
    }
    $subject = trim(preg_replace('/[\r\n\x00]+/', ' ', $subject) ?? '');
    if (function_exists('mb_substr')) {
        $subject = mb_substr($subject, 0, 160);
    } else {
        $subject = substr($subject, 0, 160);
    }
    if ($subject === '') {
        $subject = 'Item';
    }
    $change = str_replace('{name}', $subject, $sentences[$key]);
    $user = current_user();
    $name = trim((string) ($user['name'] ?? ''));
    if ($name === '') {
        $name = 'System';
    }
    db()->prepare(
        'INSERT INTO change_log (restaurant_id, user_id, user_name, area, action, subject, change_text)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$restaurantId, $user ? (int) $user['id'] : null, $name, $area, $action, $subject, $change]);
}

function change_log_areas(): array
{
    return ['restaurant', 'branding', 'category', 'dish'];
}

function change_log_actions(): array
{
    return ['created', 'updated', 'deleted', 'toggled', 'moved'];
}

function change_log_filters(): array
{
    $user = trim((string) ($_GET['user'] ?? ''));
    $subject = trim((string) ($_GET['subject'] ?? ''));
    $change = trim((string) ($_GET['change'] ?? ''));
    $area = (string) ($_GET['area'] ?? '');
    $action = (string) ($_GET['action'] ?? '');
    $logged = parse_plan_date(trim((string) ($_GET['logged'] ?? '')));
    return [
        'user' => function_exists('mb_substr') ? mb_substr($user, 0, 80) : substr($user, 0, 80),
        'area' => in_array($area, change_log_areas(), true) ? $area : '',
        'action' => in_array($action, change_log_actions(), true) ? $action : '',
        'subject' => function_exists('mb_substr') ? mb_substr($subject, 0, 80) : substr($subject, 0, 80),
        'change' => function_exists('mb_substr') ? mb_substr($change, 0, 80) : substr($change, 0, 80),
        'logged' => $logged ?? '',
        'restaurant' => max(0, (int) ($_GET['restaurant'] ?? 0)),
    ];
}

function query_change_log(?int $restaurantId, array $filters): array
{
    $sql = 'SELECT c.created_at, c.user_name, c.area, c.action, c.subject, c.change_text, r.name AS restaurant_name
            FROM change_log c
            INNER JOIN restaurants r ON r.id = c.restaurant_id
            WHERE 1 = 1';
    $params = [];
    if ($restaurantId !== null) {
        $sql .= ' AND c.restaurant_id = ?';
        $params[] = $restaurantId;
    } elseif (($filters['restaurant'] ?? 0) > 0) {
        $sql .= ' AND c.restaurant_id = ?';
        $params[] = (int) $filters['restaurant'];
    }
    if (($filters['user'] ?? '') !== '') {
        $sql .= ' AND c.user_name LIKE ? ESCAPE \'\\\\\'';
        $params[] = '%' . like_escape((string) $filters['user']) . '%';
    }
    if (($filters['area'] ?? '') !== '') {
        $sql .= ' AND c.area = ?';
        $params[] = $filters['area'];
    }
    if (($filters['action'] ?? '') !== '') {
        $sql .= ' AND c.action = ?';
        $params[] = $filters['action'];
    }
    if (($filters['subject'] ?? '') !== '') {
        $sql .= ' AND c.subject LIKE ? ESCAPE \'\\\\\'';
        $params[] = '%' . like_escape((string) $filters['subject']) . '%';
    }
    if (($filters['change'] ?? '') !== '') {
        $sql .= ' AND c.change_text LIKE ? ESCAPE \'\\\\\'';
        $params[] = '%' . like_escape((string) $filters['change']) . '%';
    }
    if (($filters['logged'] ?? '') !== '') {
        $sql .= ' AND DATE(c.created_at) = ?';
        $params[] = $filters['logged'];
    }
    $sql .= ' ORDER BY c.id DESC LIMIT 200';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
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

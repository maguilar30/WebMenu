<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = config('db');
    if (!is_array($c)) {
        fail_setup('Database settings are missing from config/app.php.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        (string) ($c['host'] ?? '127.0.0.1'),
        (int) ($c['port'] ?? 3306),
        (string) ($c['name'] ?? 'webmenu'),
        (string) ($c['charset'] ?? 'utf8mb4')
    );

    try {
        $pdo = new PDO($dsn, (string) ($c['user'] ?? 'root'), (string) ($c['pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        $hint = '';
        if (config('env') === 'local' && str_contains($e->getMessage(), 'Unknown database')) {
            $hint = ' Import sql/schema.sql to create it.';
        }
        fail_setup('Could not connect to MySQL. Check that MariaDB is running and config/app.php matches your XAMPP account.' . $hint);
    }

    return $pdo;
}

function ensure_installed(): void
{
    try {
        db()->query('SELECT 1 FROM users LIMIT 1');
    } catch (PDOException) {
        fail_setup('The webmenu tables are missing. Import sql/schema.sql, then reload this page.');
    }
    ensure_category_translations();
    ensure_dish_translations();
    ensure_restaurant_translations();
    ensure_restaurant_plans();
    ensure_site_settings();
    ensure_comments();
    ensure_sent_emails();
    ensure_reviews();
    ensure_dish_reviews();
    ensure_menu_limits();
    ensure_suggestion_usage();
    ensure_plan_dates();
    ensure_restaurant_customers();
    ensure_config_audit();
    ensure_social_links();
    ensure_currency_default();
    ensure_import_enabled();
}

function ensure_social_links(): void
{
    $columns = db()->query('SHOW COLUMNS FROM restaurants')->fetchAll(PDO::FETCH_COLUMN);
    $add = [
        'social_facebook' => 'VARCHAR(255) NULL',
        'social_instagram' => 'VARCHAR(255) NULL',
        'social_tiktok' => 'VARCHAR(255) NULL',
        'social_waze' => 'VARCHAR(255) NULL',
        'social_whatsapp' => 'VARCHAR(255) NULL',
        'social_ubereats' => 'VARCHAR(255) NULL',
    ];
    $after = 'website';
    foreach ($add as $name => $type) {
        if (!in_array($name, $columns, true)) {
            db()->exec('ALTER TABLE restaurants ADD COLUMN ' . $name . ' ' . $type . ' AFTER ' . $after);
        }
        $after = $name;
    }
}

function ensure_updated_by(string $table, string $constraint): void
{
    $columns = db()->query('SHOW COLUMNS FROM ' . $table)->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('updated_by', $columns, true)) {
        db()->exec('ALTER TABLE ' . $table . ' ADD COLUMN updated_by INT UNSIGNED NULL AFTER updated_at');
    }
    $existing = db()->prepare(
        'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?'
    );
    $existing->execute([$table, $constraint]);
    if (!$existing->fetchColumn()) {
        db()->exec(
            'ALTER TABLE ' . $table . ' ADD CONSTRAINT ' . $constraint
            . ' FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL'
        );
    }
}

function ensure_config_audit(): void
{
    ensure_updated_by('restaurants', 'fk_restaurants_updated_by');
    ensure_updated_by('categories', 'fk_categories_updated_by');
    ensure_updated_by('dishes', 'fk_dishes_updated_by');
    db()->exec(
        "CREATE TABLE IF NOT EXISTS change_log (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            restaurant_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            user_name VARCHAR(120) NOT NULL,
            area ENUM('restaurant', 'branding', 'category', 'dish') NOT NULL,
            action ENUM('created', 'updated', 'deleted', 'toggled', 'moved') NOT NULL,
            subject VARCHAR(160) NOT NULL,
            change_text VARCHAR(500) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_change_log_restaurant (restaurant_id, id),
            CONSTRAINT fk_change_log_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
            CONSTRAINT fk_change_log_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function ensure_category_translations(): void
{
    $columns = db()->query('SHOW COLUMNS FROM categories')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('name_es', $columns, true)) {
        db()->exec('ALTER TABLE categories ADD COLUMN name_es VARCHAR(120) NULL AFTER name');
    }
    if (!in_array('description_es', $columns, true)) {
        db()->exec('ALTER TABLE categories ADD COLUMN description_es VARCHAR(255) NULL AFTER description');
    }
}

function ensure_dish_translations(): void
{
    $columns = db()->query('SHOW COLUMNS FROM dishes')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('name_es', $columns, true)) {
        db()->exec('ALTER TABLE dishes ADD COLUMN name_es VARCHAR(160) NULL AFTER name');
    }
    if (!in_array('description_es', $columns, true)) {
        db()->exec('ALTER TABLE dishes ADD COLUMN description_es TEXT NULL AFTER description');
    }
}

function ensure_restaurant_translations(): void
{
    $columns = db()->query('SHOW COLUMNS FROM restaurants')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('tagline_es', $columns, true)) {
        db()->exec('ALTER TABLE restaurants ADD COLUMN tagline_es VARCHAR(200) NULL AFTER tagline');
    }
    if (!in_array('description_es', $columns, true)) {
        db()->exec('ALTER TABLE restaurants ADD COLUMN description_es TEXT NULL AFTER description');
    }
}

function ensure_restaurant_plans(): void
{
    $columns = db()->query('SHOW COLUMNS FROM restaurants')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('plan', $columns, true)) {
        db()->exec("ALTER TABLE restaurants ADD COLUMN plan ENUM('free','basic','advanced','premium') NOT NULL DEFAULT 'free' AFTER is_active");
    }
}

function ensure_reviews(): void
{
    db()->exec(
        'CREATE TABLE IF NOT EXISTS reviews (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            restaurant_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            body TEXT NULL,
            is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_reviews_restaurant (restaurant_id, created_at),
            CONSTRAINT fk_reviews_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
            CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $index = db()->query("SHOW INDEX FROM reviews WHERE Key_name = 'uq_reviews_user_restaurant'")->fetch();
    if ($index) {
        db()->exec('ALTER TABLE reviews DROP INDEX uq_reviews_user_restaurant');
    }
}

function ensure_dish_reviews(): void
{
    db()->exec(
        'CREATE TABLE IF NOT EXISTS dish_reviews (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            restaurant_id INT UNSIGNED NOT NULL,
            dish_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            body TEXT NULL,
            is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_dish_reviews_dish (dish_id, created_at),
            CONSTRAINT fk_dish_reviews_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
            CONSTRAINT fk_dish_reviews_dish FOREIGN KEY (dish_id) REFERENCES dishes (id) ON DELETE CASCADE,
            CONSTRAINT fk_dish_reviews_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            CONSTRAINT chk_dish_review_rating CHECK (rating BETWEEN 1 AND 5)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function ensure_menu_limits(): void
{
    db()->exec(
        "CREATE TABLE IF NOT EXISTS plan_limits (
            plan ENUM('free', 'basic', 'advanced', 'premium') PRIMARY KEY,
            max_categories INT UNSIGNED NULL,
            max_dishes INT UNSIGNED NULL,
            max_suggestions INT UNSIGNED NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $limitColumns = db()->query('SHOW COLUMNS FROM plan_limits')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('max_suggestions', $limitColumns, true)) {
        db()->exec('ALTER TABLE plan_limits ADD COLUMN max_suggestions INT UNSIGNED NULL');
        db()->exec('UPDATE plan_limits SET max_suggestions = 30');
    }
    $defaults = [
        'free' => [1, 5],
        'basic' => [3, 15],
        'advanced' => [5, null],
        'premium' => [null, null],
    ];
    $existing = db()->query('SELECT plan FROM plan_limits')->fetchAll(PDO::FETCH_COLUMN);
    $insert = db()->prepare('INSERT INTO plan_limits (plan, max_categories, max_dishes, max_suggestions) VALUES (?, ?, ?, 30)');
    foreach ($defaults as $plan => $caps) {
        if (!in_array($plan, $existing, true)) {
            $insert->execute([$plan, $caps[0], $caps[1]]);
        }
    }

    $columns = db()->query('SHOW COLUMNS FROM restaurants')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('category_limit_mode', $columns, true)) {
        db()->exec("ALTER TABLE restaurants ADD COLUMN category_limit_mode ENUM('plan','custom','unlimited') NOT NULL DEFAULT 'plan' AFTER plan");
    }
    if (!in_array('category_limit', $columns, true)) {
        db()->exec('ALTER TABLE restaurants ADD COLUMN category_limit INT UNSIGNED NULL AFTER category_limit_mode');
    }
    if (!in_array('dish_limit_mode', $columns, true)) {
        db()->exec("ALTER TABLE restaurants ADD COLUMN dish_limit_mode ENUM('plan','custom','unlimited') NOT NULL DEFAULT 'plan' AFTER category_limit");
    }
    if (!in_array('dish_limit', $columns, true)) {
        db()->exec('ALTER TABLE restaurants ADD COLUMN dish_limit INT UNSIGNED NULL AFTER dish_limit_mode');
    }
    if (!in_array('suggestion_limit', $columns, true)) {
        db()->exec('ALTER TABLE restaurants ADD COLUMN suggestion_limit INT UNSIGNED NULL AFTER dish_limit');
    }
}

function ensure_suggestion_usage(): void
{
    $exists = db()->query("SHOW TABLES LIKE 'suggestion_usage'")->fetch();
    if ($exists) {
        $columns = db()->query('SHOW COLUMNS FROM suggestion_usage')->fetchAll(PDO::FETCH_COLUMN);
        if (in_array('restaurant_id', $columns, true)) {
            return;
        }
        db()->exec('DROP TABLE suggestion_usage');
    }
    db()->exec(
        'CREATE TABLE suggestion_usage (
            restaurant_id INT UNSIGNED NOT NULL,
            used_on DATE NOT NULL,
            request_count INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (restaurant_id, used_on),
            CONSTRAINT fk_suggestion_usage_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function ensure_currency_default(): void
{
    db()->exec("ALTER TABLE restaurants MODIFY currency_symbol VARCHAR(8) NOT NULL DEFAULT '₡'");
}

function ensure_plan_dates(): void
{
    $columns = db()->query('SHOW COLUMNS FROM restaurants')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('plan_starts_on', $columns, true)) {
        db()->exec('ALTER TABLE restaurants ADD COLUMN plan_starts_on DATE NULL AFTER dish_limit');
    }
    if (!in_array('plan_ends_on', $columns, true)) {
        db()->exec('ALTER TABLE restaurants ADD COLUMN plan_ends_on DATE NULL AFTER plan_starts_on');
    }
    db()->exec('UPDATE restaurants SET plan_starts_on = CURDATE() WHERE plan_starts_on IS NULL');
    db()->exec('UPDATE restaurants SET plan_ends_on = DATE_ADD(plan_starts_on, INTERVAL 1 YEAR) WHERE plan_ends_on IS NULL');
    db()->exec('ALTER TABLE restaurants MODIFY plan_starts_on DATE NOT NULL');
    db()->exec('ALTER TABLE restaurants MODIFY plan_ends_on DATE NOT NULL');
}

function ensure_restaurant_customers(): void
{
    db()->exec(
        'CREATE TABLE IF NOT EXISTS restaurant_customers (
            restaurant_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (restaurant_id, user_id),
            KEY idx_restaurant_customers_user (user_id),
            CONSTRAINT fk_restaurant_customers_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
            CONSTRAINT fk_restaurant_customers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function ensure_comments(): void
{
    db()->exec(
        'CREATE TABLE IF NOT EXISTS comments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            restaurant_id INT UNSIGNED NULL,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(40) NULL,
            message TEXT NOT NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reply_message TEXT NULL,
            replied_at DATETIME NULL,
            replied_by INT UNSIGNED NULL,
            KEY idx_comments_created (created_at),
            KEY idx_comments_replied (replied_at),
            KEY idx_comments_restaurant (restaurant_id, created_at),
            CONSTRAINT fk_comments_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
            CONSTRAINT fk_comments_replied_by FOREIGN KEY (replied_by) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $columns = db()->query('SHOW COLUMNS FROM comments')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('restaurant_id', $columns, true)) {
        db()->exec('ALTER TABLE comments ADD COLUMN restaurant_id INT UNSIGNED NULL AFTER id');
        db()->exec('ALTER TABLE comments ADD KEY idx_comments_restaurant (restaurant_id, created_at)');
    }
    $fk = db()->prepare(
        'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?'
    );
    $fk->execute(['comments', 'fk_comments_restaurant']);
    if (!$fk->fetchColumn()) {
        db()->exec(
            'ALTER TABLE comments ADD CONSTRAINT fk_comments_restaurant
             FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE'
        );
    }
}

function ensure_sent_emails(): void
{
    db()->exec(
        'CREATE TABLE IF NOT EXISTS sent_emails (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            sent_by INT UNSIGNED NULL,
            from_email VARCHAR(190) NOT NULL,
            from_name VARCHAR(120) NOT NULL,
            to_email VARCHAR(190) NOT NULL,
            bcc_recipients MEDIUMTEXT NOT NULL,
            subject VARCHAR(190) NOT NULL,
            body_text MEDIUMTEXT NOT NULL,
            body_html MEDIUMTEXT NOT NULL,
            status VARCHAR(20) NOT NULL,
            recipient_count INT UNSIGNED NOT NULL,
            sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_sent_emails_sent (sent_at),
            CONSTRAINT fk_sent_emails_user FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function ensure_site_settings(): void
{
    db()->exec(
        'CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(40) PRIMARY KEY,
            setting_value VARCHAR(255) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function ensure_import_enabled(): void
{
    $columns = db()->query('SHOW COLUMNS FROM restaurants')->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('import_enabled', $columns, true)) {
        return;
    }
    db()->exec('ALTER TABLE restaurants ADD COLUMN import_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER suggestion_limit');
    db()->exec("UPDATE restaurants SET import_enabled = 1 WHERE plan = 'premium'");
}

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

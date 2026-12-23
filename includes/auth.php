<?php
declare(strict_types=1);

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE && session_name() === 'webmenu_sid') {
        return;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $secure = request_is_https();
    $save = APP_ROOT . '/storage/sessions';
    if (!is_dir($save)) {
        @mkdir($save, 0700, true);
    }
    if (is_dir($save) && is_writable($save)) {
        session_save_path($save);
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.cookie_secure', $secure ? '1' : '0');
    // Path "/" so the cookie comes back for an install in a subfolder such as
    // /WebMenu82/. A cookie limited to that folder is dropped when the path
    // does not match exactly, and the next submit looks like an expired form.
    ini_set('session.cookie_path', '/');

    session_name('webmenu_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (isset($_COOKIE['webmenu'])) {
        expire_cookie('webmenu', '/');
        $base = web_base();
        if ($base !== '') {
            expire_cookie('webmenu', $base);
            expire_cookie('webmenu', $base . '/');
        }
    }

    if (@session_start() !== true) {
        fail_setup('PHP could not save the login session. Make the storage/sessions folder writable (permission 700) and try again.');
    }
}

function expire_cookie(string $name, string $path): void
{
    setcookie($name, '', [
        'expires' => time() - 42000,
        'path' => $path === '' ? '/' : $path,
        'secure' => request_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function current_user(bool $refresh = false): ?array
{
    static $loaded = false;
    static $user = null;
    if ($refresh) {
        $loaded = false;
        $user = null;
    }
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id) && !is_string($id)) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT u.*, r.name AS restaurant_name, r.slug AS restaurant_slug, r.plan AS restaurant_plan,
                r.is_active AS restaurant_active, r.is_published AS restaurant_published,
                r.import_enabled AS restaurant_import_enabled
         FROM users u
         LEFT JOIN restaurants r ON r.id = u.restaurant_id
         WHERE u.id = ?
         LIMIT 1'
    );
    $stmt->execute([(int) $id]);
    $row = $stmt->fetch();
    if (!$row || !(int) $row['is_active']) {
        unset($_SESSION['user_id']);
        return null;
    }
    $user = $row;
    return $user;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    current_user(true);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => (string) $params['path'],
            'domain' => (string) $params['domain'],
            'secure' => (bool) $params['secure'],
            'httponly' => (bool) $params['httponly'],
            'samesite' => (string) ($params['samesite'] ?? 'Lax'),
        ]);
    }
    session_destroy();
}

function require_login(): array
{
    header('Cache-Control: no-store, private');
    $user = current_user();
    if (!$user) {
        $next = safe_next(request_path());
        $location = url('/login.php');
        if ($next !== null) {
            $location .= '?next=' . rawurlencode($next);
        }
        redirect($location);
    }
    return $user;
}

function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        abort_page(403, 'Not available', 'Your account cannot open this page.', 'page.notAvailable', 'err.notAvailable');
    }
    return $user;
}

/**
 * @return array{0: array, 1: array}
 */
function require_restaurant_admin(): array
{
    $user = require_role('restaurant_admin');
    $restaurantId = (int) ($user['restaurant_id'] ?? 0);
    $restaurant = $restaurantId > 0 ? find_restaurant($restaurantId) : null;
    if (!$restaurant) {
        abort_page(403, 'No restaurant', 'This account is not assigned to a restaurant.', 'page.noRestaurant', 'err.noRestaurant');
    }
    return [$user, $restaurant];
}

function login_is_throttled(string $email): bool
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE email = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)'
    );
    $stmt->execute([$email]);
    return (int) $stmt->fetchColumn() >= 8;
}

function record_login_failure(string $email): void
{
    $stmt = db()->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)');
    $stmt->execute([$email, client_ip()]);
}

function clear_login_failures(string $email): void
{
    $stmt = db()->prepare(
        'DELETE FROM login_attempts WHERE email = ? OR attempted_at < (NOW() - INTERVAL 1 DAY)'
    );
    $stmt->execute([$email]);
}

/**
 * @return array{ok: bool, error?: string, user?: array}
 */
function attempt_login(string $email, string $password): array
{
    $email = normalize_email($email);
    if (login_is_throttled($email)) {
        return ['ok' => false, 'error' => 'Too many sign-in attempts. Wait 15 minutes and try again.'];
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    $hash = is_array($user) ? (string) $user['password_hash'] : '';
    if (!$user || $hash === '' || !password_verify($password, $hash)) {
        record_login_failure($email);
        return ['ok' => false, 'error' => 'Those credentials do not match an account.'];
    }
    if (!(int) $user['is_active']) {
        return ['ok' => false, 'error' => 'This account is disabled. Ask a system admin to turn it back on.'];
    }
    if ($user['role'] === 'restaurant_admin' && empty($user['restaurant_id'])) {
        return ['ok' => false, 'error' => 'This restaurant account is not linked to a restaurant.'];
    }
    clear_login_failures($email);
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        set_password((int) $user['id'], $password);
    }
    login_user($user);
    return ['ok' => true, 'user' => $user];
}

function set_password(int $userId, string $password): void
{
    $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
}

function email_taken(string $email, ?int $ignoreId = null): bool
{
    $sql = 'SELECT id FROM users WHERE email = ?';
    $params = [$email];
    if ($ignoreId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $ignoreId;
    }
    $sql .= ' LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (bool) $stmt->fetch();
}

function create_password_reset(int $userId): string
{
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $delete = db()->prepare('DELETE FROM password_resets WHERE user_id = ?');
    $delete->execute([$userId]);
    $insert = db()->prepare(
        'INSERT INTO password_resets (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
    );
    $insert->execute([$userId, $hash]);
    return $token;
}

function find_reset_user(string $token): ?array
{
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT u.*
         FROM password_resets pr
         JOIN users u ON u.id = pr.user_id
         WHERE pr.token_hash = ? AND pr.expires_at > NOW() AND u.is_active = 1
         LIMIT 1'
    );
    $stmt->execute([hash('sha256', $token)]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function delete_password_resets(int $userId): void
{
    $stmt = db()->prepare('DELETE FROM password_resets WHERE user_id = ?');
    $stmt->execute([$userId]);
}

function consume_reset(string $token): void
{
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        return;
    }
    $stmt = db()->prepare('DELETE FROM password_resets WHERE token_hash = ?');
    $stmt->execute([hash('sha256', $token)]);
}

function count_active_system_admins(?int $exceptId = null): int
{
    $sql = "SELECT COUNT(*) FROM users WHERE role = 'system_admin' AND is_active = 1";
    $params = [];
    if ($exceptId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $exceptId;
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

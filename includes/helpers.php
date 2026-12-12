<?php
declare(strict_types=1);

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fail_setup(string $message): never
{
    http_response_code(500);
    $body = h($message);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>WebMenu setup</title></head><body style="font-family:Segoe UI,sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem;line-height:1.5"><h1>WebMenu needs a database</h1><p>' . $body . '</p></body></html>';
    exit;
}

function web_base(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $configured = config('base_url');
    if (is_string($configured) && $configured !== '') {
        $base = rtrim($configured, '/');
        return $base;
    }

    if (PHP_SAPI === 'cli' || empty($_SERVER['SCRIPT_NAME']) || empty($_SERVER['SCRIPT_FILENAME'])) {
        $base = '';
        return $base;
    }

    $root = str_replace('\\', '/', (string) realpath(APP_ROOT));
    $file = str_replace('\\', '/', (string) realpath((string) $_SERVER['SCRIPT_FILENAME']));
    $scriptName = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);

    if ($root === '' || $file === '' || !str_starts_with(strtolower($file), strtolower($root))) {
        $base = '';
        return $base;
    }

    $relative = substr($file, strlen($root));
    if ($relative === '' || $relative[0] !== '/') {
        $base = '';
        return $base;
    }

    $nameLower = strtolower($scriptName);
    $relativeLower = strtolower($relative);
    if (str_ends_with($nameLower, $relativeLower)) {
        $base = rtrim(substr($scriptName, 0, -strlen($relative)), '/');
        return $base;
    }

    $base = '';
    return $base;
}

function url(string $path): string
{
    if ($path === '') {
        $path = '/';
    }
    if (!str_starts_with($path, '/')) {
        $path = '/' . $path;
    }
    $base = web_base();
    return ($base === '' ? '' : $base) . $path;
}

function asset(string $path): string
{
    $relative = ltrim($path, '/');
    $full = APP_ROOT . '/' . $relative;
    $version = is_file($full) ? (string) filemtime($full) : '1';
    return url('/' . $relative) . '?v=' . $version;
}

function upload_url(string $relative): string
{
    $relative = ltrim(str_replace('\\', '/', $relative), '/');
    $url = url('/uploads/' . $relative);
    $full = APP_ROOT . '/uploads/' . $relative;
    if (is_file($full)) {
        $url .= '?v=' . filemtime($full);
    }
    return $url;
}

function menu_path(string $slug): string
{
    return '/m/' . rawurlencode($slug);
}

function request_is_https(): bool
{
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    if ($https !== '' && $https !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    $proto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    if ($proto === 'https' || str_ends_with($proto, ',https')) {
        return true;
    }
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on';
}

function absolute_url(string $path): string
{
    $scheme = request_is_https() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url($path);
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function post(string $key, string $default = ''): string
{
    if (!isset($_POST[$key]) || is_array($_POST[$key])) {
        return $default;
    }
    return trim((string) $_POST[$key]);
}

function post_bool(string $key): bool
{
    return isset($_POST[$key]) && (string) $_POST[$key] !== '' && (string) $_POST[$key] !== '0';
}

function plain(string $value, int $max): string
{
    $value = trim(strip_tags($value));
    if (strlen($value) > $max) {
        $value = substr($value, 0, $max);
    }
    return $value;
}

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return substr($ip, 0, 45);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function flash(string $type, string $message): void
{
    if (!isset($_SESSION['flashes']) || !is_array($_SESSION['flashes'])) {
        $_SESSION['flashes'] = [];
    }
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function pull_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

function safe_next(string $next): ?string
{
    $next = trim($next);
    if ($next === '' || !str_starts_with($next, '/') || str_starts_with($next, '//')) {
        return null;
    }
    if (preg_match('/[\r\n\\\\]/', $next) === 1) {
        return null;
    }
    $base = web_base();
    if ($base !== '' && $next !== $base && !str_starts_with($next, $base . '/')) {
        return null;
    }
    return $next;
}

function slugify(string $text): string
{
    $text = trim($text);
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($converted) && $converted !== '') {
            $text = $converted;
        }
    }
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    $text = trim($text, '-');
    if ($text === '') {
        $text = 'restaurant';
    }
    return substr($text, 0, 80);
}

function valid_slug(string $slug): bool
{
    return strlen($slug) <= 80 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1;
}

function valid_hex_color(string $color): bool
{
    return preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1;
}

function contrast_ink(string $hex): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) !== 6) {
        return '#fffdf8';
    }
    $r = hexdec(substr($hex, 0, 2));
    $g = hexdec(substr($hex, 2, 2));
    $b = hexdec(substr($hex, 4, 2));
    $luma = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    return $luma > 0.64 ? '#1c1612' : '#fffdf8';
}

function normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function validate_email(string $email): ?string
{
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) {
        return 'Enter a valid email address.';
    }
    return null;
}

function validate_password(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Use at least 8 characters.';
    }
    if (strlen($password) > 200) {
        return 'That password is too long.';
    }
    return null;
}

function parse_price(string $raw): ?string
{
    $raw = trim(str_replace(['$', '€', '£', ' '], '', $raw));
    if ($raw === '') {
        return null;
    }
    if (str_contains($raw, ',') && str_contains($raw, '.')) {
        $raw = str_replace(',', '', $raw);
    } elseif (str_contains($raw, ',')) {
        $raw = str_replace(',', '.', $raw);
    }
    if (preg_match('/^\d+(\.\d{1,2})?$/', $raw) !== 1) {
        return null;
    }
    if ((float) $raw > 999999.99) {
        return null;
    }
    return number_format((float) $raw, 2, '.', '');
}

function money(string $symbol, mixed $amount): string
{
    return $symbol . number_format((float) $amount, 2);
}

function initial(string $name): string
{
    $name = trim($name);
    if ($name === '') {
        return '?';
    }
    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(mb_substr($name, 0, 1));
    }
    return strtoupper(substr($name, 0, 1));
}

function role_label(string $role): string
{
    return match ($role) {
        'system_admin' => 'System admin',
        'restaurant_admin' => 'Restaurant admin',
        default => 'Registered user',
    };
}

function home_for(array $user): string
{
    return match ($user['role'] ?? '') {
        'system_admin' => url('/system/index.php'),
        'restaurant_admin' => url('/admin/index.php'),
        default => url('/index.php'),
    };
}

function checked(bool $on): string
{
    return $on ? ' checked' : '';
}

function selected(bool $on): string
{
    return $on ? ' selected' : '';
}

function like_escape(string $value): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}

function safe_website(?string $url): ?string
{
    if ($url === null || trim($url) === '') {
        return null;
    }
    $parts = parse_url($url);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return null;
    }
    return $url;
}

function tel_href(string $phone): string
{
    $clean = preg_replace('/[^0-9+]/', '', $phone) ?? '';
    return 'tel:' . $clean;
}

function field_error(array $errors, string $key): string
{
    if (empty($errors[$key])) {
        return '';
    }
    $id = preg_replace('/[^a-z0-9_-]/i', '', $key) ?? 'field';
    return '<p class="field-error" id="err-' . $id . '">' . h((string) $errors[$key]) . '</p>';
}

function invalid_attr(array $errors, string $key): string
{
    if (!isset($errors[$key])) {
        return '';
    }
    $id = preg_replace('/[^a-z0-9_-]/i', '', $key) ?? 'field';
    return ' aria-invalid="true" aria-describedby="err-' . $id . '"';
}

function request_path(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $path = parse_url($uri, PHP_URL_PATH);
    $query = parse_url($uri, PHP_URL_QUERY);
    $target = is_string($path) ? $path : '';
    if (is_string($query) && $query !== '') {
        $target .= '?' . $query;
    }
    return $target;
}

<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    echo 'WebMenu needs PHP 8.2 or newer.';
    exit;
}

function config(?string $key = null, mixed $default = null): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $loaded = require APP_ROOT . '/config/app.php';
        $cfg = is_array($loaded) ? $loaded : [];
    }
    if ($key === null) {
        return $cfg;
    }
    return $cfg[$key] ?? $default;
}

require_once APP_ROOT . '/includes/helpers.php';
require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/mail.php';
require_once APP_ROOT . '/includes/ai.php';
require_once APP_ROOT . '/includes/data.php';
require_once APP_ROOT . '/includes/uploads.php';
require_once APP_ROOT . '/includes/menu_import.php';
require_once APP_ROOT . '/includes/layout.php';

date_default_timezone_set('UTC');
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, private, must-revalidate');
header('Pragma: no-cache');
header('X-LiteSpeed-Cache-Control: no-cache');

start_session();
ensure_installed();

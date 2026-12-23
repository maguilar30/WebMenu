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
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<link rel="icon" href="' . h(asset('favicon.ico')) . '">';
    echo '<title data-i18n="setup.title">WebMenu setup</title></head>';
    echo '<body style="font-family:Segoe UI,sans-serif;max-width:40rem;margin:3rem auto;padding:0 1rem;line-height:1.5">';
    echo '<div style="display:flex;justify-content:flex-end;margin-bottom:1rem">' . lang_switch_html() . '</div>';
    echo '<h1 data-i18n="setup.needsDb">WebMenu needs a database</h1>';
    echo '<p' . i18n_for_message($message) . '>' . $body . '</p>';
    echo '<script src="' . h(asset('assets/js/i18n.js')) . '"></script>';
    echo '</body></html>';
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

function reviews_path(string $slug): string
{
    return menu_path($slug) . '/reviews';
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

function flash(string $type, string $message, string $key = '', array $vars = []): void
{
    if (!isset($_SESSION['flashes']) || !is_array($_SESSION['flashes'])) {
        $_SESSION['flashes'] = [];
    }
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message, 'key' => $key, 'vars' => $vars];
}

function flash_mail_sent(): void
{
    flash('info', 'The email was sent. Check the spam folder.', 'flash.mailSent');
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
    $raw = trim(str_replace(['₡', '$', '€', '£', ' '], '', $raw));
    if ($raw === '') {
        return null;
    }
    if (str_contains($raw, ',') && str_contains($raw, '.')) {
        $raw = str_replace(',', '', $raw);
    } elseif (str_contains($raw, ',')) {
        $raw = str_replace(',', '.', $raw);
    } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $raw) === 1) {
        $raw = str_replace('.', '', $raw);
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

function role_key(string $role): string
{
    return match ($role) {
        'system_admin' => 'role.system',
        'restaurant_admin' => 'role.restaurant',
        default => 'role.user',
    };
}

function role_html(string $role): string
{
    return '<span data-i18n="' . h(role_key($role)) . '">' . h(role_label($role)) . '</span>';
}

function bilingual_attrs(?string $en, ?string $es, bool $optional = false): string
{
    $english = trim((string) $en);
    $spanish = trim((string) $es);
    $html = ' data-lang-text data-en="' . h($english) . '" data-es="' . h($spanish) . '"';
    if ($optional) {
        $html .= ' data-lang-optional';
    }
    return $html;
}

function bilingual_text(?string $en, ?string $es): string
{
    $english = trim((string) $en);
    return $english !== '' ? $english : trim((string) $es);
}

function i18n(string $key, array $opts = []): string
{
    $html = ' data-i18n="' . h($key) . '"';
    if (isset($opts['count'])) {
        $html .= ' data-i18n-count="' . (int) $opts['count'] . '"';
    }
    if (isset($opts['date'])) {
        $html .= ' data-i18n-date="' . h((string) $opts['date']) . '"';
    }
    if (isset($opts['datetime'])) {
        $html .= ' data-i18n-datetime="' . h((string) $opts['datetime']) . '"';
    }
    if (!empty($opts['vars']) && is_array($opts['vars'])) {
        $json = json_encode($opts['vars'], JSON_UNESCAPED_UNICODE);
        $html .= ' data-i18n-vars="' . h($json === false ? '{}' : $json) . '"';
    }
    return $html;
}

function i18n_placeholder(string $key): string
{
    return ' data-i18n-placeholder="' . h($key) . '"';
}

function i18n_title(string $key): string
{
    return ' data-i18n-title="' . h($key) . '"';
}

function i18n_aria(string $key, array $vars = []): string
{
    $html = ' data-i18n-aria="' . h($key) . '"';
    if ($vars !== []) {
        $json = json_encode($vars, JSON_UNESCAPED_UNICODE);
        $html .= ' data-i18n-vars="' . h($json === false ? '{}' : $json) . '"';
    }
    return $html;
}

function i18n_confirm(string $key): string
{
    return ' data-i18n-confirm="' . h($key) . '"';
}

function lang_switch_html(): string
{
    return '<div class="lang-switch"><label class="sr-only" for="lang" data-i18n="lang.label">Language</label>'
        . sidebar_icon('language')
        . '<select id="lang" data-lang>'
        . '<option value="es" selected>Español</option>'
        . '<option value="en">English</option>'
        . '</select></div>';
}

function i18n_message_key(string $message): ?string
{
    static $map = [
        'Enter a valid email address.' => 'err.email',
        'Use at least 8 characters.' => 'err.passwordShort',
        'That password is too long.' => 'err.passwordLong',
        'Those passwords do not match.' => 'err.passwordMismatch',
        'Enter your email and password.' => 'err.loginRequired',
        'Those credentials do not match an account.' => 'err.credentials',
        'Too many sign-in attempts. Wait 15 minutes and try again.' => 'err.throttled',
        'This account is disabled. Ask a system admin to turn it back on.' => 'err.disabled',
        'This restaurant account is not linked to a restaurant.' => 'err.unlinked',
        'Enter your name (120 characters or fewer).' => 'err.yourName',
        'An account with that email already exists.' => 'err.emailTaken',
        'Another account already uses that email.' => 'err.emailUsed',
        'The current password is not right.' => 'err.currentPassword',
        'Enter a category name (120 characters or fewer).' => 'err.categoryName',
        'Keep the Spanish name to 120 characters or fewer.' => 'err.categoryNameEs',
        'Keep the description to 255 characters or fewer.' => 'err.categoryDescription',
        'Keep the Spanish description to 255 characters or fewer.' => 'err.categoryDescriptionEs',
        'That category is not on this menu.' => 'err.categoryMissing',
        'Enter a dish name (160 characters or fewer).' => 'err.dishName',
        'Keep the Spanish name to 160 characters or fewer.' => 'err.dishNameEs',
        'Keep the description to 4000 characters or fewer.' => 'err.description',
        'Keep the Spanish description to 4000 characters or fewer.' => 'err.dishDescriptionEs',
        'Enter a price.' => 'err.price',
        'Enter a price like 12.50.' => 'err.priceFormat',
        'Enter a price like 12.50, or leave it blank.' => 'err.priceOptional',
        'Choose a category from this restaurant.' => 'err.categoryChoice',
        'Enter the restaurant name (160 characters or fewer).' => 'err.restaurantName',
        'Use lowercase letters, numbers, and hyphens only.' => 'err.slug',
        'That public link is already used by another restaurant.' => 'err.slugTakenOther',
        'That public link is already used.' => 'err.slugTaken',
        'Keep the tagline to 200 characters or fewer.' => 'err.tagline',
        'Keep the Spanish tagline to 200 characters or fewer.' => 'err.taglineEs',
        'Keep the phone number to 40 characters or fewer.' => 'err.phone',
        'Enter a valid public email, or leave it blank.' => 'err.publicEmail',
        'Keep the address to 255 characters or fewer.' => 'err.address',
        'Enter a full http:// or https:// address, or leave it blank.' => 'err.website',
        'Enter a facebook.com, fb.com, or fb.me address, or leave it blank.' => 'err.facebook',
        'Enter an instagram.com address, or leave it blank.' => 'err.instagram',
        'Enter a tiktok.com address, or leave it blank.' => 'err.tiktok',
        'Enter a waze.com address, or leave it blank.' => 'err.waze',
        'Enter a wa.me or whatsapp.com address, or leave it blank.' => 'err.whatsapp',
        'Enter an ubereats.com address, or leave it blank.' => 'err.ubereats',
        'Enter a symbol such as ₡ or $.' => 'err.currency',
        'Choose a color.' => 'err.color',
        'Choose Free, Basic, Advanced, or Premium.' => 'err.plan',
        'Enter the date this plan begins.' => 'err.planStarts',
        'Enter the date this plan finishes.' => 'err.planEnds',
        'The plan must finish on or after the day it begins.' => 'err.planOrder',
        'Choose a rating from 1 to 5.' => 'err.rating',
        'Keep the comment to 1000 characters or fewer.' => 'err.reviewBody',
        'Enter a comment (2000 characters or fewer).' => 'err.commentBody',
        'Please wait before sending another comment.' => 'err.commentWait',
        'Write a reply (4000 characters or fewer).' => 'err.commentReply',
        'That comment could not be found.' => 'err.commentMissing',
        'The reply email could not be sent.' => 'err.commentMail',
        'Enter the owner name.' => 'err.ownerName',
        'That email is already used.' => 'err.emailUsedShort',
        'Enter a name (120 characters or fewer).' => 'err.userName',
        'Choose a role.' => 'err.role',
        'Choose the restaurant this admin will manage.' => 'err.restaurantChoice',
        'Choose an available restaurant.' => 'err.restaurantJoin',
        'Keep at least one active system admin.' => 'err.keepAdmin',
        'Enter a title (160 characters or fewer).' => 'err.adTitle',
        'Add an image.' => 'err.adImage',
        'Upload folder is not valid.' => 'err.uploadFolder',
        'The upload did not finish. Try again.' => 'err.uploadIncomplete',
        'Use an image up to 5 MB.' => 'err.uploadSize',
        'Use a JPG, PNG, WEBP, or GIF image.' => 'err.uploadType',
        'That image is too large. Use one under 8000 pixels on each side.' => 'err.uploadPixels',
        'The upload folder could not be created.' => 'err.uploadCreate',
        'The image could not be saved.' => 'err.uploadSave',
        'Choose a menu file to import.' => 'import.chooseFile',
        'Use a PDF, Word, text, CSV, spreadsheet, or image file.' => 'import.badType',
        'Use a file up to 8 MB.' => 'import.badSize',
        'The menu file could not be read. Try another file.' => 'import.unreadable',
        'No menu text could be read from that file. Try a photo or a text PDF.' => 'import.emptyFile',
        'No menu items were found in that file.' => 'import.noItems',
        'The import could not be created. Try again.' => 'import.failed',
        'Review the imported menu before saving.' => 'import.needReview',
        'The import could not be saved. Try again.' => 'import.saveFailed',
        'Check the highlighted fields and try again.' => 'import.checkFields',
        'Menu import is turned off for this restaurant.' => 'import.disabled',
        'Add an OpenAI API key before using suggestions.' => 'suggest.noKey',
        'The OpenAI account has no credits left. Add credits and try again.' => 'suggest.billing',
        'Too many suggestions today. Try again tomorrow.' => 'suggest.limited',
        'Account details saved.' => 'flash.savedAccount',
        'Password updated.' => 'flash.passwordUpdated',
        'Your account is ready. You can browse every published menu.' => 'flash.registered',
        'Your account is ready, but the welcome email could not be sent.' => 'flash.welcomeMailFailed',
        'The reset email could not be sent. Use a mailbox on this domain as the From address, or ask a system admin to set the password.' => 'flash.resetMailFailed',
        'If an account uses that email, a reset link is ready and expires in one hour.' => 'flash.resetLocal',
        'If an account uses that email, we sent a reset link. It expires in one hour. Check the spam folder.' => 'flash.resetSent',
        'The email was sent. Check the spam folder.' => 'flash.mailSent',
        'Write a subject (160 characters or fewer).' => 'mail.subjectRequired',
        'Write a message (4000 characters or fewer).' => 'mail.messageRequired',
        'Choose who should receive this email.' => 'mail.chooseAudience',
        'Choose a restaurant.' => 'mail.chooseRestaurant',
        'Choose at least one restaurant admin.' => 'mail.chooseAdmins',
        'That restaurant has no active admins.' => 'mail.noRestaurantAdmins',
        'There are no active restaurant admins.' => 'mail.noAdmins',
        'The email could not be sent.' => 'flash.mailFailed',
        'Your password is updated. Log in with the new one.' => 'flash.passwordResetLogin',
        'That advertisement was not found.' => 'flash.adMissing',
        'Advertisement saved.' => 'flash.adSaved',
        'Advertisement added.' => 'flash.adAdded',
        'Advertisement deleted.' => 'flash.adDeleted',
        'Removed from the carousel.' => 'flash.adHidden',
        'Showing in the carousel.' => 'flash.adShown',
        'That user was not found.' => 'flash.userMissing',
        'User deleted.' => 'flash.userDeleted',
        'Password reset. Share the new password with that person.' => 'flash.userPassword',
        'User saved.' => 'flash.userSaved',
        'User created.' => 'flash.userCreated',
        'That restaurant was not found.' => 'flash.restaurantMissing',
        'Restaurant deleted, including its menu and owner accounts.' => 'flash.restaurantDeleted',
        'Restaurant saved.' => 'flash.restaurantSaved',
        'Restaurant created.' => 'flash.restaurantCreated',
        'The restaurant was created, but the email to the owner could not be sent.' => 'flash.ownerMailFailed',
        'Add a category before adding dishes.' => 'flash.needCategory',
        'That dish is not on this menu.' => 'flash.dishMissing',
        'That dish is unavailable.' => 'flash.dishUnavailable',
        'Dish saved.' => 'flash.dishSaved',
        'Dish added.' => 'flash.dishAdded',
        'Branding saved. The public link changed, so print a new QR code.' => 'flash.brandSavedLink',
        'Branding saved.' => 'flash.brandSaved',
        'Dish deleted.' => 'flash.dishDeleted',
        'Category deleted.' => 'flash.categoryDeleted',
        'Category saved.' => 'flash.categorySaved',
        'Category added.' => 'flash.categoryAdded',
        'This restaurant already has the maximum number of categories.' => 'limits.categoryFull',
        'This restaurant already has the maximum number of dishes.' => 'limits.dishFull',
        'Enter a whole number from 0 to 100000, or choose no limit.' => 'limits.badNumber',
        'Enter a whole number from 0 to 100000, or leave it blank.' => 'limits.suggestionNumber',
        'Menu limits saved.' => 'flash.limitsSaved',
        'PHP could not save the login session. Make the storage/sessions folder writable (permission 700) and try again.' => 'setup.session',
        'Database settings are missing from config/app.php.' => 'setup.dbSettings',
        'Could not connect to MySQL. Check that MariaDB is running and config/app.php matches your XAMPP account.' => 'setup.dbConnect',
        'Could not connect to MySQL. Check that MariaDB is running and config/app.php matches your XAMPP account. Import sql/schema.sql to create it.' => 'setup.dbConnectHint',
        'The webmenu tables are missing. Import sql/schema.sql, then reload this page.' => 'setup.tables',
    ];
    return $map[$message] ?? null;
}

function i18n_for_message(string $message): string
{
    if (preg_match('/^That file is larger than this server\'s upload limit \((.+)\)\. Use a smaller image, or raise that limit to at least 8M\.$/', $message, $match) === 1) {
        return i18n('err.uploadLimit', ['vars' => ['limit' => $match[1]]]);
    }
    if (preg_match('/^That file is larger than this server\'s upload limit \((.+)\)\. Use a smaller file, or raise that limit to at least 8M\.$/', $message, $match) === 1) {
        return i18n('err.uploadLimit', ['vars' => ['limit' => $match[1]]]);
    }
    if (preg_match('/^Imported (\d+) categories and (\d+) dishes\.(?: Skipped (\d+) duplicate dishes and (\d+) items over the limit\.)?$/', $message, $match) === 1) {
        return i18n('flash.importSaved', ['vars' => [
            'categories' => $match[1],
            'dishes' => $match[2],
            'duplicates' => $match[3] ?? '0',
            'limits' => $match[4] ?? '0',
        ]]);
    }
    $key = i18n_message_key($message);
    return $key === null ? '' : i18n($key);
}

function home_for(array $user): string
{
    return match ($user['role'] ?? '') {
        'system_admin' => url('/system/index.php'),
        'restaurant_admin' => url('/admin/index.php'),
        default => url('/index.php'),
    };
}

function restaurant_plans(): array
{
    return ['free', 'basic', 'advanced', 'premium'];
}

function restaurant_plan(?string $plan): string
{
    $plan = strtolower(trim((string) $plan));
    return in_array($plan, restaurant_plans(), true) ? $plan : 'free';
}

function default_plan_period(): array
{
    $start = new DateTimeImmutable('today');
    return [
        'start' => $start->format('Y-m-d'),
        'end' => $start->modify('+1 year')->format('Y-m-d'),
    ];
}

function parse_plan_date(string $value): ?string
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        return null;
    }
    return $value;
}

function restaurant_plan_day(array $restaurant, string $key): string
{
    return substr((string) ($restaurant[$key] ?? ''), 0, 10);
}

function restaurant_plan_is_current(array $restaurant, ?string $today = null): bool
{
    return restaurant_plan_status($restaurant, $today) === 'current';
}

function restaurant_plan_status(array $restaurant, ?string $today = null): string
{
    $today = $today ?? (new DateTimeImmutable('today'))->format('Y-m-d');
    $start = restaurant_plan_day($restaurant, 'plan_starts_on');
    $end = restaurant_plan_day($restaurant, 'plan_ends_on');
    if ($start === '' || $end === '' || $today > $end) {
        return 'finished';
    }
    if ($today < $start) {
        return 'upcoming';
    }
    return 'current';
}

function restaurant_is_public(array $restaurant): bool
{
    return (int) ($restaurant['is_active'] ?? 0) === 1
        && (int) ($restaurant['is_published'] ?? 0) === 1
        && restaurant_plan_is_current($restaurant);
}

function restaurant_plan_window_sql(string $alias = ''): string
{
    if ($alias !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias) !== 1) {
        throw new InvalidArgumentException('Unknown table alias.');
    }
    $prefix = $alias === '' ? '' : $alias . '.';
    return $prefix . 'plan_starts_on <= CURDATE() AND ' . $prefix . 'plan_ends_on >= CURDATE()';
}

function restaurant_public_state(array $restaurant): string
{
    if ((int) ($restaurant['is_active'] ?? 0) !== 1) {
        return 'suspended';
    }
    if ((int) ($restaurant['is_published'] ?? 0) !== 1) {
        return 'unpublished';
    }
    if (!restaurant_plan_is_current($restaurant)) {
        return 'outside';
    }
    return 'live';
}

function restaurant_accepts_reviews(array $restaurant): bool
{
    return in_array(restaurant_plan(isset($restaurant['plan']) ? (string) $restaurant['plan'] : null), ['advanced', 'premium'], true);
}

function restaurant_import_enabled(array $restaurant): bool
{
    if (array_key_exists('import_enabled', $restaurant)) {
        return (int) $restaurant['import_enabled'] === 1;
    }
    if (array_key_exists('restaurant_import_enabled', $restaurant)) {
        return (int) $restaurant['restaurant_import_enabled'] === 1;
    }
    return restaurant_plan(isset($restaurant['plan']) ? (string) $restaurant['plan'] : null) === 'premium';
}

function parse_menu_cap(string $raw, bool $unlimited): array
{
    if ($unlimited) {
        return ['value' => null, 'error' => null];
    }
    $raw = trim($raw);
    if ($raw === '' || preg_match('/^\d+$/', $raw) !== 1 || (int) $raw > 100000) {
        return ['value' => null, 'error' => 'Enter a whole number from 0 to 100000, or choose no limit.'];
    }
    return ['value' => (int) $raw, 'error' => null];
}

function suggestion_usage_html(int $used, ?int $cap): string
{
    if ($cap === 0) {
        return '';
    }
    $usedText = (string) $used;
    if ($cap === null) {
        return '<p class="help" data-suggest-usage' . i18n('suggest.usageOpen', ['vars' => ['used' => $usedText]]) . '>' . h($usedText) . ' suggestions used today, with no limit</p>';
    }
    $max = (string) $cap;
    return '<p class="help" data-suggest-usage' . i18n('suggest.usage', ['vars' => ['used' => $usedText, 'max' => $max]]) . '>' . h($usedText) . ' of ' . h($max) . ' suggestions used today</p>';
}

function menu_capacity_html(array $capacity): string
{
    if ($capacity['cap'] === null) {
        $used = (string) $capacity['used'];
        return '<p class="help"' . i18n('limits.usageOpen', ['vars' => ['used' => $used]]) . '>' . h($used) . ' in use, with no limit</p>';
    }
    $used = (string) $capacity['used'];
    $max = (string) $capacity['cap'];
    return '<p class="help"' . i18n('limits.usage', ['vars' => ['used' => $used, 'max' => $max]]) . '>' . h($used) . ' of ' . h($max) . ' in use</p>';
}

function user_can_write_review(?array $user): bool
{
    return $user !== null && ($user['role'] ?? '') === 'user';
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

function social_networks(): array
{
    return [
        'facebook' => ['label' => 'Facebook', 'hosts' => ['facebook.com', 'fb.com', 'fb.me']],
        'instagram' => ['label' => 'Instagram', 'hosts' => ['instagram.com']],
        'tiktok' => ['label' => 'TikTok', 'hosts' => ['tiktok.com']],
        'waze' => ['label' => 'Waze', 'hosts' => ['waze.com']],
        'whatsapp' => ['label' => 'WhatsApp', 'hosts' => ['wa.me', 'whatsapp.com']],
        'ubereats' => ['label' => 'Uber Eats', 'hosts' => ['ubereats.com']],
    ];
}

function social_link_error(string $network): string
{
    return match ($network) {
        'facebook' => 'Enter a facebook.com, fb.com, or fb.me address, or leave it blank.',
        'instagram' => 'Enter an instagram.com address, or leave it blank.',
        'tiktok' => 'Enter a tiktok.com address, or leave it blank.',
        'waze' => 'Enter a waze.com address, or leave it blank.',
        'whatsapp' => 'Enter a wa.me or whatsapp.com address, or leave it blank.',
        'ubereats' => 'Enter an ubereats.com address, or leave it blank.',
        default => 'Enter a full http:// or https:// address, or leave it blank.',
    };
}

function safe_social_link(string $network, ?string $url): ?string
{
    $networks = social_networks();
    if (!isset($networks[$network])) {
        return null;
    }
    $url = trim((string) $url);
    if ($url === '' || strlen($url) > 255) {
        return null;
    }
    $url = safe_website($url);
    if ($url === null) {
        return null;
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (str_starts_with($host, 'www.')) {
        $host = substr($host, 4);
    }
    foreach ($networks[$network]['hosts'] as $allowed) {
        if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
            return $url;
        }
    }
    return null;
}

function restaurant_social_links(array $restaurant): array
{
    $links = [];
    foreach (social_networks() as $key => $network) {
        $url = safe_social_link($key, isset($restaurant['social_' . $key]) ? (string) $restaurant['social_' . $key] : null);
        if ($url === null) {
            continue;
        }
        $links[] = ['key' => $key, 'label' => $network['label'], 'url' => $url];
    }
    return $links;
}

function site_social_networks(): array
{
    $networks = social_networks();
    $keys = ['facebook', 'instagram', 'tiktok', 'waze', 'whatsapp'];
    $selected = [];
    foreach ($keys as $key) {
        if (isset($networks[$key])) {
            $selected[$key] = $networks[$key];
        }
    }
    return $selected;
}

function site_contact(): array
{
    $phone = trim(strip_tags((string) (site_setting('site_phone') ?? '')));
    $address = trim(strip_tags((string) (site_setting('site_address') ?? '')));
    $email = normalize_email((string) (site_setting('site_email') ?? ''));
    if ($email !== '' && validate_email($email) !== null) {
        $email = '';
    }
    $website = safe_website(site_setting('site_website'));
    return [
        'phone' => $phone,
        'address' => $address,
        'email' => $email,
        'website' => $website ?? '',
    ];
}

function site_social_links(): array
{
    $links = [];
    foreach (site_social_networks() as $key => $network) {
        $url = safe_social_link($key, site_setting('site_' . $key));
        if ($url === null) {
            continue;
        }
        $links[] = ['key' => $key, 'label' => $network['label'], 'url' => $url];
    }
    return $links;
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
    $message = (string) $errors[$key];
    return '<p class="field-error" id="err-' . $id . '"' . i18n_for_message($message) . '>' . h($message) . '</p>';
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

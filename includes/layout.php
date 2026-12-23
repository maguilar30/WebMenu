<?php
declare(strict_types=1);

function layout_state(?array $set = null): array
{
    static $state = ['variant' => 'app', 'scripts' => []];
    if ($set !== null) {
        $state = array_merge($state, $set);
    }
    return $state;
}

function abort_page(int $code, string $title, string $message, string $titleKey = '', string $messageKey = ''): never
{
    http_response_code($code);
    $messageAttr = $messageKey !== '' ? i18n($messageKey) : i18n_for_message($message);
    if (!empty($GLOBALS['layout_started'])) {
        echo '<p class="alert alert-error"' . $messageAttr . '>' . h($message) . '</p>';
        exit;
    }
    render_header($title, $titleKey !== '' ? ['i18n' => $titleKey] : []);
    $titleAttr = $titleKey !== '' ? i18n($titleKey) : '';
    echo '<div class="empty"><h1' . $titleAttr . '>' . h($title) . '</h1><p' . $messageAttr . '>' . h($message) . '</p>';
    echo '<p><a class="btn btn-primary" href="' . h(url('/index.php')) . '" data-i18n="nav.backRestaurants">Back to restaurants</a></p></div>';
    render_footer();
    exit;
}

function verify_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    $known = $_SESSION['csrf'] ?? '';
    if (!is_string($sent) || !is_string($known) || $known === '' || !hash_equals($known, $sent)) {
        abort_page(400, 'Form expired', 'That form expired. Go back, refresh the page, and submit it again.', 'page.formExpired', 'err.formExpired');
    }
}

function render_flashes(): void
{
    foreach (pull_flashes() as $flash) {
        $type = (string) ($flash['type'] ?? 'info');
        if (!in_array($type, ['success', 'error', 'info'], true)) {
            $type = 'info';
        }
        $role = $type === 'error' ? 'alert' : 'status';
        $message = (string) ($flash['message'] ?? '');
        $key = (string) ($flash['key'] ?? '');
        $vars = $flash['vars'] ?? [];
        $attr = $key !== ''
            ? i18n($key, ['vars' => is_array($vars) ? $vars : []])
            : i18n_for_message($message);
        echo '<div class="alert alert-' . h($type) . '" role="' . $role . '"' . $attr . '>' . h($message) . '</div>';
    }
    render_local_welcome();
}

function render_local_welcome(): void
{
    if (empty($_SESSION['local_welcome_mail']) || !is_array($_SESSION['local_welcome_mail'])) {
        return;
    }
    $localWelcome = $_SESSION['local_welcome_mail'];
    unset($_SESSION['local_welcome_mail']);
    if (!isset($localWelcome['subject'], $localWelcome['html'])) {
        return;
    }
    echo '<div class="alert alert-info" role="status">';
    echo '<p data-i18n="auth.localWelcome">This copy is running locally, so the welcome email is shown here instead of being sent.</p>';
    echo '<p><strong data-i18n="auth.mailSubject">Subject</strong>: ' . h((string) $localWelcome['subject']) . '</p>';
    echo '<iframe class="mail-frame"' . i18n_aria('auth.welcomePreview') . ' title="Welcome email" srcdoc="' . h((string) $localWelcome['html']) . '"></iframe>';
    echo '</div>';
}

function brand_mark(): string
{
    return '<svg viewBox="0 0 32 32" width="28" height="28" aria-hidden="true"><rect width="32" height="32" rx="8" fill="currentColor"/><path d="M8 11h16M8 16h16M8 21h10" stroke="#f4efe6" stroke-width="2" stroke-linecap="round"/></svg>';
}

function site_logo_html(): string
{
    $path = site_setting('logo_path');
    if ($path !== null) {
        return '<img class="brand-logo" src="' . h(upload_url($path)) . '" alt="">';
    }
    return '<span class="brand-mark">' . brand_mark() . '</span>';
}

function site_brand_name(): string
{
    $name = site_setting('site_name');
    if ($name !== null) {
        return $name;
    }
    return (string) config('name', 'WebMenu');
}

function site_brand_label(): string
{
    return '<span>' . h(site_brand_name()) . '</span>';
}

function render_header(string $title, array $options = []): void
{
    $GLOBALS['layout_started'] = true;
    $variant = (string) ($options['variant'] ?? 'app');
    $user = current_user();
    $active = (string) ($options['active'] ?? '');
    $app = site_brand_name();
    $documentTitle = $title === $app ? $app : $title . ' · ' . $app;
    $titleKey = (string) ($options['i18n'] ?? '');
    $titleAttr = $titleKey !== '' ? ' data-i18n="' . h($titleKey) . '"' : '';
    $suffixAttr = ($titleKey !== '' && $title !== $app) ? ' data-i18n-suffix="' . h($app) . '"' : '';
    layout_state([
        'variant' => $variant,
        'active' => $active,
        'scripts' => $options['scripts'] ?? [],
    ]);

    echo '<!DOCTYPE html><html lang="es"><head>';
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title' . $titleAttr . $suffixAttr . '>' . h($documentTitle) . '</title>';
    echo '<link rel="icon" href="' . h(asset('favicon.ico')) . '">';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,560;9..144,650&family=Outfit:wght@400;500;600&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="' . h(asset('assets/css/app.css')) . '">';
    $og = $options['og'] ?? null;
    if (is_array($og) && !empty($og['url'])) {
        echo '<meta property="og:type" content="website">';
        echo '<meta property="og:title" content="' . h((string) ($og['title'] ?? $title)) . '">';
        echo '<meta property="og:description" content="' . h((string) ($og['description'] ?? '')) . '">';
        echo '<meta property="og:url" content="' . h((string) $og['url']) . '">';
        if (!empty($og['image'])) {
            echo '<meta property="og:image" content="' . h((string) $og['image']) . '">';
        }
    }
    $useSidebar = $variant !== 'menu' && $user && in_array($user['role'], ['system_admin', 'restaurant_admin'], true);
    if ($useSidebar || !empty($options['noindex'])) {
        echo '<meta name="robots" content="noindex">';
    }
    echo '</head>';

    if ($variant === 'menu') {
        render_menu_open($title, $options);
        return;
    }

    echo '<body class="theme-app">';
    echo '<a class="skip-link" href="#content" data-i18n="nav.skip">Skip to content</a>';

    if ($useSidebar) {
        echo '<div class="shell">';
        render_sidebar($user, $active);
        echo '<div class="main-col">';
        echo '<div class="topbar">';
        echo '<button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="sidebar">' . sidebar_icon('menu-toggle') . '<span data-i18n="nav.menu">Menu</span></button>';
        if ($user['role'] === 'restaurant_admin') {
            echo '<p class="topbar-title">' . h((string) ($user['restaurant_name'] ?? 'Restaurant')) . '</p>';
        } else {
            echo '<p class="topbar-title" data-i18n="nav.system">System administration</p>';
        }
        echo lang_switch_html();
        echo user_account_link($user, $active);
        echo '<form method="post" action="' . h(url('/logout.php')) . '">' . csrf_field();
        echo '<button class="btn btn-small btn-secondary" type="submit">' . sidebar_icon('logout') . '<span data-i18n="nav.logout">Log out</span></button></form>';
        echo '</div>';
    } else {
        render_public_bar($user, $active);
    }

    $mainClass = 'content' . (!empty($options['narrow']) ? ' content-narrow' : '');
    echo '<main id="content" class="' . h($mainClass) . '">';
    render_flashes();
}

function render_public_bar(?array $user, string $active, string $restaurantSlug = ''): void
{
    $restaurantQuery = $restaurantSlug !== '' ? '?restaurant=' . rawurlencode($restaurantSlug) : '';
    echo '<header class="public-bar"><div class="public-bar-inner">';
    echo '<a class="brand" href="' . h(url('/index.php')) . '">' . site_logo_html() . site_brand_label() . '</a>';
    echo '<nav class="public-nav" data-i18n-aria="nav.accountMenu" aria-label="Account">';
    echo nav_action('restaurants', url('/index.php'), 'Restaurants', 'nav.restaurants', $active === 'restaurants' ? 'is-active' : '');
    echo nav_action('comments', url('/contact.php'), 'Contact', 'nav.contact', $active === 'contact' ? 'is-active' : '');
    if ($user) {
        echo user_account_link($user, $active);
        echo '<form method="post" action="' . h(url('/logout.php')) . '">' . csrf_field();
        echo '<button class="linkish" type="submit">' . sidebar_icon('logout') . '<span data-i18n="nav.logout">Log out</span></button></form>';
    } else {
        echo nav_action('login', url('/login.php' . $restaurantQuery), 'Log in', 'nav.login', $active === 'login' ? 'is-active' : '');
        echo nav_action('register', url('/register.php' . $restaurantQuery), 'Register', 'nav.register', 'btn btn-small btn-primary');
    }
    echo lang_switch_html();
    echo '</nav></div></header>';
}

function user_account_link(array $user, string $active): string
{
    $class = 'topbar-user' . ($active === 'account' ? ' is-active' : '');
    $current = $active === 'account' ? ' aria-current="page"' : '';
    return '<a class="' . $class . '" href="' . h(url('/account.php')) . '"' . $current . '>'
        . sidebar_icon('account')
        . '<span>' . h((string) ($user['name'] ?? '')) . '</span></a>';
}

function nav_action(string $icon, string $href, string $label, string $i18n, string $class = ''): string
{
    $classAttr = $class !== '' ? ' class="' . h($class) . '"' : '';
    return '<a' . $classAttr . ' href="' . h($href) . '">'
        . sidebar_icon($icon)
        . '<span data-i18n="' . h($i18n) . '">' . h($label) . '</span></a>';
}

function sidebar_icon(string $key, string $alt = '', string $i18nKey = ''): string
{
    $paths = [
        'overview' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.4"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.4"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.4"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.4"/>',
        'dashboard' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.4"/><rect x="13.5" y="3.5" width="7" height="4" rx="1.2"/><rect x="13.5" y="10.5" width="7" height="10" rx="1.4"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.4"/>',
        'restaurants' => '<path d="M4 10.5h16"/><path d="M6 10.5V7.2L8 4h8l2 3.2v3.3"/><path d="M6 10.5V20h12v-9.5"/><path d="M10 20v-4.5h4V20"/>',
        'reviews' => '<path d="M12 3.6 14.4 8.8l5.6.6-4.2 3.7 1.2 5.5L12 16.1 7 18.6l1.2-5.5L4 9.4l5.6-.6z"/>',
        'dish-reviews' => '<path d="M4 13.5h16"/><path d="M6.5 13.5a5.5 5.5 0 0 1 11 0"/><path d="M8 17.5h8"/><path d="M9 17.5c.3 1.6 1.4 2.5 3 2.5s2.7-.9 3-2.5"/>',
        'ads' => '<path d="M4 10v4h3.2L15 18.2V5.8L7.2 10z"/><path d="M17 9.2a3.4 3.4 0 0 1 0 5.6"/><path d="M7.2 14.2 8.4 18"/>',
        'users' => '<circle cx="9" cy="8" r="2.7"/><circle cx="16" cy="9" r="2.1"/><path d="M3.8 19c.5-2.8 2.6-4.3 5.2-4.3s4.7 1.5 5.2 4.3"/><path d="M14.2 14.8c1.3-.4 2.6-.2 3.6.8.8.9 1.2 2 1.4 3.4"/>',
        'account' => '<circle cx="12" cy="8" r="3"/><path d="M5 19.2c.8-3.1 3.1-4.7 7-4.7s6.2 1.6 7 4.7"/>',
        'categories' => '<path d="M4 12.2V5.2h6.6l9 9-6.6 6.6z"/><circle cx="8.6" cy="9" r="1.1" fill="currentColor" stroke="none"/>',
        'dishes' => '<path d="M8 3.5v6.2a2 2 0 0 1-4 0V3.5"/><path d="M6 9.7V20.5"/><path d="M16 3.5c1.4 1.8 2.1 3.6 2.1 5.6 0 1.8-.9 3-2.1 3s-2.1-1.2-2.1-3c0-2 0.7-3.8 2.1-5.6z"/><path d="M16 12.1V20.5"/>',
        'import' => '<path d="M12 4v10"/><path d="M8 10.5 12 14.5 16 10.5"/><path d="M5 18.5h14"/>',
        'branding' => '<path d="M12 4.2a7.6 7.6 0 1 0 0 15.2h1.1a1.8 1.8 0 0 0 0-3.6H12a1.8 1.8 0 0 1 0-3.6h.4A7.6 7.6 0 0 0 12 4.2z"/><circle cx="8.2" cy="10" r=".9" fill="currentColor" stroke="none"/><circle cx="10.2" cy="7.3" r=".9" fill="currentColor" stroke="none"/><circle cx="13.6" cy="7.3" r=".9" fill="currentColor" stroke="none"/>',
        'qr' => '<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4z"/><path d="M14 14h2v2h-2zM18 14h2v2h-2zM14 18h2v2h-2zM18 18h2v2h-2zM16 16h2v2h-2z"/>',
        'menu' => '<path d="M4 6.2A2.2 2.2 0 0 1 6.2 4H12v16H6.2A2.2 2.2 0 0 0 4 22.2z"/><path d="M20 6.2A2.2 2.2 0 0 0 17.8 4H12v16h5.8A2.2 2.2 0 0 1 20 22.2z"/>',
        'directory' => '<path d="M12 21s6.5-5.7 6.5-10.2a6.5 6.5 0 1 0-13 0C5.5 15.3 12 21 12 21z"/><circle cx="12" cy="10.6" r="2.1"/>',
        'limits' => '<path d="M4 7h16"/><circle cx="9" cy="7" r="2.2"/><path d="M4 17h16"/><circle cx="15" cy="17" r="2.2"/>',
        'login' => '<path d="M14 4h5a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-5"/><path d="M10 12H3"/><path d="M7 9l3 3-3 3"/>',
        'logout' => '<path d="M10 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5"/><path d="M10 12h10"/><path d="M17 9l3 3-3 3"/>',
        'register' => '<circle cx="9" cy="8" r="2.6"/><path d="M4.2 19c.6-2.8 2.4-4.2 4.8-4.2s4.2 1.4 4.8 4.2"/><path d="M17 8v6"/><path d="M14 11h6"/>',
        'register-here' => '<path d="M4 10.5h16"/><path d="M6 10.5V7.2L8 4h8l2 3.2v3.3"/><path d="M6 10.5V20h5"/><path d="M16.5 14v6"/><path d="M13.5 17h6"/>',
        'menu-toggle' => '<path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h16"/>',
        'language' => '<circle cx="12" cy="12" r="8"/><path d="M4 12h16"/><path d="M12 4c2.3 2.3 3.5 5 3.5 8s-1.2 5.7-3.5 8c-2.3-2.3-3.5-5-3.5-8s1.2-5.7 3.5-8z"/>',
        'facebook' => '<path fill="currentColor" stroke="none" d="M14.2 8.2V6.4c0-.6.4-1 1-1h1.6V3h-2.4C11.8 3 10.4 4.5 10.4 7v1.2H8.2V11h2.2v9h3.1v-9h2.3l.5-2.8h-2.8z"/>',
        'instagram' => '<rect x="4" y="4" width="16" height="16" rx="4.5"/><circle cx="12" cy="12" r="3.4"/><circle cx="17.2" cy="6.8" r=".9" fill="currentColor" stroke="none"/>',
        'tiktok' => '<path d="M14 5.2v8.4a3.4 3.4 0 1 1-2.4-3.2"/><path d="M14 5.2c1.1 1.8 2.7 2.8 4.6 3"/>',
        'waze' => '<path d="M12 3.6a7.4 7.4 0 0 0-6.5 11l-1.1 4 4.2-1.4A7.4 7.4 0 1 0 12 3.6z"/><path d="M9 11.4c.5.8 1.6 1.3 3 1.3s2.5-.5 3-1.3"/>',
        'whatsapp' => '<path d="M12 4a7.6 7.6 0 0 0-6.5 11.4L4.4 20l4.7-1.2A7.6 7.6 0 1 0 12 4z"/><path d="M9.3 10.2c.2 1.5 1.4 2.9 2.9 3.5l1-.8c.2-.2.5-.1.7 0l1 .7c.2.2.3.5.1.7-.4.6-1 .9-1.7.8-1.9-.4-3.7-2-4.3-3.8-.2-.7.1-1.4.6-1.8l.7-.9c.2-.2.5-.2.6 0l.5.7c.2.2.2.5 0 .7z"/>',
        'email' => '<rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="m4 7 8 6 8-6"/>',
        'telegram' => '<path d="M21 4.5 3.2 11.2l5.8 2.1 2.1 6.2 2.6-4.4 4.6 3.4z"/><path d="M9 13.3 17.2 7.4"/>',
        'pinterest' => '<circle cx="12" cy="12" r="8"/><path d="M10.2 16.8V8.4h2.5a2.5 2.5 0 0 1 0 5H10.2"/>',
        'x' => '<path fill="currentColor" stroke="none" d="M14.234 10.162 22.977 0h-2.072l-7.591 8.824L7.251 0H.258l9.168 13.343L.258 24H2.33l8.016-9.318L16.749 24h6.993zm-2.837 3.299-.929-1.329L3.076 1.56h3.182l5.965 8.532.929 1.329 7.754 11.09h-3.182z"/>',
        'copy' => '<rect x="4.5" y="4.5" width="11" height="11" rx="1.6"/><rect x="8.5" y="8.5" width="11" height="11" rx="1.6"/>',
        'ubereats' => '<path fill="currentColor" stroke="none" d="M0 2.8645v4.9972c0 1.8834 1.3315 3.1297 3.0835 3.1297a2.9652 2.9652 0 0 0 2.1502-.876v.7425H6.445V2.8645H5.223v4.9339c0 1.2642-.8696 2.1198-1.9954 2.122-1.1386-.0023-1.997-.834-1.997-2.122V2.8645zm7.3625 0v7.9934h1.163v-.7318a2.9915 2.9915 0 0 0 2.1177.876c1.714.048 3.1295-1.3283 3.1295-3.0429s-1.4155-3.091-3.1295-3.0429a2.9674 2.9674 0 0 0-2.107.876V2.8645zm9.8857 2.0561c-1.6752-.0074-3.0369 1.3492-3.0356 3.0245 0 1.7366 1.3732 3.0373 3.1537 3.0373a3.123 3.123 0 0 0 2.5578-1.2438l-.8495-.6177a2.0498 2.0498 0 0 1-1.7083.8585c-.9763.0126-1.8147-.6915-1.971-1.6553h4.818v-.379c0-1.734-1.254-3.0238-2.9638-3.0245zm6.1632.0667a1.5943 1.5943 0 0 0-1.376.7657v-.7186h-1.163v5.8235h1.1741V7.5465c0-.9023.5581-1.4847 1.3268-1.4847h.4949V4.9886c-.1576.0013-.3186-.0009-.4568-.0013zm-6.2034.944a1.844 1.844 0 0 1 1.8337 1.486H15.424a1.844 1.844 0 0 1 1.784-1.486zm-6.6589.0056c1.1223-.0084 2.0365.8992 2.0364 2.0215-.0026 1.1203-.914 2.0258-2.0343 2.021a2.0151 2.0151 0 0 1-1.4159-.5987A2.0152 2.0152 0 0 1 8.55 7.9592a2.0152 2.0152 0 0 1 .5838-1.422 2.0152 2.0152 0 0 1 1.4153-.6003zM0 12.9864v7.9716h5.7222v-1.3666H1.5458v-1.971h4.0647v-1.314H1.5458v-1.9556h4.1764v-1.3644zm14.5608.4097v1.6861h-1.1519v1.338h1.1545v3.143c0 .7927.5712 1.4209 1.6005 1.4209h1.6425L17.8 19.646h-1.1412c-.3482 0-.5714-.1509-.5714-.464v-2.7683H17.8v-1.3316h-1.7062v-1.686zm-5.2974 1.5275c-1.7348-.0103-3.141 1.4035-3.1214 3.1382.0196 1.7346 1.4575 3.1163 3.1915 3.0668a2.9915 2.9915 0 0 0 1.912-.6655v.532h1.5175v-5.9129h-1.509v.5257a3.0047 3.0047 0 0 0-1.9205-.6835c-.0244-.0007-.0492-.0006-.0701-.0008zm11.771.0077c-1.5855 0-2.7002.6437-2.7002 1.8854 0 .8607.6132 1.4213 1.936 1.695l1.4478.3286c.5694.1095.7224.2585.7224.4906 0 .3701-.438.6022-1.1279.6022-.876 0-1.3774-.1907-1.5723-.8477h-1.533c.219 1.2307 1.1563 2.05 3.0484 2.05h.0022c1.752 0 2.7422-.819 2.7422-1.9534 0-.8059-.5847-1.4084-1.8089-1.6668l-1.2943-.2605c-.7511-.1358-.988-.2738-.988-.5454 0-.357.3616-.5757 1.0295-.5757.7227 0 1.2527.1925 1.406.8473h1.5175c-.0854-1.2286-.9899-2.0497-2.8273-2.0497zM9.467 16.1815c1.0092.0096 1.8188.8369 1.8067 1.8461.0014 1.0046-.8198 1.816-1.8243 1.8025-1.0075-.0048-1.8203-.8256-1.8155-1.833.0048-1.0076.8255-1.8204 1.833-1.8156z"/>',
        'changes' => '<path d="M7 3.5h7.2L18.5 8v12.5H7z"/><path d="M14 3.5V8h4.5"/><path d="M10 12h5.5"/><path d="M10 16h5.5"/>',
        'comments' => '<path d="M5 6.5h14v9H9.2L5 18.5V6.5z"/><path d="M8.5 10.5h7"/><path d="M8.5 13h4.5"/>',
    ];
    $body = $paths[$key] ?? $paths['overview'];
    if ($alt === '') {
        return '<svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $body . '</svg>';
    }
    if ($i18nKey === '') {
        $i18nKey = 'brand.' . $key;
    }
    $class = 'nav-icon' . ($key === 'ubereats' ? ' nav-icon-brand' : '');
    return '<svg class="' . $class . '" viewBox="0 0 24 24" role="img" focusable="false"'
        . i18n_aria($i18nKey) . ' aria-label="' . h($alt) . '">'
        . '<title data-i18n="' . h($i18nKey) . '">' . h($alt) . '</title>'
        . $body . '</svg>';
}

function social_icon(string $key, string $label, string $i18nKey = ''): string
{
    return sidebar_icon($key, $label, $i18nKey);
}

function render_dish_share(array $restaurant, array $dish): void
{
    $id = (int) ($dish['id'] ?? 0);
    if ($id <= 0) {
        return;
    }
    $url = absolute_url(menu_path((string) $restaurant['slug']) . '/dish/' . $id);
    $english = trim((string) ($dish['name'] ?? ''));
    $spanish = trim((string) ($dish['name_es'] ?? ''));
    if ($spanish === '') {
        $spanish = $english;
    }
    $place = trim((string) ($restaurant['name'] ?? ''));
    $image = '';
    if (!empty($dish['image_path'])) {
        $image = absolute_url(upload_url((string) $dish['image_path']));
    }
    $networks = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'x' => 'X',
        'whatsapp' => 'WhatsApp',
        'email' => 'Email',
        'telegram' => 'Telegram',
        'pinterest' => 'Pinterest',
    ];
    echo '<div class="dish-share" data-share data-url="' . h($url) . '" data-en="' . h($english . ' — ' . $place) . '" data-es="' . h($spanish . ' — ' . $place) . '" data-image="' . h($image) . '">';
    echo '<p class="sr-only" data-i18n="share.dish">Share</p>';
    echo '<div class="dish-share-actions">';
    foreach ($networks as $key => $label) {
        echo '<a href="#" data-share-network="' . h($key) . '" title="' . h($label) . '"' . i18n_title('share.' . $key) . '>' . social_icon($key, $label, 'share.' . $key) . '</a>';
    }
    echo '<button type="button" data-share-network="copy" title="Copy link"' . i18n_title('share.copy') . '>' . social_icon('copy', 'Copy link', 'share.copy') . '</button>';
    echo '</div></div>';
}

function render_sidebar(array $user, string $active): void
{
    $items = $user['role'] === 'system_admin'
        ? [
            ['key' => 'overview', 'href' => url('/system/index.php'), 'label' => 'Overview', 'sort' => 'Resumen', 'i18n' => 'nav.overview'],
            ['key' => 'directory', 'href' => url('/index.php'), 'label' => 'Public directory', 'sort' => 'Directorio público', 'i18n' => 'nav.directory'],
            ['key' => 'restaurants', 'href' => url('/system/restaurants.php'), 'label' => 'Restaurants', 'sort' => 'Restaurantes', 'i18n' => 'nav.restaurants'],
            ['key' => 'users', 'href' => url('/system/users.php'), 'label' => 'Users', 'sort' => 'Usuarios', 'i18n' => 'nav.users'],
            ['key' => 'email', 'href' => url('/system/mail.php'), 'label' => 'Email owners', 'sort' => 'Correo a dueños', 'i18n' => 'nav.mailOwners'],
            ['key' => 'limits', 'href' => url('/system/limits.php'), 'label' => 'Limits', 'sort' => 'Límites', 'i18n' => 'nav.limits'],
            ['key' => 'ads', 'href' => url('/system/ads.php'), 'label' => 'Advertising', 'sort' => 'Publicidad', 'i18n' => 'nav.advertising'],
            ['key' => 'comments', 'href' => url('/system/comments.php'), 'label' => 'Comments', 'sort' => 'Comentarios', 'i18n' => 'nav.comments'],
            ['key' => 'reviews', 'href' => url('/system/reviews.php'), 'label' => 'Reviews', 'sort' => 'Reseñas', 'i18n' => 'nav.reviews'],
            ['key' => 'dish-reviews', 'href' => url('/system/dish-reviews.php'), 'label' => 'Dish reviews', 'sort' => 'Reseñas de platos', 'i18n' => 'nav.dishReviews'],
            ['key' => 'changes', 'href' => url('/system/changes.php'), 'label' => 'Change log', 'sort' => 'Registro de cambios', 'i18n' => 'nav.changes'],
        ]
        : array_values(array_filter([
            ['key' => 'dashboard', 'href' => url('/admin/index.php'), 'label' => 'Dashboard', 'sort' => 'Panel', 'i18n' => 'nav.dashboard'],
            ['key' => 'branding', 'href' => url('/admin/branding.php'), 'label' => 'Branding', 'sort' => 'Marca', 'i18n' => 'nav.branding'],
            ['key' => 'categories', 'href' => url('/admin/categories.php'), 'label' => 'Categories', 'sort' => 'Categorías', 'i18n' => 'nav.categories'],
            ['key' => 'dishes', 'href' => url('/admin/dishes.php'), 'label' => 'Dishes', 'sort' => 'Platos', 'i18n' => 'nav.dishes'],
            restaurant_import_enabled($user)
                ? ['key' => 'import', 'href' => url('/admin/import.php'), 'label' => 'Import menu', 'sort' => 'Importar menú', 'i18n' => 'nav.import']
                : null,
            ['key' => 'qr', 'href' => url('/admin/qr.php'), 'label' => 'QR code', 'sort' => 'Código QR', 'i18n' => 'nav.qr'],
            ['key' => 'comments', 'href' => url('/admin/comments.php'), 'label' => 'Comments', 'sort' => 'Comentarios', 'i18n' => 'nav.comments'],
            restaurant_accepts_reviews(['plan' => $user['restaurant_plan'] ?? null])
                ? ['key' => 'reviews', 'href' => url('/admin/reviews.php'), 'label' => 'Reviews', 'sort' => 'Reseñas', 'i18n' => 'nav.reviews']
                : null,
            restaurant_accepts_reviews(['plan' => $user['restaurant_plan'] ?? null])
                ? ['key' => 'dish-reviews', 'href' => url('/admin/dish-reviews.php'), 'label' => 'Dish reviews', 'sort' => 'Reseñas de platos', 'i18n' => 'nav.dishReviews']
                : null,
            ['key' => 'changes', 'href' => url('/admin/changes.php'), 'label' => 'Change log', 'sort' => 'Registro de cambios', 'i18n' => 'nav.changes'],
            ($user['role'] === 'restaurant_admin' && !empty($user['restaurant_slug']))
                ? ['key' => 'menu', 'href' => url(menu_path((string) $user['restaurant_slug'])), 'label' => 'View menu', 'sort' => 'Ver menú', 'i18n' => 'nav.viewMenu', 'external' => true]
                : ['key' => 'directory', 'href' => url('/index.php'), 'label' => 'Public directory', 'sort' => 'Directorio público', 'i18n' => 'nav.directory'],
        ]));
    echo '<aside class="sidebar" id="sidebar" data-sidebar>';
    $home = $user['role'] === 'system_admin' ? url('/system/index.php') : url('/admin/index.php');
    echo '<a class="brand brand-light" href="' . h($home) . '">' . site_logo_html() . site_brand_label() . '</a>';
    echo '<p class="sidebar-role">' . role_html((string) $user['role']) . '</p>';
    echo '<nav class="side-nav" data-nav-order="fixed" data-i18n-aria="nav.admin" aria-label="Admin">';
    foreach ($items as $item) {
        $class = 'nav-link' . ($active === $item['key'] ? ' is-active' : '');
        $current = $active === $item['key'] ? ' aria-current="page"' : '';
        $external = !empty($item['external']) ? ' target="_blank" rel="noopener"' : '';
        echo '<a class="' . $class . '" href="' . h($item['href']) . '"' . $current . $external . '>'
            . sidebar_icon((string) $item['key'])
            . '<span data-i18n="' . h((string) $item['i18n']) . '">' . h($item['label']) . '</span></a>';
    }
    echo '</nav>';
    echo '</aside>';
}

function menu_context(string $slug): array
{
    if (!valid_slug($slug)) {
        abort_page(404, 'Menu not found', 'That restaurant link does not match a menu.', 'page.menuMissing', 'err.menuMissing');
    }
    $restaurant = find_restaurant_by_slug($slug);
    if (!$restaurant) {
        abort_page(404, 'Menu not found', 'That restaurant link does not match a menu.', 'page.menuMissing', 'err.menuMissing');
    }
    $user = current_user();
    $visible = restaurant_is_public($restaurant);
    $canPreview = $user && (
        $user['role'] === 'system_admin'
        || ($user['role'] === 'restaurant_admin' && (int) $user['restaurant_id'] === (int) $restaurant['id'])
    );
    if (!$visible && !$canPreview) {
        abort_page(404, 'Menu not found', 'That menu is not available.', 'page.menuMissing', 'err.menuUnavailable');
    }
    return [
        'restaurant' => $restaurant,
        'preview' => !$visible,
        'sections' => menu_sections((int) $restaurant['id'], (int) $restaurant['show_unavailable'] === 1),
    ];
}

function render_menu_open(string $title, array $options): void
{
    $restaurant = $options['restaurant'] ?? [];
    $sections = $options['sections'] ?? [];
    $color = (string) ($restaurant['primary_color'] ?? '#1f4e5f');
    if (!valid_hex_color($color)) {
        $color = '#1f4e5f';
    }
    $ink = contrast_ink($color);
    echo '<body class="theme-menu" style="--brand:' . h($color) . ';--brand-ink:' . h($ink) . '">';
    echo '<a class="skip-link" href="#content" data-i18n="nav.skip">Skip to content</a>';
    render_public_bar(current_user(), (string) ($options['active'] ?? ''), (string) ($restaurant['slug'] ?? ''));
    if (!empty($options['preview'])) {
        $back = home_for(current_user() ?? []);
        echo '<div class="preview-banner"><span data-i18n="menu.preview">This preview is hidden from guests.</span> <a href="' . h($back) . '" data-i18n="menu.backDash">Back to your dashboard</a></div>';
    }
    echo '<header class="menu-hero"><div class="menu-hero-inner">';
    echo '<p class="menu-kicker"><a href="' . h(url('/index.php')) . '" data-i18n="menu.all">All restaurants</a></p>';
    if (!empty($restaurant['logo_path'])) {
        echo '<img class="menu-logo" src="' . h(upload_url((string) $restaurant['logo_path'])) . '" alt="">';
    } else {
        echo '<span class="menu-logo menu-logo-fallback" aria-hidden="true">' . h(initial((string) ($restaurant['name'] ?? $title))) . '</span>';
    }
    echo '<h1>' . h((string) ($restaurant['name'] ?? $title)) . '</h1>';
    $member = current_user();
    if ($member && ($member['role'] ?? '') === 'user' && !customer_belongs_to_restaurant((int) $member['id'], (int) ($restaurant['id'] ?? 0))) {
        echo '<form method="post" class="menu-join">';
        echo csrf_field();
        echo '<input type="hidden" name="action" value="join">';
        echo '<button class="btn btn-primary" type="submit">' . sidebar_icon('register-here') . '<span data-i18n="nav.registerHere">Register with this restaurant</span></button>';
        echo '</form>';
    }
    $showMenuActions = !empty($options['categories']);
    $acceptsReviews = restaurant_accepts_reviews($restaurant);
    if ($showMenuActions || $acceptsReviews) {
        echo '<p class="menu-review-line">';
        if ($acceptsReviews) {
            $summary = review_summary((int) $restaurant['id']);
            $count = (int) $summary['total'];
            $label = $count === 1 ? '1 review' : $count . ' reviews';
            $reviewsUrl = url(reviews_path((string) $restaurant['slug']));
            echo '<a class="menu-review-link" href="' . h($reviewsUrl) . '">';
            if ($summary['average'] !== null) {
                $filled = (int) round((float) $summary['average']);
                echo '<span class="stars" aria-hidden="true">' . h(str_repeat('★', $filled) . str_repeat('☆', 5 - $filled)) . '</span>';
                echo '<span' . i18n('reviews.average', ['vars' => ['n' => (string) $summary['average']]]) . '>' . h((string) $summary['average']) . ' out of 5</span>';
            }
            echo '<span' . i18n('reviews.link', ['count' => $count]) . '>' . h($label) . '</span></a>';
        }
        if ($acceptsReviews && $showMenuActions) {
            $viewer = current_user();
            if ($viewer === null || user_can_write_review($viewer)) {
                echo '<a class="btn btn-small btn-primary" href="' . h($reviewsUrl) . '">' . sidebar_icon('reviews') . '<span data-i18n="reviews.write">Write a review</span></a>';
            }
        }
        if ($showMenuActions) {
            echo '<a class="btn btn-small btn-comment" href="#comments">' . sidebar_icon('comments') . '<span data-i18n="contact.send">Send a comment</span></a>';
        }
        echo '</p>';
    }
    if (!empty($restaurant['tagline']) || !empty($restaurant['tagline_es'])) {
        echo '<p class="menu-tagline"' . bilingual_attrs(isset($restaurant['tagline']) ? (string) $restaurant['tagline'] : null, isset($restaurant['tagline_es']) ? (string) $restaurant['tagline_es'] : null, true) . '>' . h(bilingual_text(isset($restaurant['tagline']) ? (string) $restaurant['tagline'] : null, isset($restaurant['tagline_es']) ? (string) $restaurant['tagline_es'] : null)) . '</p>';
    }
    if (!empty($restaurant['description']) || !empty($restaurant['description_es'])) {
        echo '<p class="menu-about"' . bilingual_attrs(isset($restaurant['description']) ? (string) $restaurant['description'] : null, isset($restaurant['description_es']) ? (string) $restaurant['description_es'] : null, true) . ' data-lang-breaks>' . nl2br(h(bilingual_text(isset($restaurant['description']) ? (string) $restaurant['description'] : null, isset($restaurant['description_es']) ? (string) $restaurant['description_es'] : null))) . '</p>';
    }
    echo '<ul class="menu-meta">';
    if (!empty($restaurant['address'])) {
        echo '<li>' . h((string) $restaurant['address']) . '</li>';
    }
    if (!empty($restaurant['phone'])) {
        echo '<li><a href="' . h(tel_href((string) $restaurant['phone'])) . '">' . h((string) $restaurant['phone']) . '</a></li>';
    }
    $website = safe_website(isset($restaurant['website']) ? (string) $restaurant['website'] : null);
    if ($website !== null) {
        echo '<li><a href="' . h($website) . '" rel="noopener">' . h(preg_replace('#^https?://#', '', $website) ?? $website) . '</a></li>';
    }
    if (!empty($restaurant['public_email'])) {
        echo '<li><a href="mailto:' . h((string) $restaurant['public_email']) . '">' . h((string) $restaurant['public_email']) . '</a></li>';
    }
    echo '</ul>';
    $socials = restaurant_social_links($restaurant);
    if ($socials) {
        echo '<ul class="menu-social">';
        foreach ($socials as $social) {
            echo '<li><a href="' . h($social['url']) . '" target="_blank" rel="noopener noreferrer" title="' . h($social['label']) . '"' . i18n_title('brand.' . $social['key']) . '>' . social_icon($social['key'], $social['label']) . '</a></li>';
        }
        echo '</ul>';
    }
    echo '</div></header>';

    if ($sections && !empty($options['categories'])) {
        echo '<nav class="menu-cats" data-i18n-aria="menu.cats" aria-label="Categories">';
        foreach ($sections as $section) {
            echo '<button type="button" aria-pressed="false" data-category="cat-' . (int) $section['id'] . '"' . bilingual_attrs((string) $section['name'], isset($section['name_es']) ? (string) $section['name_es'] : null) . '>' . h(bilingual_text((string) $section['name'], isset($section['name_es']) ? (string) $section['name_es'] : null)) . '</button>';
        }
        echo '</nav>';
    }

    echo '<main id="content" class="menu-content">';
    render_flashes();
}

function editor_note(array $row): string
{
    $id = (int) ($row['updated_by'] ?? 0);
    if ($id <= 0) {
        return '';
    }
    $stmt = db()->prepare('SELECT name FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $name = $stmt->fetchColumn();
    return editor_note_name(is_string($name) ? $name : '');
}

function editor_note_name(string $name): string
{
    $name = trim($name);
    if ($name === '') {
        return '';
    }
    return '<p class="meta"' . i18n('audit.updatedBy', ['vars' => ['name' => $name]]) . '>Updated by ' . h($name) . '</p>';
}

function render_change_log(?int $restaurantId = null, bool $showRestaurant = false): void
{
    $filters = change_log_filters();
    $rows = query_change_log($restaurantId, $filters);
    $areas = [
        'restaurant' => 'Restaurant',
        'branding' => 'Branding',
        'category' => 'Category',
        'dish' => 'Dish',
    ];
    $actions = [
        'created' => 'Created',
        'updated' => 'Updated',
        'deleted' => 'Deleted',
        'toggled' => 'Toggled',
        'moved' => 'Moved',
    ];
    $filtering = $filters['user'] !== '' || $filters['area'] !== '' || $filters['action'] !== ''
        || $filters['subject'] !== '' || $filters['change'] !== '' || $filters['logged'] !== ''
        || ($showRestaurant && $filters['restaurant'] > 0);
    echo '<section class="card">';
    echo '<form class="log-filters" method="get" data-auto-filter>';
    if ($showRestaurant) {
        $restaurants = db()->query('SELECT id, name FROM restaurants ORDER BY name')->fetchAll();
        echo '<div><label for="log-restaurant" data-i18n="audit.restaurant">Restaurant</label>';
        echo '<select id="log-restaurant" name="restaurant">';
        echo '<option value="" data-i18n="audit.all">All</option>';
        foreach ($restaurants as $restaurant) {
            $id = (int) $restaurant['id'];
            echo '<option value="' . $id . '"' . selected($filters['restaurant'] === $id) . '>' . h((string) $restaurant['name']) . '</option>';
        }
        echo '</select></div>';
    }
    echo '<div><label for="log-user" data-i18n="audit.user">User</label>';
    echo '<input id="log-user" name="user" type="text" maxlength="80" value="' . h($filters['user']) . '"></div>';
    echo '<div><label for="log-area" data-i18n="audit.area">Area</label><select id="log-area" name="area">';
    echo '<option value="" data-i18n="audit.all">All</option>';
    foreach ($areas as $value => $label) {
        echo '<option value="' . h($value) . '" data-i18n="audit.area.' . h($value) . '"' . selected($filters['area'] === $value) . '>' . h($label) . '</option>';
    }
    echo '</select></div>';
    echo '<div><label for="log-action" data-i18n="audit.action">Action</label><select id="log-action" name="action">';
    echo '<option value="" data-i18n="audit.all">All</option>';
    foreach ($actions as $value => $label) {
        echo '<option value="' . h($value) . '" data-i18n="audit.action.' . h($value) . '"' . selected($filters['action'] === $value) . '>' . h($label) . '</option>';
    }
    echo '</select></div>';
    echo '<div><label for="log-subject" data-i18n="audit.subject">Subject</label>';
    echo '<input id="log-subject" name="subject" type="text" maxlength="80" value="' . h($filters['subject']) . '"></div>';
    echo '<div><label for="log-change" data-i18n="audit.change">Change</label>';
    echo '<input id="log-change" name="change" type="text" maxlength="80" value="' . h($filters['change']) . '"></div>';
    echo '<div><label for="log-logged" data-i18n="audit.timestamp">Timestamp</label>';
    echo '<input id="log-logged" name="logged" type="date" value="' . h($filters['logged']) . '"></div>';
    echo '</form>';
    if (!$rows) {
        $emptyKey = $filtering ? 'audit.none' : 'audit.empty';
        $emptyText = $filtering ? 'No changes match these filters.' : 'No configuration changes have been recorded yet.';
        echo '<p class="help" data-i18n="' . $emptyKey . '">' . h($emptyText) . '</p></section>';
        return;
    }
    echo '<div class="table-wrap"><table class="data-table"><thead><tr>';
    if ($showRestaurant) {
        echo '<th data-i18n="audit.restaurant">Restaurant</th>';
    }
    echo '<th data-i18n="audit.user">User</th>';
    echo '<th data-i18n="audit.area">Area</th>';
    echo '<th data-i18n="audit.action">Action</th>';
    echo '<th data-i18n="audit.subject">Subject</th>';
    echo '<th data-i18n="audit.change">Change</th>';
    echo '<th data-i18n="audit.timestamp">Timestamp</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $area = (string) $row['area'];
        $action = (string) $row['action'];
        $stamp = strtotime((string) $row['created_at']);
        $shown = $stamp ? date('M j, Y, g:i a', $stamp) : (string) $row['created_at'];
        echo '<tr>';
        if ($showRestaurant) {
            echo '<td>' . h((string) $row['restaurant_name']) . '</td>';
        }
        echo '<td>' . h((string) $row['user_name']) . '</td>';
        echo '<td data-i18n="audit.area.' . h($area) . '">' . h($areas[$area] ?? $area) . '</td>';
        echo '<td data-i18n="audit.action.' . h($action) . '">' . h($actions[$action] ?? $action) . '</td>';
        echo '<td>' . h((string) $row['subject']) . '</td>';
        echo '<td>' . h((string) $row['change_text']) . '</td>';
        echo '<td' . i18n('audit.stamp', ['datetime' => (string) $row['created_at']]) . '>' . h($shown) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div></section>';
}

function render_footer(): void
{
    $state = layout_state();
    $guideCurrent = ($state['active'] ?? '') === 'guide' ? ' aria-current="page"' : '';
    $guide = '<a class="no-print" href="' . h(url('/guide.php')) . '"' . $guideCurrent . ' data-i18n="nav.guide">Guide</a>';
    if (($state['variant'] ?? '') === 'menu') {
        echo '</main><footer class="menu-foot"><a href="' . h(url('/index.php')) . '" data-i18n="menu.all">All restaurants</a>' . $guide . '<span class="brand brand-foot">' . site_logo_html() . site_brand_label() . '</span></footer>';
    } else {
        echo '</main>';
        echo '<footer class="site-foot no-print">' . $guide . '</footer>';
        $user = current_user();
        if ($user && in_array($user['role'], ['system_admin', 'restaurant_admin'], true)) {
            echo '</div></div>';
        }
    }
    foreach ($state['scripts'] as $script) {
        echo '<script src="' . h(asset((string) $script)) . '"></script>';
    }
    echo '<script src="' . h(asset('assets/js/i18n.js')) . '"></script>';
    echo '<script src="' . h(asset('assets/js/app.js')) . '"></script>';
    echo '</body></html>';
}

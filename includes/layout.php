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
        'scripts' => $options['scripts'] ?? [],
    ]);

    echo '<!DOCTYPE html><html lang="en"><head>';
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title' . $titleAttr . $suffixAttr . '>' . h($documentTitle) . '</title>';
    echo '<link rel="icon" href="' . h(asset('assets/favicon.svg')) . '" type="image/svg+xml">';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,560;9..144,650&family=Outfit:wght@400;500;600&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="' . h(asset('assets/css/app.css')) . '">';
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
        echo '<button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="sidebar" data-i18n="nav.menu">Menu</button>';
        if ($user['role'] === 'restaurant_admin') {
            echo '<p class="topbar-title">' . h((string) ($user['restaurant_name'] ?? 'Restaurant')) . '</p>';
        } else {
            echo '<p class="topbar-title" data-i18n="nav.system">System administration</p>';
        }
        echo lang_switch_html();
        echo '<p class="topbar-user">' . h((string) $user['name']) . '</p>';
        echo '<form method="post" action="' . h(url('/logout.php')) . '">' . csrf_field();
        echo '<button class="btn btn-small btn-secondary" type="submit" data-i18n="nav.logout">Log out</button></form>';
        echo '</div>';
    } else {
        echo '<header class="public-bar"><div class="public-bar-inner">';
        echo '<a class="brand" href="' . h(url('/index.php')) . '">' . site_logo_html() . site_brand_label() . '</a>';
        echo '<nav class="public-nav" data-i18n-aria="nav.accountMenu" aria-label="Account">';
        echo '<a class="' . ($active === 'restaurants' ? 'is-active' : '') . '" href="' . h(url('/index.php')) . '" data-i18n="nav.restaurants">Restaurants</a>';
        if ($user) {
            echo '<a class="' . ($active === 'account' ? 'is-active' : '') . '" href="' . h(url('/account.php')) . '" data-i18n="nav.account">Account</a>';
            echo '<form method="post" action="' . h(url('/logout.php')) . '">' . csrf_field();
            echo '<button class="linkish" type="submit" data-i18n="nav.logout">Log out</button></form>';
        } else {
            echo '<a class="' . ($active === 'login' ? 'is-active' : '') . '" href="' . h(url('/login.php')) . '" data-i18n="nav.login">Log in</a>';
            echo '<a class="btn btn-small btn-primary" href="' . h(url('/register.php')) . '" data-i18n="nav.register">Register</a>';
        }
        echo lang_switch_html();
        echo '</nav></div></header>';
    }

    $mainClass = 'content' . (!empty($options['narrow']) ? ' content-narrow' : '');
    echo '<main id="content" class="' . h($mainClass) . '">';
    render_flashes();
}

function render_sidebar(array $user, string $active): void
{
    $items = $user['role'] === 'system_admin'
        ? [
            ['key' => 'overview', 'href' => url('/system/index.php'), 'label' => 'Overview', 'i18n' => 'nav.overview'],
            ['key' => 'restaurants', 'href' => url('/system/restaurants.php'), 'label' => 'Restaurants', 'i18n' => 'nav.restaurants'],
            ['key' => 'ads', 'href' => url('/system/ads.php'), 'label' => 'Advertising', 'i18n' => 'nav.advertising'],
            ['key' => 'users', 'href' => url('/system/users.php'), 'label' => 'Users', 'i18n' => 'nav.users'],
            ['key' => 'account', 'href' => url('/account.php'), 'label' => 'Account', 'i18n' => 'nav.account'],
        ]
        : [
            ['key' => 'dashboard', 'href' => url('/admin/index.php'), 'label' => 'Dashboard', 'i18n' => 'nav.dashboard'],
            ['key' => 'categories', 'href' => url('/admin/categories.php'), 'label' => 'Categories', 'i18n' => 'nav.categories'],
            ['key' => 'dishes', 'href' => url('/admin/dishes.php'), 'label' => 'Dishes', 'i18n' => 'nav.dishes'],
            ['key' => 'branding', 'href' => url('/admin/branding.php'), 'label' => 'Branding', 'i18n' => 'nav.branding'],
            ['key' => 'qr', 'href' => url('/admin/qr.php'), 'label' => 'QR code', 'i18n' => 'nav.qr'],
            ['key' => 'account', 'href' => url('/account.php'), 'label' => 'Account', 'i18n' => 'nav.account'],
        ];

    echo '<aside class="sidebar" id="sidebar" data-sidebar>';
    $home = $user['role'] === 'system_admin' ? url('/system/index.php') : url('/admin/index.php');
    echo '<a class="brand brand-light" href="' . h($home) . '">' . site_logo_html() . site_brand_label() . '</a>';
    echo '<p class="sidebar-role">' . role_html((string) $user['role']) . '</p>';
    echo '<nav class="side-nav" data-i18n-aria="nav.admin" aria-label="Admin">';
    foreach ($items as $item) {
        $class = 'nav-link' . ($active === $item['key'] ? ' is-active' : '');
        $current = $active === $item['key'] ? ' aria-current="page"' : '';
        echo '<a class="' . $class . '" href="' . h($item['href']) . '"' . $current . ' data-i18n="' . h((string) $item['i18n']) . '">' . h($item['label']) . '</a>';
    }
    if ($user['role'] === 'restaurant_admin' && !empty($user['restaurant_slug'])) {
        $menu = url(menu_path((string) $user['restaurant_slug']));
        echo '<a class="nav-link" href="' . h($menu) . '" target="_blank" rel="noopener" data-i18n="nav.viewMenu">View menu</a>';
    } else {
        echo '<a class="nav-link" href="' . h(url('/index.php')) . '" data-i18n="nav.directory">Public directory</a>';
    }
    echo '</nav>';
    echo '</aside>';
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
    if (!empty($options['preview'])) {
        $back = home_for(current_user() ?? []);
        echo '<div class="preview-banner"><span data-i18n="menu.preview">This preview is hidden from guests.</span> <a href="' . h($back) . '" data-i18n="menu.backDash">Back to your dashboard</a></div>';
    }
    echo '<header class="menu-hero"><div class="menu-hero-inner">';
    echo '<div class="menu-tools">' . lang_switch_html() . '</div>';
    echo '<p class="menu-kicker"><a href="' . h(url('/index.php')) . '" data-i18n="menu.all">All restaurants</a></p>';
    if (!empty($restaurant['logo_path'])) {
        echo '<img class="menu-logo" src="' . h(upload_url((string) $restaurant['logo_path'])) . '" alt="">';
    } else {
        echo '<span class="menu-logo menu-logo-fallback" aria-hidden="true">' . h(initial((string) ($restaurant['name'] ?? $title))) . '</span>';
    }
    echo '<h1>' . h((string) ($restaurant['name'] ?? $title)) . '</h1>';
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
    echo '</ul></div></header>';

    if ($sections) {
        echo '<nav class="menu-cats" data-i18n-aria="menu.cats" aria-label="Categories">';
        foreach ($sections as $section) {
            echo '<a href="#cat-' . (int) $section['id'] . '"' . bilingual_attrs((string) $section['name'], isset($section['name_es']) ? (string) $section['name_es'] : null) . '>' . h(bilingual_text((string) $section['name'], isset($section['name_es']) ? (string) $section['name_es'] : null)) . '</a>';
        }
        echo '</nav>';
    }

    echo '<main id="content" class="menu-content">';
    render_flashes();
}

function render_footer(): void
{
    $state = layout_state();
    if (($state['variant'] ?? '') === 'menu') {
        echo '</main><footer class="menu-foot"><a href="' . h(url('/index.php')) . '" data-i18n="menu.all">All restaurants</a><span class="brand brand-foot">' . site_logo_html() . site_brand_label() . '</span></footer>';
    } else {
        echo '</main>';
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

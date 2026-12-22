<?php
declare(strict_types=1);

/**
 * WebhostingPad sends through the account's mail server. The From address
 * must be a mailbox created in cPanel, and the envelope sender (-f) must
 * match it or the message is dropped.
 *
 * @return array{email: string, name: string}|null
 */
function mail_sender(): ?array
{
    $mail = config('mail');
    $fromEmail = is_array($mail) ? normalize_email((string) ($mail['from_email'] ?? '')) : '';
    $fromName = is_array($mail) ? trim((string) ($mail['from_name'] ?? '')) : '';
    if ($fromName === '') {
        $fromName = site_brand_name();
    }
    $fromName = trim(preg_replace('/[\r\n\x00]+/', ' ', $fromName) ?? '');
    if ($fromName === '' || validate_email($fromEmail) !== null || preg_match('/[\r\n]/', $fromEmail) === 1) {
        return null;
    }
    return ['email' => $fromEmail, 'name' => $fromName];
}

/**
 * @param array{email: string, name: string} $sender
 * @return array{to: string, subject: string, plain_subject: string, body: string, html: string, headers: string, envelope: string}
 */
function mail_message(array $sender, string $to, string $subject, string $body, string $html = '', string $bcc = ''): array
{
    $safeName = addcslashes($sender['name'], '"\\');
    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'From: "' . $safeName . '" <' . $sender['email'] . '>',
        'Reply-To: ' . $sender['email'],
    ];
    if ($bcc !== '') {
        $headers[] = 'Bcc: ' . $bcc;
    }
    $headers[] = 'MIME-Version: 1.0';
    if ($html === '') {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: 8bit';
        $payload = $body;
    } else {
        $boundary = 'wm_' . bin2hex(random_bytes(8));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $payload = "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $body . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $html . "\r\n"
            . "--{$boundary}--\r\n";
    }

    return [
        'to' => $to,
        'subject' => '=?UTF-8?B?' . base64_encode($subject) . '?=',
        'plain_subject' => $subject,
        'body' => $payload,
        'html' => $html,
        'headers' => implode("\r\n", $headers),
        'envelope' => '-f ' . $sender['email'],
    ];
}

function mail_public_url(string $relativeUrl): string
{
    if ($relativeUrl === '' || preg_match('/[\r\n]/', $relativeUrl) === 1) {
        return '';
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (preg_match('/[\r\n]/', $host) === 1) {
        return '';
    }
    $scheme = request_is_https() ? 'https' : 'http';
    return $scheme . '://' . $host . $relativeUrl;
}

/**
 * @return array{to: string, subject: string, plain_subject: string, body: string, headers: string, envelope: string}|null
 */
function reset_mail_html(string $app, string $link, string $logoUrl): string
{
    $appHtml = h($app);
    $linkHtml = h($link);
    $logo = '';
    if ($logoUrl !== '') {
        $logo = '<img src="' . h($logoUrl) . '" alt="' . $appHtml . '" width="40" height="40" style="display:block;width:40px;height:40px;border:0;border-radius:8px;background:#ffffff;">';
    }
    $button = '<a href="' . $linkHtml . '" style="display:inline-block;background:#c6532a;color:#ffffff;font-family:Segoe UI,Arial,sans-serif;font-size:16px;font-weight:600;line-height:1;text-decoration:none;padding:14px 22px;border-radius:999px;">Restablecer contraseña</a>';

    return '<!DOCTYPE html><html lang="es"><body style="margin:0;padding:0;background:#f3eee6;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3eee6;margin:0;padding:0;">'
        . '<tr><td align="center" style="padding:32px 16px;">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#fffdf9;border:1px solid #e4d9cb;border-radius:16px;overflow:hidden;">'
        . '<tr><td style="padding:20px 28px;background:#fffdf9;border-bottom:1px solid #e4d9cb;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . ($logo !== '' ? '<td style="padding-right:12px;vertical-align:middle;">' . $logo . '</td>' : '')
        . '<td style="vertical-align:middle;font-family:Georgia,Palatino,serif;font-size:22px;line-height:1.2;color:#221c16;">' . $appHtml . '</td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="height:4px;background:#c6532a;font-size:0;line-height:0;">&nbsp;</td></tr>'
        . '<tr><td style="padding:28px 28px 8px;font-family:Segoe UI,Arial,sans-serif;color:#221c16;font-size:16px;line-height:1.55;">'
        . '<h1 style="margin:0 0 12px;font-family:Georgia,Palatino,serif;font-size:28px;line-height:1.2;font-weight:560;color:#221c16;">Restablecer contraseña</h1>'
        . '<p style="margin:0 0 18px;">Recibimos una solicitud para restablecer la contraseña de esta cuenta en ' . $appHtml . '. El enlace caduca en una hora.</p>'
        . $button
        . '<p style="margin:18px 0 0;font-size:13px;line-height:1.45;color:#6d6258;">Si el botón no abre, copia este enlace:<br><a href="' . $linkHtml . '" style="color:#9a3e1c;word-break:break-all;">' . $linkHtml . '</a></p>'
        . '</td></tr>'
        . '<tr><td style="padding:22px 28px 28px;font-family:Segoe UI,Arial,sans-serif;color:#6d6258;font-size:15px;line-height:1.55;">'
        . '<p style="margin:0 0 8px;color:#221c16;"><strong>Reset your password</strong></p>'
        . '<p style="margin:0;">A password reset was requested for this ' . $appHtml . ' account. The link expires in one hour. If you did not ask for this, ignore this email and your password will stay the same.</p>'
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px;background:#f3eee6;font-family:Segoe UI,Arial,sans-serif;font-size:13px;line-height:1.4;color:#6d6258;">' . $appHtml . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function build_password_reset_mail(string $to, string $link): ?array
{
    $sender = mail_sender();
    if (config('env') === 'local' && $sender === null) {
        $sender = ['email' => 'local@localhost', 'name' => site_brand_name()];
    }
    if ($sender === null || validate_email($to) !== null) {
        return null;
    }
    if (preg_match('/[\r\n]/', $to . $link) === 1) {
        return null;
    }
    if (!str_starts_with($link, 'https://') && !str_starts_with($link, 'http://')) {
        return null;
    }

    $app = site_brand_name();
    $subject = 'Restablece tu contraseña de ' . $app;
    $body = "Restablece tu contraseña de " . $app . ".\r\n\r\n"
        . "Recibimos una solicitud para restablecer la contraseña de esta cuenta. Abre el enlace dentro de una hora:\r\n\r\n"
        . $link . "\r\n\r\n"
        . "Si no lo pediste, ignora este mensaje. La contraseña seguirá igual.\r\n\r\n"
        . "---\r\n\r\n"
        . "Reset your " . $app . " password.\r\n\r\n"
        . "A password reset was requested for this address. Open the link below within one hour:\r\n\r\n"
        . $link . "\r\n\r\n"
        . "If you did not ask for this, ignore this email. Your password will stay the same.\r\n";
    $logoPath = site_setting('logo_path');
    $logoUrl = is_string($logoPath) && $logoPath !== '' ? mail_public_url(upload_url($logoPath)) : '';

    return mail_message($sender, $to, $subject, $body, reset_mail_html($app, $link, $logoUrl));
}

function welcome_restaurant_html(string $restaurantName, string $restaurantLogoUrl): string
{
    if ($restaurantName === '') {
        return '';
    }
    $nameHtml = h($restaurantName);
    if ($restaurantLogoUrl !== '') {
        $mark = '<img src="' . h($restaurantLogoUrl) . '" alt="" width="56" height="56" style="display:block;width:56px;height:56px;border:0;border-radius:12px;object-fit:cover;background:#ffffff;">';
    } else {
        $mark = '<div style="width:56px;height:56px;border-radius:12px;background:#241c17;color:#f6f1ea;font-family:Georgia,Palatino,serif;font-size:24px;line-height:56px;text-align:center;">' . h(initial($restaurantName)) . '</div>';
    }
    return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 18px;background:#f3eee6;border-radius:12px;">'
        . '<tr>'
        . '<td style="padding:12px 0 12px 12px;vertical-align:middle;">' . $mark . '</td>'
        . '<td style="padding:12px 16px;vertical-align:middle;font-family:Segoe UI,Arial,sans-serif;">'
        . '<div style="font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#9a3e1c;font-weight:600;">Quedaste registrado en</div>'
        . '<div style="margin-top:2px;font-family:Georgia,Palatino,serif;font-size:20px;line-height:1.25;color:#221c16;">' . $nameHtml . '</div>'
        . '</td></tr></table>';
}

function welcome_mail_html(string $app, string $name, string $to, string $link, string $logoUrl, string $restaurantName = '', string $restaurantLogoUrl = ''): string
{
    $appHtml = h($app);
    $nameHtml = h($name);
    $toHtml = h($to);
    $linkHtml = h($link);
    $logo = '';
    if ($logoUrl !== '') {
        $logo = '<img src="' . h($logoUrl) . '" alt="' . $appHtml . '" width="40" height="40" style="display:block;width:40px;height:40px;border:0;border-radius:8px;background:#ffffff;">';
    }
    $button = '<a href="' . $linkHtml . '" style="display:inline-block;background:#c6532a;color:#ffffff;font-family:Segoe UI,Arial,sans-serif;font-size:16px;font-weight:600;line-height:1;text-decoration:none;padding:14px 22px;border-radius:999px;">Iniciar sesión</a>';
    $restaurant = welcome_restaurant_html($restaurantName, $restaurantLogoUrl);

    return '<!DOCTYPE html><html lang="es"><body style="margin:0;padding:0;background:#f3eee6;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3eee6;margin:0;padding:0;">'
        . '<tr><td align="center" style="padding:32px 16px;">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#fffdf9;border:1px solid #e4d9cb;border-radius:16px;overflow:hidden;">'
        . '<tr><td style="padding:20px 28px;background:#fffdf9;border-bottom:1px solid #e4d9cb;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . ($logo !== '' ? '<td style="padding-right:12px;vertical-align:middle;">' . $logo . '</td>' : '')
        . '<td style="vertical-align:middle;font-family:Georgia,Palatino,serif;font-size:22px;line-height:1.2;color:#221c16;">' . $appHtml . '</td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="height:4px;background:#c6532a;font-size:0;line-height:0;">&nbsp;</td></tr>'
        . '<tr><td style="padding:28px 28px 8px;font-family:Segoe UI,Arial,sans-serif;color:#221c16;font-size:16px;line-height:1.55;">'
        . '<h1 style="margin:0 0 12px;font-family:Georgia,Palatino,serif;font-size:28px;line-height:1.2;font-weight:560;color:#221c16;">Bienvenido, ' . $nameHtml . '</h1>'
        . '<p style="margin:0 0 14px;">Tu cuenta en ' . $appHtml . ' está lista. Entra con <strong>' . $toHtml . '</strong>.</p>'
        . $restaurant
        . '<p style="margin:0 0 22px;">Los menús siguen abiertos sin una cuenta. Este mensaje confirma la cuenta que acabas de crear.</p>'
        . $button
        . '</td></tr>'
        . '<tr><td style="padding:22px 28px 28px;font-family:Segoe UI,Arial,sans-serif;color:#6d6258;font-size:15px;line-height:1.55;">'
        . '<p style="margin:0 0 8px;color:#221c16;"><strong>Welcome, ' . $nameHtml . '</strong></p>'
        . '<p style="margin:0;">Your ' . $appHtml . ' account is ready. Sign in with ' . $toHtml . '. Menus stay open without an account.'
        . ($restaurantName !== '' ? ' You are registered with <strong>' . h($restaurantName) . '</strong>.' : '')
        . '</p>'
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px;background:#f3eee6;font-family:Segoe UI,Arial,sans-serif;font-size:13px;line-height:1.4;color:#6d6258;">' . $appHtml . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/**
 * @return array{to: string, subject: string, plain_subject: string, body: string, html: string, headers: string, envelope: string}|null
 */
function restaurant_mail_logo_url(string $restaurantName, string $logoPath): string
{
    if ($restaurantName === '') {
        return '';
    }
    $logoPath = ltrim(str_replace('\\', '/', trim($logoPath)), '/');
    if ($logoPath === '' || preg_match('/[\r\n]/', $logoPath) === 1 || str_contains($logoPath, '..')) {
        return '';
    }
    if (!is_file(APP_ROOT . '/uploads/' . $logoPath)) {
        return '';
    }
    return mail_public_url(upload_url($logoPath));
}

function build_welcome_mail(string $to, string $name, string $restaurantName = '', string $restaurantLogoPath = ''): ?array
{
    $sender = mail_sender();
    if (config('env') === 'local' && $sender === null) {
        $sender = ['email' => 'local@localhost', 'name' => site_brand_name()];
    }
    $to = normalize_email($to);
    $name = trim(preg_replace('/[\r\n\x00]+/', ' ', $name) ?? '');
    if ($sender === null || $name === '' || validate_email($to) !== null || preg_match('/[\r\n]/', $to) === 1) {
        return null;
    }

    $app = site_brand_name();
    $link = absolute_url('/login.php');
    if (preg_match('/[\r\n]/', $app . $link) === 1 || (!str_starts_with($link, 'https://') && !str_starts_with($link, 'http://'))) {
        return null;
    }

    $restaurantName = trim(preg_replace('/[\r\n\x00]+/', ' ', $restaurantName) ?? '');
    $subject = 'Bienvenido a ' . $app;
    $body = "Bienvenido a " . $app . ", " . $name . ".\r\n\r\n"
        . "Tu cuenta está lista. Entra con " . $to . ":\r\n\r\n"
        . $link . "\r\n\r\n"
        . ($restaurantName !== '' ? "Quedaste registrado en " . $restaurantName . ".\r\n\r\n" : '')
        . "Los menús siguen abiertos sin una cuenta. Este mensaje confirma la cuenta que acabas de crear.\r\n\r\n"
        . "---\r\n\r\n"
        . "Welcome to " . $app . ", " . $name . ".\r\n\r\n"
        . "Your account is ready. Sign in with " . $to . ":\r\n\r\n"
        . $link . "\r\n\r\n"
        . ($restaurantName !== '' ? "You are registered with " . $restaurantName . ".\r\n\r\n" : '')
        . "Menus stay open without an account. This message confirms the account you just created.\r\n";
    $logoPath = site_setting('logo_path');
    $logoUrl = '';
    if (is_string($logoPath) && $logoPath !== '') {
        $logoUrl = mail_public_url(upload_url($logoPath));
    }

    $restaurantLogoUrl = restaurant_mail_logo_url($restaurantName, $restaurantLogoPath);
    return mail_message($sender, $to, $subject, $body, welcome_mail_html($app, $name, $to, $link, $logoUrl, $restaurantName, $restaurantLogoUrl));
}

function send_password_reset_email(string $to, string $link): bool
{
    $message = build_password_reset_mail($to, $link);
    if ($message === null || $message['envelope'] === '-f local@localhost') {
        return false;
    }
    return @mail(
        $message['to'],
        $message['subject'],
        $message['body'],
        $message['headers'],
        $message['envelope']
    );
}

/**
 * @return array{to: string, subject: string, plain_subject: string, body: string, html: string, headers: string, envelope: string}|null
 */
function build_comment_reply_mail(string $to, string $name, string $comment, string $reply, string $fromLabel = '', string $logoPath = ''): ?array
{
    $sender = mail_sender();
    if (config('env') === 'local' && $sender === null) {
        $sender = ['email' => 'local@localhost', 'name' => site_brand_name()];
    }
    $to = normalize_email($to);
    $name = trim(preg_replace('/[\r\n\x00]+/', ' ', $name) ?? '');
    $comment = trim(str_replace(["\r\n", "\r"], "\n", $comment));
    $reply = trim(str_replace(["\r\n", "\r"], "\n", $reply));
    $fromLabel = trim(preg_replace('/[\r\n\x00]+/', ' ', $fromLabel) ?? '');
    if ($sender === null || $name === '' || $comment === '' || $reply === '' || validate_email($to) !== null || preg_match('/[\r\n]/', $to) === 1) {
        return null;
    }
    $app = $fromLabel !== '' ? $fromLabel : site_brand_name();
    if (preg_match('/[\r\n]/', $app) === 1) {
        return null;
    }
    $subject = 'Respuesta de ' . $app;
    $commentPlain = str_replace("\n", "\r\n", $comment);
    $replyPlain = str_replace("\n", "\r\n", $reply);
    $body = "Hola " . $name . ",\r\n\r\n"
        . $replyPlain . "\r\n\r\n"
        . "Tu comentario:\r\n" . $commentPlain . "\r\n\r\n"
        . "---\r\n\r\n"
        . "Hello " . $name . ",\r\n\r\n"
        . $replyPlain . "\r\n\r\n"
        . "Your comment:\r\n" . $commentPlain . "\r\n";
    if ($fromLabel === '') {
        $logoPath = (string) (site_setting('logo_path') ?? '');
    }
    $logoUrl = $logoPath !== '' ? mail_public_url(upload_url($logoPath)) : '';
    return mail_message($sender, $to, $subject, $body, comment_reply_html($app, $name, $comment, $reply, $logoUrl));
}

function comment_reply_html(string $app, string $name, string $comment, string $reply, string $logoUrl): string
{
    $appHtml = h($app);
    $nameHtml = h($name);
    $replyHtml = nl2br(h($reply));
    $commentHtml = nl2br(h($comment));
    $logo = '';
    if ($logoUrl !== '') {
        $logo = '<img src="' . h($logoUrl) . '" alt="' . $appHtml . '" width="40" height="40" style="display:block;width:40px;height:40px;border:0;border-radius:8px;background:#ffffff;">';
    }
    return '<!DOCTYPE html><html lang="es"><body style="margin:0;padding:0;background:#f3eee6;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3eee6;margin:0;padding:0;">'
        . '<tr><td align="center" style="padding:32px 16px;">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#fffdf9;border:1px solid #e4d9cb;border-radius:16px;overflow:hidden;">'
        . '<tr><td style="padding:20px 28px;background:#fffdf9;border-bottom:1px solid #e4d9cb;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . ($logo !== '' ? '<td style="padding-right:12px;vertical-align:middle;">' . $logo . '</td>' : '')
        . '<td style="vertical-align:middle;font-family:Georgia,Palatino,serif;font-size:22px;line-height:1.2;color:#221c16;">' . $appHtml . '</td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="height:4px;background:#c6532a;font-size:0;line-height:0;">&nbsp;</td></tr>'
        . '<tr><td style="padding:28px 28px 8px;font-family:Segoe UI,Arial,sans-serif;color:#221c16;font-size:16px;line-height:1.55;">'
        . '<h1 style="margin:0 0 12px;font-family:Georgia,Palatino,serif;font-size:28px;line-height:1.2;font-weight:560;color:#221c16;">Hola, ' . $nameHtml . '</h1>'
        . '<p style="margin:0 0 14px;">' . $replyHtml . '</p>'
        . '<p style="margin:0 0 8px;color:#6d6258;">Tu comentario</p>'
        . '<p style="margin:0 0 22px;">' . $commentHtml . '</p>'
        . '</td></tr>'
        . '<tr><td style="padding:22px 28px 28px;font-family:Segoe UI,Arial,sans-serif;color:#6d6258;font-size:15px;line-height:1.55;">'
        . '<p style="margin:0 0 8px;color:#221c16;"><strong>Hello, ' . $nameHtml . '</strong></p>'
        . '<p style="margin:0 0 14px;">' . $replyHtml . '</p>'
        . '<p style="margin:0;">Your comment: ' . $commentHtml . '</p>'
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px;background:#f3eee6;font-family:Segoe UI,Arial,sans-serif;font-size:13px;line-height:1.4;color:#6d6258;">' . $appHtml . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function send_comment_reply_email(string $to, string $name, string $comment, string $reply, string $fromLabel = '', string $logoPath = ''): bool
{
    $message = build_comment_reply_mail($to, $name, $comment, $reply, $fromLabel, $logoPath);
    if ($message === null || $message['envelope'] === '-f local@localhost') {
        return false;
    }
    return @mail(
        $message['to'],
        $message['subject'],
        $message['body'],
        $message['headers'],
        $message['envelope']
    );
}

/**
 * @return array{to: string, subject: string, plain_subject: string, body: string, html: string, headers: string, envelope: string}|null
 */
function build_restaurant_owner_mail(string $to, string $ownerName, string $restaurantName): ?array
{
    $sender = mail_sender();
    if (config('env') === 'local' && $sender === null) {
        $sender = ['email' => 'local@localhost', 'name' => site_brand_name()];
    }
    $to = normalize_email($to);
    $ownerName = trim(preg_replace('/[\r\n\x00]+/', ' ', $ownerName) ?? '');
    $restaurantName = trim(preg_replace('/[\r\n\x00]+/', ' ', $restaurantName) ?? '');
    if ($sender === null || $ownerName === '' || $restaurantName === '' || validate_email($to) !== null || preg_match('/[\r\n]/', $to) === 1) {
        return null;
    }

    $app = site_brand_name();
    $adminLink = absolute_url('/admin/index.php');
    $loginLink = absolute_url('/login.php');
    $forgotLink = absolute_url('/forgot-password.php');
    foreach ([$app, $adminLink, $loginLink, $forgotLink] as $value) {
        if (preg_match('/[\r\n]/', $value) === 1) {
            return null;
        }
    }
    if (!str_starts_with($adminLink, 'http://') && !str_starts_with($adminLink, 'https://')) {
        return null;
    }
    if (!str_starts_with($forgotLink, 'http://') && !str_starts_with($forgotLink, 'https://')) {
        return null;
    }

    $subject = 'Tu restaurante ' . $restaurantName . ' en ' . $app;
    $body = "Hola " . $ownerName . ",\r\n\r\n"
        . "El restaurante " . $restaurantName . " ya está creado en " . $app . ".\r\n\r\n"
        . "Administra el menú desde esta página:\r\n" . $adminLink . "\r\n\r\n"
        . "Tu usuario es " . $to . ".\r\n\r\n"
        . "Cambia la contraseña temporal. En la página de inicio de sesión, abre Olvidé mi contraseña:\r\n"
        . $loginLink . "\r\n" . $forgotLink . "\r\n\r\n"
        . "---\r\n\r\n"
        . "Hello " . $ownerName . ",\r\n\r\n"
        . "The restaurant " . $restaurantName . " has been created on " . $app . ".\r\n\r\n"
        . "Open the owner admin page:\r\n" . $adminLink . "\r\n\r\n"
        . "Your username is " . $to . ".\r\n\r\n"
        . "Update the temporary password. On the login page, use Forgot password:\r\n"
        . $loginLink . "\r\n" . $forgotLink . "\r\n";
    $logoPath = site_setting('logo_path');
    $logoUrl = is_string($logoPath) && $logoPath !== '' ? mail_public_url(upload_url($logoPath)) : '';

    return mail_message($sender, $to, $subject, $body, restaurant_owner_mail_html($app, $ownerName, $restaurantName, $to, $adminLink, $loginLink, $forgotLink, $logoUrl));
}

function restaurant_owner_mail_html(string $app, string $ownerName, string $restaurantName, string $to, string $adminLink, string $loginLink, string $forgotLink, string $logoUrl): string
{
    $appHtml = h($app);
    $nameHtml = h($ownerName);
    $restaurantHtml = h($restaurantName);
    $toHtml = h($to);
    $adminHtml = h($adminLink);
    $loginHtml = h($loginLink);
    $forgotHtml = h($forgotLink);
    $logo = '';
    if ($logoUrl !== '') {
        $logo = '<img src="' . h($logoUrl) . '" alt="' . $appHtml . '" width="40" height="40" style="display:block;width:40px;height:40px;border:0;border-radius:8px;background:#ffffff;">';
    }
    $button = '<a href="' . $adminHtml . '" style="display:inline-block;background:#c6532a;color:#ffffff;font-family:Segoe UI,Arial,sans-serif;font-size:16px;font-weight:600;line-height:1;text-decoration:none;padding:14px 22px;border-radius:999px;">Abrir la administración</a>';

    return '<!DOCTYPE html><html lang="es"><body style="margin:0;padding:0;background:#f3eee6;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3eee6;margin:0;padding:0;">'
        . '<tr><td align="center" style="padding:32px 16px;">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#fffdf9;border:1px solid #e4d9cb;border-radius:16px;overflow:hidden;">'
        . '<tr><td style="padding:20px 28px;background:#fffdf9;border-bottom:1px solid #e4d9cb;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . ($logo !== '' ? '<td style="padding-right:12px;vertical-align:middle;">' . $logo . '</td>' : '')
        . '<td style="vertical-align:middle;font-family:Georgia,Palatino,serif;font-size:22px;line-height:1.2;color:#221c16;">' . $appHtml . '</td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="height:4px;background:#c6532a;font-size:0;line-height:0;">&nbsp;</td></tr>'
        . '<tr><td style="padding:28px 28px 8px;font-family:Segoe UI,Arial,sans-serif;color:#221c16;font-size:16px;line-height:1.55;">'
        . '<h1 style="margin:0 0 12px;font-family:Georgia,Palatino,serif;font-size:28px;line-height:1.2;font-weight:560;color:#221c16;">Tu restaurante está listo</h1>'
        . '<p style="margin:0 0 14px;">Hola ' . $nameHtml . ', el restaurante <strong>' . $restaurantHtml . '</strong> ya está creado en ' . $appHtml . '.</p>'
        . '<p style="margin:0 0 18px;">Administra el menú desde la página del dueño.</p>'
        . $button
        . '<p style="margin:18px 0 0;font-size:13px;line-height:1.45;color:#6d6258;">Si el botón no abre, copia este enlace:<br><a href="' . $adminHtml . '" style="color:#9a3e1c;word-break:break-all;">' . $adminHtml . '</a></p>'
        . '<p style="margin:18px 0 8px;">Tu usuario es <strong>' . $toHtml . '</strong>.</p>'
        . '<p style="margin:0 0 8px;">Cambia la contraseña temporal. En la <a href="' . $loginHtml . '" style="color:#9a3e1c;">página de inicio de sesión</a>, abre Olvidé mi contraseña.</p>'
        . '<p style="margin:0 0 22px;font-size:13px;line-height:1.45;"><a href="' . $forgotHtml . '" style="color:#9a3e1c;word-break:break-all;">' . $forgotHtml . '</a></p>'
        . '</td></tr>'
        . '<tr><td style="padding:22px 28px 28px;font-family:Segoe UI,Arial,sans-serif;color:#6d6258;font-size:15px;line-height:1.55;">'
        . '<p style="margin:0 0 8px;color:#221c16;"><strong>Your restaurant is ready</strong></p>'
        . '<p style="margin:0 0 14px;">Hello ' . $nameHtml . ', the restaurant <strong>' . $restaurantHtml . '</strong> has been created on ' . $appHtml . '. Open the owner admin page: <a href="' . $adminHtml . '" style="color:#9a3e1c;word-break:break-all;">' . $adminHtml . '</a></p>'
        . '<p style="margin:0;">Your username is <strong>' . $toHtml . '</strong>. Update the temporary password. On the <a href="' . $loginHtml . '" style="color:#9a3e1c;">login page</a>, use Forgot password: <a href="' . $forgotHtml . '" style="color:#9a3e1c;word-break:break-all;">' . $forgotHtml . '</a></p>'
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px;background:#f3eee6;font-family:Segoe UI,Arial,sans-serif;font-size:13px;line-height:1.4;color:#6d6258;">' . $appHtml . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function send_restaurant_owner_email(string $to, string $ownerName, string $restaurantName): bool
{
    $message = build_restaurant_owner_mail($to, $ownerName, $restaurantName);
    if ($message === null || $message['envelope'] === '-f local@localhost') {
        return false;
    }
    return @mail(
        $message['to'],
        $message['subject'],
        $message['body'],
        $message['headers'],
        $message['envelope']
    );
}

function admin_notice_mail_html(string $app, string $message, string $logoUrl): string
{
    $appHtml = h($app);
    $bodyHtml = nl2br(h($message));
    $logo = '';
    if ($logoUrl !== '') {
        $logo = '<img src="' . h($logoUrl) . '" alt="' . $appHtml . '" width="40" height="40" style="display:block;width:40px;height:40px;border:0;border-radius:8px;background:#ffffff;">';
    }

    return '<!DOCTYPE html><html lang="es"><body style="margin:0;padding:0;background:#f3eee6;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3eee6;margin:0;padding:0;">'
        . '<tr><td align="center" style="padding:32px 16px;">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#fffdf9;border:1px solid #e4d9cb;border-radius:16px;overflow:hidden;">'
        . '<tr><td style="padding:20px 28px;background:#fffdf9;border-bottom:1px solid #e4d9cb;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . ($logo !== '' ? '<td style="padding-right:12px;vertical-align:middle;">' . $logo . '</td>' : '')
        . '<td style="vertical-align:middle;font-family:Georgia,Palatino,serif;font-size:22px;line-height:1.2;color:#221c16;">' . $appHtml . '</td>'
        . '</tr></table></td></tr>'
        . '<tr><td style="height:4px;background:#c6532a;font-size:0;line-height:0;">&nbsp;</td></tr>'
        . '<tr><td style="padding:28px 28px 8px;font-family:Segoe UI,Arial,sans-serif;color:#221c16;font-size:16px;line-height:1.55;">'
        . '<p style="margin:0 0 8px;font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#9a3e1c;font-weight:600;">Administración</p>'
        . '<p style="margin:0;">' . $bodyHtml . '</p>'
        . '</td></tr>'
        . '<tr><td style="padding:8px 28px 28px;font-family:Segoe UI,Arial,sans-serif;color:#6d6258;font-size:15px;line-height:1.55;">'
        . '<p style="margin:0;">A message from the ' . $appHtml . ' administrators.</p>'
        . '</td></tr>'
        . '<tr><td style="padding:16px 28px;background:#f3eee6;font-family:Segoe UI,Arial,sans-serif;font-size:13px;line-height:1.4;color:#6d6258;">' . $appHtml . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/**
 * @return array{to: string, subject: string, plain_subject: string, body: string, html: string, headers: string, envelope: string}|null
 */
/**
 * @param list<string> $bccEmails
 */
function build_admin_notice_mail(string $subject, string $message, string $fromEmail, array $bccEmails): ?array
{
    $fromEmail = normalize_email($fromEmail);
    $subject = trim(preg_replace('/[\r\n\x00]+/', ' ', $subject) ?? '');
    $message = trim(str_replace("\0", '', $message));
    $hidden = [];
    foreach ($bccEmails as $email) {
        $email = normalize_email((string) $email);
        if (validate_email($email) !== null || preg_match('/[\r\n]/', $email) === 1) {
            return null;
        }
        if ($email !== $fromEmail) {
            $hidden[$email] = $email;
        }
    }
    if ($subject === '' || $message === '' || validate_email($fromEmail) !== null || preg_match('/[\r\n]/', $fromEmail) === 1 || $hidden === []) {
        return null;
    }
    $sender = ['email' => $fromEmail, 'name' => site_brand_name()];
    $app = site_brand_name();
    $body = $message . "\r\n\r\n---\r\n" . $app . "\r\n\r\nA message from the " . $app . " administrators.\r\n";
    $logoPath = site_setting('logo_path');
    $logoUrl = is_string($logoPath) && $logoPath !== '' ? mail_public_url(upload_url($logoPath)) : '';

    $built = mail_message($sender, $fromEmail, $subject, $body, admin_notice_mail_html($app, $message, $logoUrl), implode(', ', $hidden));
    $built['text'] = $body;
    $built['from_email'] = $sender['email'];
    $built['from_name'] = $sender['name'];
    return $built;
}

function deliver_mail_message(array $message): bool
{
    if (($message['to'] ?? '') === '' || ($message['envelope'] ?? '') === '-f local@localhost') {
        return false;
    }
    return @mail(
        (string) $message['to'],
        (string) $message['subject'],
        (string) $message['body'],
        (string) $message['headers'],
        (string) $message['envelope']
    );
}

function store_sent_email(array $message, string $bccRecipients, string $status, int $recipientCount): void
{
    if (!in_array($status, ['sent', 'failed', 'preview'], true)) {
        $status = 'failed';
    }
    db()->prepare(
        'INSERT INTO sent_emails
            (sent_by, from_email, from_name, to_email, bcc_recipients, subject, body_text, body_html, status, recipient_count)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        actor_id(),
        (string) ($message['from_email'] ?? $message['to'] ?? ''),
        (string) ($message['from_name'] ?? ''),
        (string) ($message['to'] ?? ''),
        $bccRecipients,
        (string) ($message['plain_subject'] ?? ''),
        (string) ($message['text'] ?? ''),
        (string) ($message['html'] ?? ''),
        $status,
        max(0, $recipientCount),
    ]);
}

/**
 * @param list<string> $bccEmails
 */
function send_admin_notice_email(string $subject, string $message, string $fromEmail, array $bccEmails): bool
{
    $built = build_admin_notice_mail($subject, $message, $fromEmail, $bccEmails);
    return $built !== null && deliver_mail_message($built);
}

function send_welcome_email(string $to, string $name, string $restaurantName = '', string $restaurantLogoPath = ''): bool
{
    $message = build_welcome_mail($to, $name, $restaurantName, $restaurantLogoPath);
    if ($message === null || $message['envelope'] === '-f local@localhost') {
        return false;
    }
    return @mail(
        $message['to'],
        $message['subject'],
        $message['body'],
        $message['headers'],
        $message['envelope']
    );
}

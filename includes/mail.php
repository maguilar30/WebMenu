<?php
declare(strict_types=1);

/**
 * WebhostingPad sends through the account's mail server. The From address
 * must be a mailbox created in cPanel, and the envelope sender (-f) must
 * match it or the message is dropped.
 *
 * @return array{to: string, subject: string, body: string, headers: string, envelope: string}|null
 */
function build_password_reset_mail(string $to, string $link): ?array
{
    $mail = config('mail');
    $fromEmail = is_array($mail) ? normalize_email((string) ($mail['from_email'] ?? '')) : '';
    $fromName = is_array($mail) ? trim((string) ($mail['from_name'] ?? '')) : '';
    if ($fromName === '') {
        $fromName = (string) config('name', 'WebMenu');
    }
    if (validate_email($fromEmail) !== null || validate_email($to) !== null) {
        return null;
    }
    if (preg_match('/[\r\n]/', $fromEmail . $fromName . $to . $link) === 1) {
        return null;
    }
    if (!str_starts_with($link, 'https://') && !str_starts_with($link, 'http://')) {
        return null;
    }

    $app = (string) config('name', 'WebMenu');
    $subject = 'Reset your ' . $app . ' password';
    $body = $app . " password reset\r\n\r\n"
        . "A password reset was requested for this address. Open the link below within one hour:\r\n\r\n"
        . $link . "\r\n\r\n"
        . "If you did not ask for this, ignore this email. Your password will stay the same.\r\n";
    $safeName = addcslashes($fromName, '"\\');
    $headers = implode("\r\n", [
        'Date: ' . date(DATE_RFC2822),
        'From: "' . $safeName . '" <' . $fromEmail . '>',
        'Reply-To: ' . $fromEmail,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ]);

    return [
        'to' => $to,
        'subject' => '=?UTF-8?B?' . base64_encode($subject) . '?=',
        'body' => $body,
        'headers' => $headers,
        'envelope' => '-f ' . $fromEmail,
    ];
}

function send_password_reset_email(string $to, string $link): bool
{
    $message = build_password_reset_mail($to, $link);
    if ($message === null) {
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

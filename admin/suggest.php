<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

[, $restaurant] = require_restaurant_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    suggest_json([
        'ok' => false,
        'key' => 'suggest.failed',
        'error' => 'The suggestion could not be created. Try again.',
    ], 405);
}

verify_csrf();

$kind = post('kind');
if (!in_array($kind, ['category', 'dish'], true)) {
    suggest_json([
        'ok' => false,
        'key' => 'suggest.failed',
        'error' => 'The suggestion could not be created. Try again.',
    ], 400);
}

$source = trim(strip_tags(post('name')));
if ($source === '') {
    suggest_json([
        'ok' => false,
        'key' => 'suggest.empty',
        'error' => 'Enter a name before asking for a suggestion.',
    ], 400);
}

$ai = config('ai');
$apiKey = is_array($ai) ? trim((string) ($ai['api_key'] ?? '')) : '';
if ($apiKey === '') {
    suggest_json([
        'ok' => false,
        'key' => 'suggest.noKey',
        'error' => 'Add an OpenAI API key before using suggestions.',
    ], 400);
}

if (suggestion_is_limited((int) $restaurant['id'], suggestion_daily_cap($restaurant))) {
    suggest_json([
        'ok' => false,
        'key' => 'suggest.limited',
        'error' => 'Too many suggestions today. Try again tomorrow.',
    ], 429);
}

$categoryName = '';
if ($kind === 'dish') {
    $category = find_category((int) post('category_id'), (int) $restaurant['id']);
    if ($category) {
        $categoryName = trim((string) $category['name']);
    }
}

$result = suggest_menu_copy($kind, $source, (string) $restaurant['name'], $categoryName);
$status = 200;
if (!$result['ok']) {
    $status = ($result['key'] ?? '') === 'suggest.limited' ? 429 : 400;
}
suggest_json($result, $status);

/**
 * @param array{ok: bool, key?: string, error?: string, fields?: array<string, string>} $payload
 */
function suggest_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

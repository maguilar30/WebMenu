<?php
declare(strict_types=1);

/**
 * @return array{ok: true, fields: array{name: string, name_es: string, description: string, description_es: string}}|array{ok: false, key: string, error: string}
 */
function suggest_menu_copy(string $kind, string $source, string $restaurantName = '', string $categoryName = ''): array
{
    $ai = config('ai');
    $apiKey = is_array($ai) ? trim((string) ($ai['api_key'] ?? '')) : '';
    $model = is_array($ai) ? trim((string) ($ai['model'] ?? '')) : '';
    if ($model === '') {
        $model = 'gpt-4o-mini';
    }
    if ($apiKey === '' || preg_match('/[\r\n]/', $apiKey) === 1 || preg_match('/[\r\n]/', $model) === 1) {
        return [
            'ok' => false,
            'key' => 'suggest.noKey',
            'error' => 'Add an OpenAI API key before using suggestions.',
        ];
    }

    $limits = $kind === 'category'
        ? ['name' => 120, 'description' => 255]
        : ['name' => 160, 'description' => 4000];
    $source = trim(preg_replace('/\s+/', ' ', strip_tags($source)) ?? '');
    if ($source === '') {
        return [
            'ok' => false,
            'key' => 'suggest.empty',
            'error' => 'Enter a name before asking for a suggestion.',
        ];
    }
    if (mb_strlen($source) > 160) {
        $source = mb_substr($source, 0, 160);
    }

    $prompt = "Kind: " . $kind . "\n"
        . "Restaurant: " . ($restaurantName !== '' ? $restaurantName : 'Unknown') . "\n"
        . ($kind === 'dish' && $categoryName !== '' ? "Category: " . $categoryName . "\n" : '')
        . "Name: " . $source;
    $body = json_encode([
        'model' => $model,
        'temperature' => 0.4,
        'response_format' => ['type' => 'json_object'],
        'messages' => [
            [
                'role' => 'system',
                'content' => 'You write restaurant menu copy. Return only JSON with the keys name, name_es, description, and description_es. '
                    . 'name and description are English. name_es and description_es are Spanish. '
                    . 'Improve the given name so it reads well on a menu, and write a short description in both languages. '
                    . 'Use only what the name supports. Do not invent prices, allergens, origins, or ingredients that the name does not imply. '
                    . 'A category description is one short line. A dish description is one or two sentences.',
            ],
            ['role' => 'user', 'content' => $prompt],
        ],
    ], JSON_UNESCAPED_UNICODE);
    if ($body === false) {
        return suggestion_failed();
    }

    $http = ai_http_post(
        'https://api.openai.com/v1/chat/completions',
        [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
        $body
    );
    $raw = $http['body'];
    if ($http['status'] === 402 || suggestion_is_billing($raw)) {
        return [
            'ok' => false,
            'key' => 'suggest.billing',
            'error' => 'The OpenAI account has no credits left. Add credits and try again.',
        ];
    }
    if (!is_string($raw) || $http['status'] < 200 || $http['status'] >= 300) {
        return suggestion_failed();
    }
    $decoded = json_decode($raw, true);
    $content = is_array($decoded) ? ($decoded['choices'][0]['message']['content'] ?? null) : null;
    $fields = is_string($content) ? json_decode($content, true) : null;
    if (!is_array($fields)) {
        return suggestion_failed();
    }

    $clean = [];
    foreach (['name', 'name_es', 'description', 'description_es'] as $field) {
        $value = trim(strip_tags((string) ($fields[$field] ?? '')));
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        if ($field === 'name' || $field === 'name_es') {
            $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');
            $max = $limits['name'];
        } else {
            $value = trim($value);
            $max = $limits['description'];
        }
        if (mb_strlen($value) > $max) {
            $value = rtrim(mb_substr($value, 0, $max));
        }
        $clean[$field] = $value;
    }
    if ($clean['name'] === '' || $clean['name_es'] === '') {
        return suggestion_failed();
    }

    return ['ok' => true, 'fields' => $clean];
}

/**
 * @return array{ok: false, key: string, error: string}
 */
function suggestion_failed(): array
{
    return [
        'ok' => false,
        'key' => 'suggest.failed',
        'error' => 'The suggestion could not be created. Try again.',
    ];
}

function suggestion_is_limited(int $restaurantId, ?int $cap): bool
{
    if ($cap === null) {
        return false;
    }
    if ($cap < 1) {
        return true;
    }
    $insert = db()->prepare(
        'INSERT INTO suggestion_usage (restaurant_id, used_on, request_count) VALUES (?, CURDATE(), 1)
         ON DUPLICATE KEY UPDATE request_count = request_count + 1'
    );
    $insert->execute([$restaurantId]);
    $count = db()->prepare('SELECT request_count FROM suggestion_usage WHERE restaurant_id = ? AND used_on = CURDATE()');
    $count->execute([$restaurantId]);
    if ((int) $count->fetchColumn() <= $cap) {
        return false;
    }
    db()->prepare(
        'UPDATE suggestion_usage SET request_count = request_count - 1 WHERE restaurant_id = ? AND used_on = CURDATE()'
    )->execute([$restaurantId]);
    return true;
}

function suggestion_is_billing(?string $body): bool
{
    if ($body === null || $body === '') {
        return false;
    }
    $decoded = json_decode($body, true);
    $message = is_array($decoded) ? strtolower((string) ($decoded['error']['message'] ?? '')) : '';
    $code = is_array($decoded) ? strtolower((string) ($decoded['error']['code'] ?? '')) : '';
    $haystack = $code . ' ' . $message;
    foreach (['insufficient_quota', 'billing', 'credits', 'quota'] as $needle) {
        if (str_contains($haystack, $needle)) {
            return true;
        }
    }
    return false;
}

/**
 * @param list<string> $headers
 * @return array{status: int, body: ?string}
 */
function ai_http_post(string $url, array $headers, string $body): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 0, 'body' => null];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [
            'status' => $status,
            'body' => is_string($response) ? $response : null,
        ];
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $body,
            'timeout' => 20,
            'ignore_errors' => true,
        ],
    ]);
    $response = @file_get_contents($url, false, $context);
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $match) === 1) {
            $status = (int) $match[1];
        }
    }
    return [
        'status' => $status,
        'body' => is_string($response) ? $response : null,
    ];
}

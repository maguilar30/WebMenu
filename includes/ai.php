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
 * @param array{text?: string, images?: list<array{mime: string, data: string}>} $extracted
 * @param list<array{id?: int, name?: string, name_es?: string}> $existingCategories
 * @return array{ok: true, categories: list<array<string, mixed>>}|array{ok: false, key: string, error: string}
 */
function import_menu_from_upload(array $extracted, string $restaurantName, array $existingCategories = []): array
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

    $text = trim((string) ($extracted['text'] ?? ''));
    $images = [];
    foreach ($extracted['images'] ?? [] as $image) {
        if (!is_array($image)) {
            continue;
        }
        $mime = strtolower(trim((string) ($image['mime'] ?? '')));
        $data = (string) ($image['data'] ?? '');
        if ($data === '' || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            continue;
        }
        $images[] = ['mime' => $mime, 'data' => $data];
        if (count($images) >= 4) {
            break;
        }
    }
    if ($text === '' && $images === []) {
        return [
            'ok' => false,
            'key' => 'import.emptyFile',
            'error' => 'No menu text could be read from that file. Try a photo or a text PDF.',
        ];
    }
    if (mb_strlen($text) > 40000) {
        $text = mb_substr($text, 0, 40000);
    }

    $existingLines = [];
    foreach ($existingCategories as $category) {
        $name = trim((string) ($category['name'] ?? ''));
        $nameEs = trim((string) ($category['name_es'] ?? ''));
        if ($name === '' && $nameEs === '') {
            continue;
        }
        $existingLines[] = '- ' . $name . ($nameEs !== '' ? ' / ' . $nameEs : '');
    }

    $prompt = "Restaurant: " . ($restaurantName !== '' ? $restaurantName : 'Unknown') . "\n";
    if ($existingLines !== []) {
        $prompt .= "Existing categories on this menu:\n" . implode("\n", $existingLines) . "\n";
    }
    if ($text !== '') {
        $prompt .= "Menu file text:\n" . $text;
    } else {
        $prompt .= "Read the attached menu image or images.";
    }

    $userContent = [
        ['type' => 'text', 'text' => $prompt],
    ];
    foreach ($images as $image) {
        $userContent[] = [
            'type' => 'image_url',
            'image_url' => ['url' => 'data:' . $image['mime'] . ';base64,' . $image['data']],
        ];
    }

    $body = json_encode([
        'model' => $model,
        'temperature' => 0.2,
        'response_format' => ['type' => 'json_object'],
        'messages' => [
            [
                'role' => 'system',
                'content' => 'You extract a restaurant menu. Return only JSON with the key categories, an array of objects. '
                    . 'Each category has name, name_es, description, description_es, and dishes. '
                    . 'Each dish has name, name_es, description, description_es, and price. '
                    . 'name and description are English. name_es and description_es are Spanish. '
                    . 'Keep names close to the source. Write a short description in both languages from the source text. '
                    . 'If the source is already in one language, translate the other. '
                    . 'price is a number such as 12.50 or 2900 when the source shows a price, otherwise an empty string. '
                    . 'Costa Rican prices such as ₡2.900 or 2.900 mean 2900, not 2.90. '
                    . 'Reuse an existing category name when the imported group is the same group. '
                    . 'If a dish has no category, put it in a category named Menu. '
                    . 'Do not invent dishes that are not in the file. Do not invent allergens or origins. '
                    . 'A category description is one short line. A dish description is one or two sentences.',
            ],
            ['role' => 'user', 'content' => $userContent],
        ],
    ], JSON_UNESCAPED_UNICODE);
    if ($body === false) {
        return import_menu_failed();
    }

    $http = ai_http_post(
        'https://api.openai.com/v1/chat/completions',
        [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
        $body,
        60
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
        return import_menu_failed();
    }
    $decoded = json_decode($raw, true);
    $content = is_array($decoded) ? ($decoded['choices'][0]['message']['content'] ?? null) : null;
    $payload = is_string($content) ? json_decode($content, true) : null;
    if (!is_array($payload)) {
        return import_menu_failed();
    }

    $categories = import_menu_sanitize_categories($payload['categories'] ?? null);
    if ($categories === []) {
        return [
            'ok' => false,
            'key' => 'import.noItems',
            'error' => 'No menu items were found in that file.',
        ];
    }

    return ['ok' => true, 'categories' => $categories];
}

/**
 * @return array{ok: false, key: string, error: string}
 */
function import_menu_failed(): array
{
    return [
        'ok' => false,
        'key' => 'import.failed',
        'error' => 'The import could not be created. Try again.',
    ];
}

/**
 * @return list<array{name: string, name_es: string, description: string, description_es: string, dishes: list<array{name: string, name_es: string, description: string, description_es: string, price: string}>}>
 */
function import_menu_sanitize_categories(mixed $rows): array
{
    if (!is_array($rows)) {
        return [];
    }
    $categories = [];
    foreach ($rows as $row) {
        if (!is_array($row) || count($categories) >= 40) {
            break;
        }
        $category = [
            'name' => import_menu_clean_text((string) ($row['name'] ?? ''), 120, true),
            'name_es' => import_menu_clean_text((string) ($row['name_es'] ?? ''), 120, true),
            'description' => import_menu_clean_text((string) ($row['description'] ?? ''), 255, false),
            'description_es' => import_menu_clean_text((string) ($row['description_es'] ?? ''), 255, false),
            'dishes' => [],
        ];
        if ($category['name'] === '' && $category['name_es'] !== '') {
            $category['name'] = $category['name_es'];
        }
        if ($category['name'] === '') {
            continue;
        }
        $dishes = $row['dishes'] ?? [];
        if (is_array($dishes)) {
            foreach ($dishes as $dish) {
                if (!is_array($dish) || count($category['dishes']) >= 80) {
                    break;
                }
                $cleanDish = [
                    'name' => import_menu_clean_text((string) ($dish['name'] ?? ''), 160, true),
                    'name_es' => import_menu_clean_text((string) ($dish['name_es'] ?? ''), 160, true),
                    'description' => import_menu_clean_text((string) ($dish['description'] ?? ''), 4000, false),
                    'description_es' => import_menu_clean_text((string) ($dish['description_es'] ?? ''), 4000, false),
                    'price' => '',
                ];
                if ($cleanDish['name'] === '' && $cleanDish['name_es'] !== '') {
                    $cleanDish['name'] = $cleanDish['name_es'];
                }
                if ($cleanDish['name'] === '') {
                    continue;
                }
                $price = parse_price((string) ($dish['price'] ?? ''));
                $cleanDish['price'] = $price ?? '';
                $category['dishes'][] = $cleanDish;
            }
        }
        $categories[] = $category;
    }
    return $categories;
}

function import_menu_clean_text(string $value, int $max, bool $singleLine): string
{
    $value = trim(strip_tags($value));
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    if ($singleLine) {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');
    } else {
        $value = trim($value);
    }
    if (mb_strlen($value) > $max) {
        $value = rtrim(mb_substr($value, 0, $max));
    }
    return $value;
}

function suggestion_cap_reached(int $restaurantId, ?int $cap): bool
{
    if ($cap === null) {
        return false;
    }
    if ($cap < 1) {
        return true;
    }
    return suggestion_usage_count($restaurantId) >= $cap;
}

function suggestion_record_use(int $restaurantId): void
{
    db()->prepare(
        'INSERT INTO suggestion_usage (restaurant_id, used_on, request_count) VALUES (?, CURDATE(), 1)
         ON DUPLICATE KEY UPDATE request_count = request_count + 1'
    )->execute([$restaurantId]);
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
function ai_http_post(string $url, array $headers, string $body, int $timeout = 20): array
{
    $timeout = max(5, $timeout);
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
            CURLOPT_TIMEOUT => $timeout,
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
            'timeout' => $timeout,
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

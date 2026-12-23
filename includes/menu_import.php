<?php
declare(strict_types=1);

/**
 * @return list<string>
 */
function menu_import_extensions(): array
{
    return ['pdf', 'doc', 'docx', 'txt', 'csv', 'rtf', 'xlsx', 'jpg', 'jpeg', 'png', 'webp', 'gif'];
}

function menu_import_accept_attr(): string
{
    return '.pdf,.doc,.docx,.txt,.csv,.rtf,.xlsx,.jpg,.jpeg,.png,.webp,.gif,application/pdf,text/plain,text/csv,image/jpeg,image/png,image/webp,image/gif';
}

/**
 * @return array{ok: true, path: string, name: string, ext: string}|array{ok: false, error: string}
 */
function menu_import_receive_upload(string $field): array
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return ['ok' => false, 'error' => 'Choose a menu file to import.'];
    }
    $file = $_FILES[$field];
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Choose a menu file to import.'];
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        $limit = ini_get('upload_max_filesize') ?: '2M';
        return ['ok' => false, 'error' => 'That file is larger than this server\'s upload limit (' . $limit . '). Use a smaller file, or raise that limit to at least 8M.'];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'The upload did not finish. Try again.'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'The upload did not finish. Try again.'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size < 1 || $size > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Use a file up to 8 MB.'];
    }
    $name = (string) ($file['name'] ?? 'menu');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, menu_import_extensions(), true)) {
        return ['ok' => false, 'error' => 'Use a PDF, Word, text, CSV, spreadsheet, or image file.'];
    }
    if (!menu_import_signature_ok($tmp, $ext)) {
        return ['ok' => false, 'error' => 'Use a PDF, Word, text, CSV, spreadsheet, or image file.'];
    }
    return ['ok' => true, 'path' => $tmp, 'name' => $name, 'ext' => $ext];
}

function menu_import_signature_ok(string $path, string $ext): bool
{
    $head = (string) file_get_contents($path, false, null, 0, 16);
    if ($head === '') {
        return false;
    }
    return match ($ext) {
        'pdf' => str_starts_with($head, '%PDF'),
        'docx', 'xlsx' => str_starts_with($head, "PK"),
        'doc' => str_starts_with($head, "\xD0\xCF\x11\xE0"),
        'rtf' => str_starts_with(ltrim($head), '{\\rtf'),
        'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
        'png' => str_starts_with($head, "\x89PNG\r\n\x1A\n"),
        'gif' => str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a'),
        'webp' => str_starts_with($head, 'RIFF') && str_contains(substr($head, 0, 16), 'WEBP'),
        'txt', 'csv' => !menu_import_looks_binary($path),
        default => false,
    };
}

function menu_import_looks_binary(string $path): bool
{
    $chunk = (string) file_get_contents($path, false, null, 0, 1024);
    return $chunk !== '' && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $chunk) === 1;
}

/**
 * @return array{ok: true, text: string, images: list<array{mime: string, data: string}>}|array{ok: false, error: string}
 */
function menu_import_extract(string $path, string $ext): array
{
    $raw = file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return ['ok' => false, 'error' => 'The menu file could not be read. Try another file.'];
    }

    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        $image = menu_import_image_payload($path, $ext);
        if ($image === null) {
            return ['ok' => false, 'error' => 'The menu file could not be read. Try another file.'];
        }
        return ['ok' => true, 'text' => '', 'images' => [$image]];
    }

    $text = match ($ext) {
        'txt', 'csv' => menu_import_plain_text($raw),
        'rtf' => menu_import_rtf_text($raw),
        'docx' => menu_import_docx_text($path),
        'xlsx' => menu_import_xlsx_text($path),
        'pdf' => menu_import_pdf_text($raw),
        'doc' => menu_import_doc_text($raw),
        default => '',
    };
    $text = trim($text);
    $images = [];
    if ($ext === 'pdf' && mb_strlen($text) < 40) {
        $images = menu_import_pdf_images($path);
        if ($images !== []) {
            $text = '';
        }
    }
    if ($text === '' && $images === []) {
        return ['ok' => false, 'error' => 'No menu text could be read from that file. Try a photo or a text PDF.'];
    }
    return ['ok' => true, 'text' => $text, 'images' => $images];
}

/**
 * @return array{mime: string, data: string}|null
 */
function menu_import_image_payload(string $path, string $ext): ?array
{
    $mime = match ($ext) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        default => '',
    };
    if ($mime === '') {
        return null;
    }
    $info = @getimagesize($path);
    if (is_array($info)) {
        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        if ($width < 1 || $height < 1 || $width > 8000 || $height > 8000) {
            return null;
        }
    }
    $raw = file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    return ['mime' => $mime, 'data' => base64_encode($raw)];
}

function menu_import_plain_text(string $raw): string
{
    if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
        $converted = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
        return is_string($converted) ? $converted : '';
    }
    if (!mb_check_encoding($raw, 'UTF-8')) {
        $converted = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        $raw = is_string($converted) ? $converted : $raw;
    }
    return str_replace("\0", '', $raw);
}

function menu_import_rtf_text(string $raw): string
{
    $raw = preg_replace('/\\\\\'([0-9a-fA-F]{2})/', '', $raw) ?? $raw;
    $raw = preg_replace('/\\\\[a-zA-Z]+-?\d* ?/', ' ', $raw) ?? $raw;
    $raw = str_replace(['{', '}'], ' ', $raw);
    return menu_import_plain_text($raw);
}

function menu_import_docx_text(string $path): string
{
    $xml = menu_import_zip_read($path, 'word/document.xml');
    if ($xml === null) {
        return '';
    }
    $xml = preg_replace('/<\/w:p>/', "\n", $xml) ?? $xml;
    $xml = preg_replace('/<w:tab[^>]*\/>/', "\t", $xml) ?? $xml;
    return menu_import_plain_text(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
}

function menu_import_xlsx_text(string $path): string
{
    $shared = [];
    $sharedXml = menu_import_zip_read($path, 'xl/sharedStrings.xml');
    if (is_string($sharedXml) && preg_match_all('/<si\b[^>]*>(.*?)<\/si>/s', $sharedXml, $items) > 0) {
        foreach ($items[1] as $item) {
            $shared[] = trim(html_entity_decode(strip_tags($item), ENT_QUOTES | ENT_XML1, 'UTF-8'));
        }
    }
    $lines = [];
    for ($i = 1; $i <= 8; $i++) {
        $sheet = menu_import_zip_read($path, 'xl/worksheets/sheet' . $i . '.xml');
        if ($sheet === null) {
            continue;
        }
        if (preg_match_all('/<c\b([^>]*)>(.*?)<\/c>/s', $sheet, $cells, PREG_SET_ORDER) < 1) {
            continue;
        }
        $row = [];
        $lastRow = null;
        foreach ($cells as $cell) {
            $attrs = $cell[1];
            $inner = $cell[2];
            $ref = '';
            if (preg_match('/r="([A-Z]+)(\d+)"/', $attrs, $match) === 1) {
                $ref = $match[2];
            }
            if ($lastRow !== null && $ref !== '' && $ref !== $lastRow && $row !== []) {
                $lines[] = implode("\t", $row);
                $row = [];
            }
            if ($ref !== '') {
                $lastRow = $ref;
            }
            $value = '';
            if (preg_match('/<v\b[^>]*>(.*?)<\/v>/s', $inner, $v) === 1) {
                $value = html_entity_decode($v[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
            } elseif (preg_match('/<t\b[^>]*>(.*?)<\/t>/s', $inner, $t) === 1) {
                $value = html_entity_decode(strip_tags($t[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
            if (str_contains($attrs, 't="s"') && isset($shared[(int) $value])) {
                $value = $shared[(int) $value];
            }
            $row[] = trim($value);
        }
        if ($row !== []) {
            $lines[] = implode("\t", $row);
        }
    }
    return implode("\n", $lines);
}

function menu_import_pdf_text(string $raw): string
{
    $objects = menu_import_pdf_objects($raw);
    menu_import_pdf_expand_object_streams($objects);
    $text = trim(menu_import_pdf_pages_text($objects));
    if ($text !== '') {
        return $text;
    }

    $chunks = [];
    foreach ($objects as $object) {
        $stream = (string) ($object['stream'] ?? '');
        if ($stream === '' || !menu_import_pdf_looks_like_content($stream)) {
            continue;
        }
        $chunks[] = menu_import_pdf_operators($stream, []);
    }
    $text = trim(implode("\n", $chunks));
    if ($text !== '') {
        return $text;
    }
    return menu_import_pdf_operators($raw, []);
}

/**
 * @return array<int, array{dict: string, stream: ?string, value: string}>
 */
function menu_import_pdf_objects(string $raw): array
{
    $objects = [];
    $length = strlen($raw);
    $offset = 0;
    while ($offset < $length && preg_match('/(\d+)\s+(\d+)\s+obj\b/', $raw, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
        $num = (int) $match[1][0];
        $start = $match[0][1] + strlen($match[0][0]);
        $parsed = menu_import_pdf_read_object($raw, $start);
        $objects[$num] = [
            'dict' => $parsed['dict'],
            'stream' => $parsed['stream'],
            'value' => $parsed['value'],
        ];
        $offset = max($start + 1, $parsed['end']);
    }
    foreach ($objects as $num => $object) {
        if ($object['stream'] === null) {
            continue;
        }
        $stream = $object['stream'];
        $declared = menu_import_pdf_dict_length($object['dict'], $objects);
        if ($declared !== null && $declared >= 0 && $declared <= strlen($stream)) {
            $stream = substr($stream, 0, $declared);
        }
        $objects[$num]['stream'] = menu_import_pdf_decode_stream($object['dict'], $stream);
    }
    return $objects;
}

/**
 * @return array{dict: string, stream: ?string, value: string, end: int}
 */
function menu_import_pdf_read_object(string $raw, int $start): array
{
    $length = strlen($raw);
    while ($start < $length && ctype_space($raw[$start])) {
        $start++;
    }
    $dict = '';
    $value = '';
    $stream = null;
    if (substr($raw, $start, 2) === '<<') {
        $dictEnd = menu_import_pdf_dict_end($raw, $start);
        $dict = substr($raw, $start, $dictEnd - $start);
        $cursor = $dictEnd;
        while ($cursor < $length && ctype_space($raw[$cursor])) {
            $cursor++;
        }
        if (substr($raw, $cursor, 6) === 'stream') {
            $cursor += 6;
            if (substr($raw, $cursor, 2) === "\r\n") {
                $cursor += 2;
            } elseif ($cursor < $length && ($raw[$cursor] === "\n" || $raw[$cursor] === "\r")) {
                $cursor++;
            }
            $endstream = strpos($raw, 'endstream', $cursor);
            if ($endstream === false) {
                $stream = substr($raw, $cursor);
                $end = $length;
            } else {
                $stream = substr($raw, $cursor, $endstream - $cursor);
                if (str_ends_with($stream, "\r\n")) {
                    $stream = substr($stream, 0, -2);
                } elseif (str_ends_with($stream, "\n") || str_ends_with($stream, "\r")) {
                    $stream = substr($stream, 0, -1);
                }
                $end = $endstream + 9;
            }
            $endobj = strpos($raw, 'endobj', $end);
            return [
                'dict' => $dict,
                'stream' => $stream,
                'value' => $dict,
                'end' => $endobj === false ? $end : $endobj + 6,
            ];
        }
        $value = $dict;
        $endobj = strpos($raw, 'endobj', $dictEnd);
        return [
            'dict' => $dict,
            'stream' => null,
            'value' => $value,
            'end' => $endobj === false ? $dictEnd : $endobj + 6,
        ];
    }

    $endobj = strpos($raw, 'endobj', $start);
    $value = trim($endobj === false ? substr($raw, $start) : substr($raw, $start, $endobj - $start));
    return [
        'dict' => '',
        'stream' => null,
        'value' => $value,
        'end' => $endobj === false ? $length : $endobj + 6,
    ];
}

function menu_import_pdf_dict_end(string $raw, int $start): int
{
    $length = strlen($raw);
    $depth = 0;
    for ($i = $start; $i < $length - 1; $i++) {
        $pair = substr($raw, $i, 2);
        if ($pair === '<<') {
            $depth++;
            $i++;
            continue;
        }
        if ($pair === '>>') {
            $depth--;
            $i++;
            if ($depth === 0) {
                return $i + 1;
            }
        }
    }
    return $length;
}

/**
 * @param array<int, array{dict: string, stream: ?string, value: string}> $objects
 */
function menu_import_pdf_dict_length(string $dict, array $objects): ?int
{
    if (preg_match('/\/Length\s+(\d+)\s+\d+\s+R/', $dict, $match) === 1) {
        $ref = $objects[(int) $match[1]]['value'] ?? '';
        return preg_match('/^\d+$/', trim($ref)) === 1 ? (int) trim($ref) : null;
    }
    if (preg_match('/\/Length\s+(\d+)/', $dict, $match) === 1) {
        return (int) $match[1];
    }
    return null;
}

function menu_import_pdf_decode_stream(string $dict, string $stream): string
{
    if (str_contains($dict, '/DCTDecode') || str_contains($dict, '/JPXDecode') || str_contains($dict, '/CCITTFaxDecode')) {
        return $stream;
    }
    if (str_contains($dict, '/FlateDecode') || str_contains($dict, '/Fl')) {
        return menu_import_inflate($stream);
    }
    return $stream;
}

/**
 * @param array<int, array{dict: string, stream: ?string, value: string}> $objects
 */
function menu_import_pdf_expand_object_streams(array &$objects): void
{
    foreach ($objects as $object) {
        $dict = $object['dict'];
        $stream = $object['stream'];
        if ($stream === null || $stream === '' || !preg_match('/\/Type\s*\/ObjStm\b/', $dict)) {
            continue;
        }
        if (preg_match('/\/N\s+(\d+)/', $dict, $nMatch) !== 1 || preg_match('/\/First\s+(\d+)/', $dict, $firstMatch) !== 1) {
            continue;
        }
        $count = (int) $nMatch[1];
        $first = (int) $firstMatch[1];
        if ($count < 1 || $first < 1 || $first > strlen($stream)) {
            continue;
        }
        $header = substr($stream, 0, $first);
        if (preg_match_all('/(\d+)\s+(\d+)/', $header, $pairs, PREG_SET_ORDER) < 1) {
            continue;
        }
        $limit = min($count, count($pairs));
        for ($i = 0; $i < $limit; $i++) {
            $num = (int) $pairs[$i][1];
            $rel = (int) $pairs[$i][2];
            $next = $i + 1 < $limit ? (int) $pairs[$i + 1][2] : strlen($stream) - $first;
            $body = substr($stream, $first + $rel, max(0, $next - $rel));
            if ($num < 1 || isset($objects[$num]) || trim($body) === '') {
                continue;
            }
            $objects[$num] = [
                'dict' => str_starts_with(ltrim($body), '<<') ? trim($body) : '',
                'stream' => null,
                'value' => trim($body),
            ];
        }
    }
}

/**
 * @param array<int, array{dict: string, stream: ?string, value: string}> $objects
 */
function menu_import_pdf_pages_text(array $objects): string
{
    $pages = [];
    foreach ($objects as $num => $object) {
        $dict = $object['dict'] !== '' ? $object['dict'] : $object['value'];
        if (preg_match('/\/Type\s*\/Page\b/', $dict) === 1 && preg_match('/\/Type\s*\/Pages\b/', $dict) !== 1) {
            $pages[] = $num;
        }
    }
    $chunks = [];
    foreach ($pages as $pageNum) {
        $page = $objects[$pageNum];
        $dict = $page['dict'] !== '' ? $page['dict'] : $page['value'];
        $fonts = menu_import_pdf_page_fonts($objects, $dict);
        foreach (menu_import_pdf_page_contents($objects, $dict) as $content) {
            if (!menu_import_pdf_looks_like_content($content)) {
                continue;
            }
            $piece = menu_import_pdf_operators($content, $fonts);
            if ($piece !== '') {
                $chunks[] = $piece;
            }
        }
    }
    return trim(implode("\n", $chunks));
}

/**
 * @param array<int, array{dict: string, stream: ?string, value: string}> $objects
 * @return list<string>
 */
function menu_import_pdf_page_contents(array $objects, string $pageDict): array
{
    $ids = [];
    if (preg_match('/\/Contents\s+(\d+)\s+\d+\s+R/', $pageDict, $match) === 1) {
        $ids[] = (int) $match[1];
    } elseif (preg_match('/\/Contents\s*\[(.*?)\]/s', $pageDict, $match) === 1) {
        if (preg_match_all('/(\d+)\s+\d+\s+R/', $match[1], $refs) > 0) {
            foreach ($refs[1] as $id) {
                $ids[] = (int) $id;
            }
        }
    }
    $contents = [];
    foreach ($ids as $id) {
        $stream = $objects[$id]['stream'] ?? null;
        if (is_string($stream) && $stream !== '') {
            $contents[] = $stream;
        }
    }
    return $contents;
}

/**
 * @param array<int, array{dict: string, stream: ?string, value: string}> $objects
 * @return array<string, array{width: int, map: array<int, string>}>
 */
function menu_import_pdf_page_fonts(array $objects, string $pageDict): array
{
    $resources = menu_import_pdf_page_resources($objects, $pageDict);
    $fontDict = '';
    if (preg_match('/\/Font\s+(\d+)\s+\d+\s+R/', $resources, $match) === 1) {
        $fontObj = $objects[(int) $match[1]] ?? null;
        $fontDict = is_array($fontObj) ? (($fontObj['dict'] !== '' ? $fontObj['dict'] : $fontObj['value'])) : '';
    } elseif (preg_match('/\/Font\s*<<(.*?)>>/s', $resources, $match) === 1) {
        $fontDict = $match[1];
    }
    $fonts = [];
    if ($fontDict !== '' && preg_match_all('/\/([A-Za-z0-9]+)\s+(\d+)\s+\d+\s+R/', $fontDict, $refs, PREG_SET_ORDER) > 0) {
        foreach ($refs as $ref) {
            $fonts[$ref[1]] = menu_import_pdf_font_cmap($objects, (int) $ref[2]);
        }
    }
    return $fonts;
}

/**
 * @param array<int, array{dict: string, stream: ?string, value: string}> $objects
 */
function menu_import_pdf_page_resources(array $objects, string $pageDict): string
{
    $seen = [];
    $dict = $pageDict;
    while ($dict !== '') {
        if (preg_match('/\/Resources\s+(\d+)\s+\d+\s+R/', $dict, $match) === 1) {
            $res = $objects[(int) $match[1]] ?? null;
            return is_array($res) ? (($res['dict'] !== '' ? $res['dict'] : $res['value'])) : '';
        }
        if (preg_match('/\/Resources\s*<</', $dict, $match, PREG_OFFSET_CAPTURE) === 1) {
            $start = $match[0][1] + strlen('/Resources');
            while ($start < strlen($dict) && ctype_space($dict[$start])) {
                $start++;
            }
            $end = menu_import_pdf_dict_end($dict, $start);
            return substr($dict, $start, $end - $start);
        }
        if (preg_match('/\/Parent\s+(\d+)\s+\d+\s+R/', $dict, $match) !== 1) {
            break;
        }
        $parent = (int) $match[1];
        if (isset($seen[$parent])) {
            break;
        }
        $seen[$parent] = true;
        $parentObj = $objects[$parent] ?? null;
        $dict = is_array($parentObj) ? (($parentObj['dict'] !== '' ? $parentObj['dict'] : $parentObj['value'])) : '';
    }
    return '';
}

/**
 * @param array<int, array{dict: string, stream: ?string, value: string}> $objects
 * @return array{width: int, map: array<int, string>}
 */
function menu_import_pdf_font_cmap(array $objects, int $fontId): array
{
    $empty = ['width' => 1, 'map' => []];
    $font = $objects[$fontId] ?? null;
    if (!is_array($font)) {
        return $empty;
    }
    $dict = $font['dict'] !== '' ? $font['dict'] : $font['value'];
    if (preg_match('/\/ToUnicode\s+(\d+)\s+\d+\s+R/', $dict, $match) !== 1) {
        return $empty;
    }
    $cmapStream = $objects[(int) $match[1]]['stream'] ?? null;
    if (!is_string($cmapStream) || $cmapStream === '') {
        return $empty;
    }
    return menu_import_pdf_parse_cmap($cmapStream);
}

/**
 * @return array{width: int, map: array<int, string>}
 */
function menu_import_pdf_parse_cmap(string $cmap): array
{
    $width = 1;
    if (preg_match('/begincodespacerange(.*?)endcodespacerange/s', $cmap, $space) === 1) {
        if (preg_match('/<([0-9A-Fa-f]+)>/', $space[1], $hex) === 1) {
            $width = max(1, (int) ceil(strlen($hex[1]) / 2));
        }
    }
    $map = [];
    if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocks) > 0) {
        foreach ($blocks[1] as $block) {
            if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $pairs, PREG_SET_ORDER) < 1) {
                continue;
            }
            foreach ($pairs as $pair) {
                $map[hexdec($pair[1])] = menu_import_pdf_utf16($pair[2]);
            }
        }
    }
    if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocks) > 0) {
        foreach ($blocks[1] as $block) {
            if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(?:<([0-9A-Fa-f]+)>|\[(.*?)\])/s', $block, $ranges, PREG_SET_ORDER) < 1) {
                continue;
            }
            foreach ($ranges as $range) {
                $start = hexdec($range[1]);
                $end = hexdec($range[2]);
                if ($end < $start || $end - $start > 65535) {
                    continue;
                }
                if (($range[3] ?? '') !== '') {
                    $base = hexdec($range[3]);
                    $hexWidth = strlen($range[3]);
                    for ($code = $start; $code <= $end; $code++) {
                        $map[$code] = menu_import_pdf_utf16(str_pad(dechex($base + ($code - $start)), $hexWidth, '0', STR_PAD_LEFT));
                    }
                    continue;
                }
                if (preg_match_all('/<([0-9A-Fa-f]+)>/', (string) ($range[4] ?? ''), $dests) < 1) {
                    continue;
                }
                foreach ($dests[1] as $i => $dest) {
                    $map[$start + $i] = menu_import_pdf_utf16($dest);
                }
            }
        }
    }
    return ['width' => $width, 'map' => $map];
}

function menu_import_pdf_utf16(string $hex): string
{
    $hex = preg_replace('/\s+/', '', $hex) ?? '';
    if ($hex === '') {
        return '';
    }
    if (strlen($hex) % 2 === 1) {
        $hex = '0' . $hex;
    }
    if (strlen($hex) % 4 !== 0) {
        $hex = str_pad($hex, (int) (ceil(strlen($hex) / 4) * 4), '0', STR_PAD_LEFT);
    }
    $binary = hex2bin($hex);
    if ($binary === false) {
        return '';
    }
    $converted = mb_convert_encoding($binary, 'UTF-8', 'UTF-16BE');
    return is_string($converted) ? $converted : '';
}

function menu_import_pdf_looks_like_content(string $stream): bool
{
    if ($stream === '' || str_starts_with($stream, "\xFF\xD8\xFF") || str_starts_with($stream, "\x89PNG")) {
        return false;
    }
    return str_contains($stream, 'BT') || str_contains($stream, 'Tj') || str_contains($stream, 'TJ');
}

function menu_import_inflate(string $stream): string
{
    $stream = ltrim($stream, "\r\n");
    $try = @gzuncompress($stream);
    if (is_string($try) && $try !== '') {
        return $try;
    }
    $try = @gzinflate($stream);
    if (is_string($try) && $try !== '') {
        return $try;
    }
    if (strlen($stream) > 2) {
        $try = @gzinflate(substr($stream, 2));
        if (is_string($try) && $try !== '') {
            return $try;
        }
    }
    return $stream;
}

/**
 * @param array<string, array{width: int, map: array<int, string>}> $fonts
 */
function menu_import_pdf_operators(string $content, array $fonts): string
{
    $pattern = '/\/([A-Za-z0-9]+)\s+[\d.]+\s+Tf'
        . '|\[(.*?)\]\s*TJ'
        . '|<([0-9A-Fa-f\s]+)>\s*(?:Tj|\')'
        . '|\((?:\\\\.|[^\\\\)])*\)\s*(?:Tj|\'|")/s';
    if (preg_match_all($pattern, $content, $matches, PREG_SET_ORDER) < 1) {
        return '';
    }
    $font = null;
    $out = [];
    foreach ($matches as $match) {
        if (($match[1] ?? '') !== '') {
            $font = $fonts[$match[1]] ?? null;
            continue;
        }
        $line = '';
        if (array_key_exists(2, $match) && $match[2] !== '') {
            $line = menu_import_pdf_tj_array($match[2], $font);
        } elseif (array_key_exists(3, $match) && $match[3] !== '') {
            $line = menu_import_pdf_decode_codes(menu_import_pdf_hex_bytes($match[3]), $font);
        } else {
            $token = $match[0];
            if (preg_match('/^\((.*)\)\s*(?:Tj|\'|")$/s', $token, $inner) === 1) {
                $line = menu_import_pdf_decode_codes(menu_import_pdf_unescape($inner[1]), $font);
            }
        }
        $line = trim($line);
        if ($line !== '') {
            $out[] = $line;
        }
    }
    return trim(implode("\n", $out));
}

/**
 * @param array{width: int, map: array<int, string>}|null $font
 */
function menu_import_pdf_tj_array(string $array, ?array $font): string
{
    $line = '';
    if (preg_match_all('/\((?:\\\\.|[^\\\\)])*\)|<([0-9A-Fa-f\s]+)>|(-?\d+(?:\.\d+)?)/s', $array, $parts, PREG_SET_ORDER) < 1) {
        return '';
    }
    foreach ($parts as $part) {
        $token = $part[0];
        if (str_starts_with($token, '(')) {
            $line .= menu_import_pdf_decode_codes(menu_import_pdf_unescape(substr($token, 1, -1)), $font);
            continue;
        }
        if (str_starts_with($token, '<')) {
            $line .= menu_import_pdf_decode_codes(menu_import_pdf_hex_bytes(substr($token, 1, -1)), $font);
            continue;
        }
        if (is_numeric($token) && (float) $token <= -120 && $line !== '' && !str_ends_with($line, ' ')) {
            $line .= ' ';
        }
    }
    return $line;
}

function menu_import_pdf_hex_bytes(string $hex): string
{
    $hex = preg_replace('/\s+/', '', $hex) ?? '';
    if ($hex === '') {
        return '';
    }
    if (strlen($hex) % 2 === 1) {
        $hex .= '0';
    }
    $bytes = hex2bin($hex);
    return is_string($bytes) ? $bytes : '';
}

/**
 * @param array{width: int, map: array<int, string>}|null $font
 */
function menu_import_pdf_decode_codes(string $bytes, ?array $font): string
{
    if ($bytes === '') {
        return '';
    }
    if ($font === null || ($font['map'] ?? []) === []) {
        return $bytes;
    }
    $width = max(1, (int) ($font['width'] ?? 1));
    $map = $font['map'];
    $out = '';
    $length = strlen($bytes);
    for ($i = 0; $i + $width <= $length; $i += $width) {
        $code = 0;
        for ($b = 0; $b < $width; $b++) {
            $code = ($code << 8) | ord($bytes[$i + $b]);
        }
        if (isset($map[$code])) {
            $out .= $map[$code];
        } elseif ($width === 1 && $code >= 32 && $code !== 127) {
            $out .= chr($code);
        }
    }
    return $out;
}

function menu_import_pdf_unescape(string $value): string
{
    $value = str_replace(['\\n', '\\r', '\\t', '\\(', '\\)', '\\\\'], ["\n", "\r", "\t", '(', ')', '\\'], $value);
    return $value;
}

/**
 * @return list<array{mime: string, data: string}>
 */
function menu_import_pdf_images(string $path): array
{
    if (class_exists('Imagick')) {
        try {
            $imagick = new Imagick();
            $imagick->setResolution(120, 120);
            $imagick->readImage($path);
            $images = [];
            foreach ($imagick as $page) {
                $page->setImageFormat('jpeg');
                $blob = $page->getImageBlob();
                if (is_string($blob) && $blob !== '') {
                    $images[] = ['mime' => 'image/jpeg', 'data' => base64_encode($blob)];
                }
                if (count($images) >= 4) {
                    break;
                }
            }
            $imagick->clear();
            if ($images !== []) {
                return $images;
            }
        } catch (Throwable) {
            // Fall through to embedded JPEG extraction.
        }
    }

    $raw = file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return [];
    }
    $images = [];
    foreach (menu_import_pdf_objects($raw) as $object) {
        $dict = $object['dict'];
        $stream = $object['stream'];
        if (!is_string($stream) || $stream === '' || !str_contains($dict, '/Subtype/Image') && !str_contains($dict, '/Subtype /Image')) {
            continue;
        }
        if (!str_contains($dict, '/DCTDecode') || !str_starts_with($stream, "\xFF\xD8\xFF")) {
            continue;
        }
        $images[] = ['mime' => 'image/jpeg', 'data' => base64_encode($stream)];
        if (count($images) >= 4) {
            break;
        }
    }
    return $images;
}

function menu_import_doc_text(string $raw): string
{
    $runs = [];
    $current = '';
    $length = strlen($raw);
    for ($i = 0; $i < $length - 1; $i += 2) {
        $lo = ord($raw[$i]);
        $hi = ord($raw[$i + 1]);
        if ($hi === 0 && ($lo === 9 || $lo === 10 || $lo === 13 || ($lo >= 32 && $lo <= 126) || $lo >= 160)) {
            $current .= chr($lo);
            continue;
        }
        if (strlen($current) >= 12) {
            $runs[] = $current;
        }
        $current = '';
    }
    if (strlen($current) >= 12) {
        $runs[] = $current;
    }
    $ascii = '';
    if (preg_match_all('/[\x20-\x7E\r\n\t]{12,}/', $raw, $matches) > 0) {
        $ascii = implode("\n", $matches[0]);
    }
    $text = trim(implode("\n", $runs) . "\n" . $ascii);
    return menu_import_plain_text($text);
}

function menu_import_zip_read(string $path, string $inner): ?string
{
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($path) === true) {
            $data = $zip->getFromName($inner);
            $zip->close();
            return is_string($data) ? $data : null;
        }
    }
    $files = menu_import_zip_files($path);
    return $files[$inner] ?? null;
}

/**
 * @return array<string, string>
 */
function menu_import_zip_files(string $path): array
{
    $raw = file_get_contents($path);
    if (!is_string($raw) || strlen($raw) < 22) {
        return [];
    }
    $eocd = strrpos($raw, "PK\x05\x06");
    if ($eocd === false) {
        return [];
    }
    $count = unpack('v', substr($raw, $eocd + 10, 2))[1] ?? 0;
    $cdSize = unpack('V', substr($raw, $eocd + 12, 4))[1] ?? 0;
    $cdOffset = unpack('V', substr($raw, $eocd + 16, 4))[1] ?? 0;
    if ($count < 1 || $cdOffset < 0 || $cdOffset + $cdSize > strlen($raw)) {
        return [];
    }
    $files = [];
    $pos = $cdOffset;
    for ($i = 0; $i < $count; $i++) {
        if (substr($raw, $pos, 4) !== "PK\x01\x02") {
            break;
        }
        $method = unpack('v', substr($raw, $pos + 10, 2))[1] ?? 0;
        $compressed = unpack('V', substr($raw, $pos + 20, 4))[1] ?? 0;
        $nameLen = unpack('v', substr($raw, $pos + 28, 2))[1] ?? 0;
        $extraLen = unpack('v', substr($raw, $pos + 30, 2))[1] ?? 0;
        $commentLen = unpack('v', substr($raw, $pos + 32, 2))[1] ?? 0;
        $localOffset = unpack('V', substr($raw, $pos + 42, 4))[1] ?? 0;
        $name = substr($raw, $pos + 46, $nameLen);
        $pos += 46 + $nameLen + $extraLen + $commentLen;
        if ($name === '' || str_contains($name, '..')) {
            continue;
        }
        if (substr($raw, $localOffset, 4) !== "PK\x03\x04") {
            continue;
        }
        $localNameLen = unpack('v', substr($raw, $localOffset + 26, 2))[1] ?? 0;
        $localExtraLen = unpack('v', substr($raw, $localOffset + 28, 2))[1] ?? 0;
        $dataStart = $localOffset + 30 + $localNameLen + $localExtraLen;
        $data = substr($raw, $dataStart, $compressed);
        if ($method === 8) {
            $inflated = @gzinflate($data);
            $data = is_string($inflated) ? $inflated : '';
        } elseif ($method !== 0) {
            continue;
        }
        $files[str_replace('\\', '/', $name)] = $data;
    }
    return $files;
}

function menu_import_normalize_name(string $name): string
{
    $name = mb_strtolower(trim($name));
    $name = preg_replace('/\s+/', ' ', $name) ?? $name;
    return $name;
}

/**
 * @param list<array<string, mixed>> $imported
 * @param list<array<string, mixed>> $existing
 * @return list<array<string, mixed>>
 */
function menu_import_match_categories(array $imported, array $existing): array
{
    $index = [];
    foreach ($existing as $category) {
        $id = (int) ($category['id'] ?? 0);
        if ($id < 1) {
            continue;
        }
        foreach ([(string) ($category['name'] ?? ''), (string) ($category['name_es'] ?? '')] as $label) {
            $key = menu_import_normalize_name($label);
            if ($key !== '' && !isset($index[$key])) {
                $index[$key] = $category;
            }
        }
    }

    $draft = [];
    foreach ($imported as $i => $category) {
        $match = null;
        foreach ([(string) ($category['name'] ?? ''), (string) ($category['name_es'] ?? '')] as $label) {
            $key = menu_import_normalize_name($label);
            if ($key !== '' && isset($index[$key])) {
                $match = $index[$key];
                break;
            }
        }
        $draft[] = [
            'key' => 'c' . $i,
            'existing_id' => $match ? (int) $match['id'] : 0,
            'include' => true,
            'name' => $match ? (string) $match['name'] : (string) ($category['name'] ?? ''),
            'name_es' => $match ? (string) ($match['name_es'] ?? '') : (string) ($category['name_es'] ?? ''),
            'description' => $match ? (string) ($match['description'] ?? '') : (string) ($category['description'] ?? ''),
            'description_es' => $match ? (string) ($match['description_es'] ?? '') : (string) ($category['description_es'] ?? ''),
            'dishes' => is_array($category['dishes'] ?? null) ? $category['dishes'] : [],
        ];
    }
    return $draft;
}

/**
 * @param list<array<string, mixed>> $categories
 */
function menu_import_store_draft(int $restaurantId, string $filename, array $categories): void
{
    $_SESSION['menu_import'] = [
        'restaurant_id' => $restaurantId,
        'filename' => $filename,
        'categories' => $categories,
    ];
}

/**
 * @return array{restaurant_id: int, filename: string, categories: list<array<string, mixed>>}|null
 */
function menu_import_draft(int $restaurantId): ?array
{
    $draft = $_SESSION['menu_import'] ?? null;
    if (!is_array($draft) || (int) ($draft['restaurant_id'] ?? 0) !== $restaurantId) {
        return null;
    }
    $categories = $draft['categories'] ?? null;
    if (!is_array($categories) || $categories === []) {
        return null;
    }
    return [
        'restaurant_id' => $restaurantId,
        'filename' => (string) ($draft['filename'] ?? ''),
        'categories' => $categories,
    ];
}

function menu_import_clear_draft(): void
{
    unset($_SESSION['menu_import']);
}

/**
 * @return list<array<string, mixed>>
 */
function menu_import_restaurant_categories(int $restaurantId): array
{
    $stmt = db()->prepare('SELECT id, name, name_es, description, description_es FROM categories WHERE restaurant_id = ? ORDER BY sort_order, id');
    $stmt->execute([$restaurantId]);
    return $stmt->fetchAll();
}

/**
 * @param array<string, mixed> $restaurant
 * @param array<string, mixed> $post
 * @return array{ok: true, created_categories: int, created_dishes: int, skipped_duplicates: int, skipped_limits: int}|array{ok: false, error: string, errors: array<string, string>}
 */
function menu_import_save(array $restaurant, array $post): array
{
    $restaurantId = (int) $restaurant['id'];
    $draft = menu_import_draft($restaurantId);
    if ($draft === null) {
        return ['ok' => false, 'error' => 'Review the imported menu before saving.', 'errors' => []];
    }

    $postedCategories = is_array($post['categories'] ?? null) ? $post['categories'] : [];
    $postedDishes = is_array($post['dishes'] ?? null) ? $post['dishes'] : [];
    $errors = [];
    $categories = [];
    foreach ($draft['categories'] as $i => $category) {
        $row = is_array($postedCategories[$i] ?? null) ? $postedCategories[$i] : [];
        $existingId = (int) ($category['existing_id'] ?? 0);
        $include = isset($row['include']);
        $clean = [
            'key' => (string) ($category['key'] ?? ('c' . $i)),
            'existing_id' => $existingId,
            'include' => $include,
            'name' => import_menu_clean_text((string) ($row['name'] ?? $category['name'] ?? ''), 120, true),
            'name_es' => import_menu_clean_text((string) ($row['name_es'] ?? $category['name_es'] ?? ''), 120, true),
            'description' => import_menu_clean_text((string) ($row['description'] ?? $category['description'] ?? ''), 255, false),
            'description_es' => import_menu_clean_text((string) ($row['description_es'] ?? $category['description_es'] ?? ''), 255, false),
        ];
        if ($existingId > 0) {
            $found = find_category($existingId, $restaurantId);
            if (!$found) {
                $clean['existing_id'] = 0;
            } else {
                $clean['name'] = (string) $found['name'];
                $clean['name_es'] = (string) ($found['name_es'] ?? '');
                $clean['description'] = (string) ($found['description'] ?? '');
                $clean['description_es'] = (string) ($found['description_es'] ?? '');
            }
        }
        if ($include && $clean['existing_id'] === 0 && $clean['name'] === '') {
            $errors['category_' . $i] = 'Enter a category name (120 characters or fewer).';
        }
        $categories[$i] = $clean;
    }

    $dishes = [];
    foreach ($postedDishes as $i => $row) {
        if (!is_array($row)) {
            continue;
        }
        $include = isset($row['include']);
        $clean = [
            'include' => $include,
            'category_ref' => trim((string) ($row['category_ref'] ?? '')),
            'name' => import_menu_clean_text((string) ($row['name'] ?? ''), 160, true),
            'name_es' => import_menu_clean_text((string) ($row['name_es'] ?? ''), 160, true),
            'description' => import_menu_clean_text((string) ($row['description'] ?? ''), 4000, false),
            'description_es' => import_menu_clean_text((string) ($row['description_es'] ?? ''), 4000, false),
            'price' => trim((string) ($row['price'] ?? '')),
        ];
        if ($include && $clean['name'] === '') {
            $errors['dish_' . $i] = 'Enter a dish name (160 characters or fewer).';
        }
        $dishes[] = $clean;
    }
    if ($errors !== []) {
        return ['ok' => false, 'error' => 'Check the highlighted fields and try again.', 'errors' => $errors];
    }

    $createdCategories = 0;
    $createdDishes = 0;
    $skippedDuplicates = 0;
    $skippedLimits = 0;
    $idMap = [];

    db()->beginTransaction();
    try {
        foreach ($categories as $i => $category) {
            $ref = 'new:' . $i;
            if ($category['existing_id'] > 0) {
                $idMap[$ref] = $category['existing_id'];
                $idMap['id:' . $category['existing_id']] = $category['existing_id'];
                continue;
            }
            if (!$category['include']) {
                continue;
            }
            $capacity = menu_capacity($restaurant, 'categories');
            if (!$capacity['open']) {
                $skippedLimits++;
                continue;
            }
            $stmt = db()->prepare('INSERT INTO categories (restaurant_id, name, name_es, description, description_es, sort_order, is_active, updated_by) VALUES (?, ?, ?, ?, ?, ?, 1, ?)');
            $stmt->execute([
                $restaurantId,
                $category['name'],
                $category['name_es'] !== '' ? $category['name_es'] : null,
                $category['description'] !== '' ? $category['description'] : null,
                $category['description_es'] !== '' ? $category['description_es'] : null,
                next_sort('categories', $restaurantId),
                actor_id(),
            ]);
            $newId = (int) db()->lastInsertId();
            $idMap[$ref] = $newId;
            record_config_change($restaurantId, 'category', 'created', $category['name']);
            $createdCategories++;
            $restaurant = find_restaurant($restaurantId) ?? $restaurant;
        }

        foreach (menu_import_restaurant_categories($restaurantId) as $existing) {
            $idMap['id:' . (int) $existing['id']] = (int) $existing['id'];
        }
        foreach ($categories as $i => $category) {
            if (!$category['include']) {
                unset($idMap['new:' . $i]);
                if ($category['existing_id'] > 0) {
                    unset($idMap['id:' . $category['existing_id']]);
                }
            }
        }

        $seen = [];
        foreach ($dishes as $dish) {
            if (!$dish['include']) {
                continue;
            }
            $categoryId = $idMap[$dish['category_ref']] ?? 0;
            if ($categoryId < 1 || !find_category($categoryId, $restaurantId)) {
                $skippedLimits++;
                continue;
            }
            $dupKey = $categoryId . ':' . menu_import_normalize_name($dish['name']);
            if (isset($seen[$dupKey]) || menu_import_dish_exists($restaurantId, $categoryId, $dish['name'], $dish['name_es'])) {
                $skippedDuplicates++;
                continue;
            }
            $capacity = menu_capacity($restaurant, 'dishes');
            if (!$capacity['open']) {
                $skippedLimits++;
                continue;
            }
            $price = parse_price($dish['price']) ?? '0.00';
            $stmt = db()->prepare(
                'INSERT INTO dishes (restaurant_id, category_id, name, name_es, description, description_es, price, image_path, is_available, sort_order, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 1, ?, ?)'
            );
            $stmt->execute([
                $restaurantId,
                $categoryId,
                $dish['name'],
                $dish['name_es'] !== '' ? $dish['name_es'] : null,
                $dish['description'] !== '' ? $dish['description'] : null,
                $dish['description_es'] !== '' ? $dish['description_es'] : null,
                $price,
                next_sort('dishes', $restaurantId, $categoryId),
                actor_id(),
            ]);
            record_config_change($restaurantId, 'dish', 'created', $dish['name']);
            $createdDishes++;
            $seen[$dupKey] = true;
            $restaurant = find_restaurant($restaurantId) ?? $restaurant;
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        return ['ok' => false, 'error' => 'The import could not be saved. Try again.', 'errors' => []];
    }

    menu_import_clear_draft();
    return [
        'ok' => true,
        'created_categories' => $createdCategories,
        'created_dishes' => $createdDishes,
        'skipped_duplicates' => $skippedDuplicates,
        'skipped_limits' => $skippedLimits,
    ];
}

function menu_import_dish_exists(int $restaurantId, int $categoryId, string $name, string $nameEs): bool
{
    $stmt = db()->prepare('SELECT name, name_es FROM dishes WHERE restaurant_id = ? AND category_id = ?');
    $stmt->execute([$restaurantId, $categoryId]);
    $want = [menu_import_normalize_name($name), menu_import_normalize_name($nameEs)];
    foreach ($stmt->fetchAll() as $row) {
        $have = [
            menu_import_normalize_name((string) $row['name']),
            menu_import_normalize_name((string) ($row['name_es'] ?? '')),
        ];
        foreach ($want as $label) {
            if ($label !== '' && in_array($label, $have, true)) {
                return true;
            }
        }
    }
    return false;
}

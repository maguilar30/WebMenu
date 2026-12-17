<?php
declare(strict_types=1);

function store_upload(array $file, string $subdir): string
{
    if (preg_match('/^[1-9][0-9]*$/', $subdir) !== 1 && $subdir !== 'ads' && $subdir !== 'site') {
        throw new RuntimeException('Upload folder is not valid.');
    }
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        $limit = ini_get('upload_max_filesize') ?: '2M';
        throw new RuntimeException('That file is larger than this server\'s upload limit (' . $limit . '). Use a smaller image, or raise that limit to at least 8M.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The upload did not finish. Try again.');
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('The upload did not finish. Try again.');
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size < 1 || $size > 5 * 1024 * 1024) {
        throw new RuntimeException('Use an image up to 5 MB.');
    }
    $info = @getimagesize($tmp);
    $allowed = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_GIF => 'gif',
    ];
    $type = is_array($info) ? (int) ($info[2] ?? 0) : 0;
    if (!isset($allowed[$type])) {
        throw new RuntimeException('Use a JPG, PNG, WEBP, or GIF image.');
    }
    $width = (int) ($info[0] ?? 0);
    $height = (int) ($info[1] ?? 0);
    if ($width < 1 || $height < 1 || $width > 8000 || $height > 8000) {
        throw new RuntimeException('That image is too large. Use one under 8000 pixels on each side.');
    }

    $dir = APP_ROOT . '/uploads/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('The upload folder could not be created.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$type];
    $destination = $dir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $destination)) {
        throw new RuntimeException('The image could not be saved.');
    }
    return $subdir . '/' . $name;
}

function optional_upload(string $field, string $subdir): ?string
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return null;
    }
    $error = (int) ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    return store_upload($_FILES[$field], $subdir);
}

function delete_upload(?string $relative): void
{
    if ($relative === null || $relative === '' || str_contains($relative, '..')) {
        return;
    }
    $relative = str_replace('\\', '/', $relative);
    $base = realpath(APP_ROOT . '/uploads');
    $full = APP_ROOT . '/uploads/' . $relative;
    if ($base === false || !is_file($full)) {
        return;
    }
    $real = realpath($full);
    if ($real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
        return;
    }
    unlink($real);
}

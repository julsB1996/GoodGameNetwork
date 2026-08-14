<?php

declare(strict_types=1);

function uploads_base_dir(): string
{
    return dirname(__DIR__) . '/uploads';
}

function company_logo_relative_path(): ?string
{
    $pdo = db();
    if (!schema_table_exists($pdo, 'app_settings')) {
        return company_logo_fallback_path();
    }
    $stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute(['company_logo']);
    $path = $stmt->fetchColumn();
    if ($path && is_file(dirname(__DIR__) . '/' . ltrim((string) $path, '/'))) {
        return (string) $path;
    }
    return company_logo_fallback_path();
}

function company_logo_fallback_path(): ?string
{
    $config = require dirname(__DIR__) . '/config/config.php';
    $p = (string) ($config['company_logo'] ?? '');
    if ($p !== '' && is_file(dirname(__DIR__) . '/' . ltrim($p, '/'))) {
        return ltrim($p, '/');
    }
    foreach (['uploads/branding/company-logo.png', 'uploads/branding/company-logo.jpg', 'assets/img/company-logo.png'] as $try) {
        if (is_file(dirname(__DIR__) . '/' . $try)) {
            return $try;
        }
    }
    return null;
}

function company_logo_url(): ?string
{
    $rel = company_logo_relative_path();
    return $rel ? url($rel) : null;
}

function profile_photo_url(?string $relativePath): ?string
{
    if ($relativePath === null || $relativePath === '') {
        return null;
    }
    $full = dirname(__DIR__) . '/' . ltrim($relativePath, '/');
    if (!is_file($full)) {
        return null;
    }
    return url(ltrim($relativePath, '/'));
}

function avatar_placeholder_url(): string
{
    return url('assets/img/avatar-default.svg');
}

function user_avatar_url(?string $profilePhoto): string
{
    return profile_photo_url($profilePhoto) ?? avatar_placeholder_url();
}

/**
 * @return array{ok: bool, path: ?string, error: ?string}
 */
function save_image_upload(array $file, string $destDir, string $basename): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'path' => null, 'error' => 'No file uploaded.'];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'Upload failed.'];
    }
    $maxBytes = 2 * 1024 * 1024;
    if (($file['size'] ?? 0) > $maxBytes) {
        return ['ok' => false, 'path' => null, 'error' => 'Image must be 2 MB or smaller.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($map[$mime])) {
        return ['ok' => false, 'path' => null, 'error' => 'Only JPG, PNG, or WebP images are allowed.'];
    }

    if (!is_dir($destDir) && !mkdir($destDir, 0755, true)) {
        return ['ok' => false, 'path' => null, 'error' => 'Could not create upload folder.'];
    }

    $filename = $basename . '.' . $map[$mime];
    $fullPath = rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
        return ['ok' => false, 'path' => null, 'error' => 'Could not save uploaded file.'];
    }

    $rel = str_replace('\\', '/', substr($fullPath, strlen(dirname(__DIR__)) + 1));
    return ['ok' => true, 'path' => $rel, 'error' => null];
}

function app_setting_set(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);
}

function app_setting_get(PDO $pdo, string $key, ?string $default = null): ?string
{
    if (!schema_table_exists($pdo, 'app_settings')) {
        return $default;
    }
    $stmt = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value !== false ? (string) $value : $default;
}

function company_contact_phone(PDO $pdo): string
{
    $config = require dirname(__DIR__) . '/config/config.php';
    $default = (string) ($config['contact_phone'] ?? '');
    return trim((string) app_setting_get($pdo, 'contact_phone', $default));
}

function company_facebook_url(PDO $pdo): string
{
    $config = require dirname(__DIR__) . '/config/config.php';
    $default = (string) ($config['facebook_url'] ?? '');
    return trim((string) app_setting_get($pdo, 'facebook_url', $default));
}

function company_phone_tel(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        return '+63' . substr($digits, 1);
    }
    if (!str_starts_with($digits, '63')) {
        return '+' . $digits;
    }
    return '+' . $digits;
}

<?php
/**
 * Konfigurimi qendror i aplikacionit Restorant "Sofra".
 * Përmban konstantet e sistemit, çelësin e enkriptimit dhe rrugët e dosjeve.
 */

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

define('APP_NAME', 'Restorant "Sofra"');
define('APP_TIMEZONE', 'Europe/Belgrade');

// Çelësi sekret për enkriptimin AES-256-CBC (ndryshojeni në mjedis produksioni)
$envSecretKey = getenv('APP_SECRET_KEY');
if ($envSecretKey === false) {
    $envSecretKey = $_ENV['APP_SECRET_KEY'] ?? ($_SERVER['APP_SECRET_KEY'] ?? '');
}
define(
    'APP_SECRET_KEY',
    (is_string($envSecretKey) && $envSecretKey !== '')
        ? $envSecretKey
        : 'sofra_ks_2026_sekret_super_i_sigurt_9f4b8c2a7d1e6035'
);
unset($envSecretKey);

// Rrugët e dosjeve dhe skedarëve lokalë
define('DATA_DIR', ROOT_PATH . '/data');
define('NOTICE_FILE', DATA_DIR . '/njoftime.txt');
define('LOGS_DIR', ROOT_PATH . '/logs');
define('ERROR_LOG_FILE', LOGS_DIR . '/app_errors.log');
define('ORDERS_LOG_FILE', LOGS_DIR . '/orders.log');
define('RECEIPTS_DIR', ROOT_PATH . '/receipts');
define('UPLOAD_MENU_DIR', ROOT_PATH . '/uploads/menu');

// Kufizimet për ngarkimin e fotove të menysë (maksimumi 2 MB)
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024);
define('ALLOWED_IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp']);
define('ALLOWED_IMAGE_MIMES', ['image/jpeg', 'image/png', 'image/webp']);

/**
 * Zbulon automatikisht rrugën bazë të aplikacionit (p.sh. /Restaurant ose bosh në root).
 */
function detectBaseUrl(): string
{
    if (PHP_SAPI === 'cli') {
        return '';
    }

    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', realpath(ROOT_PATH) ?: ROOT_PATH);

    if ($docRoot !== '' && str_starts_with(strtolower($appRoot), strtolower($docRoot))) {
        $relative = substr($appRoot, strlen($docRoot));
        return rtrim($relative, '/');
    }

    // Rrugë rezervë bazuar në skriptin aktual
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    if (basename($scriptDir) === 'admin') {
        $scriptDir = dirname($scriptDir);
    }

    return ($scriptDir === '/' || $scriptDir === '.') ? '' : rtrim($scriptDir, '/');
}

if (!defined('BASE_URL')) {
    define('BASE_URL', detectBaseUrl());
}

/**
 * Kontrollon nëse kërkesa po shërbehet përmes HTTPS (edhe pas reverse proxy si Railway).
 */
function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }

    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $forwardedProto = strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
        if ($forwardedProto === 'https') {
            return true;
        }
    }

    return false;
}

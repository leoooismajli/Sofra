<?php
/**
 * Skedari fillestar i aplikacionit (Bootstrap).
 * Inicializon konfigurimin, trajtuesin e gabimeve, zonën kohore,
 * sesionin e sigurt, lidhjen PDO dhe modulet ndihmëse.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/error_handler.php';

// Regjistron trajtuesit e gabimeve dhe exceptions para çdo operacioni tjetër
registerErrorHandlers();

// Vendos zonën kohore zyrtare për datën dhe orarin e restorantit
date_default_timezone_set(APP_TIMEZONE);

// Konfigurimi i sigurt i sesionit para session_start()
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL !== '' ? BASE_URL . '/' : '/',
        'secure'   => isHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

// Inicializon strukturat bazë të sesionit (shporta dhe CSRF token)
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/validators.php';
require_once __DIR__ . '/functions.php';

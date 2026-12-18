<?php
/**
 * Çkyçja e sigurt (Logout): pastron të gjitha të dhënat e sesionit,
 * fshin cookie-n e sesionit dhe shkatërron sesionin në server.
 */

require_once __DIR__ . '/includes/init.php';

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 42000,
        'path'     => $params['path'],
        'domain'   => $params['domain'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

session_destroy();

redirectTo('login.php?logged_out=1');

<?php
/**
 * Konfigurimi dhe lidhja me bazën e të dhënave MySQL përmes PDO.
 * Përdor prepared statements të vërteta (ATTR_EMULATE_PREPARES => false)
 * për mbrojtje të plotë nga SQL Injection.
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'sofra_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Kthen instancën e vetme PDO për lidhjen me MySQL.
 *
 * @throws PDOException nëse lidhja me bazën e të dhënave dështon
 */
function getDBConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}

// Krijon lidhjen globale $pdo për përdorim të lehtë në faqet e aplikacionit
$pdo = getDBConnection();

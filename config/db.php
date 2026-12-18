<?php
/**
 * Konfigurimi dhe lidhja me bazën e të dhënave MySQL përmes PDO.
 * Përdor prepared statements të vërteta (ATTR_EMULATE_PREPARES => false)
 * për mbrojtje të plotë nga SQL Injection.
 */

/**
 * Lexon vlerën e parë të disponueshme nga variablat e mjedisit,
 * ose kthen vlerën e paracaktuar nëse nuk është vendosur.
 *
 * @param string[] $keys
 */
function envValue(array $keys, string $default, bool $allowEmpty = false): string
{
    foreach ($keys as $key) {
        $value = getenv($key);
        if ($value === false) {
            if (array_key_exists($key, $_ENV)) {
                $value = $_ENV[$key];
            } elseif (array_key_exists($key, $_SERVER)) {
                $value = $_SERVER[$key];
            }
        }

        if ($value === false || $value === null || !is_scalar($value)) {
            continue;
        }

        $stringValue = (string) $value;
        if ($stringValue === '' && !$allowEmpty) {
            continue;
        }

        return $stringValue;
    }

    return $default;
}

define('DB_HOST', envValue(['DB_HOST', 'MYSQLHOST'], 'localhost'));
define('DB_PORT', envValue(['DB_PORT', 'MYSQLPORT'], '3306'));
define('DB_NAME', envValue(['DB_NAME', 'MYSQLDATABASE'], 'sofra_db'));
define('DB_USER', envValue(['DB_USER', 'MYSQLUSER'], 'root'));
define('DB_PASS', envValue(['DB_PASS', 'MYSQLPASSWORD'], '', true));
define('DB_CHARSET', envValue(['DB_CHARSET'], 'utf8mb4'));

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
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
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

<?php
/**
 * Menaxhimi i gabimeve dhe përjashtimeve (Custom Error & Exception Handling).
 * Regjistron të gjitha gabimet në logs/app_errors.log dhe shfaq një mesazh
 * miqësor në shqip pa ekspozuar të dhëna të ndjeshme teknike.
 */

/**
 * Përjashtim i personalizuar për gabimet gjatë krijimit ose përpunimit të porosive.
 */
class OrderException extends Exception
{
}

/**
 * Përjashtim i personalizuar për gabimet gjatë ngarkimit të fotove.
 */
class UploadException extends Exception
{
}

/**
 * Shkruan një rresht të formatuar me kohë, skedar dhe rresht në logs/app_errors.log.
 */
function logAppError(string $level, string $message, string $file = '', int $line = 0): void
{
    $logDir = defined('LOGS_DIR') ? LOGS_DIR : dirname(__DIR__) . '/logs';
    $logFile = defined('ERROR_LOG_FILE') ? ERROR_LOG_FILE : $logDir . '/app_errors.log';

    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    $timestamp = date('Y-m-d H:i:s');
    $location = $file !== '' ? sprintf(' në %s:%d', $file, $line) : '';
    $entry = sprintf("[%s] [%s] %s%s%s", $timestamp, $level, $message, $location, PHP_EOL);

    @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);

    if (getenv('RAILWAY_ENVIRONMENT') !== false || getenv('MYSQLHOST') !== false) {
        @file_put_contents('php://stderr', $entry);
    }
}

/**
 * Shfaq një faqe të pastër gabimi në gjuhën shqipe për përdoruesin.
 */
function renderFriendlyErrorPage(string $title = 'Ndodhi një gabim i papritur'): void
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Gabim: {$title}\n");
        return;
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }

    $homeUrl = defined('BASE_URL') ? BASE_URL . '/index.php' : 'index.php';
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeHome = htmlspecialchars($homeUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    echo <<<HTML
<!DOCTYPE html>
<html lang="sq">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$safeTitle} - Restorant "Sofra"</title>
    <style>
        body {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            background: #faf6f0;
            color: #2c2523;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            padding: 1.5rem;
        }
        .error-box {
            max-width: 520px;
            background: #ffffff;
            border: 1px solid #eadfd5;
            border-radius: 14px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(44, 37, 35, 0.08);
            text-align: center;
        }
        .error-badge {
            display: inline-block;
            background: #fdf0ed;
            color: #9e2a2b;
            font-weight: 700;
            padding: 0.35rem 0.9rem;
            border-radius: 999px;
            font-size: 0.85rem;
            margin-bottom: 1rem;
        }
        h1 { margin: 0 0 0.75rem; font-size: 1.5rem; color: #5c1a1b; }
        p { line-height: 1.6; color: #5c5350; margin: 0 0 1.5rem; }
        a.btn {
            display: inline-block;
            background: #9e2a2b;
            color: #ffffff;
            text-decoration: none;
            padding: 0.75rem 1.4rem;
            border-radius: 8px;
            font-weight: 600;
        }
        a.btn:hover { background: #7f1f20; }
    </style>
</head>
<body>
    <div class="error-box">
        <span class="error-badge">Kujdes Teknik</span>
        <h1>{$safeTitle}</h1>
        <p>Na vjen keq, sistemi hasi një pengesë teknike gjatë përpunimit të kërkesës suaj. Detajet janë regjistruar automatikisht për ekipin teknik.</p>
        <a class="btn" href="{$safeHome}">Kthehu në Ballinë</a>
    </div>
</body>
</html>
HTML;
}

/**
 * Trajtuesi i personalizuar i gabimeve të PHP-së (set_error_handler).
 */
function sofraErrorHandler(int $errno, string $errstr, string $errfile, int $errline): bool
{
    // Mos trajto gabimet e shtypura me operatorin @
    if (!(error_reporting() & $errno)) {
        return false;
    }

    $levelMap = [
        E_WARNING           => 'WARNING',
        E_NOTICE            => 'NOTICE',
        E_USER_ERROR        => 'USER_ERROR',
        E_USER_WARNING      => 'USER_WARNING',
        E_USER_NOTICE       => 'USER_NOTICE',
        E_RECOVERABLE_ERROR => 'RECOVERABLE_ERROR',
        E_DEPRECATED        => 'DEPRECATED',
        E_USER_DEPRECATED   => 'USER_DEPRECATED',
    ];

    $level = $levelMap[$errno] ?? 'PHP_ERROR_' . $errno;
    logAppError($level, $errstr, $errfile, $errline);

    if (in_array($errno, [E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
        throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
    }

    // Kthen true që PHP të mos shfaqë paralajmërime të papërpunuara në ekran
    return true;
}

/**
 * Trajtuesi i personalizuar i përjashtimeve të pakapura (set_exception_handler).
 */
function sofraExceptionHandler(Throwable $exception): void
{
    $className = get_class($exception);
    logAppError(
        'EXCEPTION:' . $className,
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    );

    if ($exception instanceof PDOException) {
        renderFriendlyErrorPage('Lidhja me bazën e të dhënave dështoi ose hasi një problem');
    } else {
        renderFriendlyErrorPage('Ndodhi një gabim i papritur në sistem');
    }
}

/**
 * Trajtuesi për gabimet fatale gjatë mbylljes së ekzekutimit të skriptit.
 */
function sofraShutdownHandler(): void
{
    $error = error_get_last();
    if ($error === null) {
        return;
    }

    $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
    if (in_array($error['type'], $fatalTypes, true)) {
        logAppError('FATAL', $error['message'], $error['file'], $error['line']);
        renderFriendlyErrorPage('Ndodhi një gabim kritik gjatë ekzekutimit');
    }
}

/**
 * Regjistron të gjithë trajtuesit e gabimeve dhe përjashtimeve.
 */
function registerErrorHandlers(): void
{
    ini_set('display_errors', '0');
    ini_set('log_errors', '0');
    error_reporting(E_ALL);

    set_error_handler('sofraErrorHandler');
    set_exception_handler('sofraExceptionHandler');
    register_shutdown_function('sofraShutdownHandler');
}

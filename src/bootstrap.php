<?php
/**
 * Wird von jeder Seite in public/ als Erstes geladen.
 * Lädt die Konfiguration, setzt Zeitzone, Fehleranzeige und Session-Einstellungen.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('config.php fehlt. Bitte config.example.php kopieren und anpassen.');
}

/** @var array<string, mixed> $GLOBALS['APP_CONFIG'] */
$GLOBALS['APP_CONFIG'] = require $configFile;

date_default_timezone_set((string) cfg('app.timezone', 'Europe/Vienna'));

$debug = (bool) cfg('app.debug', false);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', rtrim((string) cfg('paths.logs', APP_ROOT . '/logs'), '/') . '/php-error.log');

$autoload = rtrim((string) cfg('paths.vendor', APP_ROOT . '/vendor'), '/') . '/autoload.php';
if (is_file($autoload)) {
    require $autoload;
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/anmeldung.php';
require __DIR__ . '/rennvorlage.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/admin_layout.php';
require __DIR__ . '/wertung.php';
require __DIR__ . '/zeitimport.php';
require __DIR__ . '/excel.php';

security_headers();

/**
 * Liest einen Wert aus der Konfiguration, z. B. cfg('db.host').
 */
function cfg(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['APP_CONFIG'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

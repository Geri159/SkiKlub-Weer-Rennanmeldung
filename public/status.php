<?php
/**
 * Statusseite zum Prüfen der Installation. Nur sichtbar, wenn app.debug = true.
 */
declare(strict_types=1);

require (require __DIR__ . '/app_root.php') . '/src/bootstrap.php';

if (!cfg('app.debug', false)) {
    http_response_code(404);
    exit;
}

$pruefungen = [];

$pruefungen[] = ['PHP-Version', PHP_VERSION, version_compare(PHP_VERSION, '8.1.0', '>=')];

foreach (['pdo_mysql', 'mbstring', 'zip', 'xml', 'xmlreader', 'xmlwriter', 'simplexml', 'dom', 'gd', 'fileinfo', 'iconv', 'zlib', 'ctype'] as $ext) {
    $pruefungen[] = ["Erweiterung $ext", extension_loaded($ext) ? 'geladen' : 'FEHLT', extension_loaded($ext)];
}

$vendorOk = class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class);
$pruefungen[] = ['PhpSpreadsheet (vendor/)', $vendorOk ? 'gefunden' : 'fehlt – composer install ausführen', $vendorOk];

$logDir = rtrim((string) cfg('paths.logs'), '/');
$pruefungen[] = ['logs/ beschreibbar', $logDir, is_dir($logDir) && is_writable($logDir)];

try {
    $version = (string) db()->query('SELECT VERSION()')->fetchColumn();
    $pruefungen[] = ['Datenbank-Verbindung', 'MySQL ' . $version, true];

    $tabellen = db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach (['rennen', 'mannschaft', 'teilnehmer', 'benutzer', 'login_fehlversuch', 'klasse_vorlage', 'rennen_klasse', 'rennen_vorlage', 'vorlage_klasse'] as $t) {
        $da = in_array($t, $tabellen, true);
        $anzahl = $da ? (int) db()->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() . ' Zeilen' : 'fehlt – schema.sql bzw. Migration einspielen';
        $pruefungen[] = ["Tabelle $t", $anzahl, $da];
    }

    $admins = (int) db()->query("SELECT COUNT(*) FROM benutzer WHERE rolle = 'admin' AND aktiv = 1")->fetchColumn();
    $pruefungen[] = ['Administrator vorhanden', $admins . ' aktiv', $admins > 0];
} catch (Throwable $ex) {
    $pruefungen[] = ['Datenbank-Verbindung', $ex->getMessage(), false];
}

$pruefungen[] = ['Mail-Modus', (string) cfg('mail.mode'), true];
$pruefungen[] = ['Cookie nur über HTTPS', cfg('session.cookie_secure') ? 'an' : 'aus', true];
$pruefungen[] = ['Zeitzone', date_default_timezone_get() . ', ' . date('d.m.Y H:i'), true];
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Status – Rennanmeldung</title>
<style>
body { font-family: "Open Sans", Verdana, Helvetica, sans-serif; color: #333; background: #EBEBEB; margin: 0; padding: 24px; }
h1 { font-style: italic; font-weight: 400; color: #0F35B7; }
table { border-collapse: collapse; background: #fff; width: 100%; max-width: 820px; }
td, th { padding: 8px 12px; border-bottom: 1px solid #E8EBE5; text-align: left; font-size: 14px; }
.ok { color: #1E6B3E; font-weight: 600; } .fehler { color: #A61B1B; font-weight: 600; }
</style>
</head>
<body>
<h1>Status der Rennanmeldung</h1>
<table>
<thead><tr><th>Prüfung</th><th>Ergebnis</th><th></th></tr></thead>
<tbody>
<?php foreach ($pruefungen as [$name, $wert, $ok]): ?>
<tr><td><?= e($name) ?></td><td><?= e($wert) ?></td><td class="<?= $ok ? 'ok' : 'fehler' ?>"><?= $ok ? 'OK' : 'Fehler' ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
<p>Diese Seite ist nur sichtbar, solange in config.php <code>app.debug = true</code> ist. Beim Hoster ausschalten.</p>
</body>
</html>

<?php
/**
 * Legt einen Benutzer für die Verwaltung an (oder setzt sein Passwort neu).
 * Nur auf der Kommandozeile:
 *
 *   php tools/create_admin.php                → fragt Name und Passwort, Rolle admin
 *   php tools/create_admin.php --auswerter    → Rolle Auswerter
 *   php tools/create_admin.php --rennleiter   → Rolle Rennleiter
 *
 * Beim Hoster ohne SSH: siehe README, Abschnitt "Erster Administrator beim Hoster".
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

$rolle = in_array('--auswerter', $argv, true) ? 'auswerter' : (in_array('--rennleiter', $argv, true) ? 'rennleiter' : 'admin');

function frage(string $text, bool $versteckt = false): string
{
    echo $text;
    if ($versteckt && DIRECTORY_SEPARATOR === '/') {
        shell_exec('stty -echo');
        $wert = trim((string) fgets(STDIN));
        shell_exec('stty echo');
        echo PHP_EOL;
        return $wert;
    }
    return trim((string) fgets(STDIN));
}

$name = frage('Benutzername: ');
if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $name)) {
    fwrite(STDERR, "Benutzername: 3–50 Zeichen, nur Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich.\n");
    exit(1);
}

$pw1 = frage('Passwort (mind. 12 Zeichen): ', true);
$pw2 = frage('Passwort wiederholen: ', true);
if ($pw1 !== $pw2) {
    fwrite(STDERR, "Die Passwörter stimmen nicht überein.\n");
    exit(1);
}
if (mb_strlen($pw1) < 12) {
    fwrite(STDERR, "Das Passwort muss mindestens 12 Zeichen haben.\n");
    exit(1);
}

$hash = password_hash($pw1, PASSWORD_DEFAULT);
$stmt = db()->prepare(
    'INSERT INTO benutzer (benutzername, passwort_hash, rolle, aktiv) VALUES (?, ?, ?, 1) AS neu
     ON DUPLICATE KEY UPDATE passwort_hash = neu.passwort_hash, rolle = neu.rolle, aktiv = 1'
);
$stmt->execute([$name, $hash, $rolle]);

echo ($stmt->rowCount() === 1 ? 'Angelegt' : 'Aktualisiert') . ": $name ($rolle)\n";

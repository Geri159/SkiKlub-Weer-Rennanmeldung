<?php
/**
 * Vorlage für config.php – kopieren nach config.php und Werte eintragen.
 * config.php gehört NIE ins Repo (steht in .gitignore).
 *
 * Test-VM:  mail.mode = 'log',  session.cookie_secure = false (Test läuft über http)
 * Hoster:   mail.mode = 'send', session.cookie_secure = true  (nur über https)
 */
declare(strict_types=1);

return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'skweer_test',
        'user'    => 'skweer_user',
        'pass'    => '',            // aus KeePassXC eintragen
    ],

    'mail' => [
        'mode'      => 'log',       // 'log' = in logs/mail.log schreiben, 'send' = wirklich verschicken
        'from'      => 'anmeldung@skweer.at',
        'from_name' => 'Skiklub Weer',
    ],

    'session' => [
        'name'          => 'skweer_sess',
        'cookie_secure' => false,   // Cookie nur über HTTPS: Test aus, Hoster an
        'samesite'      => 'Lax',   // bei Einbindung per iframe auf derselben Domain reicht Lax
        'lifetime_min'  => 120,     // Verwaltung: automatisch abmelden nach … Minuten ohne Aktivität
    ],

    'paths' => [
        // Beim Hoster ggf. anpassen, wenn vendor/ oder logs/ woanders liegen.
        'vendor' => __DIR__ . '/vendor',
        'logs'   => __DIR__ . '/logs',
    ],

    'app' => [
        'debug'           => true,  // Test: Fehler anzeigen; Hoster: false
        'timezone'        => 'Europe/Vienna',
        'vereinsname'     => 'Skiklub Weer',
        'homepage_url'    => 'https://www.skweer.at/',
        'datenschutz_url' => 'https://www.skweer.at/',   // Link zur Datenschutzerklärung des Vereins
        // Seiten, die die Anmeldung per iframe einbetten dürfen (zusätzlich zur eigenen Domain).
        'frame_ancestors' => ['https://www.skweer.at', 'https://skweer.at'],
        // Kleiner Link "Verwaltung" unten auf den öffentlichen Seiten (false = ausblenden).
        'verwaltung_link' => true,
    ],

    // Altersklassen: Name und Alter "bis einschließlich" (Alter im Jahr des Rennens).
    'klassen' => [
        ['Kinder', 10],
        ['Schüler', 15],
        ['Jugend', 19],
        ['Allgemein', 49],
        ['Senioren', 999],
    ],

    'login' => [
        'max_versuche'  => 5,       // so viele Fehlversuche je IP bzw. Benutzer …
        'sperre_min'    => 15,      // … innerhalb dieser Minuten, dann vorübergehend gesperrt
    ],
];

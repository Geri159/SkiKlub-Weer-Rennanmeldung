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
        // Link zur Datenschutzerklärung. Leer = eigene Seite datenschutz.php der Anmeldung (Angaben unten bei 'verein').
        // Nur eintragen, wenn der Verein eine eigene Datenschutzseite auf der Homepage hat.
        'datenschutz_url' => '',
        // Seiten, die die Anmeldung per iframe einbetten dürfen (zusätzlich zur eigenen Domain).
        'frame_ancestors' => ['https://www.skweer.at', 'https://skweer.at'],
        // Kleiner Link "Verwaltung" unten auf den öffentlichen Seiten (false = ausblenden).
        'verwaltung_link' => true,
        // Logo oben auf den öffentlichen Seiten (false z. B. bei Einbindung per iframe, wo Siquando das Logo schon zeigt).
        'kopf_logo' => true,
    ],

    // Angaben für die Datenschutzerklärung (datenschutz.php). Leere Felder erscheinen dort als „[bitte eintragen]“.
    'verein' => [
        'name'       => 'Skiklub Weer',        // voller Vereinsname laut Vereinsregister
        'anschrift'  => '',                    // z. B. 'Straße 1, 6116 Weer'
        'zvr'        => '',                    // ZVR-Zahl aus dem Vereinsregister
        'vertretung' => '',                    // z. B. 'Obmann Max Muster'
        'email'      => '',                    // Kontakt für Datenschutzanfragen
        'hoster'     => 'Ledl.net GmbH & Co. KG (domaintechnik.at), Straßwalchen, Österreich',
        // Wie lange Anmeldedaten gespeichert bleiben (vom Verein festlegen).
        'speicherdauer' => 'E-Mail-Adressen und Nenngeld-Vermerke löschen wir spätestens ein Jahr nach dem Rennen. '
            . 'Name, Jahrgang, Kategorie, Klasse, Mannschaft und Zeit bleiben als Ergebnis im Ergebnisarchiv des Vereins, '
            . 'solange die Einwilligung nicht widerrufen wird.',
    ],

    'login' => [
        'max_versuche'  => 5,       // so viele Fehlversuche je IP bzw. Benutzer …
        'sperre_min'    => 15,      // … innerhalb dieser Minuten, dann vorübergehend gesperrt
    ],
];

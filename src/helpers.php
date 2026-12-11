<?php
/**
 * Gemeinsame Hilfsfunktionen: Datenbank, Ausgabe, Session, CSRF, Login, Mail, Log.
 * Läuft ab PHP 8.1.
 */
declare(strict_types=1);

/* ---------- Datenbank ---------- */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        (string) cfg('db.host'),
        (int) cfg('db.port', 3306),
        (string) cfg('db.name')
    );
    $pdo = new PDO($dsn, (string) cfg('db.user'), (string) cfg('db.pass'), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    return $pdo;
}

/* ---------- Ausgabe ---------- */

/** HTML-sicher ausgeben. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

/** Sekunden (58.42) als Rennzeit "0:58,42". */
function zeit_format(?float $sekunden): string
{
    if ($sekunden === null) {
        return '–';
    }
    $hundertstel = (int) round($sekunden * 100);
    $min = intdiv($hundertstel, 6000);
    $rest = $hundertstel % 6000;
    return sprintf('%d:%02d,%02d', $min, intdiv($rest, 100), $rest % 100);
}

/** Datum "2027-01-23" als "23.01.2027". */
function datum_format(?string $datum): string
{
    if ($datum === null || $datum === '') {
        return '–';
    }
    $d = DateTime::createFromFormat('Y-m-d', substr($datum, 0, 10));
    return $d ? $d->format('d.m.Y') : $datum;
}

/* ---------- Sicherheits-Header ---------- */

function security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    $ancestors = array_merge(["'self'"], (array) cfg('app.frame_ancestors', []));
    header('Content-Security-Policy: frame-ancestors ' . implode(' ', $ancestors));
}

/* ---------- Session ---------- */

function session_start_secure(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name((string) cfg('session.name', 'skweer_sess'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => (bool) cfg('session.cookie_secure', true),
        'httponly' => true,
        'samesite' => (string) cfg('session.samesite', 'Lax'),
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/* ---------- CSRF-Schutz für Formulare ---------- */

function csrf_token(): string
{
    session_start_secure();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Verstecktes Feld für jedes POST-Formular. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    session_start_secure();
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit('Das Formular ist abgelaufen. Bitte die Seite neu laden und noch einmal versuchen.');
    }
}

/* ---------- Login und Rollen ---------- */

/** @return array{id:int, benutzername:string, rolle:string}|null */
function current_user(): ?array
{
    session_start_secure();
    $u = $_SESSION['user'] ?? null;
    if (!is_array($u)) {
        return null;
    }
    $limit = (int) cfg('session.lifetime_min', 120) * 60;
    if (time() - (int) ($_SESSION['last_seen'] ?? 0) > $limit) {
        logout();
        return null;
    }
    $_SESSION['last_seen'] = time();

    // Rolle und Aktiv-Status bei jedem Aufruf frisch aus der Datenbank (deaktiviert = sofort abgemeldet)
    $stmt = db()->prepare('SELECT rolle FROM benutzer WHERE id = ? AND aktiv = 1');
    $stmt->execute([$u['id']]);
    $rolle = $stmt->fetchColumn();
    if ($rolle === false) {
        logout();
        return null;
    }
    $u['rolle'] = (string) $rolle;
    $_SESSION['user'] = $u;
    return $u;
}

/** Rollen, von der höchsten zur niedrigsten: Schlüssel in der DB → Name in der Oberfläche. */
const ROLLEN = [
    'admin'      => 'Administrator',
    'rennleiter' => 'Rennleiter',
    'auswerter'  => 'Auswerter',
];

/** Name einer Rolle für die Anzeige. */
function rolle_name(string $rolle): string
{
    return ROLLEN[$rolle] ?? $rolle;
}

/** Rolle aus einer Formular-Eingabe; Unbekanntes wird zur niedrigsten Rolle (Auswerter). */
function rolle_aus_eingabe(mixed $wert): string
{
    return is_string($wert) && isset(ROLLEN[$wert]) ? $wert : 'auswerter';
}

/** Darf Rennen, Anmeldungen, Klassen und Ergebnisse verwalten (Administrator und Rennleiter). */
function darf_rennen_verwalten(?array $u): bool
{
    return $u !== null && in_array($u['rolle'] ?? '', ['admin', 'rennleiter'], true);
}

/**
 * Seite nur für angemeldete Benutzer; optional nur für bestimmte Rollen,
 * z. B. require_login('admin') oder require_login('admin', 'rennleiter').
 */
function require_login(string ...$rollen): array
{
    $u = current_user();
    if ($u === null) {
        redirect('login.php');
    }
    if ($rollen && !in_array($u['rolle'], $rollen, true)) {
        http_response_code(403);
        exit('Dafür fehlen die Rechte.');
    }
    return $u;
}

function is_admin(): bool
{
    $u = current_user();
    return $u !== null && $u['rolle'] === 'admin';
}

function login_gesperrt(string $benutzername, string $ip): bool
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_fehlversuch
          WHERE (ip = :ip OR benutzername = :name)
            AND zeitpunkt > (NOW() - INTERVAL :min MINUTE)'
    );
    $stmt->execute([
        'ip'   => $ip,
        'name' => $benutzername,
        'min'  => (int) cfg('login.sperre_min', 15),
    ]);
    return (int) $stmt->fetchColumn() >= (int) cfg('login.max_versuche', 5);
}

/**
 * Prüft Benutzername und Passwort. Bei Erfolg wird der Benutzer in der Session gespeichert.
 * Rückgabe: null bei Erfolg, sonst eine Fehlermeldung für die Anzeige.
 */
function login(string $benutzername, string $passwort): ?string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    // Alte Fehlversuche (mit IP-Adresse) nicht länger als einen Tag aufheben (Datenschutz).
    db()->exec('DELETE FROM login_fehlversuch WHERE zeitpunkt < (NOW() - INTERVAL 1 DAY)');
    if (login_gesperrt($benutzername, $ip)) {
        return 'Zu viele Fehlversuche. Bitte in ' . (int) cfg('login.sperre_min', 15) . ' Minuten noch einmal versuchen.';
    }
    $stmt = db()->prepare('SELECT id, benutzername, passwort_hash, rolle FROM benutzer WHERE benutzername = ? AND aktiv = 1');
    $stmt->execute([$benutzername]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($passwort, $row['passwort_hash'])) {
        db()->prepare('INSERT INTO login_fehlversuch (benutzername, ip) VALUES (?, ?)')->execute([mb_substr($benutzername, 0, 50), $ip]);
        return 'Benutzername oder Passwort ist falsch.';
    }

    if (password_needs_rehash($row['passwort_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE benutzer SET passwort_hash = ? WHERE id = ?')
            ->execute([password_hash($passwort, PASSWORD_DEFAULT), $row['id']]);
    }
    db()->prepare('UPDATE benutzer SET letzter_login = NOW() WHERE id = ?')->execute([$row['id']]);
    db()->prepare('DELETE FROM login_fehlversuch WHERE benutzername = ? OR ip = ?')->execute([$benutzername, $ip]);

    session_start_secure();
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int) $row['id'], 'benutzername' => $row['benutzername'], 'rolle' => $row['rolle']];
    $_SESSION['last_seen'] = time();
    return null;
}

function logout(): void
{
    session_start_secure();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $p['path'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

/* ---------- Mail ---------- */

/**
 * Verschickt eine Mail (mail.mode = 'send') oder schreibt sie nur ins Log (mail.mode = 'log').
 */
function mail_senden(string $an, string $betreff, string $text): bool
{
    $absender = (string) cfg('mail.from');
    $name = (string) cfg('mail.from_name');

    if (cfg('mail.mode', 'log') !== 'send') {
        app_log('mail.log', "AN: $an\nBETREFF: $betreff\n$text\n" . str_repeat('-', 60));
        return true;
    }

    $headers = [
        'From'                      => mb_encode_mimeheader($name, 'UTF-8') . " <$absender>",
        'Reply-To'                  => $absender,
        'MIME-Version'              => '1.0',
        'Content-Type'              => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => '8bit',
    ];
    $ok = mail($an, mb_encode_mimeheader($betreff, 'UTF-8'), $text, $headers, '-f' . $absender);
    if (!$ok) {
        app_log('app.log', "Mail an $an konnte nicht verschickt werden ($betreff)");
    }
    return $ok;
}

/* ---------- Log ---------- */

/**
 * Link zur Datenschutzerklärung: Eintrag `app.datenschutz_url`, sonst die eigene Seite `datenschutz.php`.
 */
function datenschutz_link(): string
{
    $url = trim((string) cfg('app.datenschutz_url', ''));
    return $url !== '' ? $url : 'datenschutz.php';
}

function app_log(string $datei, string $text): void
{
    $dir = rtrim((string) cfg('paths.logs', APP_ROOT . '/logs'), '/');
    $zeile = '[' . date('Y-m-d H:i:s') . '] ' . $text . "\n";
    @file_put_contents($dir . '/' . basename($datei), $zeile, FILE_APPEND | LOCK_EX);
}

/* ---------- Flash-Meldungen (einmalig nach Weiterleitung) ---------- */

function flash_set(string $key, mixed $value): void
{
    session_start_secure();
    $_SESSION['flash'][$key] = $value;
}

function flash_get(string $key, mixed $default = null): mixed
{
    session_start_secure();
    $value = $_SESSION['flash'][$key] ?? $default;
    unset($_SESSION['flash'][$key]);
    return $value;
}

/* ---------- Fachliches ---------- */

const RENNART_TEXT = [
    'einzel' => 'Einzelrennen',
    'team'   => 'Mannschaftsrennen',
    'kombi'  => 'Einzel + Mannschaft',
];

/**
 * Klassentabelle eines Rennens (Jahrgang von–bis → Klasse), jüngste Klasse zuerst.
 * Ergebnis wird je Rennen zwischengespeichert.
 * @return list<array{name: string, von: int, bis: int}>
 */
function klassen_des_rennens(int $rennenId): array
{
    static $cache = [];
    if (!isset($cache[$rennenId])) {
        $stmt = db()->prepare(
            'SELECT name, jahrgang_von AS von, jahrgang_bis AS bis FROM rennen_klasse
              WHERE rennen_id = ? ORDER BY jahrgang_bis DESC, jahrgang_von DESC'
        );
        $stmt->execute([$rennenId]);
        $cache[$rennenId] = array_map(
            fn($k) => ['name' => (string) $k['name'], 'von' => (int) $k['von'], 'bis' => (int) $k['bis']],
            $stmt->fetchAll()
        );
    }
    return $cache[$rennenId];
}

/** Klasse zu einem Jahrgang aus einer Klassentabelle; '–' wenn keine passt. */
function klasse_aus_tabelle(array $klassen, int $geburtsjahr): string
{
    foreach ($klassen as $k) {
        if ($geburtsjahr >= $k['von'] && $geburtsjahr <= $k['bis']) {
            return $k['name'];
        }
    }
    return '–';
}

/** Klasse einer Person bei einem Rennen. */
function klasse(int $geburtsjahr, int $rennenId): string
{
    return klasse_aus_tabelle(klassen_des_rennens($rennenId), $geburtsjahr);
}

/**
 * Prüft eine Klassentabelle (aus dem Formular).
 * @param list<array{name: string, von: mixed, bis: mixed}> $zeilen
 * @return array{0: list<array{name: string, von: int, bis: int}>, 1: list<string>} [gültige Zeilen, Fehler]
 */
function klassen_pruefen(array $zeilen): array
{
    $ok = [];
    $fehler = [];
    foreach ($zeilen as $i => $z) {
        $name = trim((string) $z['name']);
        $von = trim((string) $z['von']);
        $bis = trim((string) $z['bis']);
        if ($name === '' && $von === '' && $bis === '') {
            continue;   // leere Zeile
        }
        $nr = $i + 1;
        if ($name === '') {
            $fehler[] = "Zeile $nr: Name der Klasse fehlt.";
            continue;
        }
        if (!preg_match('/^\d{4}$/', $von) || !preg_match('/^\d{4}$/', $bis)) {
            $fehler[] = "„{$name}“: Jahrgang von und bis vierstellig angeben (z. B. 2012).";
            continue;
        }
        if ((int) $von > (int) $bis) {
            $fehler[] = "„{$name}“: Jahrgang von ({$von}) ist größer als bis ({$bis}).";
            continue;
        }
        $ok[] = ['name' => mb_substr($name, 0, 60), 'von' => (int) $von, 'bis' => (int) $bis];
    }
    // Überschneidungen
    for ($a = 0; $a < count($ok); $a++) {
        for ($b = $a + 1; $b < count($ok); $b++) {
            if ($ok[$a]['von'] <= $ok[$b]['bis'] && $ok[$b]['von'] <= $ok[$a]['bis']) {
                $fehler[] = sprintf('„%s“ (%d–%d) und „%s“ (%d–%d) überschneiden sich.',
                    $ok[$a]['name'], $ok[$a]['von'], $ok[$a]['bis'], $ok[$b]['name'], $ok[$b]['von'], $ok[$b]['bis']);
            }
        }
    }
    usort($ok, fn($x, $y) => $y['bis'] <=> $x['bis']);
    return [$ok, $fehler];
}

/** Jahrgänge, die zwischen der ältesten und jüngsten Klasse fehlen (Lücken). */
function klassen_luecken(array $klassen): array
{
    if (!$klassen) {
        return [];
    }
    $min = min(array_column($klassen, 'von'));
    $max = max(array_column($klassen, 'bis'));
    $luecken = [];
    for ($j = $min; $j <= $max; $j++) {
        if (klasse_aus_tabelle($klassen, $j) === '–') {
            $luecken[] = $j;
        }
    }
    return $luecken;
}

/** Vorlage in ein Rennen kopieren (beim Anlegen). */
function klassen_aus_vorlage(int $rennenId): void
{
    $pdo = db();
    $pdo->prepare('DELETE FROM rennen_klasse WHERE rennen_id = ?')->execute([$rennenId]);
    $pdo->prepare(
        'INSERT INTO rennen_klasse (rennen_id, name, jahrgang_von, jahrgang_bis)
         SELECT ?, name, jahrgang_von, jahrgang_bis FROM klasse_vorlage'
    )->execute([$rennenId]);
}

/** Uhrzeit "HH:MM[:SS]" als "10:00"; leer bei keiner Uhrzeit. */
function uhrzeit_format(?string $zeit): string
{
    if ($zeit === null || !preg_match('/^(\d{1,2}):(\d{2})/', $zeit, $m)) {
        return '';
    }
    return sprintf('%02d:%s', (int) $m[1], $m[2]);
}

/** Renndatum mit Startzeit, z. B. "23.01.2027, Start 10:00 Uhr". */
function renntermin_text(array $rennen): string
{
    $start = uhrzeit_format($rennen['startzeit'] ?? null);
    return datum_format($rennen['datum']) . ($start !== '' ? ", Start {$start} Uhr" : '');
}

/**
 * Zeitpunkt des Anmeldeschlusses als "Y-m-d H:i:s" (Ortszeit, Zeitzone aus app.timezone).
 * Ohne Eintrag: bis zum Rennbeginn (Datum + Startzeit), ohne Startzeit bis Ende des Renntags.
 * Ein reines Datum (alter Stand vor Migration 004) gilt bis Ende des Tages.
 */
function anmeldeschluss(array $rennen): string
{
    $schluss = (string) ($rennen['anmeldeschluss'] ?? '');
    if ($schluss !== '') {
        return strlen($schluss) === 10 ? $schluss . ' 23:59:59' : substr($schluss, 0, 19);
    }
    $start = uhrzeit_format($rennen['startzeit'] ?? null);
    return $rennen['datum'] . ($start !== '' ? " {$start}:00" : ' 23:59:59');
}

/** Anmeldeschluss zum Anzeigen, z. B. "20.01.2027, 18:00 Uhr". */
function anmeldeschluss_text(array $rennen): string
{
    $s = anmeldeschluss($rennen);
    return datum_format(substr($s, 0, 10)) . ', ' . substr($s, 11, 5) . ' Uhr';
}

/** Anmeldestart zum Anzeigen, z. B. "01.12.2026, 08:00 Uhr"; leer = sofort offen. */
function anmeldestart_text(array $rennen): string
{
    $s = (string) ($rennen['anmeldestart'] ?? '');
    return $s === '' ? '' : datum_format(substr($s, 0, 10)) . ', ' . substr($s, 11, 5) . ' Uhr';
}

/**
 * Stand der Online-Anmeldung: 'bald' (vor dem Anmeldestart), 'offen' oder 'zu' (nach dem Anmeldeschluss).
 * $jetzt nur für Tests ("Y-m-d H:i:s").
 */
function anmeldung_status(array $rennen, ?string $jetzt = null): string
{
    $jetzt ??= date('Y-m-d H:i:s');
    $start = (string) ($rennen['anmeldestart'] ?? '');
    if ($start !== '' && $jetzt < substr($start, 0, 19)) {
        return 'bald';
    }
    return $jetzt <= anmeldeschluss($rennen) ? 'offen' : 'zu';
}

/** Ist die Anmeldung für dieses Rennen jetzt offen (nach dem Start, vor dem Schluss)? */
function anmeldung_offen(array $rennen, ?string $jetzt = null): bool
{
    return anmeldung_status($rennen, $jetzt) === 'offen';
}

/** Hat das Rennen eine Familienwertung? */
function mit_familienwertung(array $rennen): bool
{
    return (int) ($rennen['familienwertung_aktiv'] ?? 1) === 1;
}

/* ---------- Snowboard: keine Altersklassen, Wertung nur nach Kategorie (m/w) ---------- */

const SPORTGERAET_TEXT = ['ski' => 'Ski', 'snowboard' => 'Snowboard'];
const KLASSE_SNOWBOARD = 'Snowboard';

/** Bietet das Rennen Snowboard an? */
function mit_snowboard(array $rennen): bool
{
    return (int) ($rennen['snowboard_aktiv'] ?? 0) === 1;
}

/** Dürfen Snowboarder bei diesem Rennen in einer Mannschaft fahren? */
function snowboard_in_mannschaft(array $rennen): bool
{
    return mit_snowboard($rennen) && (int) ($rennen['snowboard_mannschaft'] ?? 1) === 1;
}

/** Zählen Snowboarder bei diesem Rennen zur Familienwertung? */
function snowboard_in_familie(array $rennen): bool
{
    return (int) ($rennen['snowboard_familie'] ?? 1) === 1;
}

/** Fährt die Person Snowboard? */
function ist_snowboard(array $t): bool
{
    return ($t['sportgeraet'] ?? 'ski') === 'snowboard';
}

/** Klasse einer Person: Snowboarder haben keine Altersklasse, sondern „Snowboard“. */
function klasse_der_person(array $t, array $klassen): string
{
    return ist_snowboard($t) ? KLASSE_SNOWBOARD : klasse_aus_tabelle($klassen, (int) $t['geburtsjahr']);
}

/** Rennen laden oder null. */
function rennen_laden(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM rennen WHERE id = ?');
    $stmt->execute([$id]);
    $r = $stmt->fetch();
    return $r ?: null;
}

/** Text aus einem Formularfeld: getrimmt, Steuerzeichen entfernt, Länge begrenzt. */
function feld(array $quelle, string $name, int $max = 100): string
{
    $v = $quelle[$name] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $v) ?? '');
    return mb_substr($v, 0, $max);
}

/**
 * Liest eine Zeit aus Excel oder einem Formular.
 * Akzeptiert: "0:58,42", "0:58.42", "1:02,3", "58,42", "58.42", "DNF"/"DNS"/"DSQ" (Groß/klein egal),
 * Zahlen aus Excel: < 1 = Bruchteil eines Tages (Excel-Zeitformat), sonst Sekunden.
 * Rückgabe: ['zeit' => float, 'status' => null] | ['zeit' => null, 'status' => 'DNF'] | null (ungültig) | [] (leer = keine Änderung)
 */
function zeit_parse(mixed $wert): ?array
{
    if ($wert === null) {
        return [];
    }
    if (is_int($wert) || is_float($wert)) {
        if ($wert <= 0) {
            return null;
        }
        $sek = $wert < 1 ? $wert * 86400 : (float) $wert;
        return $sek < 6000 ? ['zeit' => round($sek, 2), 'status' => null] : null;
    }
    $t = strtoupper(trim(str_replace("\u{00A0}", ' ', (string) $wert)));
    if ($t === '') {
        return [];
    }
    if (in_array($t, ['DNF', 'DNS', 'DSQ'], true)) {
        return ['zeit' => null, 'status' => $t];
    }
    if (preg_match('/^(\d{1,2}):([0-5]\d)(?:[.,](\d{1,2}))?$/', $t, $m)) {
        $sek = (int) $m[1] * 60 + (int) $m[2] + (isset($m[3]) ? (float) ('0.' . $m[3]) : 0.0);
    } elseif (preg_match('/^(\d{1,4})(?:[.,](\d{1,2}))?$/', $t, $m)) {
        $sek = (int) $m[1] + (isset($m[2]) ? (float) ('0.' . $m[2]) : 0.0);
    } else {
        return null;
    }
    return $sek > 0 && $sek < 6000 ? ['zeit' => round($sek, 2), 'status' => null] : null;
}

/** Zeit für Excel als Text, z. B. "0:58,42" bzw. Status. */
function zeit_text(?float $zeit, ?string $status): string
{
    if ($status !== null && $status !== '') {
        return $status;
    }
    return $zeit === null ? '' : zeit_format($zeit);
}

<?php
/**
 * Automatische Tests für die Fachlogik (ohne Datenbank und Webserver).
 * Aufruf im Projektordner:  php tests/run.php
 * Ergebnis: am Ende "bestanden" (Exit-Code 0) oder "fehlgeschlagen" (Exit-Code 1).
 */
declare(strict_types=1);

// Ersatz für die Konfiguration aus src/bootstrap.php: Tests verwenden die Standardwerte.
function cfg(string $key, mixed $default = null): mixed
{
    return $default;
}

require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/anmeldung.php';
require __DIR__ . '/../src/rennvorlage.php';
require __DIR__ . '/../src/wertung.php';
require __DIR__ . '/../src/zeitimport.php';

$fehler = 0;
$anzahl = 0;

function pruefe(string $name, mixed $ist, mixed $soll): void
{
    global $fehler, $anzahl;
    $anzahl++;
    if ($ist === $soll) {
        echo "  ok    $name\n";
        return;
    }
    $fehler++;
    echo "  FEHLER $name\n         erwartet: " . var_export($soll, true) . "\n         erhalten: " . var_export($ist, true) . "\n";
}

const TESTKLASSEN = [
    ['name' => 'Kinder', 'von' => 2017, 'bis' => 2026],
    ['name' => 'Schüler', 'von' => 2012, 'bis' => 2016],
    ['name' => 'Jugend', 'von' => 2008, 'bis' => 2011],
    ['name' => 'Allgemein', 'von' => 1978, 'bis' => 2007],
    ['name' => 'Senioren', 'von' => 1920, 'bis' => 1977],
];

/** Teilnehmer für Tests bauen. */
function tn(string $vorname, string $nachname, int $jahr, string $kat, ?float $zeit, ?string $status = null, ?string $team = null, ?string $familie = null, string $sportgeraet = 'ski'): array
{
    $t = [
        'vorname' => $vorname, 'nachname' => $nachname, 'geburtsjahr' => $jahr, 'kategorie' => $kat, 'sportgeraet' => $sportgeraet,
        'zeit' => $zeit, 'status' => $status, 'mannschaft' => $team,
        'familienwertung' => $familie !== null ? 1 : 0, 'familie' => $familie,
    ];
    // wie teilnehmer_liste()
    $t['klasse'] = klasse_der_person($t, TESTKLASSEN);
    $t['klasse_sort'] = ist_snowboard($t) ? 1000 : array_search($t['klasse'], array_column(TESTKLASSEN, 'name'), true);
    return $t;
}

echo "Zeit und Datum\n";
pruefe('58,42 s', zeit_format(58.42), '0:58,42');
pruefe('61,07 s', zeit_format(61.07), '1:01,07');
pruefe('Summe 175,62 s', zeit_format(175.62), '2:55,62');
pruefe('keine Zeit', zeit_format(null), '–');
pruefe('Rundung 59,995 s', zeit_format(59.995), '1:00,00');
pruefe('Datum', datum_format('2027-01-23'), '23.01.2027');
pruefe('Datum leer', datum_format(null), '–');

echo "Zeiten lesen (Import)\n";
pruefe('0:58,42', zeit_parse('0:58,42'), ['zeit' => 58.42, 'status' => null]);
pruefe('0:58.42', zeit_parse('0:58.42'), ['zeit' => 58.42, 'status' => null]);
pruefe('1:02,3 = 62,30 s', zeit_parse('1:02,3'), ['zeit' => 62.3, 'status' => null]);
pruefe('58,42', zeit_parse('58,42'), ['zeit' => 58.42, 'status' => null]);
pruefe('dnf klein', zeit_parse(' dnf '), ['zeit' => null, 'status' => 'DNF']);
pruefe('Excel-Zeitwert (Tagesbruchteil)', zeit_parse(58.42 / 86400), ['zeit' => 58.42, 'status' => null]);
pruefe('Excel-Zahl Sekunden', zeit_parse(61.07), ['zeit' => 61.07, 'status' => null]);
pruefe('leer = keine Änderung', zeit_parse(''), []);
pruefe('null = keine Änderung', zeit_parse(null), []);
pruefe('Tippfehler 1;02,30', zeit_parse('1;02,30'), null);
pruefe('Sekunden > 59', zeit_parse('0:75,00'), null);
pruefe('0 ungültig', zeit_parse('0'), null);
pruefe('Zeit als Text', zeit_text(58.42, null), '0:58,42');
pruefe('Status als Text', zeit_text(null, 'DSQ'), 'DSQ');
pruefe('keine Zeit als Text', zeit_text(null, null), '');

echo "Klassen nach Jahrgangstabelle\n";
pruefe('2017 = Kinder', klasse_aus_tabelle(TESTKLASSEN, 2017), 'Kinder');
pruefe('2016 = Schüler', klasse_aus_tabelle(TESTKLASSEN, 2016), 'Schüler');
pruefe('2011 = Jugend', klasse_aus_tabelle(TESTKLASSEN, 2011), 'Jugend');
pruefe('1985 = Allgemein', klasse_aus_tabelle(TESTKLASSEN, 1985), 'Allgemein');
pruefe('1977 = Senioren', klasse_aus_tabelle(TESTKLASSEN, 1977), 'Senioren');
pruefe('kein Treffer', klasse_aus_tabelle(TESTKLASSEN, 1900), '–');
pruefe('leere Tabelle', klasse_aus_tabelle([], 2000), '–');
[$k, $f] = klassen_pruefen([
    ['name' => 'Jugend', 'von' => '2008', 'bis' => '2011'],
    ['name' => 'Kinder', 'von' => '2017', 'bis' => '2026'],
    ['name' => '', 'von' => '', 'bis' => ''],
]);
pruefe('gültige Tabelle, jüngste zuerst', [array_column($k, 'name'), $f], [['Kinder', 'Jugend'], []]);
pruefe('Lücke 2012–2016 erkannt', klassen_luecken($k), [2012, 2013, 2014, 2015, 2016]);
[, $f] = klassen_pruefen([['name' => 'A', 'von' => '2010', 'bis' => '2015'], ['name' => 'B', 'von' => '2015', 'bis' => '2020']]);
pruefe('Überschneidung erkannt', count($f), 1);
[, $f] = klassen_pruefen([['name' => 'A', 'von' => '2015', 'bis' => '2010'], ['name' => '', 'von' => '2001', 'bis' => '2002'], ['name' => 'C', 'von' => '15', 'bis' => '2010']]);
pruefe('von > bis, Name fehlt, Jahr zweistellig', count($f), 3);

echo "Anmeldeschluss\n";
pruefe('offen', anmeldung_offen(['anmeldeschluss' => '2099-01-01', 'datum' => '2099-01-02']), true);
pruefe('vorbei', anmeldung_offen(['anmeldeschluss' => '2000-01-01', 'datum' => '2000-01-02']), false);
pruefe('ohne Schluss = Renntag', anmeldung_offen(['anmeldeschluss' => null, 'datum' => date('Y-m-d')]), true);
$r = ['anmeldeschluss' => '2027-01-20 18:00:00', 'datum' => '2027-01-23', 'startzeit' => '10:00:00'];
pruefe('mit Uhrzeit: eine Minute vorher offen', anmeldung_offen($r, '2027-01-20 17:59:00'), true);
pruefe('mit Uhrzeit: genau zum Schluss offen', anmeldung_offen($r, '2027-01-20 18:00:00'), true);
pruefe('mit Uhrzeit: eine Sekunde danach zu', anmeldung_offen($r, '2027-01-20 18:00:01'), false);
pruefe('Text mit Uhrzeit', anmeldeschluss_text($r), '20.01.2027, 18:00 Uhr');
pruefe('nur Datum (alter Stand) = bis Tagesende', anmeldeschluss(['anmeldeschluss' => '2027-01-20', 'datum' => '2027-01-23']), '2027-01-20 23:59:59');
$r = ['anmeldeschluss' => null, 'datum' => '2027-01-23', 'startzeit' => '10:00:00'];
pruefe('ohne Schluss mit Startzeit = bis Rennbeginn', anmeldeschluss($r), '2027-01-23 10:00:00');
pruefe('nach Rennbeginn zu', anmeldung_offen($r, '2027-01-23 10:00:01'), false);
pruefe('ohne Schluss ohne Startzeit = Tagesende', anmeldeschluss(['anmeldeschluss' => null, 'datum' => '2027-01-23', 'startzeit' => null]), '2027-01-23 23:59:59');

$r = ['anmeldestart' => '2026-12-01 08:00:00', 'anmeldeschluss' => '2027-01-20 18:00:00', 'datum' => '2027-01-23'];
pruefe('vor dem Anmeldestart: bald', anmeldung_status($r, '2026-12-01 07:59:59'), 'bald');
pruefe('vor dem Anmeldestart nicht offen', anmeldung_offen($r, '2026-12-01 07:59:59'), false);
pruefe('ab dem Anmeldestart offen', anmeldung_status($r, '2026-12-01 08:00:00'), 'offen');
pruefe('nach dem Schluss zu', anmeldung_status($r, '2027-01-20 18:00:01'), 'zu');
pruefe('Anmeldestart Text', anmeldestart_text($r), '01.12.2026, 08:00 Uhr');
pruefe('ohne Anmeldestart sofort offen', anmeldung_status(['anmeldestart' => null, 'anmeldeschluss' => null, 'datum' => '2027-01-23'], '2026-01-01 00:00:00'), 'offen');

echo "Startzeit\n";
pruefe('Uhrzeit aus TIME', uhrzeit_format('09:30:00'), '09:30');
pruefe('keine Uhrzeit', uhrzeit_format(null), '');
pruefe('Termin mit Start', renntermin_text(['datum' => '2027-01-23', 'startzeit' => '10:00:00']), '23.01.2027, Start 10:00 Uhr');
pruefe('Termin ohne Start', renntermin_text(['datum' => '2027-01-23', 'startzeit' => null]), '23.01.2027');

echo "Anmeldung prüfen (auch beim Bearbeiten)\n";
$f = [];
$m = [];
$p = person_pruefen(['vorname' => ' Anna ', 'nachname' => 'Tester', 'geburtsjahr' => '1985', 'kategorie' => 'w', 'email' => 'Anna@Example.org',
    'familienwertung' => '1', 'familie' => ''], '', 'Angaben', true, $f, $m, 1920, 2026);
pruefe('gültig, keine Fehler', $f, []);
pruefe('E-Mail klein, Familie ergänzt', [$p['vorname'], $p['email'], $p['familie']], ['Anna', 'anna@example.org', 'Familie Tester']);
$f = [];
$m = [];
person_pruefen(['vorname' => '', 'nachname' => 'X', 'geburtsjahr' => '85', 'kategorie' => 'x', 'email' => 'kaputt'], '', 'Angaben', true, $f, $m, 1920, 2026);
pruefe('Fehlerfelder markiert', $m, ['vorname', 'geburtsjahr', 'kategorie', 'email']);
$f = [];
$m = [];
$p = person_pruefen(['vorname' => 'A', 'nachname' => 'B', 'geburtsjahr' => '2000', 'kategorie' => 'm', 'email' => 'a@b.at', 'familienwertung' => '1'], '', 'Angaben', true, $f, $m, 1920, 2026, false);
pruefe('ohne Familienwertung keine Familie', [$p['familienwertung'], $p['familie']], [false, '']);

echo "Wohnort und Handynummer\n";
pruefe('Handy: Leerzeichen zusammengefasst', handy_normal('  0664   123 4567 '), '0664 123 4567');
pruefe('Handy: international mit / und -', handy_normal('+43 664/123-4567'), '+43 664/123-4567');
pruefe('Handy: leer bleibt leer', handy_normal(''), '');
pruefe('Handy: Buchstaben ungültig', handy_normal('0664 abc'), null);
pruefe('Handy: zu kurz ungültig', handy_normal('12345'), null);
pruefe('Handy: zu lang ungültig', handy_normal('1234567890123456'), null);
$f = [];
$m = [];
$basisWH = ['vorname' => 'A', 'nachname' => 'B', 'geburtsjahr' => '2000', 'kategorie' => 'm', 'email' => 'a@b.at'];
person_pruefen($basisWH, '', 'Angaben', true, $f, $m, 1920, 2026, false, false, true, true);
pruefe('Einzel: Wohnort und Handy Pflicht', $m, ['wohnort', 'handy']);
$f = [];
$m = [];
$p = person_pruefen($basisWH + ['wohnort' => ' Weer ', 'handy' => '0664  1234567'], '', 'Angaben', true, $f, $m, 1920, 2026, false, false, true, true);
pruefe('Einzel: gültig, bereinigt', [$f, $p['wohnort'], $p['handy']], [[], 'Weer', '0664 1234567']);
$f = [];
$m = [];
$p = person_pruefen($basisWH + ['wohnort' => 'Weer'], '', 'Person 1', false, $f, $m, 1920, 2026, false, false, true, false);
pruefe('Mitglied: Handy optional', [$f, $p['handy']], [[], '']);
$f = [];
$m = [];
person_pruefen($basisWH + ['handy' => 'x'], '', 'Angaben', true, $f, $m, 1920, 2026);
pruefe('Verwaltung: nichts Pflicht, ungültiges Handy markiert', $m, ['handy']);

echo "Formularfelder\n";
pruefe('trimmen, Steuerzeichen weg', feld(['a' => "  Hans\x07 "], 'a'), 'Hans');
pruefe('Array statt Text', feld(['a' => ['x']], 'a'), '');
pruefe('Länge begrenzt', feld(['a' => str_repeat('ä', 120)], 'a'), str_repeat('ä', 100));

$alle = [
    tn('Anna', 'Tester', 1985, 'w', 58.42, null, 'Bergfex', 'Familie Tester'),
    tn('Max', 'Tester', 2014, 'm', 61.07, null, 'Bergfex', 'Familie Tester'),
    tn('Tobi', 'Beispiel', 1978, 'm', 56.13, null, 'Bergfex'),
    tn('Klara', 'Muster', 1992, 'w', null, 'DNF', 'Bergfex'),
    tn('Lena', 'Probe', 2001, 'w', 54.88, null, 'Flitzer'),
    tn('Sophie', 'Versuch', 2010, 'w', 59.96, null, 'Flitzer', 'Familie Versuch'),
    tn('Jakob', 'Versuch', 1980, 'm', 55.71, null, null, 'Familie Versuch'),
    tn('Paul', 'Demo', 1980, 'm', 55.71),
];
$rennen = ['mannschaft_wertung' => 3, 'familie_wertung' => 2];

echo "Einzelwertung\n";
$ew = einzelwertung($alle);
pruefe('DNF nicht gewertet', count($ew['ohne_zeit']), 1);
pruefe('Gruppen in Klassenreihenfolge', array_keys($ew['gruppen']), ['Schüler männlich', 'Jugend weiblich', 'Allgemein weiblich', 'Allgemein männlich']);
$am = $ew['gruppen']['Allgemein männlich'];
pruefe('Gleiche Zeit = gleicher Rang', [$am[0]['rang'], $am[1]['rang']], [1, 1]);
pruefe('Nächster Rang danach', $am[2]['rang'], 3);

echo "Mannschaftswertung (3 beste)\n";
$mw = mannschaftswertung($rennen, $alle);
pruefe('Bergfex gewertet, Platz 1', [$mw[0]['name'], $mw[0]['rang'], zeit_format($mw[0]['summe'])], ['Bergfex', 1, '2:55,62']);
pruefe('Flitzer mit 2 Zeiten nicht gewertet', [$mw[1]['name'], $mw[1]['ok'], $mw[1]['rang']], ['Flitzer', false, null]);
pruefe('DNF zählt nicht', count($mw[0]['gewertet']), 3);

echo "Familienwertung (2 beste)\n";
$fw = familienwertung($rennen, $alle);
pruefe('Reihenfolge', array_column($fw, 'name'), ['Familie Versuch', 'Familie Tester']);
pruefe('Summe Versuch', zeit_format($fw[0]['summe']), '1:55,67');

echo "Snowboard\n";
pruefe('ohne Spalte: kein Snowboard', [mit_snowboard([]), snowboard_in_mannschaft([])], [false, false]);
pruefe('Snowboard an, Mannschaft und Familie Standard ja', [snowboard_in_mannschaft(['snowboard_aktiv' => 1]), snowboard_in_familie(['snowboard_aktiv' => 1])], [true, true]);
pruefe('Mannschaft nur, wenn Snowboard an', snowboard_in_mannschaft(['snowboard_aktiv' => 0, 'snowboard_mannschaft' => 1]), false);
pruefe('Snowboarder ohne Altersklasse', klasse_der_person(['geburtsjahr' => 2012, 'sportgeraet' => 'snowboard'], TESTKLASSEN), 'Snowboard');
pruefe('Ski weiter nach Jahrgang', klasse_der_person(['geburtsjahr' => 2012, 'sportgeraet' => 'ski'], TESTKLASSEN), 'Schüler');
pruefe('alte Daten ohne Sportgerät = Ski', klasse_der_person(['geburtsjahr' => 2012], TESTKLASSEN), 'Schüler');
$sb = [
    ...$alle,
    tn('Mia', 'Brettl', 2006, 'w', 52.18, null, null, null, 'snowboard'),
    tn('Leon', 'Brettl', 1975, 'm', 49.91, null, null, null, 'snowboard'),
    tn('Theo', 'Versuch', 2012, 'm', 53.40, null, 'Flitzer', 'Familie Versuch', 'snowboard'),
    tn('Ida', 'Brettl', 2015, 'm', null, 'DNS', null, null, 'snowboard'),
];
$ew = einzelwertung($sb);
pruefe('Snowboard-Gruppen nur m/w, nach den Ski-Klassen', array_keys($ew['gruppen']),
    ['Schüler männlich', 'Jugend weiblich', 'Allgemein weiblich', 'Allgemein männlich', 'Snowboard weiblich', 'Snowboard männlich']);
pruefe('Snowboard männlich: Jahrgänge gemischt, nach Zeit', array_column($ew['gruppen']['Snowboard männlich'], 'vorname'), ['Leon', 'Theo']);
pruefe('Snowboard DNS nicht gewertet', count($ew['ohne_zeit']), 2);
$ewSki = einzelwertung(array_filter($sb, fn($t) => !ist_snowboard($t)));
pruefe('Ski-Wertung ohne Snowboarder', array_keys($ewSki['gruppen']), ['Schüler männlich', 'Jugend weiblich', 'Allgemein weiblich', 'Allgemein männlich']);
$mw = mannschaftswertung($rennen, $sb);
pruefe('Snowboarder zählt in der Mannschaft', [$mw[0]['name'], $mw[0]['ok'], zeit_format($mw[0]['summe'])], ['Flitzer', true, '2:48,24']);
$fw = familienwertung($rennen + ['snowboard_familie' => 1], $sb);
pruefe('Familie mit Snowboarder', [$fw[0]['name'], zeit_format($fw[0]['summe'])], ['Familie Versuch', '1:49,11']);
$fw = familienwertung($rennen + ['snowboard_familie' => 0], $sb);
pruefe('Familie ohne Snowboarder', [$fw[0]['name'], zeit_format($fw[0]['summe']), count($fw[0]['alle'])], ['Familie Versuch', '1:55,67', 2]);

$f = [];
$m = [];
$basis = ['vorname' => 'Mia', 'nachname' => 'Brettl', 'geburtsjahr' => '2006', 'kategorie' => 'w', 'email' => 'mia@example.org'];
$p = person_pruefen($basis + ['sportgeraet' => 'snowboard'], '', 'Angaben', true, $f, $m, 1920, 2026, true, true);
pruefe('Snowboard gewählt', [$p['sportgeraet'], $f], ['snowboard', []]);
$p = person_pruefen($basis + ['sportgeraet' => 'snowboard'], '', 'Angaben', true, $f, $m, 1920, 2026, true, false);
pruefe('ohne Auswahl immer Ski', [$p['sportgeraet'], $f], ['ski', []]);
person_pruefen($basis + ['sportgeraet' => 'rodel'], '', 'Angaben', true, $f, $m, 1920, 2026, true, true);
pruefe('ungültiges Sportgerät = Fehler', $m, ['sportgeraet']);

echo "Nenngeld\n";
pruefe('Einzel bezahlt', nenngeld_bezahlt(['mannschaft_id' => null, 'bezahlt_am' => '2027-01-10 10:00:00']), true);
pruefe('Einzel offen', nenngeld_bezahlt(['mannschaft_id' => null, 'bezahlt_am' => null]), false);
pruefe('Mannschaft zählt, nicht Person', nenngeld_bezahlt(['mannschaft_id' => 3, 'bezahlt_am' => null, 'mannschaft_bezahlt_am' => '2027-01-10 10:00:00']), true);
pruefe('Mannschaft offen', nenngeld_bezahlt(['mannschaft_id' => 3, 'bezahlt_am' => '2027-01-10', 'mannschaft_bezahlt_am' => null]), false);

echo "Zeit-Import prüfen\n";
$tnMap = [
    7 => ['id' => 7, 'vorname' => 'Anna', 'nachname' => 'Tester', 'zeit' => null, 'status' => null],
    8 => ['id' => 8, 'vorname' => 'Max', 'nachname' => 'Tester', 'zeit' => 61.07, 'status' => null],
    9 => ['id' => 9, 'vorname' => 'Tobi', 'nachname' => 'Beispiel', 'zeit' => null, 'status' => null],
];
$imp = import_pruefen([
    2 => ['id' => 7, 'zeit' => '0:58,42'],
    3 => ['id' => '8', 'zeit' => '1:01,07'],
    4 => ['id' => 9, 'zeit' => '1;02,30'],
    5 => ['id' => 999, 'zeit' => '0:57,10'],
    6 => ['id' => 7, 'zeit' => 'DNF'],
    7 => ['id' => null, 'zeit' => null],
    8 => ['id' => 9, 'zeit' => ''],
], $tnMap);
pruefe('leere Zeile übersprungen', count($imp), 6);
pruefe('neue Zeit wird geändert', [$imp[0]['ok'], $imp[0]['aendern'], $imp[0]['neu']['zeit']], [true, true, 58.42]);
pruefe('gleiche Zeit = unverändert', [$imp[1]['ok'], $imp[1]['aendern']], [true, false]);
pruefe('Tippfehler = Fehler', $imp[2]['ok'], false);
pruefe('unbekannte ID = Fehler', [$imp[3]['ok'], $imp[3]['meldung']], [false, 'ID 999 gibt es bei diesem Rennen nicht']);
pruefe('doppelte ID = Fehler', $imp[4]['ok'], false);

echo "\nRennvorlagen und Klassen\n";
$vk = [['name' => 'Kinder', 'von' => 2016, 'bis' => 2021], ['name' => 'Jugend', 'von' => 2012, 'bis' => 2015], ['name' => 'Allg. Kl.', 'von' => 1935, 'bis' => 2011]];
pruefe('Jahrgänge + 1', jahrgaenge_verschieben($vk, 1)[0], ['name' => 'Kinder', 'von' => 2017, 'bis' => 2022]);
pruefe('Jahrgänge + 0 unverändert', jahrgaenge_verschieben($vk, 0), $vk);
pruefe('Jahrgänge − 1', jahrgaenge_verschieben($vk, -1)[2], ['name' => 'Allg. Kl.', 'von' => 1934, 'bis' => 2010]);
pruefe('Rennjahr im Dezember = nächstes Jahr', rennjahr_vorschlag('2026-12-16'), 2027);
pruefe('Rennjahr im Februar = dieses Jahr', rennjahr_vorschlag('2027-02-01'), 2027);
pruefe('Name ohne Jahr', [name_ohne_jahr('Klubmeisterschaft 2027'), name_ohne_jahr('3-Dörfer-Kombination 2026/27'), name_ohne_jahr('Schülerskirennen'), name_ohne_jahr('2027')],
    ['Klubmeisterschaft', '3-Dörfer-Kombination', 'Schülerskirennen', '2027']);

echo "\nMannschaft min./max., Verein, Einzelwertung\n";
$dreiDoerfer = ['typ' => 'team', 'mannschaft_min' => 3, 'mannschaft_groesse' => 4, 'mannschaft_wertung' => 3, 'verein_abfragen' => 1, 'mannschaft_klasse' => 1, 'einzelwertung_aktiv' => 0];
pruefe('3 bis 4 Fahrer', [mannschaft_min($dreiDoerfer), mannschaft_groesse_text($dreiDoerfer)], [3, '3–4 Fahrer']);
pruefe('alte Rennen: feste Größe', [mannschaft_min(['mannschaft_groesse' => 4]), mannschaft_groesse_text(['mannschaft_groesse' => 4])], [4, '4 Fahrer']);
pruefe('Verein, je Klasse, ohne Einzelwertung', [mit_verein($dreiDoerfer), mannschaft_nach_klasse($dreiDoerfer), mit_einzelwertung($dreiDoerfer)], [true, true, false]);
pruefe('Einzelrennen: immer Einzelwertung, nie Verein', [mit_einzelwertung(['typ' => 'einzel', 'einzelwertung_aktiv' => 0]), mit_verein(['typ' => 'einzel', 'verein_abfragen' => 1])], [true, false]);
pruefe('ältere Rennen: Einzelwertung an', mit_einzelwertung(['typ' => 'kombi']), true);
$einst = RENN_STANDARD;
$einst['name'] = 'Test';
pruefe('Standard-Einstellungen gültig', einstellungen_pruefen($einst), []);
pruefe('mindestens > höchstens = Fehler', count(einstellungen_pruefen(['mannschaft_min' => 5, 'mannschaft_groesse' => 4] + $einst)), 1);
pruefe('gewertet > mindestens = Fehler', count(einstellungen_pruefen(['mannschaft_min' => 3, 'mannschaft_groesse' => 4, 'mannschaft_wertung' => 4] + $einst)), 1);
pruefe('Startzeit für die DB', einstellungen_db_werte(['startzeit' => '10:00'] + $einst)[0], '10:00:00');

echo "\nOptionale Mannschaftsmitglieder\n";
pruefe('leere Person', person_leer(['p4_vorname' => ' ', 'p4_sportgeraet' => 'ski', 'p4_kategorie' => ''], 'p4_'), true);
pruefe('Person mit Name', person_leer(['p4_vorname' => 'Eva'], 'p4_'), false);
pruefe('nur Familienhäkchen = nicht leer', person_leer(['p4_familienwertung' => '1'], 'p4_'), false);

echo "\nMannschaft in der höchsten Klasse\n";
// Klassen in TESTKLASSEN: Kinder (jüngste) … Senioren (älteste)
$mk = [
    tn('A', 'Eins', 2018, 'm', 50.0, null, 'Kinderteam'),
    tn('B', 'Eins', 2019, 'w', 51.0, null, 'Kinderteam'),
    tn('C', 'Zwei', 2018, 'm', 49.0, null, 'Mischteam'),
    tn('D', 'Zwei', 1985, 'w', 48.0, null, 'Mischteam'),
    tn('E', 'Drei', 2013, 'm', 47.0, null, 'Schülerteam'),
    tn('F', 'Drei', 1960, 'm', 46.0, null, 'Schülerteam', null, 'snowboard'),   // Snowboarder zählt nicht für die Klasse
];
$kl = mannschaftsklassen($mk);
pruefe('nur Kinder → Kinder', $kl['Kinderteam']['name'], 'Kinder');
pruefe('Kind + Erwachsene → Allgemein', $kl['Mischteam']['name'], 'Allgemein');
pruefe('Snowboarder hebt die Klasse nicht', $kl['Schülerteam']['name'], 'Schüler');
$mw = mannschaftswertungen(['typ' => 'team', 'mannschaft_klasse' => 1, 'mannschaft_wertung' => 2], $mk);
pruefe('Wertung je Klasse, jüngste zuerst', array_keys($mw), ['Kinder', 'Schüler', 'Allgemein']);
pruefe('Kinderteam gewertet', [$mw['Kinder'][0]['name'], $mw['Kinder'][0]['rang'], zeit_format($mw['Kinder'][0]['summe'])], ['Kinderteam', 1, '1:41,00']);
pruefe('ohne Schalter: eine Wertung', array_keys(mannschaftswertungen(['typ' => 'team', 'mannschaft_klasse' => 0, 'mannschaft_wertung' => 2], $mk)), ['']);

echo "\nStartnummern-Import\n";
pruefe('Startnummer 12', startnummer_parse('12'), ['nr' => 12]);
pruefe('Startnummer aus Excel (12.0)', startnummer_parse(12.0), ['nr' => 12]);
pruefe('Startnummer leer', [startnummer_parse(''), startnummer_parse(null)], [[], []]);
pruefe('Startnummer ungültig', [startnummer_parse('A12'), startnummer_parse('0'), startnummer_parse(12.5), startnummer_parse('12345')], [null, null, null, null]);
$nrMap = [
    7 => ['id' => 7, 'vorname' => 'Anna', 'nachname' => 'Tester', 'zeit' => null, 'status' => null, 'startnummer' => null],
    8 => ['id' => 8, 'vorname' => 'Max', 'nachname' => 'Tester', 'zeit' => 61.07, 'status' => null, 'startnummer' => 5],
    9 => ['id' => 9, 'vorname' => 'Tobi', 'nachname' => 'Beispiel', 'zeit' => null, 'status' => null, 'startnummer' => 9],
];
$imp = import_pruefen([
    2 => ['id' => 7, 'zeit' => '', 'startnr' => '1'],
    3 => ['id' => 8, 'zeit' => '1:01,07', 'startnr' => 5],
    4 => ['id' => 9, 'zeit' => '0:59,00', 'startnr' => '1'],
], $nrMap);
pruefe('nur Startnummer neu', [$imp[0]['ok'], $imp[0]['nr_aendern'], $imp[0]['zeit_aendern'], $imp[0]['nr_neu'], $imp[0]['meldung']], [true, true, false, 1, 'OK – Startnummer']);
pruefe('beides unverändert', [$imp[1]['ok'], $imp[1]['aendern']], [true, false]);
pruefe('doppelte Startnummer = Fehler, Zeit auch nicht', [$imp[2]['ok'], $imp[2]['zeit_aendern']], [false, false]);
$imp = import_pruefen([2 => ['id' => 7, 'zeit' => null, 'startnr' => '9']], $nrMap);
pruefe('Startnummer einer anderen Person = Fehler', [$imp[0]['ok'], $imp[0]['meldung']], [false, 'Startnummer 9 hat schon Tobi Beispiel (ID 9)']);
$imp = import_pruefen([2 => ['id' => 7, 'zeit' => null, 'startnr' => '9'], 3 => ['id' => 9, 'zeit' => null, 'startnr' => '10']], $nrMap);
pruefe('Startnummern tauschen erlaubt', [$imp[0]['ok'], $imp[1]['ok']], [true, true]);

echo "\nDatenschutz\n";
pruefe('ohne datenschutz_url eigene Seite', datenschutz_link(), 'datenschutz.php');

echo "\nRollen\n";
pruefe('Rennleiter darf Rennen verwalten', darf_rennen_verwalten(['rolle' => 'rennleiter']), true);
pruefe('Administrator darf Rennen verwalten', darf_rennen_verwalten(['rolle' => 'admin']), true);
pruefe('Auswerter darf Rennen nicht verwalten', darf_rennen_verwalten(['rolle' => 'auswerter']), false);
pruefe('nicht angemeldet darf nichts', darf_rennen_verwalten(null), false);
pruefe('Rollenname', rolle_name('rennleiter'), 'Rennleiter');
pruefe('unbekannte Rolle → Auswerter', [rolle_aus_eingabe('chef'), rolle_aus_eingabe(null), rolle_aus_eingabe('rennleiter')], ['auswerter', 'auswerter', 'rennleiter']);

echo "\n" . ($fehler === 0 ? "bestanden ($anzahl Prüfungen)" : "fehlgeschlagen ($fehler von $anzahl)") . "\n";
exit($fehler === 0 ? 0 : 1);

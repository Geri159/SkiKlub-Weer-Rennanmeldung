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
function tn(string $vorname, string $nachname, int $jahr, string $kat, ?float $zeit, ?string $status = null, ?string $team = null, ?string $familie = null): array
{
    return [
        'vorname' => $vorname, 'nachname' => $nachname, 'geburtsjahr' => $jahr, 'kategorie' => $kat,
        'zeit' => $zeit, 'status' => $status, 'mannschaft' => $team,
        'familienwertung' => $familie !== null ? 1 : 0, 'familie' => $familie,
        'klasse' => klasse_aus_tabelle(TESTKLASSEN, $jahr),
        'klasse_sort' => array_search(klasse_aus_tabelle(TESTKLASSEN, $jahr), array_column(TESTKLASSEN, 'name'), true),
    ];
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

echo "\n" . ($fehler === 0 ? "bestanden ($anzahl Prüfungen)" : "fehlgeschlagen ($fehler von $anzahl)") . "\n";
exit($fehler === 0 ? 0 : 1);

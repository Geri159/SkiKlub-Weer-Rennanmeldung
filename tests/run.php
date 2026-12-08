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

/** Teilnehmer für Tests bauen. */
function tn(string $vorname, string $nachname, int $jahr, string $kat, ?float $zeit, ?string $status = null, ?string $team = null, ?string $familie = null): array
{
    return [
        'vorname' => $vorname, 'nachname' => $nachname, 'geburtsjahr' => $jahr, 'kategorie' => $kat,
        'zeit' => $zeit, 'status' => $status, 'mannschaft' => $team,
        'familienwertung' => $familie !== null ? 1 : 0, 'familie' => $familie,
        'klasse' => klasse($jahr, '2027-01-23'),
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

echo "Altersklassen (Rennen 2027)\n";
pruefe('2017 = Kinder (10)', klasse(2017, '2027-01-23'), 'Kinder');
pruefe('2016 = Schüler (11)', klasse(2016, '2027-01-23'), 'Schüler');
pruefe('2012 = Schüler (15)', klasse(2012, '2027-01-23'), 'Schüler');
pruefe('2011 = Jugend (16)', klasse(2011, '2027-01-23'), 'Jugend');
pruefe('1985 = Allgemein', klasse(1985, '2027-01-23'), 'Allgemein');
pruefe('1977 = Senioren (50)', klasse(1977, '2027-01-23'), 'Senioren');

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

echo "\n" . ($fehler === 0 ? "bestanden ($anzahl Prüfungen)" : "fehlgeschlagen ($fehler von $anzahl)") . "\n";
exit($fehler === 0 ? 0 : 1);

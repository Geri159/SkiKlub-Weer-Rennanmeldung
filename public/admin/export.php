<?php
/**
 * Excel-Export eines Rennens (.xlsx): Info, Teilnehmer (mit ID, Zeit- und Startnr.-Spalte für den Import),
 * Einzelwertung (Ski), Snowboard, Mannschafts- und Familienwertung. Für Administratoren und Auswerter.
 */
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login();

excel_verfuegbar();

$rennen = rennen_laden((int) ($_GET['rennen'] ?? 0));
if ($rennen === null) {
    flash_set('fehler', 'Rennen nicht gefunden.');
    redirect('index.php');
}

$teilnehmer = teilnehmer_liste($rennen);

$ss = new Spreadsheet();
$ss->getProperties()->setCreator((string) cfg('app.vereinsname'))->setTitle($rennen['name']);

/* ---------- Blatt Info ---------- */
$info = $ss->getActiveSheet();
$info->setTitle('Info');
$infoZeilen = [
    ['Rennen', $rennen['name']],
    ['Datum', renntermin_text($rennen)],
    ['Ort', $rennen['ort']],
    ['Rennart', RENNART_TEXT[$rennen['typ']] ?? $rennen['typ']],
    ['Rennen-ID', (int) $rennen['id']],
    ['Exportiert', date('d.m.Y H:i') . ' von ' . $user['benutzername']],
    ['', ''],
    ['Zeiten eintragen', 'Im Blatt "Teilnehmer" in der Spalte "Zeit", z. B. 0:58,42 – oder DNF, DNS, DSQ.'],
    ['', 'Die Spalte "ID" nicht verändern: Darüber werden die Zeiten zugeordnet.'],
    ['', 'Startnummern aus der Zeitnehmung in die Spalte "Startnr." eintragen.'],
    ['', 'Leere Zelle = bleibt unverändert. Datei danach in der Verwaltung unter "Zeiten/Startnr. importieren" hochladen.'],
];
foreach ($infoZeilen as $i => $z) {
    excel_zeile($info, $i + 1, $z);
}
$info->getStyle('A1:A11')->getFont()->setBold(true);
$info->getColumnDimension('A')->setWidth(18);
$info->getColumnDimension('B')->setWidth(90);

/* ---------- Blatt Teilnehmer (für den Import) ---------- */
$sh = $ss->createSheet();
$sh->setTitle('Teilnehmer');
$titel = ['ID', 'Nachname', 'Vorname', 'Jahrgang', 'Kategorie', 'Ski/Snowboard', 'Klasse', 'Mannschaft', 'Familie', 'E-Mail', 'Zeit', 'Nenngeld', 'Wohnort', 'Handy', 'Startnr.', 'Verein / Körperschaft'];
excel_kopf($sh, $titel);
$row = 2;
foreach ($teilnehmer as $t) {
    excel_zeile($sh, $row++, [
        (int) $t['id'], $t['nachname'], $t['vorname'], (int) $t['geburtsjahr'], $t['kategorie'], SPORTGERAET_TEXT[$t['sportgeraet']] ?? '', $t['klasse'],
        $t['mannschaft'] ?? '', (int) $t['familienwertung'] === 1 ? (string) $t['familie'] : '', $t['email'],
        zeit_text($t['zeit'], $t['status']),
        (nenngeld_bezahlt($t) ? 'bezahlt' : 'offen') . (!empty($t['mannschaft_id']) ? ' (Mannschaft)' : ''),
        $t['wohnort'] ?? '', $t['handy'] ?? '',
        $t['startnummer'] !== null ? (int) $t['startnummer'] : '', $t['mannschaft_verein'] ?? '',
    ]);
}
$letzte = max(2, $row - 1);
// Zeit-Spalte (K) als Text, damit Excel "0:58,42" nicht in eine Uhrzeit umwandelt.
// Der Import sucht die Spalten "ID" und "Zeit" über die Überschrift, nicht über den Buchstaben.
$sh->getStyle('K2:K' . ($letzte + 200))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
$sh->getStyle('K1:K' . $letzte)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFFF6DB');
$sh->getStyle('K1')->getFill()->getStartColor()->setARGB('FFE6C96A');
$sh->getColumnDimension('K')->setAutoSize(false);
$sh->getColumnDimension('K')->setWidth(12);
// Startnummer (O) aus der Zeitnehmung: ebenfalls hervorgehoben, der Import findet sie über die Überschrift "Startnr.".
$sh->getStyle('O1:O' . $letzte)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFFF6DB');
$sh->getStyle('O1')->getFill()->getStartColor()->setARGB('FFE6C96A');
$sh->setAutoFilter('A1:P' . $letzte);

/* ---------- Blätter Einzelwertung (Ski) und Snowboard ---------- */
$einzelBlatt = function (string $titel, array $liste) use ($ss): void {
    $ew = einzelwertung($liste);
    $sh = $ss->createSheet();
    $sh->setTitle($titel);
    excel_kopf($sh, ['Klasse', 'Rang', 'Nachname', 'Vorname', 'Jahrgang', 'Mannschaft', 'Zeit']);
    $row = 2;
    foreach ($ew['gruppen'] as $gruppe => $rows) {
        foreach ($rows as $t) {
            excel_zeile($sh, $row++, [$gruppe, (int) $t['rang'], $t['nachname'], $t['vorname'], (int) $t['geburtsjahr'], $t['mannschaft'] ?? '', zeit_format($t['zeit'])]);
        }
    }
    foreach ($ew['ohne_zeit'] as $t) {
        if (($t['status'] ?? null) !== null) {
            excel_zeile($sh, $row++, [$t['klasse'] . ' ' . ($t['kategorie'] === 'w' ? 'weiblich' : 'männlich'), '', $t['nachname'], $t['vorname'], (int) $t['geburtsjahr'], $t['mannschaft'] ?? '', $t['status']]);
        }
    }
};
$snowboarder = array_filter($teilnehmer, 'ist_snowboard');
if (mit_einzelwertung($rennen)) {
    $einzelBlatt('Einzelwertung', array_filter($teilnehmer, fn($t) => !ist_snowboard($t)));
}
if (mit_einzelwertung($rennen) && (mit_snowboard($rennen) || $snowboarder)) {
    $einzelBlatt('Snowboard', $snowboarder);
}

/* ---------- Blätter Mannschafts- und Familienwertung ---------- */
$gruppenBlatt = function (string $titel, string $spalte, array $wertungen, int $n, bool $mitVerein = false) use ($ss): void {
    $sh = $ss->createSheet();
    $sh->setTitle($titel);
    $mitKlasse = array_keys($wertungen) !== [''];
    excel_kopf($sh, array_merge($mitKlasse ? ['Klasse'] : [], ['Rang', $spalte], $mitVerein ? ['Verein / Körperschaft'] : [],
        ['Summe', 'Gewertete Zeiten (' . $n . ' beste)', 'Alle Mitglieder']));
    $row = 2;
    foreach ($wertungen as $klasse => $liste) {
        foreach ($liste as $g) {
            excel_zeile($sh, $row++, [
                ...($mitKlasse ? [(string) $klasse] : []),
                $g['rang'] ? (int) $g['rang'] : '',
                $g['name'],
                ...($mitVerein ? [(string) ($g['alle'][0]['mannschaft_verein'] ?? '')] : []),
                $g['ok'] ? zeit_format($g['summe']) : 'nicht gewertet',
                implode(', ', array_map(fn($t) => $t['vorname'] . ' ' . $t['nachname'] . ' ' . zeit_format($t['zeit']), $g['gewertet'])),
                implode(', ', array_map(fn($t) => $t['vorname'] . ' ' . $t['nachname'], $g['alle'])),
            ]);
        }
    }
};
if ($rennen['typ'] !== 'einzel') {
    $gruppenBlatt('Mannschaftswertung', 'Mannschaft', mannschaftswertungen($rennen, $teilnehmer), (int) $rennen['mannschaft_wertung'], mit_verein($rennen));
}
if (mit_familienwertung($rennen)) {
    $gruppenBlatt('Familienwertung', 'Familie', ['' => familienwertung($rennen, $teilnehmer)], (int) $rennen['familie_wertung']);
}

$ss->setActiveSheetIndex(1);   // beim Öffnen gleich "Teilnehmer" zeigen

/* ---------- Ausgabe ---------- */
excel_senden($ss, preg_replace('/[^A-Za-z0-9äöüÄÖÜß_-]+/u', '_', $rennen['name']) . '_' . date('Y-m-d') . '.xlsx');

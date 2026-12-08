<?php
/**
 * Excel-Export eines Rennens (.xlsx): Info, Teilnehmer (mit ID und Zeit-Spalte für den Import),
 * Einzel-, Mannschafts- und Familienwertung. Für Administratoren und Auswerter.
 */
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login();

if (!class_exists(Spreadsheet::class)) {
    http_response_code(500);
    exit('PhpSpreadsheet fehlt. Bitte im Projektordner "composer install --no-dev" ausführen.');
}

$rennen = rennen_laden((int) ($_GET['rennen'] ?? 0));
if ($rennen === null) {
    flash_set('fehler', 'Rennen nicht gefunden.');
    redirect('index.php');
}

$teilnehmer = teilnehmer_liste($rennen);

/**
 * Schreibt eine Zeile. Text wird immer als Text gespeichert (kein Formel-Einschleusen über Namen wie "=…"),
 * Zahlen als Zahl.
 */
function zeile(Worksheet $sh, int $row, array $werte): void
{
    $col = 1;
    foreach ($werte as $v) {
        $adresse = [$col, $row];
        if (is_int($v) || is_float($v)) {
            $sh->setCellValue($adresse, $v);
        } elseif ($v !== null && $v !== '') {
            $sh->setCellValueExplicit($adresse, (string) $v, DataType::TYPE_STRING);
        }
        $col++;
    }
}

/** Kopfzeile fett und hinterlegt, Spaltenbreite automatisch, Kopf fixiert. */
function kopf(Worksheet $sh, array $titel, int $row = 1): void
{
    zeile($sh, $row, $titel);
    $bereich = 'A' . $row . ':' . Coordinate::stringFromColumnIndex(count($titel)) . $row;
    $sh->getStyle($bereich)->getFont()->setBold(true);
    $sh->getStyle($bereich)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFDDE6F3');
    for ($i = 1; $i <= count($titel); $i++) {
        $sh->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
    }
    $sh->freezePane('A' . ($row + 1));
}

$ss = new Spreadsheet();
$ss->getProperties()->setCreator((string) cfg('app.vereinsname'))->setTitle($rennen['name']);

/* ---------- Blatt Info ---------- */
$info = $ss->getActiveSheet();
$info->setTitle('Info');
$infoZeilen = [
    ['Rennen', $rennen['name']],
    ['Datum', datum_format($rennen['datum'])],
    ['Ort', $rennen['ort']],
    ['Rennart', RENNART_TEXT[$rennen['typ']] ?? $rennen['typ']],
    ['Rennen-ID', (int) $rennen['id']],
    ['Exportiert', date('d.m.Y H:i') . ' von ' . $user['benutzername']],
    ['', ''],
    ['Zeiten eintragen', 'Im Blatt "Teilnehmer" in der Spalte "Zeit", z. B. 0:58,42 – oder DNF, DNS, DSQ.'],
    ['', 'Die Spalte "ID" nicht verändern: Darüber werden die Zeiten zugeordnet.'],
    ['', 'Leere Zeit = bleibt unverändert. Datei danach in der Verwaltung unter "Zeiten importieren" hochladen.'],
];
foreach ($infoZeilen as $i => $z) {
    zeile($info, $i + 1, $z);
}
$info->getStyle('A1:A10')->getFont()->setBold(true);
$info->getColumnDimension('A')->setWidth(18);
$info->getColumnDimension('B')->setWidth(90);

/* ---------- Blatt Teilnehmer (für den Import) ---------- */
$sh = $ss->createSheet();
$sh->setTitle('Teilnehmer');
$titel = ['ID', 'Nachname', 'Vorname', 'Jahrgang', 'Kategorie', 'Klasse', 'Mannschaft', 'Familie', 'E-Mail', 'Zeit'];
kopf($sh, $titel);
$row = 2;
foreach ($teilnehmer as $t) {
    zeile($sh, $row++, [
        (int) $t['id'], $t['nachname'], $t['vorname'], (int) $t['geburtsjahr'], $t['kategorie'], $t['klasse'],
        $t['mannschaft'] ?? '', (int) $t['familienwertung'] === 1 ? (string) $t['familie'] : '', $t['email'],
        zeit_text($t['zeit'], $t['status']),
    ]);
}
$letzte = max(2, $row - 1);
// Zeit-Spalte als Text, damit Excel "0:58,42" nicht in eine Uhrzeit umwandelt
$sh->getStyle('J2:J' . ($letzte + 200))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
$sh->getStyle('J1:J' . $letzte)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFFFF6DB');
$sh->getStyle('J1')->getFill()->getStartColor()->setARGB('FFE6C96A');
$sh->getColumnDimension('J')->setAutoSize(false);
$sh->getColumnDimension('J')->setWidth(12);
$sh->setAutoFilter('A1:J' . $letzte);

/* ---------- Blatt Einzelwertung ---------- */
$ew = einzelwertung($teilnehmer);
$sh = $ss->createSheet();
$sh->setTitle('Einzelwertung');
kopf($sh, ['Klasse', 'Rang', 'Nachname', 'Vorname', 'Jahrgang', 'Mannschaft', 'Zeit']);
$row = 2;
foreach ($ew['gruppen'] as $gruppe => $rows) {
    foreach ($rows as $t) {
        zeile($sh, $row++, [$gruppe, (int) $t['rang'], $t['nachname'], $t['vorname'], (int) $t['geburtsjahr'], $t['mannschaft'] ?? '', zeit_format($t['zeit'])]);
    }
}
foreach ($ew['ohne_zeit'] as $t) {
    if (($t['status'] ?? null) !== null) {
        zeile($sh, $row++, [$t['klasse'] . ' ' . ($t['kategorie'] === 'w' ? 'weiblich' : 'männlich'), '', $t['nachname'], $t['vorname'], (int) $t['geburtsjahr'], $t['mannschaft'] ?? '', $t['status']]);
    }
}

/* ---------- Blätter Mannschafts- und Familienwertung ---------- */
$gruppenBlatt = function (string $titel, string $spalte, array $liste, int $n) use ($ss): void {
    $sh = $ss->createSheet();
    $sh->setTitle($titel);
    kopf($sh, ['Rang', $spalte, 'Summe', 'Gewertete Zeiten (' . $n . ' beste)', 'Alle Mitglieder']);
    $row = 2;
    foreach ($liste as $g) {
        zeile($sh, $row++, [
            $g['rang'] ? (int) $g['rang'] : '',
            $g['name'],
            $g['ok'] ? zeit_format($g['summe']) : 'nicht gewertet',
            implode(', ', array_map(fn($t) => $t['vorname'] . ' ' . $t['nachname'] . ' ' . zeit_format($t['zeit']), $g['gewertet'])),
            implode(', ', array_map(fn($t) => $t['vorname'] . ' ' . $t['nachname'], $g['alle'])),
        ]);
    }
};
if ($rennen['typ'] !== 'einzel') {
    $gruppenBlatt('Mannschaftswertung', 'Mannschaft', mannschaftswertung($rennen, $teilnehmer), (int) $rennen['mannschaft_wertung']);
}
$gruppenBlatt('Familienwertung', 'Familie', familienwertung($rennen, $teilnehmer), (int) $rennen['familie_wertung']);

$ss->setActiveSheetIndex(1);   // beim Öffnen gleich "Teilnehmer" zeigen

/* ---------- Ausgabe ---------- */
$datei = preg_replace('/[^A-Za-z0-9äöüÄÖÜß_-]+/u', '_', $rennen['name']) . '_' . date('Y-m-d') . '.xlsx';
$ascii = preg_replace('/[^A-Za-z0-9_.-]/', '_', $datei);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($datei));
header('Cache-Control: no-store');
(new Xlsx($ss))->save('php://output');
exit;

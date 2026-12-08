<?php
/**
 * Hilfsfunktionen für Excel-Dateien (PhpSpreadsheet): Zeilen schreiben, Kopfzeile, Download.
 * Text wird immer als Text gespeichert – so kann niemand über einen Namen wie "=HYPERLINK(…)"
 * eine Formel in die Datei einschleusen.
 */
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Bricht mit einer Meldung ab, wenn PhpSpreadsheet fehlt. */
function excel_verfuegbar(): void
{
    if (!class_exists(Spreadsheet::class)) {
        http_response_code(500);
        exit('PhpSpreadsheet fehlt. Bitte im Projektordner "composer install --no-dev" ausführen.');
    }
}

/** Schreibt eine Zeile: Zahlen als Zahl, alles andere als Text. */
function excel_zeile(Worksheet $sh, int $row, array $werte): void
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
function excel_kopf(Worksheet $sh, array $titel, int $row = 1): void
{
    excel_zeile($sh, $row, $titel);
    $bereich = 'A' . $row . ':' . Coordinate::stringFromColumnIndex(count($titel)) . $row;
    $sh->getStyle($bereich)->getFont()->setBold(true);
    $sh->getStyle($bereich)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFDDE6F3');
    for ($i = 1; $i <= count($titel); $i++) {
        $sh->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
    }
    $sh->freezePane('A' . ($row + 1));
}

/** Neues Blatt mit Kopfzeile und Daten. */
function excel_blatt(Spreadsheet $ss, string $titel, array $kopf, array $zeilen, bool $erstes = false): Worksheet
{
    $sh = $erstes ? $ss->getActiveSheet() : $ss->createSheet();
    $sh->setTitle(mb_substr($titel, 0, 31));
    excel_kopf($sh, $kopf);
    $row = 2;
    foreach ($zeilen as $z) {
        excel_zeile($sh, $row++, $z);
    }
    if ($row > 2) {
        $sh->setAutoFilter('A1:' . Coordinate::stringFromColumnIndex(count($kopf)) . ($row - 1));
    }
    return $sh;
}

/** Schickt die Datei als Download und beendet das Skript. */
function excel_senden(Spreadsheet $ss, string $dateiname): never
{
    $ascii = preg_replace('/[^A-Za-z0-9_.-]/', '_', $dateiname);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($dateiname));
    header('Cache-Control: no-store');
    (new Xlsx($ss))->save('php://output');
    exit;
}

<?php
/**
 * Zeit-Import: Zeilen aus der Excel-Datei prüfen (ohne PhpSpreadsheet, damit testbar).
 */
declare(strict_types=1);

/** Teilnehmer des Rennens nach ID. */
function teilnehmer_nach_id(int $rennenId): array
{
    $stmt = db()->prepare('SELECT id, vorname, nachname, zeit, status FROM teilnehmer WHERE rennen_id = ?');
    $stmt->execute([$rennenId]);
    $map = [];
    foreach ($stmt->fetchAll() as $t) {
        $t['zeit'] = $t['zeit'] !== null ? (float) $t['zeit'] : null;
        $map[(int) $t['id']] = $t;
    }
    return $map;
}

/**
 * Prüft die Zeilen der Excel-Datei.
 * @param array<int, array{id: mixed, zeit: mixed}> $zeilen
 * @return array<int, array<string, mixed>>
 */
function import_pruefen(array $zeilen, array $teilnehmer): array
{
    $ergebnis = [];
    $gesehen = [];
    foreach ($zeilen as $nr => $z) {
        $idRoh = is_string($z['id']) ? trim($z['id']) : $z['id'];
        $roh = $z['zeit'];
        if (($idRoh === null || $idRoh === '') && ($roh === null || $roh === '')) {
            continue;   // leere Zeile
        }
        $e = ['zeile' => $nr, 'id' => $idRoh, 'name' => '', 'bisher' => '', 'roh' => is_float($roh) ? (string) $roh : (string) ($roh ?? ''), 'neu' => null, 'ok' => false, 'aendern' => false, 'meldung' => ''];
        $id = is_numeric($idRoh) ? (int) $idRoh : 0;
        if ($id <= 0 || !isset($teilnehmer[$id])) {
            $e['meldung'] = 'ID ' . ($idRoh === '' || $idRoh === null ? '(leer)' : $idRoh) . ' gibt es bei diesem Rennen nicht';
            $ergebnis[] = $e;
            continue;
        }
        $t = $teilnehmer[$id];
        $e['id'] = $id;
        $e['name'] = $t['vorname'] . ' ' . $t['nachname'];
        $e['bisher'] = zeit_text($t['zeit'], $t['status']);
        if (isset($gesehen[$id])) {
            $e['meldung'] = "ID $id steht doppelt in der Datei (schon in Zeile {$gesehen[$id]})";
            $ergebnis[] = $e;
            continue;
        }
        $gesehen[$id] = $nr;

        $p = zeit_parse($roh);
        if ($p === null) {
            $e['meldung'] = 'Zeitformat ungültig (erwartet z. B. 0:58,42 oder DNF)';
        } elseif ($p === []) {
            $e['ok'] = true;
            $e['meldung'] = 'keine Zeit – bleibt unverändert';
        } else {
            $e['ok'] = true;
            $e['neu'] = $p;
            $neuText = zeit_text($p['zeit'], $p['status']);
            $e['roh'] = $neuText;
            $e['aendern'] = $neuText !== $e['bisher'];
            $e['meldung'] = !$e['aendern'] ? 'OK – unverändert'
                : ($p['status'] ? 'OK – ' . ['DNF' => 'ausgeschieden', 'DNS' => 'nicht gestartet', 'DSQ' => 'disqualifiziert'][$p['status']] : 'OK');
        }
        $ergebnis[] = $e;
    }
    return $ergebnis;
}

<?php
/**
 * Import aus der Excel-Datei: Zeiten und Startnummern (Startnummern vergibt das Zeitnehmungsprogramm).
 * Prüfung der Zeilen ohne PhpSpreadsheet, damit testbar.
 */
declare(strict_types=1);

/** Teilnehmer des Rennens nach ID. */
function teilnehmer_nach_id(int $rennenId): array
{
    $stmt = db()->prepare('SELECT id, vorname, nachname, zeit, status, startnummer FROM teilnehmer WHERE rennen_id = ?');
    $stmt->execute([$rennenId]);
    $map = [];
    foreach ($stmt->fetchAll() as $t) {
        $t['zeit'] = $t['zeit'] !== null ? (float) $t['zeit'] : null;
        $t['startnummer'] = $t['startnummer'] !== null ? (int) $t['startnummer'] : null;
        $map[(int) $t['id']] = $t;
    }
    return $map;
}

/**
 * Liest eine Startnummer (1 bis 9999). Rückgabe: [] = leer (unverändert), ['nr' => int], null = ungültig.
 */
function startnummer_parse(mixed $wert): ?array
{
    if ($wert === null) {
        return [];
    }
    if (is_float($wert) && floor($wert) === $wert) {
        $wert = (int) $wert;
    }
    $t = trim(str_replace("\u{00A0}", ' ', (string) $wert));
    if ($t === '') {
        return [];
    }
    if (!preg_match('/^\d{1,4}$/', $t) || (int) $t < 1) {
        return null;
    }
    return ['nr' => (int) $t];
}

/**
 * Prüft die Zeilen der Excel-Datei.
 * Jede Zeile hat 'id' und 'zeit', optional 'startnr' (nur wenn die Datei eine Spalte "Startnr." hat).
 * Ergebnis je Zeile: ok (fehlerfrei), aendern (irgendetwas ändert sich), neu (neue Zeit oder null),
 * zeit_aendern, nr_aendern, nr_neu, nr_bisher.
 * @param array<int, array{id: mixed, zeit: mixed, startnr?: mixed}> $zeilen
 * @return array<int, array<string, mixed>>
 */
function import_pruefen(array $zeilen, array $teilnehmer): array
{
    $leer = fn($v) => $v === null || (is_string($v) && trim($v) === '');
    $ergebnis = [];
    $gesehen = [];
    $nrInDatei = [];   // Startnummer → ID (zum Erkennen doppelter Nummern)
    $idsMitNr = [];    // IDs, deren Startnummer die Datei festlegt
    foreach ($zeilen as $nr => $z) {
        $idRoh = is_string($z['id']) ? trim($z['id']) : $z['id'];
        $roh = $z['zeit'];
        $mitNr = array_key_exists('startnr', $z);
        $nrRoh = $mitNr ? $z['startnr'] : null;
        if ($leer($idRoh) && $leer($roh) && $leer($nrRoh)) {
            continue;   // leere Zeile
        }
        $e = ['zeile' => $nr, 'id' => $idRoh, 'name' => '', 'bisher' => '', 'roh' => is_float($roh) ? (string) $roh : (string) ($roh ?? ''),
              'neu' => null, 'ok' => false, 'aendern' => false, 'zeit_aendern' => false, 'meldung' => '',
              'nr_bisher' => '', 'nr_roh' => is_scalar($nrRoh) ? (string) $nrRoh : '', 'nr_neu' => null, 'nr_aendern' => false];
        $id = is_numeric($idRoh) ? (int) $idRoh : 0;
        if ($id <= 0 || !isset($teilnehmer[$id])) {
            $e['meldung'] = 'ID ' . ($leer($idRoh) ? '(leer)' : $idRoh) . ' gibt es bei diesem Rennen nicht';
            $ergebnis[] = $e;
            continue;
        }
        $t = $teilnehmer[$id];
        $e['id'] = $id;
        $e['name'] = $t['vorname'] . ' ' . $t['nachname'];
        $e['bisher'] = zeit_text($t['zeit'], $t['status']);
        $e['nr_bisher'] = isset($t['startnummer']) ? (string) $t['startnummer'] : '';
        if (isset($gesehen[$id])) {
            $e['meldung'] = "ID $id steht doppelt in der Datei (schon in Zeile {$gesehen[$id]})";
            $ergebnis[] = $e;
            continue;
        }
        $gesehen[$id] = $nr;

        $meldungen = [];
        $fehler = [];
        $p = zeit_parse($roh);
        if ($p === null) {
            $fehler[] = 'Zeitformat ungültig (erwartet z. B. 0:58,42 oder DNF)';
        } elseif ($p !== []) {
            $e['neu'] = $p;
            $neuText = zeit_text($p['zeit'], $p['status']);
            $e['roh'] = $neuText;
            $e['zeit_aendern'] = $neuText !== $e['bisher'];
            if ($e['zeit_aendern']) {
                $meldungen[] = $p['status'] ? ['DNF' => 'ausgeschieden', 'DNS' => 'nicht gestartet', 'DSQ' => 'disqualifiziert'][$p['status']] : 'Zeit';
            }
        }

        if ($mitNr) {
            $s = startnummer_parse($nrRoh);
            if ($s === null) {
                $fehler[] = 'Startnummer ungültig (ganze Zahl von 1 bis 9999)';
            } elseif ($s !== []) {
                $e['nr_roh'] = (string) $s['nr'];
                $idsMitNr[$id] = true;
                if (isset($nrInDatei[$s['nr']])) {
                    $fehler[] = "Startnummer {$s['nr']} steht doppelt in der Datei (auch bei ID {$nrInDatei[$s['nr']]})";
                } else {
                    $nrInDatei[$s['nr']] = $id;
                    $e['nr_neu'] = $s['nr'];
                    $e['nr_aendern'] = (string) $s['nr'] !== $e['nr_bisher'];
                    if ($e['nr_aendern']) {
                        $meldungen[] = 'Startnummer';
                    }
                }
            }
        }

        if ($fehler) {
            $e['meldung'] = implode('; ', $fehler);
            $e['zeit_aendern'] = $e['nr_aendern'] = false;
        } else {
            $e['ok'] = true;
            $e['aendern'] = $e['zeit_aendern'] || $e['nr_aendern'];
            if ($meldungen) {
                $e['meldung'] = 'OK – ' . implode(' und ', $meldungen);
            } elseif ($p === [] && ($e['nr_roh'] === '' || !$mitNr)) {
                $e['meldung'] = 'keine Zeit – bleibt unverändert';
            } else {
                $e['meldung'] = 'OK – unverändert';
            }
            if ($e['meldung'] === 'OK – Zeit') {
                $e['meldung'] = 'OK';   // wie bisher
            }
        }
        $ergebnis[] = $e;
    }

    // Startnummer schon bei einer anderen Person dieses Rennens, deren Nummer die Datei nicht ändert?
    foreach ($ergebnis as &$e) {
        if (!$e['ok'] || $e['nr_neu'] === null) {
            continue;
        }
        foreach ($teilnehmer as $andereId => $t) {
            if ($andereId !== $e['id'] && ($t['startnummer'] ?? null) === $e['nr_neu'] && !isset($idsMitNr[$andereId])) {
                $e['ok'] = false;
                $e['aendern'] = $e['zeit_aendern'] = $e['nr_aendern'] = false;
                $e['meldung'] = "Startnummer {$e['nr_neu']} hat schon {$t['vorname']} {$t['nachname']} (ID $andereId)";
                break;
            }
        }
    }
    unset($e);
    return $ergebnis;
}

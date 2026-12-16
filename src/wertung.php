<?php
/**
 * Wertungen: Einzel (nach Klasse und Kategorie; Snowboard nur nach Kategorie), Mannschaft, Familie.
 * Wird von der Verwaltung und den öffentlichen Ergebnislisten verwendet.
 */
declare(strict_types=1);

/** Alle Teilnehmer eines Rennens mit Mannschaftsname und Klasse. */
function teilnehmer_liste(array $rennen): array
{
    $stmt = db()->prepare(
        'SELECT t.*, m.name AS mannschaft, m.verein AS mannschaft_verein, m.bezahlt_am AS mannschaft_bezahlt_am
           FROM teilnehmer t
           LEFT JOIN mannschaft m ON m.id = t.mannschaft_id
          WHERE t.rennen_id = ?
          ORDER BY t.nachname, t.vorname, t.id'
    );
    $stmt->execute([(int) $rennen['id']]);
    $rows = $stmt->fetchAll();
    $klassen = klassen_des_rennens((int) $rennen['id']);
    $reihenfolge = array_flip(array_column($klassen, 'name'));
    foreach ($rows as &$r) {
        $r['klasse'] = klasse_der_person($r, $klassen);
        // Snowboard nach allen Ski-Klassen
        $r['klasse_sort'] = ist_snowboard($r) ? 1000 : ($reihenfolge[$r['klasse']] ?? 99);
        $r['zeit'] = $r['zeit'] !== null ? (float) $r['zeit'] : null;
    }
    return $rows;
}

/** Hat die Person eine gültige Zeit (kein DNF/DNS/DSQ)? */
function hat_zeit(array $t): bool
{
    return $t['zeit'] !== null && ($t['status'] ?? null) === null;
}

/** Ränge vergeben; gleiche Zeit = gleicher Rang. Erwartet nach Zeit sortierte Liste. */
function raenge(array $rows, string $feld): array
{
    $rang = 0;
    $vorher = null;
    foreach ($rows as $i => &$r) {
        if ($vorher === null || abs($r[$feld] - $vorher) > 0.001) {
            $rang = $i + 1;
        }
        $r['rang'] = $rang;
        $vorher = $r[$feld];
    }
    return $rows;
}

/**
 * Einzelwertung, gruppiert nach Klasse und Kategorie (jüngste Klasse zuerst, weiblich vor männlich).
 * Snowboarder bilden die Gruppen „Snowboard weiblich/männlich“ (am Ende).
 * @return array{gruppen: array<string, array>, ohne_zeit: array}
 */
function einzelwertung(array $teilnehmer): array
{
    $gruppen = [];
    $ohne = [];
    foreach ($teilnehmer as $t) {
        if (!hat_zeit($t)) {
            $ohne[] = $t;
            continue;
        }
        $label = $t['klasse'] . ' ' . ($t['kategorie'] === 'w' ? 'weiblich' : 'männlich');
        $gruppen[$label]['sort'] = [($t['klasse_sort'] ?? 99), $t['kategorie'] === 'w' ? 0 : 1];
        $gruppen[$label]['rows'][] = $t;
    }
    uasort($gruppen, fn($a, $b) => $a['sort'] <=> $b['sort']);
    $ergebnis = [];
    foreach ($gruppen as $label => $g) {
        usort($g['rows'], fn($a, $b) => $a['zeit'] <=> $b['zeit']);
        $ergebnis[$label] = raenge($g['rows'], 'zeit');
    }
    return ['gruppen' => $ergebnis, 'ohne_zeit' => $ohne];
}

/**
 * Gruppenwertung (Mannschaft oder Familie): Summe der $n besten Zeiten.
 * Gruppen mit weniger als $n Zeiten werden aufgelistet, aber nicht gewertet.
 * @param callable(array): string $schluessel liefert den Gruppennamen oder '' (nicht in der Wertung)
 */
function gruppenwertung(array $teilnehmer, callable $schluessel, int $n): array
{
    $gruppen = [];
    foreach ($teilnehmer as $t) {
        $k = $schluessel($t);
        if ($k === '') {
            continue;
        }
        $gruppen[$k]['name'] = $k;
        $gruppen[$k]['alle'][] = $t;
        if (hat_zeit($t)) {
            $gruppen[$k]['zeiten'][] = $t;
        }
    }
    foreach ($gruppen as &$g) {
        $z = $g['zeiten'] ?? [];
        usort($z, fn($a, $b) => $a['zeit'] <=> $b['zeit']);
        $g['gewertet'] = array_slice($z, 0, $n);
        $g['ok'] = count($g['gewertet']) >= $n;
        $g['summe'] = $g['ok'] ? array_sum(array_column($g['gewertet'], 'zeit')) : null;
    }
    unset($g);
    $gewertet = array_values(array_filter($gruppen, fn($g) => $g['ok']));
    $nicht = array_values(array_filter($gruppen, fn($g) => !$g['ok']));
    usort($gewertet, fn($a, $b) => $a['summe'] <=> $b['summe']);
    usort($nicht, fn($a, $b) => strcmp($a['name'], $b['name']));
    $gewertet = raenge($gewertet, 'summe');
    foreach ($nicht as &$g) {
        $g['rang'] = null;
    }
    return array_merge($gewertet, $nicht);
}

function mannschaftswertung(array $rennen, array $teilnehmer): array
{
    return gruppenwertung($teilnehmer, fn($t) => (string) ($t['mannschaft'] ?? ''), (int) $rennen['mannschaft_wertung']);
}

/**
 * Klasse jeder Mannschaft = höchste (älteste) Klasse ihrer Mitglieder. Snowboarder und Personen ohne Klasse zählen nicht.
 * @return array<string, array{name: string, sort: int}> Mannschaftsname → Klasse
 */
function mannschaftsklassen(array $teilnehmer): array
{
    $ergebnis = [];
    foreach ($teilnehmer as $t) {
        $m = (string) ($t['mannschaft'] ?? '');
        if ($m === '') {
            continue;
        }
        $ergebnis[$m] ??= ['name' => 'ohne Klasse', 'sort' => 999];
        if (ist_snowboard($t) || $t['klasse'] === '–') {
            continue;
        }
        $sort = (int) ($t['klasse_sort'] ?? 99);
        if ($ergebnis[$m]['sort'] === 999 || $sort > $ergebnis[$m]['sort']) {
            $ergebnis[$m] = ['name' => (string) $t['klasse'], 'sort' => $sort];
        }
    }
    return $ergebnis;
}

/**
 * Mannschaftswertung, bei mannschaft_nach_klasse() getrennt je Klasse (jüngste zuerst).
 * @return array<string, array> Klasse → Wertung; ohne Aufteilung ein Eintrag mit Schlüssel ''
 */
function mannschaftswertungen(array $rennen, array $teilnehmer): array
{
    if (!mannschaft_nach_klasse($rennen)) {
        return ['' => mannschaftswertung($rennen, $teilnehmer)];
    }
    $klassen = mannschaftsklassen($teilnehmer);
    $gruppen = [];
    foreach ($teilnehmer as $t) {
        $m = (string) ($t['mannschaft'] ?? '');
        if ($m === '') {
            continue;
        }
        $k = $klassen[$m];
        $gruppen[$k['name']]['sort'] = $k['sort'];
        $gruppen[$k['name']]['tn'][] = $t;
    }
    uasort($gruppen, fn($a, $b) => $a['sort'] <=> $b['sort']);
    return array_map(fn($g) => mannschaftswertung($rennen, $g['tn']), $gruppen);
}

/** Snowboarder zählen nur mit, wenn das beim Rennen eingestellt ist (snowboard_familie). */
function familienwertung(array $rennen, array $teilnehmer): array
{
    $mitSnowboard = snowboard_in_familie($rennen);
    return gruppenwertung(
        $teilnehmer,
        fn($t) => (int) $t['familienwertung'] === 1 && ($mitSnowboard || !ist_snowboard($t))
            ? (string) ($t['familie'] ?: 'Familie ' . $t['nachname']) : '',
        (int) $rennen['familie_wertung']
    );
}

/** Kurzer Text für Zeit oder Status. */
function zeit_oder_status(array $t): string
{
    return ($t['status'] ?? null) !== null ? (string) $t['status'] : zeit_format($t['zeit']);
}

/** Ist das Nenngeld für diese Person bezahlt? Einzel: eigene Zahlung, Mannschaft: Zahlung der Mannschaft. */
function nenngeld_bezahlt(array $t): bool
{
    return !empty($t['mannschaft_id']) ? !empty($t['mannschaft_bezahlt_am']) : !empty($t['bezahlt_am']);
}

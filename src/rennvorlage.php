<?php
/**
 * Einstellungen eines Rennens (gemeinsam für Rennen und Rennvorlagen), Rennvorlagen und
 * die Schalter aus Migration 008 (Mannschaft min./max., Verein, Wertung je Klasse, Einzelwertung).
 */
declare(strict_types=1);

/** Einstellungen, die Rennen und Vorlage gemeinsam haben (ohne Bezeichnung, Datum und Anmeldetermine). */
const RENN_EINSTELLUNGEN = [
    'startzeit', 'ort', 'typ', 'mannschaft_min', 'mannschaft_groesse', 'mannschaft_wertung',
    'familie_wertung', 'familienwertung_aktiv', 'familie_hinweis',
    'snowboard_aktiv', 'snowboard_mannschaft', 'snowboard_familie',
    'verein_abfragen', 'mannschaft_klasse', 'einzelwertung_aktiv',
];

/** Startwerte für ein neues Rennen bzw. eine neue Vorlage. */
const RENN_STANDARD = [
    'name' => '', 'startzeit' => '', 'ort' => '', 'typ' => 'kombi',
    'mannschaft_min' => 4, 'mannschaft_groesse' => 4, 'mannschaft_wertung' => 3,
    'familie_wertung' => 2, 'familienwertung_aktiv' => 1, 'familie_hinweis' => '',
    'snowboard_aktiv' => 0, 'snowboard_mannschaft' => 1, 'snowboard_familie' => 1,
    'verein_abfragen' => 0, 'mannschaft_klasse' => 0, 'einzelwertung_aktiv' => 1,
];

/* ---------- Schalter je Rennen ---------- */

/** Fahrer pro Mannschaft mindestens (ältere Rennen ohne Eintrag: feste Größe). */
function mannschaft_min(array $rennen): int
{
    $max = (int) $rennen['mannschaft_groesse'];
    $min = (int) ($rennen['mannschaft_min'] ?? $max);
    return max(1, min($min, $max));
}

/** Größe der Mannschaft als Text, z. B. "4 Fahrer" oder "3–4 Fahrer". */
function mannschaft_groesse_text(array $rennen): string
{
    $min = mannschaft_min($rennen);
    $max = (int) $rennen['mannschaft_groesse'];
    return ($min === $max ? (string) $max : "{$min}–{$max}") . ' Fahrer';
}

/** Wird bei Mannschaften Verein/Körperschaft abgefragt? */
function mit_verein(array $rennen): bool
{
    return ($rennen['typ'] ?? '') !== 'einzel' && (int) ($rennen['verein_abfragen'] ?? 0) === 1;
}

/** Wird jede Mannschaft in der höchsten Klasse ihrer Mitglieder gewertet (eine Wertung je Klasse)? */
function mannschaft_nach_klasse(array $rennen): bool
{
    return ($rennen['typ'] ?? '') !== 'einzel' && (int) ($rennen['mannschaft_klasse'] ?? 0) === 1;
}

/** Gibt es eine Einzelwertung? Bei reinen Einzelrennen immer. */
function mit_einzelwertung(array $rennen): bool
{
    return ($rennen['typ'] ?? '') === 'einzel' || (int) ($rennen['einzelwertung_aktiv'] ?? 1) === 1;
}

/* ---------- Formular für Rennen und Vorlage ---------- */

/** Liest Bezeichnung und Einstellungen aus dem Formular. */
function einstellungen_lesen(array $q): array
{
    $w = ['name' => feld($q, 'name', 150)];
    $w['startzeit'] = feld($q, 'startzeit', 5);
    $w['ort'] = feld($q, 'ort', 150);
    $w['typ'] = feld($q, 'typ', 6);
    foreach (['mannschaft_min', 'mannschaft_groesse', 'mannschaft_wertung', 'familie_wertung'] as $k) {
        $w[$k] = (int) ($q[$k] ?? RENN_STANDARD[$k]);
    }
    $w['familie_hinweis'] = feld($q, 'familie_hinweis', 255);
    foreach (['familienwertung_aktiv', 'snowboard_aktiv', 'snowboard_mannschaft', 'snowboard_familie',
              'verein_abfragen', 'mannschaft_klasse', 'einzelwertung_aktiv'] as $k) {
        $w[$k] = !empty($q[$k]) ? 1 : 0;
    }
    return $w;
}

/** Prüft Bezeichnung und Einstellungen. @return list<string> Fehler */
function einstellungen_pruefen(array $w): array
{
    $fehler = [];
    if ($w['name'] === '') {
        $fehler[] = 'Bezeichnung fehlt.';
    }
    if ($w['startzeit'] !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $w['startzeit'])) {
        $fehler[] = 'Die Startzeit bitte als Uhrzeit angeben (z. B. 10:00).';
    }
    if (!isset(RENNART_TEXT[$w['typ']])) {
        $fehler[] = 'Bitte eine Rennart wählen.';
    }
    if ($w['mannschaft_groesse'] < 2 || $w['mannschaft_groesse'] > 10) {
        $fehler[] = 'Fahrer pro Mannschaft höchstens: 2 bis 10.';
    }
    if ($w['mannschaft_min'] < 2 || $w['mannschaft_min'] > $w['mannschaft_groesse']) {
        $fehler[] = 'Fahrer pro Mannschaft mindestens: 2 bis höchstens.';
    }
    if ($w['mannschaft_wertung'] < 1 || $w['mannschaft_wertung'] > $w['mannschaft_min']) {
        $fehler[] = 'Gewertete Zeiten: mindestens 1 und höchstens so viele wie Fahrer mindestens.';
    }
    if ($w['familie_wertung'] < 1 || $w['familie_wertung'] > 10) {
        $fehler[] = 'Familienwertung: 1 bis 10 gewertete Zeiten.';
    }
    return $fehler;
}

/** Werte in der Reihenfolge von RENN_EINSTELLUNGEN für INSERT/UPDATE. */
function einstellungen_db_werte(array $w): array
{
    $werte = [];
    foreach (RENN_EINSTELLUNGEN as $k) {
        $werte[] = $k === 'startzeit' ? ($w['startzeit'] !== '' ? $w['startzeit'] . ':00' : null) : $w[$k];
    }
    return $werte;
}

/** "a = ?, b = ?" für UPDATE. */
function einstellungen_sql_set(): string
{
    return implode(', ', array_map(fn($k) => "$k = ?", RENN_EINSTELLUNGEN));
}

/**
 * Felder „Renndetails“ (Rennen und Vorlage). $nachName: weitere Felder direkt nach der Bezeichnung
 * (fertiges HTML, z. B. Renndatum bzw. Saison der Vorlage).
 */
function einstellungen_felder(array $w, string $nameLabel, string $nachName = ''): void
{
    $an = fn(string $k) => (int) ($w[$k] ?? 0) === 1 ? ' checked' : '';
    ?>
      <div class="felder zwei">
        <label class="feld ganz"><?= e($nameLabel) ?> *<input class="eingabe" name="name" value="<?= e($w['name']) ?>" maxlength="150" required></label>
        <?= $nachName ?>
        <label class="feld">Startzeit<input class="eingabe" type="time" name="startzeit" value="<?= e(uhrzeit_format($w['startzeit'] ?? null) ?: ($w['startzeit'] ?? '')) ?>" placeholder="10:00"><span class="klein">wird auf der Anmeldeseite angezeigt</span></label>
        <label class="feld ganz">Ort / Piste<input class="eingabe" name="ort" value="<?= e($w['ort']) ?>" maxlength="150"></label>
        <label class="feld ganz">Rennart *
          <select class="eingabe" name="typ">
            <?php foreach (RENNART_TEXT as $k => $t): ?>
              <option value="<?= $k ?>"<?= $w['typ'] === $k ? ' selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="feld">Fahrer pro Mannschaft: mindestens<input class="eingabe" type="number" min="2" max="10" name="mannschaft_min" value="<?= (int) ($w['mannschaft_min'] ?? $w['mannschaft_groesse']) ?>"><span class="klein">nur bei Mannschafts- und kombinierten Rennen</span></label>
        <label class="feld">höchstens<input class="eingabe" type="number" min="2" max="10" name="mannschaft_groesse" value="<?= (int) $w['mannschaft_groesse'] ?>"><span class="klein">gleich wie mindestens = feste Größe</span></label>
        <label class="feld">Davon gewertet (beste Zeiten)<input class="eingabe" type="number" min="1" max="10" name="mannschaft_wertung" value="<?= (int) $w['mannschaft_wertung'] ?>"></label>
        <div class="snowboard optionen ganz">
          <label class="haekchen"><input type="checkbox" name="verein_abfragen" value="1"<?= $an('verein_abfragen') ?>> <span><strong>Verein / Körperschaft abfragen</strong><br><span class="klein">Pflichtfeld bei der Mannschaft, erscheint in Nennliste und Ergebnissen</span></span></label>
          <label class="haekchen"><input type="checkbox" name="mannschaft_klasse" value="1"<?= $an('mannschaft_klasse') ?>> <span><strong>Mannschaft in der höchsten Klasse werten</strong><br><span class="klein">eine Mannschaftswertung je Klasse (die älteste Person zählt), keine Trennung nach m/w</span></span></label>
          <label class="haekchen"><input type="checkbox" name="einzelwertung_aktiv" value="1"<?= $an('einzelwertung_aktiv') ?>> <span><strong>Einzelwertung veröffentlichen</strong><br><span class="klein">aus = bei Mannschaftsrennen auf der Ergebnisseite nur die Mannschaftswertung</span></span></label>
        </div>
        <div class="snowboard optionen ganz">
          <label class="haekchen"><input type="checkbox" name="familienwertung_aktiv" value="1"<?= $an('familienwertung_aktiv') ?>> Familienwertung bei diesem Rennen</label>
          <div class="felder zwei">
            <label class="feld">Familienwertung: gewertete Zeiten<input class="eingabe" type="number" min="1" max="10" name="familie_wertung" value="<?= (int) $w['familie_wertung'] ?>"></label>
            <label class="feld">Hinweis zur Familienwertung<input class="eingabe" name="familie_hinweis" value="<?= e($w['familie_hinweis'] ?? '') ?>" maxlength="255" placeholder="z. B. nur gemeinsam mit einem Elternteil"><span class="klein">steht im Anmeldeformular; wird nicht geprüft</span></label>
          </div>
        </div>
        <div class="snowboard ganz">
          <label class="haekchen"><input type="checkbox" name="snowboard_aktiv" value="1"<?= $an('snowboard_aktiv') ?>> <span><strong>Snowboard anbieten</strong><br><span class="klein">Auswahl Ski/Snowboard im Formular; Snowboarder ohne Klasse, Wertung nur weiblich/männlich</span></span></label>
          <label class="haekchen"><input type="checkbox" name="snowboard_mannschaft" value="1"<?= $an('snowboard_mannschaft') ?>> Snowboarder dürfen in Mannschaften fahren</label>
          <label class="haekchen"><input type="checkbox" name="snowboard_familie" value="1"<?= $an('snowboard_familie') ?>> Snowboarder zählen zur Familienwertung</label>
        </div>
      </div>
    <?php
}

/* ---------- Vorlagen ---------- */

/** Jahr, für das ein neues Rennen wahrscheinlich ist (ab Juli: nächstes Jahr, die Saison liegt im Winter). */
function rennjahr_vorschlag(?string $heute = null): int
{
    $heute ??= date('Y-m-d');
    $jahr = (int) substr($heute, 0, 4);
    return (int) substr($heute, 5, 2) >= 7 ? $jahr + 1 : $jahr;
}

/** Bezeichnung ohne Jahreszahl am Ende ("Klubmeisterschaft 2027" → "Klubmeisterschaft"). */
function name_ohne_jahr(string $name): string
{
    $ohne = trim((string) preg_replace('/[\s\-–]*\b(19|20)\d{2}(\/\d{2,4})?$/u', '', $name));
    return $ohne !== '' ? $ohne : $name;
}

/**
 * Jahrgänge aller Klassen um $um Jahre verschieben (neue Saison: +1).
 * @param list<array{name: string, von: int, bis: int}> $klassen
 */
function jahrgaenge_verschieben(array $klassen, int $um): array
{
    return array_map(fn($k) => ['name' => $k['name'], 'von' => $k['von'] + $um, 'bis' => $k['bis'] + $um], $klassen);
}

/** Alle Vorlagen mit Anzahl Klassen, nach Name. */
function vorlagen_liste(): array
{
    return db()->query(
        'SELECT v.*, (SELECT COUNT(*) FROM vorlage_klasse k WHERE k.vorlage_id = v.id) AS klassen
           FROM rennen_vorlage v ORDER BY v.name'
    )->fetchAll();
}

function vorlage_laden(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM rennen_vorlage WHERE id = ?');
    $stmt->execute([$id]);
    $v = $stmt->fetch();
    return $v ?: null;
}

/** Klassen einer Vorlage, jüngste zuerst. */
function klassen_der_vorlage(int $vorlageId): array
{
    $stmt = db()->prepare(
        'SELECT name, jahrgang_von AS von, jahrgang_bis AS bis FROM vorlage_klasse
          WHERE vorlage_id = ? ORDER BY jahrgang_bis DESC, jahrgang_von DESC'
    );
    $stmt->execute([$vorlageId]);
    return array_map(fn($k) => ['name' => (string) $k['name'], 'von' => (int) $k['von'], 'bis' => (int) $k['bis']], $stmt->fetchAll());
}

/** Klassen einer Vorlage ersetzen (ohne eigene Transaktion). */
function vorlage_klassen_ersetzen(int $vorlageId, array $klassen): void
{
    $pdo = db();
    $pdo->prepare('DELETE FROM vorlage_klasse WHERE vorlage_id = ?')->execute([$vorlageId]);
    $ins = $pdo->prepare('INSERT INTO vorlage_klasse (vorlage_id, name, jahrgang_von, jahrgang_bis) VALUES (?, ?, ?, ?)');
    foreach ($klassen as $k) {
        $ins->execute([$vorlageId, $k['name'], $k['von'], $k['bis']]);
    }
}

/** Gibt es schon eine Vorlage mit diesem Namen? Liefert ihre ID oder 0. */
function vorlage_id_nach_name(string $name, int $ohneId = 0): int
{
    $stmt = db()->prepare('SELECT id FROM rennen_vorlage WHERE name = ? AND id <> ?');
    $stmt->execute([$name, $ohneId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Speichert Einstellungen und Klassen eines Rennens als Vorlage. Gibt es schon eine Vorlage mit dem Namen,
 * wird sie ersetzt (so wird die Vorlage jedes Jahr aktuell gehalten). Saison = Jahr des Renndatums.
 */
function vorlage_aus_rennen(array $rennen, string $name): int
{
    $pdo = db();
    $pdo->beginTransaction();
    $w = $rennen;
    $w['startzeit'] = uhrzeit_format($rennen['startzeit'] ?? null);
    $w['mannschaft_min'] = mannschaft_min($rennen);
    $werte = einstellungen_db_werte($w);
    $saison = (int) substr((string) $rennen['datum'], 0, 4);
    $id = vorlage_id_nach_name($name);
    if ($id) {
        $pdo->prepare('UPDATE rennen_vorlage SET saison = ?, ' . einstellungen_sql_set() . ' WHERE id = ?')
            ->execute([$saison, ...$werte, $id]);
    } else {
        $pdo->prepare(
            'INSERT INTO rennen_vorlage (name, saison, ' . implode(', ', RENN_EINSTELLUNGEN) . ')
             VALUES (?, ?' . str_repeat(', ?', count(RENN_EINSTELLUNGEN)) . ')'
        )->execute([$name, $saison, ...$werte]);
        $id = (int) $pdo->lastInsertId();
    }
    vorlage_klassen_ersetzen($id, klassen_des_rennens((int) $rennen['id']));
    $pdo->commit();
    return $id;
}

/** Klassen einer Vorlage (um $um Jahre verschoben) in ein Rennen kopieren. */
function rennen_klassen_aus_vorlage(int $rennenId, int $vorlageId, int $um): void
{
    $pdo = db();
    $pdo->prepare('DELETE FROM rennen_klasse WHERE rennen_id = ?')->execute([$rennenId]);
    $ins = $pdo->prepare('INSERT INTO rennen_klasse (rennen_id, name, jahrgang_von, jahrgang_bis) VALUES (?, ?, ?, ?)');
    foreach (jahrgaenge_verschieben(klassen_der_vorlage($vorlageId), $um) as $k) {
        $ins->execute([$rennenId, $k['name'], $k['von'], $k['bis']]);
    }
}

/** Kurzbeschreibung einer Vorlage bzw. eines Rennens für Karten und Listen. */
function einstellungen_text(array $r): string
{
    $teile = [RENNART_TEXT[$r['typ']] ?? $r['typ']];
    if ($r['typ'] !== 'einzel') {
        $teile[] = 'Mannschaft ' . mannschaft_groesse_text($r) . ', ' . (int) $r['mannschaft_wertung'] . ' gewertet';
    }
    if (mit_verein($r)) {
        $teile[] = 'Verein/Körperschaft';
    }
    if (mannschaft_nach_klasse($r)) {
        $teile[] = 'Mannschaftswertung je Klasse';
    }
    if (!mit_einzelwertung($r)) {
        $teile[] = 'ohne Einzelwertung';
    }
    if (mit_snowboard($r)) {
        $teile[] = 'Ski/Snowboard';
    }
    if (mit_familienwertung($r)) {
        $teile[] = 'Familienwertung' . (($r['familie_hinweis'] ?? '') !== '' ? ' (' . $r['familie_hinweis'] . ')' : '');
    }
    return implode(' · ', $teile);
}

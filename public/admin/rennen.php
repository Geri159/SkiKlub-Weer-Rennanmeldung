<?php
/**
 * Rennen anlegen (ohne id) oder bearbeiten (?id=…). Nur Administrator und Rennleiter.
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login('admin', 'rennleiter');

$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
$rennen = $id ? rennen_laden($id) : null;
if ($id && !$rennen) {
    flash_set('fehler', 'Rennen nicht gefunden.');
    redirect('index.php');
}

$anzahl = 0;
if ($rennen) {
    $stmt = db()->prepare('SELECT COUNT(*) FROM teilnehmer WHERE rennen_id = ?');
    $stmt->execute([$id]);
    $anzahl = (int) $stmt->fetchColumn();
}

$w = $rennen ?? [
    'name' => '', 'datum' => '', 'startzeit' => '', 'ort' => '', 'anmeldestart' => '', 'anmeldeschluss' => '', 'typ' => 'kombi',
    'mannschaft_groesse' => 4, 'mannschaft_wertung' => 3, 'familie_wertung' => 2, 'familienwertung_aktiv' => 1,
    'snowboard_aktiv' => 0, 'snowboard_mannschaft' => 1, 'snowboard_familie' => 1,
];
// Anmeldestart und -schluss stehen in der DB als "Y-m-d H:i:s"; im Formular Datum und Uhrzeit getrennt.
$schluss = (string) ($w['anmeldeschluss'] ?? '');
$anfang = (string) ($w['anmeldestart'] ?? '');
$w['startzeit'] = uhrzeit_format($w['startzeit'] ?? null);
$w['anfang_datum'] = substr($anfang, 0, 10);
$w['anfang_zeit'] = strlen($anfang) > 10 ? substr($anfang, 11, 5) : '';
$w['schluss_datum'] = substr($schluss, 0, 10);
$w['schluss_zeit'] = strlen($schluss) > 10 ? substr($schluss, 11, 5) : '';
$fehler = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (($_POST['aktion'] ?? '') === 'loeschen' && $rennen) {
        if (feld($_POST, 'bestaetigung') !== 'LÖSCHEN') {
            flash_set('fehler', 'Zum Löschen bitte LÖSCHEN (in Großbuchstaben) eintippen.');
            redirect('rennen.php?id=' . $id);
        }
        db()->prepare('DELETE FROM rennen WHERE id = ?')->execute([$id]);
        flash_set('ok', "Das Rennen „{$rennen['name']}“ und alle {$anzahl} Anmeldungen wurden gelöscht.");
        redirect('index.php');
    }

    $w = [
        'name'               => feld($_POST, 'name', 150),
        'datum'              => feld($_POST, 'datum', 10),
        'startzeit'          => feld($_POST, 'startzeit', 5),
        'ort'                => feld($_POST, 'ort', 150),
        'anfang_datum'       => feld($_POST, 'anfang_datum', 10),
        'anfang_zeit'        => feld($_POST, 'anfang_zeit', 5),
        'schluss_datum'      => feld($_POST, 'schluss_datum', 10),
        'schluss_zeit'       => feld($_POST, 'schluss_zeit', 5),
        'typ'                => feld($_POST, 'typ', 6),
        'mannschaft_groesse' => (int) ($_POST['mannschaft_groesse'] ?? 4),
        'mannschaft_wertung' => (int) ($_POST['mannschaft_wertung'] ?? 3),
        'familie_wertung'    => (int) ($_POST['familie_wertung'] ?? 2),
        'familienwertung_aktiv' => !empty($_POST['familienwertung_aktiv']) ? 1 : 0,
        'snowboard_aktiv'      => !empty($_POST['snowboard_aktiv']) ? 1 : 0,
        'snowboard_mannschaft' => !empty($_POST['snowboard_mannschaft']) ? 1 : 0,
        'snowboard_familie'    => !empty($_POST['snowboard_familie']) ? 1 : 0,
    ];

    $istDatum = fn(string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));

    if ($w['name'] === '') {
        $fehler[] = 'Bezeichnung fehlt.';
    }
    if (!$istDatum($w['datum'])) {
        $fehler[] = 'Bitte ein gültiges Renndatum angeben.';
    }
    $istZeit = fn(string $z) => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $z);
    if ($w['startzeit'] !== '' && !$istZeit($w['startzeit'])) {
        $fehler[] = 'Die Startzeit bitte als Uhrzeit angeben (z. B. 10:00).';
    }
    if ($w['schluss_zeit'] !== '' && !$istZeit($w['schluss_zeit'])) {
        $fehler[] = 'Die Uhrzeit des Anmeldeschlusses ist ungültig (z. B. 18:00).';
    } elseif ($w['schluss_zeit'] !== '' && $w['schluss_datum'] === '') {
        $fehler[] = 'Zur Uhrzeit des Anmeldeschlusses fehlt das Datum.';
    }
    if ($w['anfang_zeit'] !== '' && !$istZeit($w['anfang_zeit'])) {
        $fehler[] = 'Die Uhrzeit des Anmeldestarts ist ungültig (z. B. 08:00).';
    } elseif ($w['anfang_zeit'] !== '' && $w['anfang_datum'] === '') {
        $fehler[] = 'Zur Uhrzeit des Anmeldestarts fehlt das Datum.';
    }
    $w['anmeldestart'] = '';
    if ($w['anfang_datum'] !== '' && !$istDatum($w['anfang_datum'])) {
        $fehler[] = 'Der Anmeldestart ist kein gültiges Datum.';
    } elseif ($w['anfang_datum'] !== '') {
        // ohne Uhrzeit: ab Beginn des Tages
        $w['anmeldestart'] = $w['anfang_datum'] . ' ' . ($w['anfang_zeit'] !== '' ? $w['anfang_zeit'] : '00:00') . ':00';
    }
    $w['anmeldeschluss'] = '';
    if ($w['schluss_datum'] !== '' && !$istDatum($w['schluss_datum'])) {
        $fehler[] = 'Der Anmeldeschluss ist kein gültiges Datum.';
    } elseif ($w['schluss_datum'] !== '') {
        // ohne Uhrzeit: bis Ende des Tages
        $w['anmeldeschluss'] = $w['schluss_datum'] . ' ' . ($w['schluss_zeit'] !== '' ? $w['schluss_zeit'] : '23:59') . ':00';
        if (!$fehler && $istDatum($w['datum'])) {
            $start = $w['datum'] . ' ' . ($w['startzeit'] !== '' ? $w['startzeit'] . ':00' : '23:59:59');
            if ($w['anmeldeschluss'] > $start) {
                $fehler[] = 'Der Anmeldeschluss liegt nach dem Rennbeginn.';
            }
        }
    }
    if (!$fehler && $w['anmeldestart'] !== '' && $istDatum($w['datum'])
        && $w['anmeldestart'] >= anmeldeschluss(['anmeldeschluss' => $w['anmeldeschluss'], 'datum' => $w['datum'], 'startzeit' => $w['startzeit']])) {
        $fehler[] = 'Der Anmeldestart muss vor dem Anmeldeschluss liegen.';
    }
    if (!isset(RENNART_TEXT[$w['typ']])) {
        $fehler[] = 'Bitte eine Rennart wählen.';
    }
    if ($w['mannschaft_groesse'] < 2 || $w['mannschaft_groesse'] > 10) {
        $fehler[] = 'Fahrer pro Mannschaft: 2 bis 10.';
    }
    if ($w['mannschaft_wertung'] < 1 || $w['mannschaft_wertung'] > $w['mannschaft_groesse']) {
        $fehler[] = 'Gewertete Zeiten: mindestens 1 und höchstens so viele wie Fahrer pro Mannschaft.';
    }
    if ($w['familie_wertung'] < 1 || $w['familie_wertung'] > 10) {
        $fehler[] = 'Familienwertung: 1 bis 10 gewertete Zeiten.';
    }

    if (!$fehler) {
        $werte = [
            $w['name'], $w['datum'], $w['startzeit'] !== '' ? $w['startzeit'] . ':00' : null, $w['ort'],
            $w['anmeldestart'] !== '' ? $w['anmeldestart'] : null, $w['anmeldeschluss'] !== '' ? $w['anmeldeschluss'] : null, $w['typ'],
            $w['mannschaft_groesse'], $w['mannschaft_wertung'], $w['familie_wertung'], $w['familienwertung_aktiv'],
            $w['snowboard_aktiv'], $w['snowboard_mannschaft'], $w['snowboard_familie'],
        ];
        if ($rennen) {
            db()->prepare(
                'UPDATE rennen SET name = ?, datum = ?, startzeit = ?, ort = ?, anmeldestart = ?, anmeldeschluss = ?, typ = ?,
                        mannschaft_groesse = ?, mannschaft_wertung = ?, familie_wertung = ?, familienwertung_aktiv = ?,
                        snowboard_aktiv = ?, snowboard_mannschaft = ?, snowboard_familie = ?
                  WHERE id = ?'
            )->execute([...$werte, $id]);
            flash_set('ok', 'Rennen gespeichert.');
        } else {
            db()->prepare(
                'INSERT INTO rennen (name, datum, startzeit, ort, anmeldestart, anmeldeschluss, typ, mannschaft_groesse, mannschaft_wertung, familie_wertung, familienwertung_aktiv,
                                     snowboard_aktiv, snowboard_mannschaft, snowboard_familie)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute($werte);
            $id = (int) db()->lastInsertId();
            klassen_aus_vorlage($id);
            flash_set('ok', 'Rennen angelegt. Die Klassen wurden aus der Vorlage übernommen.');
        }
        redirect('index.php?rennen=' . $id);
    }
}

$warnung = $rennen && $anzahl > 0
    ? "Es gibt schon {$anzahl} Anmeldungen. Wenn du Rennart oder Fahrer pro Mannschaft änderst, bleiben bestehende Anmeldungen und Mannschaften unverändert."
    : '';

admin_kopf($rennen ? 'Rennen bearbeiten' : 'Neues Rennen', $user, 'rennen');
?>
<p><a class="btn2" href="index.php<?= $rennen ? '?rennen=' . $id : '' ?>">← Zurück</a></p>
<h1 style="font-size:26px"><?= $rennen ? 'Rennen bearbeiten: ' . e($rennen['name']) : 'Neues Rennen anlegen' ?></h1>

<?php if ($fehler): ?>
  <div class="meldung fehler" role="alert"><strong>Bitte prüfen:</strong><ul><?php foreach ($fehler as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($warnung): ?>
  <div class="meldung" style="background:#FFF6DB;border:1px solid #E6C96A;color:#5C4500"><?= e($warnung) ?></div>
<?php endif; ?>

<form method="post" action="rennen.php" class="box">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="renn-bloecke">
    <fieldset class="block">
      <legend class="schritt">Renndetails</legend>
      <div class="felder zwei">
        <label class="feld ganz">Bezeichnung *<input class="eingabe" name="name" value="<?= e($w['name']) ?>" maxlength="150" required></label>
        <label class="feld">Renndatum *<input class="eingabe" type="date" name="datum" value="<?= e($w['datum']) ?>" required></label>
        <label class="feld">Startzeit<input class="eingabe" type="time" name="startzeit" value="<?= e($w['startzeit']) ?>" placeholder="10:00"><span class="klein">wird auf der Anmeldeseite angezeigt</span></label>
        <label class="feld ganz">Ort / Piste<input class="eingabe" name="ort" value="<?= e($w['ort']) ?>" maxlength="150"></label>
        <label class="feld ganz">Rennart *
          <select class="eingabe" name="typ">
            <?php foreach (RENNART_TEXT as $k => $t): ?>
              <option value="<?= $k ?>"<?= $w['typ'] === $k ? ' selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="feld">Fahrer pro Mannschaft<input class="eingabe" type="number" min="2" max="10" name="mannschaft_groesse" value="<?= (int) $w['mannschaft_groesse'] ?>"><span class="klein">nur bei Mannschafts- und kombinierten Rennen</span></label>
        <label class="feld">Davon gewertet (beste Zeiten)<input class="eingabe" type="number" min="1" max="10" name="mannschaft_wertung" value="<?= (int) $w['mannschaft_wertung'] ?>"></label>
        <label class="haekchen" style="align-self:end;min-height:44px;align-items:center"><input type="checkbox" name="familienwertung_aktiv" value="1"<?= (int) $w['familienwertung_aktiv'] === 1 ? ' checked' : '' ?>> Familienwertung bei diesem Rennen</label>
        <label class="feld">Familienwertung: gewertete Zeiten<input class="eingabe" type="number" min="1" max="10" name="familie_wertung" value="<?= (int) $w['familie_wertung'] ?>"></label>
        <div class="snowboard ganz">
          <label class="haekchen"><input type="checkbox" name="snowboard_aktiv" value="1"<?= (int) $w['snowboard_aktiv'] === 1 ? ' checked' : '' ?>> <span><strong>Snowboard anbieten</strong><br><span class="klein">Auswahl Ski/Snowboard im Formular; Snowboarder ohne Klasse, Wertung nur weiblich/männlich</span></span></label>
          <label class="haekchen"><input type="checkbox" name="snowboard_mannschaft" value="1"<?= (int) $w['snowboard_mannschaft'] === 1 ? ' checked' : '' ?>> Snowboarder dürfen in Mannschaften fahren</label>
          <label class="haekchen"><input type="checkbox" name="snowboard_familie" value="1"<?= (int) $w['snowboard_familie'] === 1 ? ' checked' : '' ?>> Snowboarder zählen zur Familienwertung</label>
        </div>
      </div>
    </fieldset>
    <fieldset class="block">
      <legend class="schritt">Termine der Online-Anmeldung</legend>
      <div class="termin">
        <strong class="termin-titel">Anmeldestart</strong>
        <div class="felder zwei">
          <label class="feld">Datum<input class="eingabe" type="date" name="anfang_datum" value="<?= e($w['anfang_datum']) ?>" aria-label="Anmeldestart Datum"></label>
          <label class="feld">Uhrzeit<input class="eingabe" type="time" name="anfang_zeit" value="<?= e($w['anfang_zeit']) ?>" placeholder="08:00" aria-label="Anmeldestart Uhrzeit"></label>
        </div>
        <span class="klein">Leer = Anmeldung sofort offen. Ohne Uhrzeit ab 00:00 Uhr.</span>
      </div>
      <div class="termin">
        <strong class="termin-titel">Anmeldeschluss</strong>
        <div class="felder zwei">
          <label class="feld">Datum<input class="eingabe" type="date" name="schluss_datum" value="<?= e($w['schluss_datum']) ?>" aria-label="Anmeldeschluss Datum"></label>
          <label class="feld">Uhrzeit<input class="eingabe" type="time" name="schluss_zeit" value="<?= e($w['schluss_zeit']) ?>" placeholder="18:00" aria-label="Anmeldeschluss Uhrzeit"></label>
        </div>
        <span class="klein">Leer = bis zum Rennbeginn. Ohne Uhrzeit bis 23:59 Uhr.</span>
      </div>
    </fieldset>
  </div>
  <div class="knoepfe" style="margin-top:18px">
    <button class="btn" type="submit"><?= $rennen ? 'Änderungen speichern' : 'Rennen anlegen' ?></button>
    <a class="btn2" href="index.php<?= $rennen ? '?rennen=' . $id : '' ?>">Abbrechen</a>
  </div>
</form>

<?php if ($rennen): ?>
<div class="box">
  <h2>Klassen</h2>
  <p class="hinweis">Welche Jahrgänge in welche Klasse fallen, legst du je Rennen fest.</p>
  <p><a class="btn2" href="klassen.php?rennen=<?= $id ?>">Klassen dieses Rennens bearbeiten</a></p>
</div>
<form method="post" action="rennen.php" class="box">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <input type="hidden" name="aktion" value="loeschen">
  <h2>Rennen löschen</h2>
  <p class="hinweis">Löscht das Rennen mit allen <?= $anzahl ?> Anmeldungen, Mannschaften und Zeiten. Das lässt sich nicht rückgängig machen.</p>
  <div class="felder">
    <label class="feld">Zur Bestätigung LÖSCHEN eintippen<input class="eingabe" name="bestaetigung" autocomplete="off"></label>
  </div>
  <p><button class="btn2 gefahr" type="submit">Rennen endgültig löschen</button></p>
</form>
<?php endif; ?>
<?php admin_fuss();

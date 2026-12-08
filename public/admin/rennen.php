<?php
/**
 * Rennen anlegen (ohne id) oder bearbeiten (?id=…). Nur Administrator.
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login('admin');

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
    'name' => '', 'datum' => '', 'ort' => '', 'anmeldeschluss' => '', 'typ' => 'kombi',
    'mannschaft_groesse' => 4, 'mannschaft_wertung' => 3, 'familie_wertung' => 2, 'familienwertung_aktiv' => 1,
];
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
        'ort'                => feld($_POST, 'ort', 150),
        'anmeldeschluss'     => feld($_POST, 'anmeldeschluss', 10),
        'typ'                => feld($_POST, 'typ', 6),
        'mannschaft_groesse' => (int) ($_POST['mannschaft_groesse'] ?? 4),
        'mannschaft_wertung' => (int) ($_POST['mannschaft_wertung'] ?? 3),
        'familie_wertung'    => (int) ($_POST['familie_wertung'] ?? 2),
        'familienwertung_aktiv' => !empty($_POST['familienwertung_aktiv']) ? 1 : 0,
    ];

    $istDatum = fn(string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));

    if ($w['name'] === '') {
        $fehler[] = 'Bezeichnung fehlt.';
    }
    if (!$istDatum($w['datum'])) {
        $fehler[] = 'Bitte ein gültiges Renndatum angeben.';
    }
    if ($w['anmeldeschluss'] !== '' && !$istDatum($w['anmeldeschluss'])) {
        $fehler[] = 'Der Anmeldeschluss ist kein gültiges Datum.';
    } elseif ($w['anmeldeschluss'] !== '' && $istDatum($w['datum']) && $w['anmeldeschluss'] > $w['datum']) {
        $fehler[] = 'Der Anmeldeschluss liegt nach dem Renndatum.';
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
            $w['name'], $w['datum'], $w['ort'], $w['anmeldeschluss'] !== '' ? $w['anmeldeschluss'] : null, $w['typ'],
            $w['mannschaft_groesse'], $w['mannschaft_wertung'], $w['familie_wertung'], $w['familienwertung_aktiv'],
        ];
        if ($rennen) {
            db()->prepare(
                'UPDATE rennen SET name = ?, datum = ?, ort = ?, anmeldeschluss = ?, typ = ?,
                        mannschaft_groesse = ?, mannschaft_wertung = ?, familie_wertung = ?, familienwertung_aktiv = ?
                  WHERE id = ?'
            )->execute([...$werte, $id]);
            flash_set('ok', 'Rennen gespeichert.');
        } else {
            db()->prepare(
                'INSERT INTO rennen (name, datum, ort, anmeldeschluss, typ, mannschaft_groesse, mannschaft_wertung, familie_wertung, familienwertung_aktiv)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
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
  <div class="felder">
    <label class="feld">Bezeichnung *<input class="eingabe" name="name" value="<?= e($w['name']) ?>" maxlength="150" required></label>
    <label class="feld">Renndatum *<input class="eingabe" type="date" name="datum" value="<?= e($w['datum']) ?>" required></label>
    <label class="feld">Ort / Piste<input class="eingabe" name="ort" value="<?= e($w['ort']) ?>" maxlength="150"></label>
    <label class="feld">Anmeldeschluss<input class="eingabe" type="date" name="anmeldeschluss" value="<?= e($w['anmeldeschluss'] ?? '') ?>"><span class="klein">leer = bis zum Renntag</span></label>
    <label class="feld">Rennart *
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

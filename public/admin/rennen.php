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

// Neues Rennen aus einer Vorlage (rennen.php?vorlage=ID)
$vorlageId = $rennen ? 0 : (int) ($_POST['vorlage'] ?? $_GET['vorlage'] ?? 0);
$vorlage = $vorlageId ? vorlage_laden($vorlageId) : null;
if ($vorlageId && !$vorlage) {
    flash_set('fehler', 'Vorlage nicht gefunden.');
    redirect('vorlagen.php');
}

if ($rennen) {
    $w = $rennen;
} elseif ($vorlage) {
    $w = array_merge(RENN_STANDARD, array_intersect_key($vorlage, RENN_STANDARD));
    $w['name'] = $vorlage['name'] . ' ' . rennjahr_vorschlag();
} else {
    $w = RENN_STANDARD;
}
$w += ['datum' => '', 'anmeldestart' => '', 'anmeldeschluss' => ''];
$w['mannschaft_min'] = mannschaft_min($w);
// Anmeldestart und -schluss stehen in der DB als "Y-m-d H:i:s"; im Formular Datum und Uhrzeit getrennt.
$schluss = (string) ($w['anmeldeschluss'] ?? '');
$anfang = (string) ($w['anmeldestart'] ?? '');
$w['startzeit'] = uhrzeit_format($w['startzeit'] ?? null);
$w['anfang_datum'] = substr($anfang, 0, 10);
$w['anfang_zeit'] = strlen($anfang) > 10 ? substr($anfang, 11, 5) : '';
$w['schluss_datum'] = substr($schluss, 0, 10);
$w['schluss_zeit'] = strlen($schluss) > 10 ? substr($schluss, 11, 5) : '';
$verschieben = true;   // Jahrgänge der Vorlage auf das Rennjahr verschieben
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

    if (($_POST['aktion'] ?? '') === 'als_vorlage' && $rennen) {
        $name = feld($_POST, 'vorlage_name', 150);
        if ($name === '') {
            flash_set('fehler', 'Bitte einen Namen für die Vorlage angeben.');
            redirect('rennen.php?id=' . $id);
        }
        $ersetzt = vorlage_id_nach_name($name) > 0;
        $vid = vorlage_aus_rennen($rennen, $name);
        app_log('app.log', "Vorlage „{$name}“ aus Rennen $id gespeichert von {$user['benutzername']}");
        flash_set('ok', $ersetzt ? "Die Vorlage „{$name}“ wurde mit diesem Rennen aktualisiert." : "Die Vorlage „{$name}“ wurde gespeichert.");
        redirect('vorlage.php?id=' . $vid);
    }

    $w = einstellungen_lesen($_POST) + [
        'datum'              => feld($_POST, 'datum', 10),
        'anfang_datum'       => feld($_POST, 'anfang_datum', 10),
        'anfang_zeit'        => feld($_POST, 'anfang_zeit', 5),
        'schluss_datum'      => feld($_POST, 'schluss_datum', 10),
        'schluss_zeit'       => feld($_POST, 'schluss_zeit', 5),
    ];
    $verschieben = !empty($_POST['verschieben']);
    $fehler = einstellungen_pruefen($w);

    $istDatum = fn(string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));

    if (!$istDatum($w['datum'])) {
        $fehler[] = 'Bitte ein gültiges Renndatum angeben.';
    }
    $istZeit = fn(string $z) => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $z);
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
    if (!$fehler) {
        $termine = [
            $w['name'], $w['datum'],
            $w['anmeldestart'] !== '' ? $w['anmeldestart'] : null, $w['anmeldeschluss'] !== '' ? $w['anmeldeschluss'] : null,
        ];
        $werte = einstellungen_db_werte($w);
        if ($rennen) {
            db()->prepare(
                'UPDATE rennen SET name = ?, datum = ?, anmeldestart = ?, anmeldeschluss = ?, ' . einstellungen_sql_set() . ' WHERE id = ?'
            )->execute([...$termine, ...$werte, $id]);
            flash_set('ok', 'Rennen gespeichert.');
        } else {
            db()->prepare(
                'INSERT INTO rennen (name, datum, anmeldestart, anmeldeschluss, ' . implode(', ', RENN_EINSTELLUNGEN) . ')
                 VALUES (?, ?, ?, ?' . str_repeat(', ?', count(RENN_EINSTELLUNGEN)) . ')'
            )->execute([...$termine, ...$werte]);
            $id = (int) db()->lastInsertId();
            if ($vorlage) {
                $um = $verschieben ? (int) substr($w['datum'], 0, 4) - (int) $vorlage['saison'] : 0;
                rennen_klassen_aus_vorlage($id, $vorlageId, $um);
                flash_set('ok', "Rennen aus der Vorlage „{$vorlage['name']}“ angelegt."
                    . ($um !== 0 ? ' Die Jahrgänge der Klassen wurden um ' . abs($um) . ($um > 0 ? ' erhöht.' : ' verringert.') : ' Die Klassen wurden unverändert übernommen.'));
            } else {
                klassen_aus_vorlage($id);
                flash_set('ok', 'Rennen angelegt. Die Klassen wurden aus der Klassen-Vorlage übernommen.');
            }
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
<h1 style="font-size:26px"><?= $rennen ? 'Rennen bearbeiten: ' . e($rennen['name']) : ($vorlage ? 'Neues Rennen aus Vorlage: ' . e($vorlage['name']) : 'Neues Rennen anlegen') ?></h1>
<?php if (!$rennen && !$vorlage): ?>
  <p class="hinweis">Tipp: Für die Rennen des Vereins gibt es <a href="vorlagen.php">Vorlagen</a> mit allen Einstellungen und Klassen.</p>
<?php endif; ?>

<?php if ($fehler): ?>
  <div class="meldung fehler" role="alert"><strong>Bitte prüfen:</strong><ul><?php foreach ($fehler as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($warnung): ?>
  <div class="meldung" style="background:#FFF6DB;border:1px solid #E6C96A;color:#5C4500"><?= e($warnung) ?></div>
<?php endif; ?>

<form method="post" action="rennen.php" class="box">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <?php if ($vorlage): ?><input type="hidden" name="vorlage" value="<?= $vorlageId ?>"><?php endif; ?>
  <div class="renn-bloecke">
    <fieldset class="block">
      <legend class="schritt">Renndetails</legend>
      <?php einstellungen_felder($w, 'Bezeichnung', '<label class="feld">Renndatum *<input class="eingabe" type="date" name="datum" value="' . e($w['datum']) . '" required></label>'); ?>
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
  <?php if ($vorlage):
      $vKlassen = klassen_der_vorlage($vorlageId);
      $jahr = $w['datum'] !== '' ? (int) substr($w['datum'], 0, 4) : rennjahr_vorschlag();
      $um = $jahr - (int) $vorlage['saison'];
  ?>
  <div style="margin-top:22px">
    <p class="schritt">Klassen aus der Vorlage (Saison <?= (int) $vorlage['saison'] ?>)</p>
    <?php if (!$vKlassen): ?>
      <p class="hinweis">Die Vorlage hat keine Klassen. Du kannst sie danach beim Rennen eintragen.</p>
    <?php else: ?>
    <div class="tabelle-box" style="max-width:640px">
      <table class="liste">
        <thead><tr><th>Klasse</th><th>In der Vorlage</th><th>Für ein Rennen <?= $jahr ?></th></tr></thead>
        <tbody>
        <?php foreach ($vKlassen as $i => $k): $n = jahrgaenge_verschieben([$k], $um)[0]; ?>
          <tr><td><?= e($k['name']) ?></td><td class="grau"><?= $k['von'] ?> – <?= $k['bis'] ?></td><td><strong><?= $n['von'] ?> – <?= $n['bis'] ?></strong></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <label class="haekchen" style="margin-top:10px"><input type="checkbox" name="verschieben" value="1"<?= $verschieben ? ' checked' : '' ?>>
      <span>Jahrgänge auf das Rennjahr verschieben (Jahr des Renndatums − <?= (int) $vorlage['saison'] ?>). Ohne Häkchen unverändert übernehmen.</span></label>
    <?php endif; ?>
  </div>
  <?php endif; ?>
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
  <input type="hidden" name="aktion" value="als_vorlage">
  <h2>Als Vorlage speichern</h2>
  <p class="hinweis">Speichert alle Einstellungen und die Klassen dieses Rennens (ohne Termine und Anmeldungen) als <a href="vorlagen.php">Vorlage</a>
    für das nächste Jahr. Gibt es schon eine Vorlage mit diesem Namen, wird sie ersetzt.</p>
  <div class="felder">
    <label class="feld">Name der Vorlage<input class="eingabe" name="vorlage_name" value="<?= e(name_ohne_jahr((string) $rennen['name'])) ?>" maxlength="150" required></label>
  </div>
  <p><button class="btn2" type="submit">Als Vorlage speichern</button></p>
</form>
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

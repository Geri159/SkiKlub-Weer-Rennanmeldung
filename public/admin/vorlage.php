<?php
/**
 * Rennvorlage anlegen (ohne id) oder bearbeiten (?id=…): Einstellungen und Klassen. Nur Administrator und Rennleiter.
 * Die Jahrgänge der Klassen gelten für die Saison der Vorlage; beim Anlegen eines Rennens werden sie
 * um (Rennjahr − Saison) verschoben.
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login('admin', 'rennleiter');

$id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
$vorlage = $id ? vorlage_laden($id) : null;
if ($id && !$vorlage) {
    flash_set('fehler', 'Vorlage nicht gefunden.');
    redirect('vorlagen.php');
}

$w = $vorlage ? array_merge(RENN_STANDARD, $vorlage) : RENN_STANDARD + ['saison' => rennjahr_vorschlag()];
$w['startzeit'] = uhrzeit_format($w['startzeit'] ?? null);
$klassen = $vorlage ? klassen_der_vorlage($id) : [];
$zeilen = array_map(fn($k) => ['name' => $k['name'], 'von' => (string) $k['von'], 'bis' => (string) $k['bis']], $klassen);
$fehler = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (($_POST['aktion'] ?? '') === 'loeschen' && $vorlage) {
        db()->prepare('DELETE FROM rennen_vorlage WHERE id = ?')->execute([$id]);
        app_log('app.log', "Vorlage „{$vorlage['name']}“ gelöscht von {$user['benutzername']}");
        flash_set('ok', "Die Vorlage „{$vorlage['name']}“ wurde gelöscht. Rennen, die daraus angelegt wurden, bleiben unverändert.");
        redirect('vorlagen.php');
    }

    $w = einstellungen_lesen($_POST) + ['saison' => (int) ($_POST['saison'] ?? 0)];
    $fehler = einstellungen_pruefen($w);
    if ($w['saison'] < 2000 || $w['saison'] > 2100) {
        $fehler[] = 'Saison bitte als Jahr angeben (z. B. 2027).';
    }
    if ($w['name'] !== '' && vorlage_id_nach_name($w['name'], $id) > 0) {
        $fehler[] = "Es gibt schon eine Vorlage „{$w['name']}“.";
    }

    $zeilen = [];
    foreach ((array) ($_POST['k_name'] ?? []) as $i => $name) {
        $zeilen[] = [
            'name' => is_string($name) ? $name : '',
            'von'  => is_string($_POST['k_von'][$i] ?? null) ? $_POST['k_von'][$i] : '',
            'bis'  => is_string($_POST['k_bis'][$i] ?? null) ? $_POST['k_bis'][$i] : '',
        ];
    }
    [$klassen, $kFehler] = klassen_pruefen($zeilen);
    $fehler = array_merge($fehler, $kFehler);
    if (!$klassen && !$kFehler) {
        $fehler[] = 'Mindestens eine Klasse angeben.';
    }

    if (!$fehler) {
        $pdo = db();
        $pdo->beginTransaction();
        $werte = einstellungen_db_werte($w);
        if ($vorlage) {
            $pdo->prepare('UPDATE rennen_vorlage SET name = ?, saison = ?, ' . einstellungen_sql_set() . ' WHERE id = ?')
                ->execute([$w['name'], $w['saison'], ...$werte, $id]);
        } else {
            $pdo->prepare(
                'INSERT INTO rennen_vorlage (name, saison, ' . implode(', ', RENN_EINSTELLUNGEN) . ')
                 VALUES (?, ?' . str_repeat(', ?', count(RENN_EINSTELLUNGEN)) . ')'
            )->execute([$w['name'], $w['saison'], ...$werte]);
            $id = (int) $pdo->lastInsertId();
        }
        vorlage_klassen_ersetzen($id, $klassen);
        $pdo->commit();
        app_log('app.log', "Vorlage „{$w['name']}“ gespeichert von {$user['benutzername']}");
        flash_set('ok', "Die Vorlage „{$w['name']}“ wurde gespeichert.");
        redirect('vorlagen.php');
    }
}

for ($i = 0; $i < 3; $i++) {
    $zeilen[] = ['name' => '', 'von' => '', 'bis' => ''];
}
$luecken = !$fehler ? klassen_luecken($klassen) : [];

admin_kopf($vorlage ? 'Vorlage bearbeiten' : 'Neue Vorlage', $user, 'vorlagen');
?>
<p><a class="btn2" href="vorlagen.php">← Zurück zu den Vorlagen</a></p>
<h1 style="font-size:26px"><?= $vorlage ? 'Vorlage bearbeiten: ' . e($vorlage['name']) : 'Neue Vorlage' ?></h1>

<?php if ($fehler): ?>
  <div class="meldung fehler" role="alert"><strong>Nicht gespeichert:</strong><ul><?php foreach ($fehler as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($luecken): ?>
  <div class="meldung" style="background:#FFF6DB;border:1px solid #E6C96A;color:#5C4500">
    Lücke in der Tabelle – diese Jahrgänge haben keine Klasse: <?= e(implode(', ', $luecken)) ?>
  </div>
<?php endif; ?>

<form method="post" action="vorlage.php" class="box">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <div class="renn-bloecke">
    <fieldset class="block">
      <legend class="schritt">Renndetails</legend>
      <?php einstellungen_felder($w, 'Bezeichnung der Vorlage',
          '<label class="feld">Saison *<input class="eingabe" type="number" min="2000" max="2100" name="saison" value="' . (int) $w['saison'] . '" required>'
          . '<span class="klein">Jahr, für das die Jahrgänge rechts gelten</span></label>'); ?>
    </fieldset>
    <fieldset class="block">
      <legend class="schritt">Klassen dieser Vorlage</legend>
      <p class="klein" style="margin-top:0">Gilt für die Saison <strong><?= (int) $w['saison'] ?></strong>. Beim Anlegen eines Rennens werden die Jahrgänge
        automatisch auf das Rennjahr verschoben (z. B. 2016–2021 wird bei einem Rennen ein Jahr später 2017–2022).</p>
      <div class="tabelle-box">
        <table class="liste">
          <thead><tr><th>Klasse</th><th>Jahrgang von</th><th>bis</th></tr></thead>
          <tbody>
          <?php foreach ($zeilen as $i => $z): ?>
            <tr>
              <td><input class="eingabe" name="k_name[<?= $i ?>]" value="<?= e($z['name']) ?>" maxlength="60" aria-label="Klasse Zeile <?= $i + 1 ?>" placeholder="<?= $z['name'] === '' ? 'neue Klasse' : '' ?>"></td>
              <td><input class="eingabe" name="k_von[<?= $i ?>]" value="<?= e($z['von']) ?>" inputmode="numeric" maxlength="4" style="max-width:110px" aria-label="Jahrgang von Zeile <?= $i + 1 ?>"></td>
              <td><input class="eingabe" name="k_bis[<?= $i ?>]" value="<?= e($z['bis']) ?>" inputmode="numeric" maxlength="4" style="max-width:110px" aria-label="Jahrgang bis Zeile <?= $i + 1 ?>"></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="klein">Neue Klasse: in eine leere Zeile eintragen. Klasse entfernen: Zeile ganz leeren. Reihenfolge: jüngste zuerst.
        Kategorie m/w ist eine eigene Spalte und gehört nicht in den Namen der Klasse.</p>
    </fieldset>
  </div>
  <div class="knoepfe" style="margin-top:18px">
    <button class="btn" type="submit">Vorlage speichern</button>
    <a class="btn2" href="vorlagen.php">Abbrechen</a>
    <?php if ($vorlage): ?><a class="btn2" href="rennen.php?vorlage=<?= $id ?>">Neues Rennen daraus</a><?php endif; ?>
  </div>
</form>

<?php if ($vorlage): ?>
<div class="box">
  <h2>Vorlage löschen</h2>
  <p class="hinweis">Rennen, die aus dieser Vorlage angelegt wurden, bleiben unverändert.</p>
  <?= post_button('vorlage.php', ['aktion' => 'loeschen', 'id' => $id], 'Vorlage löschen', 'btn2 gefahr', "Vorlage „{$vorlage['name']}“ löschen?") ?>
</div>
<?php endif; ?>
<?php admin_fuss();

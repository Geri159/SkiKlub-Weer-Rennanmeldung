<?php
/**
 * Klassen pflegen: Jahrgang von–bis → Klasse. Nur Administrator und Rennleiter.
 *   klassen.php            → Vorlage des Vereins (wird beim Anlegen eines Rennens kopiert)
 *   klassen.php?rennen=ID  → Klassen eines einzelnen Rennens
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login('admin', 'rennleiter');

$rennenId = (int) ($_POST['rennen'] ?? $_GET['rennen'] ?? 0);
$rennen = $rennenId ? rennen_laden($rennenId) : null;
if ($rennenId && !$rennen) {
    flash_set('fehler', 'Rennen nicht gefunden.');
    redirect('index.php');
}
$hier = 'klassen.php' . ($rennen ? '?rennen=' . $rennenId : '');

/** Aktuelle Tabelle laden (Vorlage oder Rennen), jüngste Klasse zuerst. */
function klassen_laden(?int $rennenId): array
{
    if ($rennenId) {
        return klassen_des_rennens($rennenId);
    }
    return array_map(
        fn($k) => ['name' => (string) $k['name'], 'von' => (int) $k['von'], 'bis' => (int) $k['bis']],
        db()->query('SELECT name, jahrgang_von AS von, jahrgang_bis AS bis FROM klasse_vorlage ORDER BY jahrgang_bis DESC')->fetchAll()
    );
}

/** Tabelle ersetzen (in einer Transaktion). */
function klassen_speichern(?int $rennenId, array $klassen): void
{
    $pdo = db();
    $pdo->beginTransaction();
    if ($rennenId) {
        $pdo->prepare('DELETE FROM rennen_klasse WHERE rennen_id = ?')->execute([$rennenId]);
        $ins = $pdo->prepare('INSERT INTO rennen_klasse (rennen_id, name, jahrgang_von, jahrgang_bis) VALUES (?, ?, ?, ?)');
        foreach ($klassen as $k) {
            $ins->execute([$rennenId, $k['name'], $k['von'], $k['bis']]);
        }
    } else {
        $pdo->exec('DELETE FROM klasse_vorlage');
        $ins = $pdo->prepare('INSERT INTO klasse_vorlage (name, jahrgang_von, jahrgang_bis) VALUES (?, ?, ?)');
        foreach ($klassen as $k) {
            $ins->execute([$k['name'], $k['von'], $k['bis']]);
        }
    }
    $pdo->commit();
}

$fehler = [];
$eingabe = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aktion = (string) ($_POST['aktion'] ?? '');

    if ($aktion === 'speichern') {
        $zeilen = [];
        $namen = (array) ($_POST['name'] ?? []);
        foreach ($namen as $i => $name) {
            $zeilen[] = [
                'name' => is_string($name) ? $name : '',
                'von'  => is_string($_POST['von'][$i] ?? null) ? $_POST['von'][$i] : '',
                'bis'  => is_string($_POST['bis'][$i] ?? null) ? $_POST['bis'][$i] : '',
            ];
        }
        [$klassen, $fehler] = klassen_pruefen($zeilen);
        if (!$klassen && !$fehler) {
            $fehler[] = 'Mindestens eine Klasse angeben.';
        }
        if (!$fehler) {
            klassen_speichern($rennen ? $rennenId : null, $klassen);
            flash_set('ok', 'Klassen gespeichert.');
            redirect($hier);
        }
        $eingabe = $zeilen;
    } elseif ($aktion === 'verschieben') {
        $um = (int) ($_POST['um'] ?? 0) === -1 ? -1 : 1;
        $tabelle = $rennen ? 'rennen_klasse' : 'klasse_vorlage';
        $sql = "UPDATE $tabelle SET jahrgang_von = jahrgang_von + ?, jahrgang_bis = jahrgang_bis + ?" . ($rennen ? ' WHERE rennen_id = ?' : '');
        db()->prepare($sql)->execute($rennen ? [$um, $um, $rennenId] : [$um, $um]);
        flash_set('ok', $um === 1 ? 'Alle Jahrgänge um 1 erhöht (neue Saison).' : 'Alle Jahrgänge um 1 verringert.');
        redirect($hier);
    } elseif ($aktion === 'vorlage' && $rennen) {
        klassen_aus_vorlage($rennenId);
        flash_set('ok', 'Klassen aus der Vorlage übernommen.');
        redirect($hier);
    }
}

$klassen = klassen_laden($rennen ? $rennenId : null);
$zeilen = $eingabe ?? array_map(fn($k) => ['name' => $k['name'], 'von' => (string) $k['von'], 'bis' => (string) $k['bis']], $klassen);
for ($i = 0; $i < 3; $i++) {
    $zeilen[] = ['name' => '', 'von' => '', 'bis' => ''];
}
$luecken = klassen_luecken($klassen);

// Personen dieses Rennens ohne passende Klasse
$ohneKlasse = [];
if ($rennen) {
    foreach (teilnehmer_liste($rennen) as $t) {
        if ($t['klasse'] === '–') {
            $ohneKlasse[] = $t['vorname'] . ' ' . $t['nachname'] . ' (' . $t['geburtsjahr'] . ')';
        }
    }
}

admin_kopf('Klassen', $user, $rennen ? 'rennen' : 'klassen');
?>
<?php if ($rennen): ?>
  <p><a class="btn2" href="index.php?rennen=<?= $rennenId ?>">← Zurück zum Rennen</a></p>
  <h1 style="font-size:26px">Klassen: <?= e($rennen['name']) ?></h1>
  <p class="hinweis">Gilt nur für dieses Rennen. Änderungen wirken sofort auf Teilnehmerliste, Wertungen und Ergebnisse dieses Rennens.
    Die Klassen für neue Rennen pflegst du in den <a href="vorlagen.php">Rennvorlagen</a>.</p>
<?php else: ?>
  <h1 style="font-size:26px">Klassen (allgemeine Vorlage)</h1>
  <p class="hinweis">Ein Rennen, das <strong>ohne</strong> Rennvorlage angelegt wird, bekommt eine Kopie dieser Tabelle. Rennen aus einer
    <a href="vorlagen.php">Rennvorlage</a> bekommen die Klassen der Rennvorlage. Bestehende Rennen ändern sich dadurch nicht –
    deren Klassen passt du beim jeweiligen Rennen an. Zur neuen Saison einfach „Alle Jahrgänge + 1“.</p>
<?php endif; ?>

<?php if ($fehler): ?>
  <div class="meldung fehler" role="alert"><strong>Nicht gespeichert:</strong><ul><?php foreach ($fehler as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<?php if ($ohneKlasse): ?>
  <div class="meldung" style="background:#FFF6DB;border:1px solid #E6C96A;color:#5C4500">
    <strong><?= count($ohneKlasse) ?> Person(en) passen in keine Klasse:</strong> <?= e(implode(', ', $ohneKlasse)) ?>
  </div>
<?php endif; ?>
<?php if ($luecken && !$fehler): ?>
  <div class="meldung" style="background:#FFF6DB;border:1px solid #E6C96A;color:#5C4500">
    Lücke in der Tabelle – diese Jahrgänge haben keine Klasse: <?= e(implode(', ', $luecken)) ?>
  </div>
<?php endif; ?>

<form method="post" action="klassen.php" class="box" style="max-width:760px">
  <?= csrf_field() ?>
  <input type="hidden" name="aktion" value="speichern">
  <?php if ($rennen): ?><input type="hidden" name="rennen" value="<?= $rennenId ?>"><?php endif; ?>
  <div class="tabelle-box">
    <table class="liste">
      <thead><tr><th>Klasse</th><th>Jahrgang von</th><th>Jahrgang bis</th></tr></thead>
      <tbody>
      <?php foreach ($zeilen as $i => $z): ?>
        <tr>
          <td><input class="eingabe" name="name[<?= $i ?>]" value="<?= e($z['name']) ?>" maxlength="60" aria-label="Klasse Zeile <?= $i + 1 ?>" placeholder="<?= $z['name'] === '' ? 'neue Klasse' : '' ?>"></td>
          <td><input class="eingabe" name="von[<?= $i ?>]" value="<?= e($z['von']) ?>" inputmode="numeric" maxlength="4" style="max-width:120px" aria-label="Jahrgang von Zeile <?= $i + 1 ?>"></td>
          <td><input class="eingabe" name="bis[<?= $i ?>]" value="<?= e($z['bis']) ?>" inputmode="numeric" maxlength="4" style="max-width:120px" aria-label="Jahrgang bis Zeile <?= $i + 1 ?>"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="klein">Neue Klasse: in eine leere Zeile eintragen. Klasse entfernen: Zeile ganz leeren. Die Reihenfolge ergibt sich aus den Jahrgängen (jüngste zuerst).
    Beispiel: Schüler 2012 bis 2016 = alle, die 2012, 2013, 2014, 2015 oder 2016 geboren sind.</p>
  <p><button class="btn" type="submit">Klassen speichern</button></p>
</form>

<div class="box" style="max-width:760px">
  <h2>Jahrgänge verschieben</h2>
  <p class="hinweis">Für die neue Saison: alle Jahrgänge um 1 erhöhen, damit die Klassen wieder zum Alter passen (z. B. Schüler 2012–2016 wird 2013–2017).</p>
  <div class="knoepfe">
    <?= post_button('klassen.php', ['aktion' => 'verschieben', 'um' => 1] + ($rennen ? ['rennen' => $rennenId] : []), 'Alle Jahrgänge + 1', 'btn2', 'Alle Jahrgänge um 1 erhöhen?') ?>
    <?= post_button('klassen.php', ['aktion' => 'verschieben', 'um' => -1] + ($rennen ? ['rennen' => $rennenId] : []), 'Alle Jahrgänge − 1', 'btn2', 'Alle Jahrgänge um 1 verringern?') ?>
    <?php if ($rennen): ?>
      <?= post_button('klassen.php', ['aktion' => 'vorlage', 'rennen' => $rennenId], 'Aus allgemeiner Vorlage übernehmen', 'btn2',
          'Die Klassen dieses Rennens durch die allgemeine Klassen-Vorlage ersetzen?') ?>
    <?php endif; ?>
  </div>
</div>
<?php admin_fuss();

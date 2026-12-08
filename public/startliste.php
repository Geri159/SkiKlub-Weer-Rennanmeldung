<?php
/**
 * Öffentliche Startliste eines Rennens – sichtbar, sobald die erste Anmeldung da ist.
 * Gezeigt werden Name, Jahrgang, Kategorie, Klasse und Mannschaft; nie E-Mail-Adressen oder Nenngeld.
 */
declare(strict_types=1);

require (require __DIR__ . '/app_root.php') . '/src/bootstrap.php';

$rennen = rennen_laden((int) ($_GET['rennen'] ?? 0));
$teilnehmer = $rennen ? teilnehmer_liste($rennen) : [];

if ($rennen === null || !$teilnehmer) {
    http_response_code(404);
    seite_kopf('Startliste');
    echo '<h1>Startliste</h1><div class="box">Für dieses Rennen gibt es noch keine Anmeldungen.</div>';
    echo '<p><a class="btn2" href="index.php">Zur Rennübersicht</a></p>';
    seite_fuss();
    exit;
}

$mitTeams = $rennen['typ'] !== 'einzel';
$tabs = ['alle' => 'Alle Teilnehmer:innen'];
if ($mitTeams) {
    $tabs['team'] = 'Mannschaften';
}
$tab = (string) ($_GET['tab'] ?? 'alle');
if (!isset($tabs[$tab])) {
    $tab = 'alle';
}

// Nach Klasse (jüngste zuerst), Kategorie (w vor m) und Name gruppieren
usort($teilnehmer, fn($a, $b) => [$a['klasse_sort'], $a['kategorie'] === 'w' ? 0 : 1, $a['nachname'], $a['vorname']]
                             <=> [$b['klasse_sort'], $b['kategorie'] === 'w' ? 0 : 1, $b['nachname'], $b['vorname']]);
$gruppen = [];
foreach ($teilnehmer as $t) {
    $gruppen[$t['klasse'] . ' ' . ($t['kategorie'] === 'w' ? 'weiblich' : 'männlich')][] = $t;
}

seite_kopf('Startliste ' . $rennen['name']);
?>
<p><a class="btn2" href="index.php">← Zur Rennübersicht</a></p>
<h1>Startliste: <?= e($rennen['name']) ?></h1>
<p class="hinweis"><?= e(datum_format($rennen['datum'])) ?> · <?= e($rennen['ort']) ?> · <?= count($teilnehmer) ?> angemeldet
  <?php if (anmeldung_offen($rennen)): ?> · Anmeldung offen bis <?= e(datum_format($rennen['anmeldeschluss'] ?: $rennen['datum'])) ?><?php endif; ?></p>

<?php if (count($tabs) > 1): ?>
<nav class="reiter" aria-label="Ansicht">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="<?= $k === $tab ? 'btn' : 'btn2' ?>" href="startliste.php?rennen=<?= (int) $rennen['id'] ?>&amp;tab=<?= $k ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($tab === 'alle'): ?>
<div class="tabelle-box">
  <table class="liste">
    <thead><tr><th>Name</th><th>Jg.</th><th>Kat.</th><th>Klasse</th><?php if ($mitTeams): ?><th>Mannschaft</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($gruppen as $gruppe => $rows): ?>
      <tr class="gruppe"><td colspan="<?= $mitTeams ? 5 : 4 ?>"><?= e($gruppe) ?> (<?= count($rows) ?>)</td></tr>
      <?php foreach ($rows as $t): ?>
        <tr>
          <td><strong><?= e($t['nachname']) ?></strong> <?= e($t['vorname']) ?></td>
          <td><?= (int) $t['geburtsjahr'] ?></td>
          <td><?= e($t['kategorie']) ?></td>
          <td><?= e($t['klasse']) ?></td>
          <?php if ($mitTeams): ?><td><?= e($t['mannschaft'] ?? '') ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php else:
    $teams = [];
    foreach ($teilnehmer as $t) {
        if (!empty($t['mannschaft'])) {
            $teams[$t['mannschaft']][] = $t;
        }
    }
    ksort($teams, SORT_NATURAL | SORT_FLAG_CASE);
?>
  <?php if (!$teams): ?>
    <div class="box">Noch keine Mannschaften angemeldet.</div>
  <?php else: ?>
  <div class="raster">
    <?php foreach ($teams as $name => $mitglieder): ?>
      <div class="karte">
        <div class="name" style="font-size:18px"><?= e($name) ?></div>
        <ul style="margin:0;padding-left:18px">
          <?php foreach ($mitglieder as $t): ?>
            <li><?= e($t['vorname'] . ' ' . $t['nachname']) ?> <span class="klein">(<?= (int) $t['geburtsjahr'] ?>, <?= e($t['kategorie']) ?>, <?= e($t['klasse']) ?>)</span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php endif; ?>
<?php seite_fuss();

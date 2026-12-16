<?php
/**
 * Öffentliche Nennliste eines Rennens (Dateiname startliste.php bleibt, damit bestehende Links weiter gehen) –
 * sichtbar, sobald die erste Anmeldung da ist.
 * Gezeigt werden Startnummer, Name, Jahrgang, Kategorie, Klasse, Mannschaft und ggf. Verein/Körperschaft;
 * nie E-Mail-Adressen, Wohnort, Handynummern oder Nenngeld.
 */
declare(strict_types=1);

require (require __DIR__ . '/app_root.php') . '/src/bootstrap.php';

$rennen = rennen_laden((int) ($_GET['rennen'] ?? 0));
$teilnehmer = $rennen ? teilnehmer_liste($rennen) : [];

if ($rennen === null || !$teilnehmer) {
    http_response_code(404);
    seite_kopf('Nennliste');
    echo '<h1>Nennliste</h1><div class="box">Für dieses Rennen gibt es noch keine Anmeldungen.</div>';
    echo '<p><a class="btn2" href="index.php">Zur Rennübersicht</a></p>';
    seite_fuss();
    exit;
}

$mitTeams = $rennen['typ'] !== 'einzel';
$mitVerein = mit_verein($rennen);
$tabs = ['alle' => 'Alle Teilnehmer:innen'];
if ($mitTeams) {
    $tabs['team'] = 'Mannschaften';
}
$tab = (string) ($_GET['tab'] ?? 'alle');
if (!isset($tabs[$tab])) {
    $tab = 'alle';
}

$teamKlassen = mannschaft_nach_klasse($rennen) ? mannschaftsklassen($teilnehmer) : [];
$gruppen = [];
if ($teamKlassen && !mit_einzelwertung($rennen)) {
    // Nur Mannschaftswertung je Klasse: nach Klasse der Mannschaft, Mannschaft und Name
    $schluessel = fn($t) => [$teamKlassen[$t['mannschaft'] ?? '']['sort'] ?? 9999, (string) ($t['mannschaft'] ?? ''), $t['nachname'], $t['vorname']];
    usort($teilnehmer, fn($a, $b) => $schluessel($a) <=> $schluessel($b));
    foreach ($teilnehmer as $t) {
        $k = isset($t['mannschaft'], $teamKlassen[$t['mannschaft']]) ? 'Mannschaften in ' . $teamKlassen[$t['mannschaft']]['name'] : 'Ohne Mannschaft';
        $gruppen[$k][] = $t;
    }
} else {
    // Nach Klasse (jüngste zuerst), Kategorie (w vor m) und Name gruppieren
    usort($teilnehmer, fn($a, $b) => [$a['klasse_sort'], $a['kategorie'] === 'w' ? 0 : 1, $a['nachname'], $a['vorname']]
                                 <=> [$b['klasse_sort'], $b['kategorie'] === 'w' ? 0 : 1, $b['nachname'], $b['vorname']]);
    foreach ($teilnehmer as $t) {
        $gruppen[$t['klasse'] . ' ' . ($t['kategorie'] === 'w' ? 'weiblich' : 'männlich')][] = $t;
    }
}
$spalten = 5 + ($mitTeams ? 1 : 0) + ($mitVerein ? 1 : 0);

seite_kopf('Nennliste ' . $rennen['name']);
?>
<p><a class="btn2" href="index.php">← Zur Rennübersicht</a></p>
<h1>Nennliste: <?= e($rennen['name']) ?></h1>
<p class="hinweis"><?= e(renntermin_text($rennen)) ?> · <?= e($rennen['ort']) ?> · <?= count($teilnehmer) ?> angemeldet
  <?php if (anmeldung_offen($rennen)): ?> · Anmeldung offen bis <?= e(anmeldeschluss_text($rennen)) ?><?php endif; ?></p>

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
    <thead><tr><th class="zahl">Startnr.</th><th>Name</th><th>Jg.</th><th>Kat.</th><th>Klasse</th><?php if ($mitTeams): ?><th>Mannschaft</th><?php endif; ?><?php if ($mitVerein): ?><th class="nur-breit">Verein / Körperschaft</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($gruppen as $gruppe => $rows): ?>
      <tr class="gruppe"><td colspan="<?= $spalten ?>"><?= e($gruppe) ?> (<?= count($rows) ?>)</td></tr>
      <?php foreach ($rows as $t): ?>
        <tr>
          <td class="zahl"><?= $t['startnummer'] !== null ? (int) $t['startnummer'] : '' ?></td>
          <td><strong><?= e($t['nachname']) ?></strong> <?= e($t['vorname']) ?></td>
          <td><?= (int) $t['geburtsjahr'] ?></td>
          <td><?= e($t['kategorie']) ?></td>
          <td><?= e($t['klasse']) ?></td>
          <?php if ($mitTeams): ?><td><?= e($t['mannschaft'] ?? '') ?></td><?php endif; ?>
          <?php if ($mitVerein): ?><td class="nur-breit"><?= e($t['mannschaft_verein'] ?? '') ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<p class="klein">Die Startnummern kommen aus der Zeitnehmung und stehen hier, sobald sie vergeben sind.</p>
<?php else:
    $teams = [];
    foreach ($teilnehmer as $t) {
        if (!empty($t['mannschaft'])) {
            $teams[$t['mannschaft']][] = $t;
        }
    }
    uksort($teams, fn($a, $b) => [$teamKlassen[$a]['sort'] ?? 0, mb_strtolower($a)] <=> [$teamKlassen[$b]['sort'] ?? 0, mb_strtolower($b)]);
?>
  <?php if (!$teams): ?>
    <div class="box">Noch keine Mannschaften angemeldet.</div>
  <?php else: ?>
  <div class="raster">
    <?php foreach ($teams as $name => $mitglieder): ?>
      <div class="karte">
        <?php if ($teamKlassen): ?><div class="meta"><span class="etikett">Klasse <?= e($teamKlassen[$name]['name']) ?></span></div><?php endif; ?>
        <div class="name" style="font-size:18px"><?= e($name) ?></div>
        <?php if ($mitVerein && ($mitglieder[0]['mannschaft_verein'] ?? '') !== ''): ?><div class="klein"><?= e($mitglieder[0]['mannschaft_verein']) ?></div><?php endif; ?>
        <ul style="margin:0;padding-left:18px">
          <?php foreach ($mitglieder as $t): ?>
            <li><?= $t['startnummer'] !== null ? '<strong>' . (int) $t['startnummer'] . '</strong> ' : '' ?><?= e($t['vorname'] . ' ' . $t['nachname']) ?> <span class="klein">(<?= (int) $t['geburtsjahr'] ?>, <?= e($t['kategorie']) ?>, <?= e($t['klasse']) ?>)</span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php endif; ?>
<?php seite_fuss();

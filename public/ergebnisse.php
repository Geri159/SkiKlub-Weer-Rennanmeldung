<?php
/**
 * Öffentliche Ergebnislisten eines Rennens – nur wenn ein Administrator oder Rennleiter sie freigegeben hat.
 * Gezeigt werden Name, Jahrgang, Klasse, Mannschaft und Zeit, nie E-Mail-Adressen.
 */
declare(strict_types=1);

require (require __DIR__ . '/app_root.php') . '/src/bootstrap.php';

$rennen = rennen_laden((int) ($_GET['rennen'] ?? 0));
if ($rennen === null || (int) $rennen['ergebnisse_veroeffentlicht'] !== 1) {
    http_response_code(404);
    seite_kopf('Ergebnisse');
    echo '<h1>Ergebnisse</h1><div class="box">Für dieses Rennen sind noch keine Ergebnisse veröffentlicht.</div>';
    echo '<p><a class="btn2" href="index.php">Zur Rennübersicht</a></p>';
    seite_fuss();
    exit;
}

$teilnehmer = teilnehmer_liste($rennen);
// Reiter „Snowboard“, wenn das Rennen Snowboard anbietet oder schon Snowboarder angemeldet sind
$hatSnowboard = mit_snowboard($rennen) || array_filter($teilnehmer, 'ist_snowboard');

$tabs = [];
if (mit_einzelwertung($rennen)) {   // bei Mannschaftsrennen abschaltbar
    $tabs['einzel'] = $hatSnowboard ? 'Einzelwertung Ski' : 'Einzelwertung';
    if ($hatSnowboard) {
        $tabs['snowboard'] = 'Snowboard';
    }
}
if ($rennen['typ'] !== 'einzel') {
    $tabs['team'] = 'Mannschaftswertung';
}
if (mit_familienwertung($rennen)) {
    $tabs['fam'] = 'Familienwertung';
}
$tab = (string) ($_GET['tab'] ?? '');
if (!isset($tabs[$tab])) {
    $tab = (string) array_key_first($tabs);
}

$statusText = ['DNF' => 'ausgeschieden', 'DNS' => 'nicht gestartet', 'DSQ' => 'disqualifiziert'];

seite_kopf('Ergebnisse ' . $rennen['name']);
?>
<p><a class="btn2" href="index.php">← Zur Rennübersicht</a></p>
<h1>Ergebnisse: <?= e($rennen['name']) ?></h1>
<p class="hinweis"><?= e(renntermin_text($rennen)) ?> · <?= e($rennen['ort']) ?></p>

<nav class="reiter" aria-label="Wertung">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="<?= $k === $tab ? 'btn' : 'btn2' ?>" href="ergebnisse.php?rennen=<?= (int) $rennen['id'] ?>&amp;tab=<?= $k ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($tab === 'einzel' || $tab === 'snowboard'):
    $ew = einzelwertung(array_filter($teilnehmer, fn($t) => ist_snowboard($t) === ($tab === 'snowboard')));
    $ohne = array_filter($ew['ohne_zeit'], fn($t) => ($t['status'] ?? null) !== null);
?>
  <?php if (!$ew['gruppen'] && !$ohne): ?>
    <div class="box">Noch keine Zeiten eingetragen.</div>
  <?php else: ?>
  <div class="tabelle-box">
    <table class="liste">
      <thead><tr><th>Rang</th><th>Name</th><th>Jg.</th><th>Mannschaft</th><th class="zahl">Zeit</th></tr></thead>
      <tbody>
      <?php foreach ($ew['gruppen'] as $gruppe => $rows): ?>
        <tr class="gruppe"><td colspan="5"><?= e($gruppe) ?></td></tr>
        <?php foreach ($rows as $t): ?>
          <tr>
            <td><strong><?= (int) $t['rang'] ?>.</strong></td>
            <td><?= e($t['vorname'] . ' ' . $t['nachname']) ?></td>
            <td><?= (int) $t['geburtsjahr'] ?></td>
            <td><?= e($t['mannschaft'] ?? '') ?></td>
            <td class="zahl"><?= e(zeit_format($t['zeit'])) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endforeach; ?>
      <?php if ($ohne): ?>
        <tr class="gruppe"><td colspan="5">Ohne Wertung</td></tr>
        <?php foreach ($ohne as $t): ?>
          <tr>
            <td>–</td>
            <td><?= e($t['vorname'] . ' ' . $t['nachname']) ?></td>
            <td><?= (int) $t['geburtsjahr'] ?></td>
            <td><?= e($t['mannschaft'] ?? '') ?></td>
            <td class="zahl"><?= e($statusText[$t['status']] ?? $t['status']) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

<?php else:
    $wertungen = $tab === 'team' ? mannschaftswertungen($rennen, $teilnehmer) : ['' => familienwertung($rennen, $teilnehmer)];
    $n = $tab === 'team' ? (int) $rennen['mannschaft_wertung'] : (int) $rennen['familie_wertung'];
    $mitVerein = $tab === 'team' && mit_verein($rennen);
?>
  <?php if (!array_filter($wertungen)): ?>
    <div class="box">Keine <?= $tab === 'team' ? 'Mannschaften' : 'Familien' ?> in der Wertung.</div>
  <?php else: ?>
  <?php foreach ($wertungen as $klasse => $liste): ?>
  <?php if ($klasse !== ''): ?><h2 style="margin:20px 0 8px"><?= e($klasse) ?></h2><?php endif; ?>
  <div class="tabelle-box">
    <table class="liste">
      <thead><tr><th>Rang</th><th><?= $tab === 'team' ? 'Mannschaft' : 'Familie' ?></th><?php if ($mitVerein): ?><th class="nur-breit">Verein / Körperschaft</th><?php endif; ?><th>Gewertete Zeiten</th><th class="zahl">Summe</th></tr></thead>
      <tbody>
      <?php foreach ($liste as $g): ?>
        <tr>
          <td><strong><?= $g['rang'] ? (int) $g['rang'] . '.' : '–' ?></strong></td>
          <td><strong><?= e($g['name']) ?></strong></td>
          <?php if ($mitVerein): ?><td class="nur-breit"><?= e($g['alle'][0]['mannschaft_verein'] ?? '') ?></td><?php endif; ?>
          <td class="umbruch"><?= e(implode(', ', array_map(fn($t) => $t['vorname'] . ' ' . $t['nachname'] . ' (' . zeit_format($t['zeit']) . ')', $g['gewertet']))) ?></td>
          <td class="zahl"><?= $g['ok'] ? e(zeit_format($g['summe'])) : 'nicht gewertet' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endforeach; ?>
  <p class="klein">Wertung: Summe der <?= $n ?> besten Zeiten. Mit weniger als <?= $n ?> Zeiten nicht gewertet.<?= $tab === 'team' && mannschaft_nach_klasse($rennen) ? ' Jede Mannschaft wird in der höchsten Klasse ihrer Mitglieder gewertet.' : '' ?></p>
  <?php endif; ?>
<?php endif; ?>
<?php seite_fuss();

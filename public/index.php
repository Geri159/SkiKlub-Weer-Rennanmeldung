<?php
/**
 * Öffentliche Rennübersicht: kommende Rennen mit Anmelde-Buttons.
 */
declare(strict_types=1);

require (require __DIR__ . '/app_root.php') . '/src/bootstrap.php';

$rennen = db()->query(
    'SELECT r.*,
            (SELECT COUNT(*) FROM teilnehmer t WHERE t.rennen_id = r.id) AS anzahl
       FROM rennen r
      WHERE r.datum >= CURDATE() - INTERVAL 60 DAY
      ORDER BY r.datum'
)->fetchAll();

seite_kopf('Anmeldung Skirennen');
?>
<h1>Anmeldung Skirennen</h1>
<p class="untertitel">Rennen auswählen und Teilnehmer:innen anmelden</p>

<?php if (!$rennen): ?>
  <div class="box">Zurzeit sind keine Rennen ausgeschrieben.</div>
<?php else: ?>
<div class="raster">
  <?php foreach ($rennen as $r):
      $status = anmeldung_status($r);
      $offen = $status === 'offen';
      $einzel = $r['typ'] !== 'team';
      $team = $r['typ'] !== 'einzel';
  ?>
  <div class="karte">
    <div class="meta">
      <span class="datum"><?= e(renntermin_text($r)) ?> · <?= e($r['ort']) ?></span>
      <span class="etikett"><?= e(RENNART_TEXT[$r['typ']] ?? $r['typ']) ?></span>
    </div>
    <div class="name"><?= e($r['name']) ?></div>
    <div class="hinweis">
      <?php if ($status === 'bald'): ?>Anmeldung ab <?= e(anmeldestart_text($r)) ?> · <?php endif; ?>Anmeldeschluss: <?= e(anmeldeschluss_text($r)) ?> · <?= (int) $r['anzahl'] ?> angemeldet
    </div>
    <?php if ($team): ?>
      <div class="hinweis">Mannschaft: <?= (int) $r['mannschaft_groesse'] ?> Fahrer, die <?= (int) $r['mannschaft_wertung'] ?> besten Zeiten zählen</div>
    <?php endif; ?>
    <div class="knoepfe">
      <?php if ($offen && $einzel): ?>
        <a class="btn" href="anmelden.php?rennen=<?= (int) $r['id'] ?>&amp;art=einzel">Einzeln anmelden</a>
      <?php endif; ?>
      <?php if ($offen && $team): ?>
        <a class="<?= $einzel ? 'btn2' : 'btn' ?>" href="anmelden.php?rennen=<?= (int) $r['id'] ?>&amp;art=team">Mannschaft anmelden</a>
      <?php endif; ?>
      <?php if (!$offen): ?>
        <span class="klein"><?= $status === 'bald' ? 'Anmeldung noch nicht offen' : 'Anmeldung geschlossen' ?></span>
      <?php endif; ?>
      <?php if ((int) $r['anzahl'] > 0): ?>
        <a class="btn2" href="startliste.php?rennen=<?= (int) $r['id'] ?>">Startliste</a>
      <?php endif; ?>
      <?php if ((int) $r['ergebnisse_veroeffentlicht'] === 1 && is_file(__DIR__ . '/ergebnisse.php')): ?>
        <a class="btn2" href="ergebnisse.php?rennen=<?= (int) $r['id'] ?>">Ergebnisse</a>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php seite_fuss();

<?php
/**
 * Bestätigungsseite nach erfolgreicher Anmeldung (Daten kommen per Flash aus der Session).
 */
declare(strict_types=1);

require (require __DIR__ . '/app_root.php') . '/src/bootstrap.php';

$d = flash_get('danke');
$titel = is_array($d) ? (string) $d['titel'] : 'Danke!';
$text = is_array($d) ? (string) $d['text'] : 'Die Anmeldung ist eingegangen.';

seite_kopf('Anmeldung eingegangen');
?>
<div class="box" style="max-width:640px">
  <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#1E7A46" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M7 12.5l3.2 3L17 9"></path></svg>
  <h1 style="margin-top:12px"><?= e($titel) ?></h1>
  <p><?= e($text) ?></p>
  <p class="klein">Keine Mail bekommen? Bitte auch im Spam-Ordner nachsehen.</p>
  <div class="knoepfe">
    <?php if (is_array($d) && !empty($d['rennen'])): ?>
      <a class="btn" href="anmelden.php?rennen=<?= (int) $d['rennen'] ?>&amp;art=<?= e($d['art'] ?? 'einzel') ?>">Weitere Anmeldung</a>
    <?php endif; ?>
    <a class="btn2" href="index.php">Zur Rennübersicht</a>
  </div>
</div>
<?php seite_fuss();

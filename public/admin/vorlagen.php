<?php
/**
 * Rennvorlagen: Übersicht. Eine Vorlage enthält alle Einstellungen eines Rennens und seine Klassen,
 * aber keine Termine und keine Anmeldungen. Nur Administrator und Rennleiter.
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login('admin', 'rennleiter');
$vorlagen = vorlagen_liste();

admin_kopf('Vorlagen', $user, 'vorlagen');
?>
<div class="kopfzeile">
  <h1>Rennvorlagen</h1>
  <a class="btn2" href="vorlage.php">+ Neue Vorlage</a>
</div>
<p class="hinweis">Eine Vorlage enthält alle Einstellungen eines Rennens und seine eigenen Klassen, aber keine Termine und keine Anmeldungen.
  Mit „Neues Rennen daraus“ trägst du nur noch Datum und Anmeldezeiten ein; die Jahrgänge der Klassen werden auf das Rennjahr verschoben.
  Eine bestehende Vorlage aktualisierst du beim Rennen mit „Als Vorlage speichern“ oder hier mit „Bearbeiten“.</p>

<?php if (!$vorlagen): ?>
  <div class="box">Noch keine Vorlagen. Beim Bearbeiten eines Rennens unten auf „Als Vorlage speichern“ klicken oder eine neue Vorlage anlegen.</div>
<?php else: ?>
<div class="raster">
  <?php foreach ($vorlagen as $v): ?>
    <div class="karte">
      <div class="meta">
        <span class="datum">Vorlage · Saison <?= (int) $v['saison'] ?></span>
        <span class="etikett"><?= (int) $v['klassen'] ?> <?= (int) $v['klassen'] === 1 ? 'Klasse' : 'Klassen' ?></span>
      </div>
      <div class="name"><?= e($v['name']) ?></div>
      <div class="klein"><?= e(einstellungen_text($v)) ?></div>
      <?php if ($v['ort'] !== '' || $v['startzeit'] !== null): ?>
        <div class="klein grau"><?= e(trim($v['ort'] . (uhrzeit_format($v['startzeit']) !== '' ? ' · Start ' . uhrzeit_format($v['startzeit']) . ' Uhr' : ''), ' ·')) ?></div>
      <?php endif; ?>
      <div class="knoepfe">
        <a class="btn" href="rennen.php?vorlage=<?= (int) $v['id'] ?>">Neues Rennen daraus</a>
        <a class="btn2" href="vorlage.php?id=<?= (int) $v['id'] ?>">Bearbeiten</a>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php admin_fuss();

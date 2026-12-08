<?php
/**
 * Verwaltung: Rennliste links, gewähltes Rennen rechts mit Teilnehmern, Mannschafts- und Familienwertung.
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login();
$admin = $user['rolle'] === 'admin';

/* ---------- Aktionen (nur POST, nur Administrator) ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rennenId = (int) ($_POST['rennen'] ?? 0);
    $aktion = (string) ($_POST['aktion'] ?? '');
    $zurueck = 'index.php?rennen=' . $rennenId . '&tab=' . urlencode((string) ($_POST['tab'] ?? 'tn'));

    if (!$admin) {
        flash_set('fehler', 'Dafür fehlen die Rechte.');
        redirect($zurueck);
    }

    switch ($aktion) {
        case 'veroeffentlichen':
            $an = (int) ($_POST['wert'] ?? 0) === 1 ? 1 : 0;
            db()->prepare('UPDATE rennen SET ergebnisse_veroeffentlicht = ? WHERE id = ?')->execute([$an, $rennenId]);
            flash_set('ok', $an ? 'Die Ergebnisse sind jetzt auf der Homepage sichtbar.' : 'Die Ergebnisse sind auf der Homepage nicht mehr sichtbar.');
            break;

        case 'teilnehmer_loeschen':
            $stmt = db()->prepare('DELETE FROM teilnehmer WHERE id = ? AND rennen_id = ?');
            $stmt->execute([(int) ($_POST['id'] ?? 0), $rennenId]);
            flash_set('ok', $stmt->rowCount() ? 'Die Person wurde gelöscht.' : 'Die Person wurde nicht gefunden.');
            break;

        case 'mannschaft_loeschen':
            $stmt = db()->prepare('DELETE FROM mannschaft WHERE id = ? AND rennen_id = ?');
            $stmt->execute([(int) ($_POST['id'] ?? 0), $rennenId]);
            flash_set('ok', $stmt->rowCount() ? 'Die Mannschaft und ihre Mitglieder wurden gelöscht.' : 'Die Mannschaft wurde nicht gefunden.');
            break;

        default:
            flash_set('fehler', 'Unbekannte Aktion.');
    }
    redirect($zurueck);
}

/* ---------- Daten laden ---------- */

$alleRennen = db()->query(
    'SELECT r.id, r.name, r.datum, r.typ,
            (SELECT COUNT(*) FROM teilnehmer t WHERE t.rennen_id = r.id) AS anzahl
       FROM rennen r ORDER BY r.datum DESC'
)->fetchAll();

$rennenId = (int) ($_GET['rennen'] ?? 0);
if ($rennenId === 0 && $alleRennen) {
    // Standard: nächstes kommendes Rennen, sonst das neueste
    $kommend = array_filter($alleRennen, fn($r) => $r['datum'] >= date('Y-m-d'));
    $rennenId = $kommend ? (int) end($kommend)['id'] : (int) $alleRennen[0]['id'];
}
$rennen = $rennenId ? rennen_laden($rennenId) : null;

$tabs = ['tn' => 'Teilnehmer'];
if ($rennen && $rennen['typ'] !== 'einzel') {
    $tabs['team'] = 'Mannschaftswertung';
}
$tabs['fam'] = 'Familienwertung';
$tab = (string) ($_GET['tab'] ?? 'tn');
if (!isset($tabs[$tab])) {
    $tab = 'tn';
}

$teilnehmer = $rennen ? teilnehmer_liste($rennen) : [];
$mannschaftIds = [];
if ($rennen) {
    $stmt = db()->prepare('SELECT name, id FROM mannschaft WHERE rennen_id = ?');
    $stmt->execute([$rennen['id']]);
    $mannschaftIds = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

admin_kopf('Rennen', $user, 'rennen');
?>
<div class="kopfzeile">
  <h1>Rennen</h1>
  <?php if ($admin): ?><a class="btn" href="rennen.php">+ Neues Rennen</a><?php endif; ?>
</div>

<?php if (!$alleRennen): ?>
  <div class="box">Noch keine Rennen angelegt.</div>
<?php else: ?>
<div class="spalten">
  <nav class="spalte-liste" aria-label="Rennen">
    <?php foreach ($alleRennen as $r): ?>
      <a class="rennen-link<?= (int) $r['id'] === $rennenId ? ' aktiv' : '' ?>" href="index.php?rennen=<?= (int) $r['id'] ?>">
        <strong><?= e($r['name']) ?></strong>
        <span class="klein"><?= e(datum_format($r['datum'])) ?> · <?= e(RENNART_TEXT[$r['typ']] ?? '') ?> · <?= (int) $r['anzahl'] ?> TN</span>
      </a>
    <?php endforeach; ?>
  </nav>

  <section class="spalte-inhalt box">
  <?php if (!$rennen): ?>
    <p>Rennen nicht gefunden.</p>
  <?php else:
      $veroeff = (int) $rennen['ergebnisse_veroeffentlicht'] === 1;
      $mitZeit = count(array_filter($teilnehmer, 'hat_zeit'));
  ?>
    <div class="kopfzeile">
      <div>
        <h2 style="font-size:20px;margin:0"><?= e($rennen['name']) ?></h2>
        <div class="hinweis">
          <?= e(datum_format($rennen['datum'])) ?> · <?= e($rennen['ort']) ?> · <?= e(RENNART_TEXT[$rennen['typ']] ?? '') ?>
          <?php if ($rennen['typ'] !== 'einzel'): ?>(<?= (int) $rennen['mannschaft_groesse'] ?> Fahrer, <?= (int) $rennen['mannschaft_wertung'] ?> gewertet)<?php endif; ?>
          · Anmeldeschluss <?= e(datum_format($rennen['anmeldeschluss'] ?: $rennen['datum'])) ?>
        </div>
        <div class="hinweis"><?= count($teilnehmer) ?> Teilnehmer:innen · <?= $mitZeit ?> mit Zeit</div>
      </div>
      <div class="knoepfe">
        <span class="status-veroeff <?= $veroeff ? 'ja' : 'nein' ?>">Ergebnisse <?= $veroeff ? 'veröffentlicht' : 'nicht veröffentlicht' ?></span>
        <?php if ($admin): ?>
          <a class="btn2" href="rennen.php?id=<?= (int) $rennen['id'] ?>">Rennen bearbeiten</a>
          <?= post_button('index.php', ['aktion' => 'veroeffentlichen', 'rennen' => $rennen['id'], 'wert' => $veroeff ? 0 : 1, 'tab' => $tab],
              $veroeff ? 'Veröffentlichung zurückziehen' : 'Ergebnisse veröffentlichen', $veroeff ? 'btn2' : 'btn') ?>
        <?php endif; ?>
        <?php if (is_file(__DIR__ . '/import.php')): ?>
          <a class="btn2" href="import.php?rennen=<?= (int) $rennen['id'] ?>">Zeiten importieren</a>
        <?php endif; ?>
        <?php if (is_file(__DIR__ . '/export.php')): ?>
          <a class="btn" style="background:#1E7A46;border-color:#1E7A46" href="export.php?rennen=<?= (int) $rennen['id'] ?>">Excel exportieren</a>
        <?php endif; ?>
      </div>
    </div>

    <nav class="reiter" aria-label="Ansicht">
      <?php foreach ($tabs as $k => $label): ?>
        <a class="<?= $k === $tab ? 'btn' : 'btn2' ?>" href="index.php?rennen=<?= (int) $rennen['id'] ?>&amp;tab=<?= $k ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>

    <?php if ($tab === 'tn'): ?>
      <?php if (!$teilnehmer): ?>
        <p>Noch keine Anmeldungen.</p>
      <?php else: ?>
      <div class="tabelle-box">
        <table class="liste">
          <thead><tr><th>ID</th><th>Nachname</th><th>Vorname</th><th>Jg.</th><th>Kat.</th><th>Klasse</th><th>Mannschaft</th><th>Familie</th><th class="zahl">Zeit</th><th>E-Mail</th><?php if ($admin): ?><th></th><?php endif; ?></tr></thead>
          <tbody>
          <?php foreach ($teilnehmer as $t): ?>
            <tr>
              <td class="klein"><?= (int) $t['id'] ?></td>
              <td><strong><?= e($t['nachname']) ?></strong></td>
              <td><?= e($t['vorname']) ?></td>
              <td><?= (int) $t['geburtsjahr'] ?></td>
              <td><?= e($t['kategorie']) ?></td>
              <td><?= e($t['klasse']) ?></td>
              <td><?= e($t['mannschaft'] ?? '–') ?></td>
              <td><?= (int) $t['familienwertung'] === 1 ? e($t['familie'] ?: 'ja') : 'nein' ?></td>
              <td class="zahl"><?= e(zeit_oder_status($t)) ?></td>
              <td class="klein"><?= e($t['email']) ?></td>
              <?php if ($admin): ?>
              <td><?= post_button('index.php', ['aktion' => 'teilnehmer_loeschen', 'rennen' => $rennen['id'], 'id' => $t['id'], 'tab' => 'tn'],
                  'Löschen', 'btn2 btn-klein gefahr',
                  $t['mannschaft'] ? "{$t['vorname']} {$t['nachname']} löschen? Die Mannschaft „{$t['mannschaft']}“ hat danach eine Person weniger."
                                   : "{$t['vorname']} {$t['nachname']} wirklich löschen?") ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>

    <?php elseif ($tab === 'team' || $tab === 'fam'):
        $liste = $tab === 'team' ? mannschaftswertung($rennen, $teilnehmer) : familienwertung($rennen, $teilnehmer);
        $n = $tab === 'team' ? (int) $rennen['mannschaft_wertung'] : (int) $rennen['familie_wertung'];
    ?>
      <?php if (!$liste): ?>
        <p>Noch keine <?= $tab === 'team' ? 'Mannschaften' : 'Familien' ?> angemeldet.</p>
      <?php else: ?>
      <div class="tabelle-box">
        <table class="liste">
          <thead><tr><th>Rang</th><th><?= $tab === 'team' ? 'Mannschaft' : 'Familie' ?></th><th>Mitglieder (Zeit)</th><th class="zahl">Summe</th><?php if ($admin && $tab === 'team'): ?><th></th><?php endif; ?></tr></thead>
          <tbody>
          <?php foreach ($liste as $g): ?>
            <tr>
              <td><strong><?= $g['rang'] ? (int) $g['rang'] . '.' : '–' ?></strong></td>
              <td><strong><?= e($g['name']) ?></strong></td>
              <td class="umbruch"><?= e(implode(', ', array_map(fn($t) => $t['vorname'] . ' ' . $t['nachname'] . ' (' . zeit_oder_status($t) . ')', $g['alle']))) ?></td>
              <td class="zahl"><?= $g['ok'] ? e(zeit_format($g['summe'])) : 'nicht gewertet' ?></td>
              <?php if ($admin && $tab === 'team'): ?>
              <td><?= isset($mannschaftIds[$g['name']]) ? post_button('index.php', ['aktion' => 'mannschaft_loeschen', 'rennen' => $rennen['id'], 'id' => $mannschaftIds[$g['name']], 'tab' => 'team'],
                  'Löschen', 'btn2 btn-klein gefahr', "Mannschaft „{$g['name']}“ mit allen Mitgliedern löschen?") : '' ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="klein">Wertung: Summe der <?= $n ?> besten Zeiten. Weniger als <?= $n ?> Zeiten = nicht gewertet.</p>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
  </section>
</div>
<?php endif; ?>
<?php admin_fuss();

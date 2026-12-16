<?php
/**
 * Verwaltung: Rennliste links, gewähltes Rennen rechts mit Teilnehmern, Mannschafts- und Familienwertung.
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login();
$rennenVerwalten = darf_rennen_verwalten($user); // Administrator oder Rennleiter

/* ---------- Aktionen (nur POST; Nenngeld alle Rollen, sonst nur Administrator und Rennleiter) ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rennenId = (int) ($_POST['rennen'] ?? 0);
    $aktion = (string) ($_POST['aktion'] ?? '');
    $zurueck = 'index.php?rennen=' . $rennenId . '&tab=' . urlencode((string) ($_POST['tab'] ?? 'tn'));

    // Nenngeld dürfen Administratoren und Auswerter abhaken (z. B. im Rennbüro)
    if ($aktion === 'nenngeld') {
        $art = (string) ($_POST['art'] ?? '');
        $tabelle = $art === 'mannschaft' ? 'mannschaft' : 'teilnehmer';
        $bezahlt = (int) ($_POST['wert'] ?? 0) === 1;
        $sql = "UPDATE $tabelle SET bezahlt_am = " . ($bezahlt ? 'NOW()' : 'NULL') . ' WHERE id = ? AND rennen_id = ?'
            . ($tabelle === 'teilnehmer' ? ' AND mannschaft_id IS NULL' : '');
        $stmt = db()->prepare($sql);
        $stmt->execute([(int) ($_POST['id'] ?? 0), $rennenId]);
        if ($stmt->rowCount()) {
            app_log('app.log', "Nenngeld $tabelle " . (int) $_POST['id'] . ' ' . ($bezahlt ? 'bezahlt' : 'offen') . " ({$user['benutzername']})");
        }
        redirect($zurueck . '#' . ($tabelle === 'mannschaft' ? 'm' : 't') . (int) ($_POST['id'] ?? 0));
    }

    if (!$rennenVerwalten) {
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
if ($rennen && mit_familienwertung($rennen)) {
    $tabs['fam'] = 'Familienwertung';
}
$tab = (string) ($_GET['tab'] ?? 'tn');
if (!isset($tabs[$tab])) {
    $tab = 'tn';
}

$teilnehmer = $rennen ? teilnehmer_liste($rennen) : [];
$mannschaftIds = [];
$mannschaftBezahlt = [];
if ($rennen) {
    $stmt = db()->prepare('SELECT name, id, bezahlt_am FROM mannschaft WHERE rennen_id = ?');
    $stmt->execute([$rennen['id']]);
    $mannschaftBezahlt = [];
    foreach ($stmt->fetchAll() as $m) {
        $mannschaftIds[$m['name']] = (int) $m['id'];
        $mannschaftBezahlt[$m['name']] = $m['bezahlt_am'] !== null;
    }
}

admin_kopf('Rennen', $user, 'rennen');
?>
<div class="kopfzeile">
  <h1>Rennen</h1>
  <?php if ($rennenVerwalten): ?>
    <div class="knoepfe" style="margin:0">
      <a class="btn" href="vorlagen.php">+ Neues Rennen aus Vorlage</a>
      <a class="btn2" href="rennen.php">+ Neues Rennen (leer)</a>
    </div>
  <?php endif; ?>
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
    <div class="rennen-kopf">
      <h2><?= e($rennen['name']) ?></h2>
      <div class="hinweis">
        <?= e(renntermin_text($rennen)) ?> · <?= e($rennen['ort']) ?> · <?= e(RENNART_TEXT[$rennen['typ']] ?? '') ?>
        <?php if ($rennen['typ'] !== 'einzel'): ?>(<?= e(mannschaft_groesse_text($rennen)) ?>, <?= (int) $rennen['mannschaft_wertung'] ?> gewertet<?= mannschaft_nach_klasse($rennen) ? ', je Klasse' : '' ?><?= mit_verein($rennen) ? ', mit Verein' : '' ?>)
        <?php if (!mit_einzelwertung($rennen)): ?>· ohne Einzelwertung<?php endif; ?><?php endif; ?>
        · <?= mit_familienwertung($rennen) ? 'mit Familienwertung' : 'ohne Familienwertung' ?>
        <?php if (mit_snowboard($rennen)): ?>· mit Snowboard<?= $rennen['typ'] !== 'einzel' && !snowboard_in_mannschaft($rennen) ? ' (nicht in Mannschaften)' : '' ?><?php endif; ?>
        <?php if (anmeldestart_text($rennen) !== ''): ?>· Anmeldestart <?= e(anmeldestart_text($rennen)) ?><?php endif; ?>
        · Anmeldeschluss <?= e(anmeldeschluss_text($rennen)) ?>
      </div>
      <?php
        $einzel = array_filter($teilnehmer, fn($t) => empty($t['mannschaft_id']));
        $einzelBez = count(array_filter($einzel, 'nenngeld_bezahlt'));
        $mBez = count(array_filter($mannschaftBezahlt));
      ?>
      <div class="hinweis"><?= count($teilnehmer) ?> Teilnehmer:innen · <?= $mitZeit ?> mit Zeit
        · Nenngeld bezahlt: <?= $einzelBez ?> von <?= count($einzel) ?> Einzel<?php if ($mannschaftBezahlt): ?>, <?= $mBez ?> von <?= count($mannschaftBezahlt) ?> Mannschaften<?php endif; ?></div>
    </div>

    <div class="werkzeugleiste">
      <div class="gruppe-links">
        <span class="status-veroeff <?= $veroeff ? 'ja' : 'nein' ?>"><?= $veroeff ? '● Ergebnisse veröffentlicht' : '○ Ergebnisse nicht veröffentlicht' ?></span>
        <?php if ($rennenVerwalten): ?>
          <?= post_button('index.php', ['aktion' => 'veroeffentlichen', 'rennen' => $rennen['id'], 'wert' => $veroeff ? 0 : 1, 'tab' => $tab],
              $veroeff ? 'Zurückziehen' : 'Veröffentlichen', $veroeff ? 'btn2' : 'btn') ?>
        <?php endif; ?>
      </div>
      <div class="gruppe-rechts">
        <?php if ($rennenVerwalten): ?>
          <a class="btn2" href="rennen.php?id=<?= (int) $rennen['id'] ?>">Bearbeiten</a>
          <a class="btn2" href="klassen.php?rennen=<?= (int) $rennen['id'] ?>">Klassen</a>
        <?php endif; ?>
        <?php if (is_file(__DIR__ . '/import.php')): ?>
          <a class="btn2" href="import.php?rennen=<?= (int) $rennen['id'] ?>">Zeiten/Startnr. importieren</a>
        <?php endif; ?>
        <?php if (is_file(__DIR__ . '/export.php')): ?>
          <a class="btn btn-gruen" href="export.php?rennen=<?= (int) $rennen['id'] ?>">Excel exportieren</a>
        <?php endif; ?>
      </div>
    </div>

    <?php $ohneKlasse = count(array_filter($teilnehmer, fn($t) => $t['klasse'] === '–')); ?>
    <?php if ($ohneKlasse): ?>
      <div class="meldung" style="background:#FFF6DB;border:1px solid #E6C96A;color:#5C4500;margin-top:12px">
        <?= $ohneKlasse ?> Person(en) passen in keine Klasse (Klasse „–“).
        <?php if ($rennenVerwalten): ?><a href="klassen.php?rennen=<?= (int) $rennen['id'] ?>">Klassen dieses Rennens prüfen</a><?php endif; ?>
      </div>
    <?php endif; ?>

    <nav class="reiter" aria-label="Ansicht">
      <?php foreach ($tabs as $k => $label): ?>
        <a class="<?= $k === $tab ? 'btn' : 'btn2' ?>" href="index.php?rennen=<?= (int) $rennen['id'] ?>&amp;tab=<?= $k ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>

    <?php if ($tab === 'tn'): ?>
      <?php if (!$teilnehmer): ?>
        <p>Noch keine Anmeldungen.</p>
      <?php else: ?>
      <div class="such-zeile">
        <label class="feld such-feld">Suchen<input class="eingabe" type="search" data-filter="tn-tabelle" placeholder="Name, Wohnort, Mannschaft, Familie, Klasse …" autocomplete="off"></label>
        <span class="klein" data-treffer="tn-tabelle"></span>
      </div>
      <div class="tabelle-box tabelle-hoch">
        <table class="liste streifen sortierbar" id="tn-tabelle">
          <thead><tr>
            <th data-typ="zahl" class="zahl">ID</th>
            <th data-typ="zahl" class="zahl" title="Startnummer (aus der Zeitnehmung, per Excel-Import)">Startnr.</th>
            <th data-typ="text">Name</th>
            <th data-typ="zahl">Jg.</th>
            <th data-typ="text">Wohnort</th>
            <th data-typ="text">Kat.</th>
            <th data-typ="text">Klasse</th>
            <th data-typ="text">Mannschaft</th>
            <?php if (mit_familienwertung($rennen)): ?><th data-typ="text">Familie</th><?php endif; ?>
            <th data-typ="zahl" class="zahl">Zeit</th>
            <th data-typ="text">Nenngeld</th>
            <?php if ($rennenVerwalten): ?><th class="ohne-sort"><span class="sr-only">Aktion</span></th><?php endif; ?>
          </tr></thead>
          <tbody>
          <?php foreach ($teilnehmer as $t):
              $sortZeit = hat_zeit($t) ? sprintf('%.2f', $t['zeit']) : (($t['status'] ?? null) ? '90000' : '99999');
          ?>
            <tr id="t<?= (int) $t['id'] ?>">
              <td class="zahl grau"><?= (int) $t['id'] ?></td>
              <td class="zahl" data-sort="<?= $t['startnummer'] !== null ? (int) $t['startnummer'] : 99999 ?>"><?= $t['startnummer'] !== null ? (int) $t['startnummer'] : '<span class="grau">–</span>' ?></td>
              <td data-sort="<?= e($t['nachname'] . ' ' . $t['vorname']) ?>">
                <strong><?= e($t['nachname']) ?></strong> <?= e($t['vorname']) ?>
                <div class="unterzeile"><?= e($t['email']) ?><?= ($t['handy'] ?? '') !== '' ? ' · ' . e($t['handy']) : '' ?></div>
              </td>
              <td><?= (int) $t['geburtsjahr'] ?></td>
              <td><?= e($t['wohnort'] ?? '') ?></td>
              <td><?= e($t['kategorie']) ?></td>
              <td><?= e($t['klasse']) ?></td>
              <td><?= e($t['mannschaft'] ?? '') ?><?php if (($t['mannschaft_verein'] ?? '') !== ''): ?><div class="unterzeile"><?= e($t['mannschaft_verein']) ?></div><?php endif; ?></td>
              <?php if (mit_familienwertung($rennen)): ?><td><?= (int) $t['familienwertung'] === 1 ? e($t['familie'] ?: 'Familie ' . $t['nachname']) : '' ?></td><?php endif; ?>
              <td class="zahl" data-sort="<?= $sortZeit ?>"><?= hat_zeit($t) || ($t['status'] ?? null) ? e(zeit_oder_status($t)) : '<span class="grau">–</span>' ?></td>
              <td data-sort="<?= nenngeld_bezahlt($t) ? 'bezahlt' : 'offen' ?>">
                <?php if (!empty($t['mannschaft_id'])): ?>
                  <span class="<?= nenngeld_bezahlt($t) ? 'nenngeld-ok' : 'nenngeld-offen' ?>" title="Nenngeld wird je Mannschaft bezahlt"><?= nenngeld_bezahlt($t) ? '✓ bezahlt' : 'offen' ?> <span class="grau">(Mannschaft)</span></span>
                <?php else: ?>
                  <?= nenngeld_knopf('teilnehmer', (int) $t['id'], (int) $rennen['id'], nenngeld_bezahlt($t), $t['vorname'] . ' ' . $t['nachname']) ?>
                <?php endif; ?>
              </td>
              <?php if ($rennenVerwalten): ?>
              <td class="aktion"><a class="btn-icon bearbeiten" href="anmeldung.php?teilnehmer=<?= (int) $t['id'] ?>" title="<?= e("{$t['vorname']} {$t['nachname']} bearbeiten") ?>" aria-label="<?= e("{$t['vorname']} {$t['nachname']} bearbeiten") ?>"><?= ICON_BEARBEITEN ?></a><?= post_button('index.php', ['aktion' => 'teilnehmer_loeschen', 'rennen' => $rennen['id'], 'id' => $t['id'], 'tab' => 'tn'],
                  "{$t['vorname']} {$t['nachname']} löschen", 'btn-icon',
                  $t['mannschaft'] ? "{$t['vorname']} {$t['nachname']} löschen? Die Mannschaft „{$t['mannschaft']}“ hat danach eine Person weniger."
                                   : "{$t['vorname']} {$t['nachname']} wirklich löschen?", ICON_LOESCHEN) ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="klein">Zum Sortieren auf einen Spaltenkopf klicken, noch einmal klicken dreht die Reihenfolge um.</p>
      <?php endif; ?>

    <?php elseif ($tab === 'team' || $tab === 'fam'):
        $wertungen = $tab === 'team' ? mannschaftswertungen($rennen, $teilnehmer) : ['' => familienwertung($rennen, $teilnehmer)];
        $n = $tab === 'team' ? (int) $rennen['mannschaft_wertung'] : (int) $rennen['familie_wertung'];
        $mitVerein = $tab === 'team' && mit_verein($rennen);
    ?>
      <?php if (!array_filter($wertungen)): ?>
        <p>Noch keine <?= $tab === 'team' ? 'Mannschaften' : 'Familien' ?> angemeldet.</p>
      <?php else: ?>
      <?php foreach ($wertungen as $klasse => $liste): ?>
      <?php if ($klasse !== ''): ?><h3 style="margin:18px 0 8px">Klasse <?= e($klasse) ?></h3><?php endif; ?>
      <div class="tabelle-box">
        <table class="liste streifen">
          <thead><tr><th>Rang</th><th><?= $tab === 'team' ? 'Mannschaft' : 'Familie' ?></th><th>Mitglieder (Zeit)</th><th class="zahl">Summe</th><?php if ($tab === 'team'): ?><th>Nenngeld</th><?php endif; ?><?php if ($rennenVerwalten && $tab === 'team'): ?><th></th><?php endif; ?></tr></thead>
          <tbody>
          <?php foreach ($liste as $g): ?>
            <tr>
              <td><strong><?= $g['rang'] ? (int) $g['rang'] . '.' : '–' ?></strong></td>
              <td><strong><?= e($g['name']) ?></strong><?php if ($mitVerein && ($g['alle'][0]['mannschaft_verein'] ?? '') !== ''): ?><div class="unterzeile"><?= e($g['alle'][0]['mannschaft_verein']) ?></div><?php endif; ?></td>
              <td class="umbruch"><?= e(implode(', ', array_map(fn($t) => $t['vorname'] . ' ' . $t['nachname'] . ' (' . zeit_oder_status($t) . ')', $g['alle']))) ?></td>
              <td class="zahl"><?= $g['ok'] ? e(zeit_format($g['summe'])) : 'nicht gewertet' ?></td>
              <?php if ($tab === 'team'): ?>
              <td id="m<?= (int) ($mannschaftIds[$g['name']] ?? 0) ?>"><?= isset($mannschaftIds[$g['name']])
                  ? nenngeld_knopf('mannschaft', $mannschaftIds[$g['name']], (int) $rennen['id'], $mannschaftBezahlt[$g['name']], 'Mannschaft ' . $g['name']) : '' ?></td>
              <?php endif; ?>
              <?php if ($rennenVerwalten && $tab === 'team'): ?>
              <td class="aktion"><?php if (isset($mannschaftIds[$g['name']])): ?><a class="btn-icon bearbeiten" href="anmeldung.php?mannschaft=<?= $mannschaftIds[$g['name']] ?>" title="<?= e("Mannschaft {$g['name']} bearbeiten") ?>" aria-label="<?= e("Mannschaft {$g['name']} bearbeiten") ?>"><?= ICON_BEARBEITEN ?></a><?php endif; ?><?= isset($mannschaftIds[$g['name']]) ? post_button('index.php', ['aktion' => 'mannschaft_loeschen', 'rennen' => $rennen['id'], 'id' => $mannschaftIds[$g['name']], 'tab' => 'team'],
                  "Mannschaft {$g['name']} löschen", 'btn-icon', "Mannschaft „{$g['name']}“ mit allen Mitgliedern löschen?", ICON_LOESCHEN) : '' ?></td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endforeach; ?>
      <p class="klein">Wertung: Summe der <?= $n ?> besten Zeiten. Weniger als <?= $n ?> Zeiten = nicht gewertet.<?= $tab === 'team' && mannschaft_nach_klasse($rennen) ? ' Jede Mannschaft startet in der höchsten Klasse ihrer Mitglieder.' : '' ?></p>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
  </section>
</div>
<?php endif; ?>
<?php admin_fuss();

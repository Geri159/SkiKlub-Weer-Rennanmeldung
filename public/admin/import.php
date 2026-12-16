<?php
/**
 * Zeiten und Startnummern aus der exportierten Excel-Datei importieren: hochladen → Vorschau mit Prüfung → übernehmen.
 * Die Startnummern vergibt das Zeitnehmungsprogramm; sie stehen in der Spalte "Startnr.".
 * Für Administratoren und Auswerter.
 */
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\IOFactory;

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login();

$rennenId = (int) ($_POST['rennen'] ?? $_GET['rennen'] ?? 0);
$rennen = rennen_laden($rennenId);
if ($rennen === null) {
    flash_set('fehler', 'Rennen nicht gefunden.');
    redirect('index.php');
}
$zurueck = 'index.php?rennen=' . $rennenId;
$fehler = null;

/* ---------- Übernehmen ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'uebernehmen') {
    csrf_check();
    $daten = $_SESSION['import'][$rennenId] ?? null;
    if (!is_array($daten) || !hash_equals($daten['token'], (string) ($_POST['token'] ?? ''))) {
        flash_set('fehler', 'Die Vorschau ist abgelaufen. Bitte die Datei noch einmal hochladen.');
        redirect('import.php?rennen=' . $rennenId);
    }
    $pdo = db();
    $stmtZeit = $pdo->prepare('UPDATE teilnehmer SET zeit = ?, status = ? WHERE id = ? AND rennen_id = ?');
    $stmtNr = $pdo->prepare('UPDATE teilnehmer SET startnummer = ? WHERE id = ? AND rennen_id = ?');
    $anzahl = 0;
    $nummern = 0;
    $pdo->beginTransaction();
    foreach ($daten['zeilen'] as $e) {
        if ($e['ok'] && !empty($e['zeit_aendern'])) {
            $stmtZeit->execute([$e['neu']['zeit'], $e['neu']['status'], $e['id'], $rennenId]);
            $anzahl++;
        }
        if ($e['ok'] && !empty($e['nr_aendern'])) {
            $stmtNr->execute([$e['nr_neu'], $e['id'], $rennenId]);
            $nummern++;
        }
    }
    $pdo->commit();
    unset($_SESSION['import'][$rennenId]);
    app_log('app.log', "Import Rennen $rennenId: $anzahl Zeiten, $nummern Startnummern von {$user['benutzername']} ({$daten['datei']})");
    $teile = [];
    if ($anzahl || !$nummern) {
        $teile[] = $anzahl === 1 ? '1 Zeit' : "$anzahl Zeiten";
    }
    if ($nummern) {
        $teile[] = $nummern === 1 ? '1 Startnummer' : "$nummern Startnummern";
    }
    flash_set('ok', implode(' und ', $teile) . ' übernommen.' . ($anzahl ? ' Die Wertungen sind neu berechnet.' : ''));
    redirect($zurueck);
}

/* ---------- Hochladen und prüfen ---------- */

$vorschau = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aktion'] ?? '') === 'hochladen') {
    csrf_check();
    $f = $_FILES['datei'] ?? null;
    if (!class_exists(IOFactory::class)) {
        $fehler = 'PhpSpreadsheet fehlt. Bitte im Projektordner "composer install --no-dev" ausführen.';
    } elseif (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $fehler = 'Bitte eine Excel-Datei auswählen.';
    } elseif ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        $fehler = 'Die Datei konnte nicht hochgeladen werden (Fehler ' . (int) $f['error'] . ').';
    } elseif ($f['size'] > 5 * 1024 * 1024) {
        $fehler = 'Die Datei ist größer als 5 MB.';
    } elseif (strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
        $fehler = 'Bitte die exportierte .xlsx-Datei verwenden (kein .xls oder .csv).';
    } else {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $ss = $reader->load($f['tmp_name']);

            $info = $ss->getSheetByName('Info');
            $dateiRennen = $info ? (int) $info->getCell('B5')->getValue() : 0;
            $blatt = $ss->getSheetByName('Teilnehmer');

            if ($blatt === null) {
                $fehler = 'In der Datei fehlt das Blatt "Teilnehmer". Bitte die exportierte Datei verwenden.';
            } elseif ($dateiRennen !== 0 && $dateiRennen !== $rennenId) {
                $fehler = "Die Datei gehört zu einem anderen Rennen (Rennen-ID $dateiRennen). Bitte beim richtigen Rennen importieren.";
            } else {
                $daten = $blatt->toArray(null, false, false, false);
                $kopf = array_map(fn($v) => mb_strtolower(trim((string) $v)), $daten[0] ?? []);
                $spId = array_search('id', $kopf, true);
                $spZeit = array_search('zeit', $kopf, true);
                $spNr = false;   // Startnummer (optional)
                foreach (['startnr.', 'startnr', 'startnummer', 'stnr.', 'stnr'] as $titel) {
                    if ($spNr === false) {
                        $spNr = array_search($titel, $kopf, true);
                    }
                }
                if ($spId === false || ($spZeit === false && $spNr === false)) {
                    $fehler = 'Die Spalte "ID" und die Spalte "Zeit" oder "Startnr." wurden in der ersten Zeile nicht gefunden.';
                } else {
                    $zeilen = [];
                    foreach (array_slice($daten, 1, null, true) as $i => $r) {
                        $zeilen[$i + 1] = ['id' => $r[$spId] ?? null, 'zeit' => $spZeit !== false ? ($r[$spZeit] ?? null) : null];
                        if ($spNr !== false) {
                            $zeilen[$i + 1]['startnr'] = $r[$spNr] ?? null;
                        }
                    }
                    $vorschau = import_pruefen($zeilen, teilnehmer_nach_id($rennenId));
                    $_SESSION['import'][$rennenId] = [
                        'token'  => bin2hex(random_bytes(16)),
                        'datei'  => basename((string) $f['name']),
                        'zeilen' => $vorschau,
                        'mit_nr' => $spNr !== false,
                    ];
                }
            }
        } catch (Throwable $ex) {
            app_log('app.log', 'Zeit-Import: Datei nicht lesbar: ' . $ex->getMessage());
            $fehler = 'Die Datei konnte nicht gelesen werden. Ist es die exportierte .xlsx-Datei?';
        }
    }
}

admin_kopf('Zeiten und Startnummern importieren', $user, 'rennen');
?>
<p><a class="btn2" href="<?= e($zurueck) ?>">← Zurück zum Rennen</a></p>
<h1 style="font-size:26px">Zeiten und Startnummern importieren: <?= e($rennen['name']) ?></h1>

<?php if ($fehler): ?><div class="meldung fehler" role="alert"><?= e($fehler) ?></div><?php endif; ?>

<?php if ($vorschau === null): ?>
<div class="box">
  <ol style="margin:0 0 16px;padding-left:20px">
    <li>In der Verwaltung mit „Excel exportieren“ die Liste holen.</li>
    <li>Im Blatt „Teilnehmer“ die Spalte „Zeit“ ausfüllen, z. B. <strong>0:58,42</strong> – oder <strong>DNF</strong>, <strong>DNS</strong>, <strong>DSQ</strong>.
      Die Startnummern aus der Zeitnehmung kommen in die Spalte „Startnr.“. Die Spalte „ID“ nicht verändern. Leere Zellen bleiben unverändert.</li>
    <li>Datei hier hochladen, Vorschau prüfen und übernehmen.</li>
  </ol>
  <form method="post" action="import.php" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="rennen" value="<?= $rennenId ?>">
    <input type="hidden" name="aktion" value="hochladen">
    <div class="felder">
      <label class="feld">Excel-Datei (.xlsx, max. 5 MB)<input class="eingabe" type="file" name="datei" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required></label>
    </div>
    <p><button class="btn" type="submit">Hochladen und prüfen</button></p>
  </form>
</div>
<?php else:
    $ok = count(array_filter($vorschau, fn($e) => $e['ok'] && $e['aendern']));
    $okZeit = count(array_filter($vorschau, fn($e) => $e['ok'] && $e['zeit_aendern']));
    $okNr = count(array_filter($vorschau, fn($e) => $e['ok'] && $e['nr_aendern']));
    $fehlerhaft = count(array_filter($vorschau, fn($e) => !$e['ok']));
    $daten = $_SESSION['import'][$rennenId];
    $mitNr = !empty($daten['mit_nr']);
?>
<div class="box">
  <p><strong><?= e($daten['datei']) ?></strong> · <?= $okZeit ?> Zeiten<?= $mitNr ? ' und ' . $okNr . ' Startnummern' : '' ?> werden übernommen<?php if ($fehlerhaft): ?> · <span style="color:#A61B1B;font-weight:600"><?= $fehlerhaft ?> Zeilen mit Fehler</span><?php endif; ?></p>
  <div class="tabelle-box">
    <table class="liste">
      <thead><tr><th>Zeile</th><th>ID</th><th>Name</th><?php if ($mitNr): ?><th class="zahl">Startnr. bisher</th><th class="zahl">Startnr. in Datei</th><?php endif; ?><th class="zahl">Zeit bisher</th><th class="zahl">Zeit in Datei</th><th>Prüfung</th></tr></thead>
      <tbody>
      <?php foreach ($vorschau as $e): ?>
        <tr>
          <td class="klein"><?= (int) $e['zeile'] ?></td>
          <td><?= e($e['id']) ?></td>
          <td><?= e($e['name']) ?></td>
          <?php if ($mitNr): ?><td class="zahl"><?= e($e['nr_bisher']) ?></td><td class="zahl"><?= e($e['nr_roh']) ?></td><?php endif; ?>
          <td class="zahl"><?= e($e['bisher']) ?></td>
          <td class="zahl"><?= e($e['roh']) ?></td>
          <td class="umbruch" style="font-weight:600;color:<?= !$e['ok'] ? '#A61B1B' : ($e['aendern'] ? '#1E6B3E' : '#5A5E57') ?>"><?= e($e['meldung']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="klein">Zeilen mit Fehler werden nicht übernommen. Datei korrigieren und einfach noch einmal hochladen.</p>
  <div class="knoepfe">
    <?php if ($ok > 0): ?>
    <form method="post" action="import.php" class="inline">
      <?= csrf_field() ?>
      <input type="hidden" name="rennen" value="<?= $rennenId ?>">
      <input type="hidden" name="aktion" value="uebernehmen">
      <input type="hidden" name="token" value="<?= e($daten['token']) ?>">
      <button class="btn" type="submit"><?= $ok === 1 ? '1 Änderung übernehmen' : $ok . ' Änderungen übernehmen' ?></button>
    </form>
    <?php endif; ?>
    <a class="btn2" href="import.php?rennen=<?= $rennenId ?>">Andere Datei</a>
    <a class="btn2" href="<?= e($zurueck) ?>">Abbrechen</a>
  </div>
</div>
<?php endif; ?>
<?php admin_fuss();

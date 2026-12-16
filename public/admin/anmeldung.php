<?php
/**
 * Anmeldung nachträglich korrigieren (Tippfehler usw.). Nur Administrator und Rennleiter.
 *   anmeldung.php?teilnehmer=ID  → Person bearbeiten (Name, Jahrgang, Kategorie, Ski/Snowboard, E-Mail, Wohnort, Handy, Familie)
 *   anmeldung.php?mannschaft=ID  → Mannschaft bearbeiten (Name, Verein/Körperschaft, E-Mail und Handynummer der Ansprechperson)
 * Zeiten, Nenngeld und die Zuordnung zur Mannschaft bleiben unverändert.
 * Funktioniert auch nach dem Anmeldeschluss.
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login('admin', 'rennleiter');

$tnId = (int) ($_POST['teilnehmer'] ?? $_GET['teilnehmer'] ?? 0);
$mId = (int) ($_POST['mannschaft'] ?? $_GET['mannschaft'] ?? 0);
$jahrMin = 1920;
$jahrMax = (int) date('Y');
$fehler = [];
$markiert = [];

/* ---------- Datensatz laden ---------- */

$tn = null;
$mannschaft = null;
if ($tnId) {
    $stmt = db()->prepare(
        'SELECT t.*, m.name AS mannschaft_name FROM teilnehmer t
           LEFT JOIN mannschaft m ON m.id = t.mannschaft_id
          WHERE t.id = ?'
    );
    $stmt->execute([$tnId]);
    $tn = $stmt->fetch() ?: null;
    $rennenId = $tn ? (int) $tn['rennen_id'] : 0;
} elseif ($mId) {
    $stmt = db()->prepare('SELECT * FROM mannschaft WHERE id = ?');
    $stmt->execute([$mId]);
    $mannschaft = $stmt->fetch() ?: null;
    $rennenId = $mannschaft ? (int) $mannschaft['rennen_id'] : 0;
}
$rennen = !empty($rennenId) ? rennen_laden($rennenId) : null;
if (!$rennen || (!$tn && !$mannschaft)) {
    flash_set('fehler', 'Die Anmeldung wurde nicht gefunden.');
    redirect('index.php');
}
$familie = mit_familienwertung($rennen);
// Verein/Körperschaft: wenn das Rennen ihn abfragt oder schon einer gespeichert ist
$mitVerein = $mannschaft && (mit_verein($rennen) || (string) $mannschaft['verein'] !== '');
// Auswahl Ski/Snowboard: wenn das Rennen sie anbietet (bei Mannschaften nur, wenn erlaubt) oder die Person schon Snowboard fährt
$snowboard = $tn && (ist_snowboard($tn) || (empty($tn['mannschaft_id']) ? mit_snowboard($rennen) : snowboard_in_mannschaft($rennen)));

/* ---------- Speichern ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if ($tn) {
        $p = person_pruefen($_POST, '', 'Angaben', true, $fehler, $markiert, $jahrMin, $jahrMax, $familie, $snowboard);
        if (!$fehler && schon_angemeldet($rennenId, $p, $tnId)) {
            $fehler[] = sprintf('%s %s (Jahrgang %s) ist für dieses Rennen schon angemeldet (andere Anmeldung).', $p['vorname'], $p['nachname'], $p['geburtsjahr']);
        }
        if (!$fehler) {
            $sql = 'UPDATE teilnehmer SET vorname = ?, nachname = ?, geburtsjahr = ?, kategorie = ?, sportgeraet = ?, email = ?, wohnort = ?, handy = ?';
            $werte = [$p['vorname'], $p['nachname'], (int) $p['geburtsjahr'], $p['kategorie'], $p['sportgeraet'], $p['email'], $p['wohnort'], $p['handy']];
            if ($familie) {
                // ohne Familienwertung beim Rennen bleiben gespeicherte Familiendaten unverändert
                $sql .= ', familienwertung = ?, familie = ?';
                $werte[] = $p['familienwertung'] ? 1 : 0;
                $werte[] = $p['familie'] !== '' ? $p['familie'] : null;
            }
            db()->prepare($sql . ' WHERE id = ?')->execute([...$werte, $tnId]);
            app_log('app.log', "Anmeldung geändert: Teilnehmer $tnId ({$tn['vorname']} {$tn['nachname']} → {$p['vorname']} {$p['nachname']}) von {$user['benutzername']}");
            flash_set('ok', "Die Anmeldung von {$p['vorname']} {$p['nachname']} wurde gespeichert.");
            redirect('index.php?rennen=' . $rennenId . '&tab=tn#t' . $tnId);
        }
        $werte = $_POST;
    } else {
        $name = feld($_POST, 'team_name');
        $teamVerein = $mitVerein ? feld($_POST, 'team_verein', 150) : (string) $mannschaft['verein'];
        $kontakt = mb_strtolower(feld($_POST, 'team_email', 190));
        if ($name === '') {
            $fehler[] = 'Mannschaftsname fehlt.';
            $markiert[] = 'team_name';
        }
        if (!filter_var($kontakt, FILTER_VALIDATE_EMAIL)) {
            $fehler[] = 'Bitte eine gültige E-Mail-Adresse der Ansprechperson angeben.';
            $markiert[] = 'team_email';
        }
        $kontaktHandy = handy_normal(feld($_POST, 'team_handy', 40));
        if ($kontaktHandy === null) {
            $fehler[] = 'Die Handynummer der Ansprechperson ist ungültig (nur Ziffern, Leerzeichen, + / -).';
            $markiert[] = 'team_handy';
        }
        if (!$fehler) {
            $stmt = db()->prepare('SELECT 1 FROM mannschaft WHERE rennen_id = ? AND name = ? AND id <> ?');
            $stmt->execute([$rennenId, $name, $mId]);
            if ($stmt->fetchColumn()) {
                $fehler[] = "Eine andere Mannschaft heißt bei diesem Rennen schon „{$name}“.";
                $markiert[] = 'team_name';
            }
        }
        if (!$fehler) {
            try {
                db()->prepare('UPDATE mannschaft SET name = ?, verein = ?, kontakt_email = ?, kontakt_handy = ? WHERE id = ?')->execute([$name, $teamVerein, $kontakt, $kontaktHandy, $mId]);
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') {
                    throw $ex;
                }
                $fehler[] = "Eine andere Mannschaft heißt bei diesem Rennen schon „{$name}“.";
                $markiert[] = 'team_name';
            }
        }
        if (!$fehler) {
            app_log('app.log', "Anmeldung geändert: Mannschaft $mId ({$mannschaft['name']} → {$name}) von {$user['benutzername']}");
            flash_set('ok', "Die Mannschaft „{$name}“ wurde gespeichert.");
            redirect('index.php?rennen=' . $rennenId . '&tab=team#m' . $mId);
        }
        $werte = $_POST;
    }
} else {
    $werte = $tn ? [
        'vorname' => $tn['vorname'], 'nachname' => $tn['nachname'], 'geburtsjahr' => (string) $tn['geburtsjahr'],
        'kategorie' => $tn['kategorie'], 'sportgeraet' => $tn['sportgeraet'] ?? 'ski', 'email' => $tn['email'],
        'wohnort' => (string) ($tn['wohnort'] ?? ''), 'handy' => (string) ($tn['handy'] ?? ''),
        'familienwertung' => (int) $tn['familienwertung'] === 1, 'familie' => (string) ($tn['familie'] ?? ''),
    ] : [
        'team_name' => $mannschaft['name'], 'team_verein' => (string) $mannschaft['verein'], 'team_email' => $mannschaft['kontakt_email'],
        'team_handy' => (string) ($mannschaft['kontakt_handy'] ?? ''),
    ];
}

/** Wert eines Feldes für value="…" */
function wert(array $werte, string $name): string
{
    $v = $werte[$name] ?? '';
    return is_scalar($v) ? e((string) $v) : '';
}

/** CSS-Klasse für ein Eingabefeld (rot bei Fehler). */
function klasse_feld(array $markiert, string $name): string
{
    return in_array($name, $markiert, true) ? 'eingabe fehlerhaft' : 'eingabe';
}

$mitglieder = [];
if ($mannschaft) {
    $stmt = db()->prepare('SELECT id, vorname, nachname, geburtsjahr, kategorie, sportgeraet, email, wohnort, handy FROM teilnehmer WHERE mannschaft_id = ? ORDER BY id');
    $stmt->execute([$mId]);
    $mitglieder = $stmt->fetchAll();
}
$zurueck = 'index.php?rennen=' . $rennenId . '&tab=' . ($tn ? 'tn' : 'team');

admin_kopf('Anmeldung bearbeiten', $user, 'rennen');
?>
<p><a class="btn2" href="<?= e($zurueck) ?>">← Zurück</a></p>
<h1 style="font-size:26px"><?= $tn ? 'Anmeldung bearbeiten: ' . e($tn['vorname'] . ' ' . $tn['nachname']) : 'Mannschaft bearbeiten: ' . e($mannschaft['name']) ?></h1>
<p class="hinweis"><?= e($rennen['name']) ?> · <?= e(renntermin_text($rennen)) ?>
  <?php if ($tn && $tn['mannschaft_name'] !== null): ?>
    · Mannschaft „<?= e($tn['mannschaft_name']) ?>“ (<a href="anmeldung.php?mannschaft=<?= (int) $tn['mannschaft_id'] ?>">Mannschaft bearbeiten</a>)
  <?php endif; ?>
</p>

<?php if ($fehler): ?>
  <div class="meldung fehler" role="alert"><strong>Bitte prüfen:</strong><ul><?php foreach (array_unique($fehler) as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" action="anmeldung.php" class="box">
  <?= csrf_field() ?>
<?php if ($tn): $kat = (string) ($werte['kategorie'] ?? ''); $sg = (string) ($werte['sportgeraet'] ?? 'ski'); ?>
  <input type="hidden" name="teilnehmer" value="<?= $tnId ?>">
  <div class="felder">
    <label class="feld">Vorname *<input class="<?= klasse_feld($markiert, 'vorname') ?>" name="vorname" value="<?= wert($werte, 'vorname') ?>" maxlength="100" required></label>
    <label class="feld">Nachname *<input class="<?= klasse_feld($markiert, 'nachname') ?>" name="nachname" value="<?= wert($werte, 'nachname') ?>" maxlength="100" required></label>
    <label class="feld">Geburtsjahr *<input class="<?= klasse_feld($markiert, 'geburtsjahr') ?>" name="geburtsjahr" value="<?= wert($werte, 'geburtsjahr') ?>" inputmode="numeric" pattern="[0-9]{4}" required></label>
    <label class="feld">Kategorie *
      <select class="<?= klasse_feld($markiert, 'kategorie') ?>" name="kategorie" required>
        <option value="m"<?= $kat === 'm' ? ' selected' : '' ?>>m – männlich</option>
        <option value="w"<?= $kat === 'w' ? ' selected' : '' ?>>w – weiblich</option>
      </select>
    </label>
    <?php if ($snowboard): ?>
    <label class="feld">Ski / Snowboard *
      <select class="<?= klasse_feld($markiert, 'sportgeraet') ?>" name="sportgeraet" required>
        <?php foreach (SPORTGERAET_TEXT as $k => $text): ?>
          <option value="<?= $k ?>"<?= $sg === $k ? ' selected' : '' ?>><?= e($text) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php endif; ?>
    <label class="feld">E-Mail *<input class="<?= klasse_feld($markiert, 'email') ?>" type="email" name="email" value="<?= wert($werte, 'email') ?>" maxlength="190" required></label>
    <label class="feld">Wohnort<input class="<?= klasse_feld($markiert, 'wohnort') ?>" name="wohnort" value="<?= wert($werte, 'wohnort') ?>" maxlength="100"></label>
    <label class="feld">Handynummer<input class="<?= klasse_feld($markiert, 'handy') ?>" type="tel" name="handy" value="<?= wert($werte, 'handy') ?>" maxlength="30"></label>
  </div>
  <?php if ($familie): ?>
  <div class="felder" style="margin-top:12px">
    <label class="haekchen"><input type="checkbox" name="familienwertung" value="1"<?= !empty($werte['familienwertung']) ? ' checked' : '' ?>> Familienwertung</label>
    <label class="feld">Familie (Gruppenname)<input class="eingabe" name="familie" value="<?= wert($werte, 'familie') ?>" maxlength="100" placeholder="leer = „Familie &lt;Nachname&gt;“"></label>
  </div>
  <?php endif; ?>
  <p class="klein">Die Klasse ergibt sich aus dem Geburtsjahr<?= $snowboard ? ' (Snowboard: keine Klasse, nur weiblich/männlich)' : '' ?>. Zeit und Nenngeld bleiben unverändert.</p>
<?php else: ?>
  <input type="hidden" name="mannschaft" value="<?= $mId ?>">
  <div class="felder">
    <label class="feld">Mannschaftsname *<input class="<?= klasse_feld($markiert, 'team_name') ?>" name="team_name" value="<?= wert($werte, 'team_name') ?>" maxlength="100" required></label>
    <?php if ($mitVerein): ?>
    <label class="feld">Verein / Körperschaft<input class="<?= klasse_feld($markiert, 'team_verein') ?>" name="team_verein" value="<?= wert($werte, 'team_verein') ?>" maxlength="150"></label>
    <?php endif; ?>
    <label class="feld">E-Mail Ansprechperson *<input class="<?= klasse_feld($markiert, 'team_email') ?>" type="email" name="team_email" value="<?= wert($werte, 'team_email') ?>" maxlength="190" required></label>
    <label class="feld">Handynummer Ansprechperson<input class="<?= klasse_feld($markiert, 'team_handy') ?>" type="tel" name="team_handy" value="<?= wert($werte, 'team_handy') ?>" maxlength="30"></label>
  </div>
  <p class="klein">Ändert nur die Ansprechperson. Mitglieder ohne eigene Nummer haben bei der Anmeldung die damalige Nummer der Ansprechperson bekommen.</p>
<?php endif; ?>
  <div class="knoepfe" style="margin-top:18px">
    <button class="btn" type="submit">Änderungen speichern</button>
    <a class="btn2" href="<?= e($zurueck) ?>">Abbrechen</a>
  </div>
</form>

<?php if ($mannschaft): ?>
<div class="box">
  <h2>Mitglieder</h2>
  <?php if (!$mitglieder): ?>
    <p>Keine Mitglieder.</p>
  <?php else: ?>
  <div class="tabelle-box">
    <table class="liste streifen">
      <thead><tr><th>Name</th><th>Jg.</th><th>Kat.</th><th>Ski/Snowboard</th><th>E-Mail</th><th>Wohnort</th><th>Handy</th><th><span class="sr-only">Aktion</span></th></tr></thead>
      <tbody>
      <?php foreach ($mitglieder as $m): ?>
        <tr>
          <td><strong><?= e($m['nachname']) ?></strong> <?= e($m['vorname']) ?></td>
          <td><?= (int) $m['geburtsjahr'] ?></td>
          <td><?= e($m['kategorie']) ?></td>
          <td><?= e(SPORTGERAET_TEXT[$m['sportgeraet']] ?? '') ?></td>
          <td><?= e($m['email']) ?></td>
          <td><?= e($m['wohnort']) ?></td>
          <td><?= e($m['handy']) ?></td>
          <td class="aktion"><a class="btn-icon bearbeiten" href="anmeldung.php?teilnehmer=<?= (int) $m['id'] ?>" title="<?= e($m['vorname'] . ' ' . $m['nachname']) ?> bearbeiten" aria-label="<?= e($m['vorname'] . ' ' . $m['nachname']) ?> bearbeiten"><?= ICON_BEARBEITEN ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php admin_fuss();

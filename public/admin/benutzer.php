<?php
/**
 * Benutzerverwaltung (global, für alle Rennen). Nur Administrator.
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login('admin');
$fehler = [];
$neu = ['benutzername' => '', 'rolle' => 'auswerter'];

/** Anzahl aktiver Administratoren außer dem angegebenen Benutzer. */
function andere_admins(int $ohneId): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM benutzer WHERE rolle = 'admin' AND aktiv = 1 AND id <> ?");
    $stmt->execute([$ohneId]);
    return (int) $stmt->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aktion = (string) ($_POST['aktion'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($aktion === 'anlegen') {
        $neu['benutzername'] = feld($_POST, 'benutzername', 50);
        $neu['rolle'] = rolle_aus_eingabe($_POST['rolle'] ?? null);
        $pw = is_string($_POST['passwort'] ?? null) ? $_POST['passwort'] : '';

        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $neu['benutzername'])) {
            $fehler[] = 'Benutzername: 3–50 Zeichen, nur Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich.';
        }
        if (mb_strlen($pw) < 12) {
            $fehler[] = 'Das Startpasswort muss mindestens 12 Zeichen haben.';
        }
        if (!$fehler) {
            try {
                db()->prepare('INSERT INTO benutzer (benutzername, passwort_hash, rolle) VALUES (?, ?, ?)')
                    ->execute([$neu['benutzername'], password_hash($pw, PASSWORD_DEFAULT), $neu['rolle']]);
                flash_set('ok', "Benutzer „{$neu['benutzername']}“ angelegt. Das Startpasswort bitte persönlich weitergeben.");
                redirect('benutzer.php');
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23000') {
                    throw $ex;
                }
                $fehler[] = 'Diesen Benutzernamen gibt es schon.';
            }
        }
    } elseif ($aktion === 'rolle' || $aktion === 'aktiv') {
        $wert = (string) ($_POST['wert'] ?? '');
        if ($aktion === 'rolle') {
            $wert = rolle_aus_eingabe($wert);
        }
        $wirdKeinAdminMehr = ($aktion === 'rolle' && $wert !== 'admin') || ($aktion === 'aktiv' && $wert !== '1');
        if ($id === $user['id']) {
            flash_set('fehler', 'Die eigene Rolle bzw. das eigene Konto kann man nicht selbst ändern.');
        } elseif ($wirdKeinAdminMehr && andere_admins($id) === 0) {
            flash_set('fehler', 'Es muss mindestens ein aktiver Administrator bleiben.');
        } elseif ($aktion === 'rolle') {
            db()->prepare('UPDATE benutzer SET rolle = ? WHERE id = ?')->execute([$wert, $id]);
            flash_set('ok', 'Rolle geändert.');
        } else {
            db()->prepare('UPDATE benutzer SET aktiv = ? WHERE id = ?')->execute([$wert === '1' ? 1 : 0, $id]);
            flash_set('ok', $wert === '1' ? 'Konto wieder aktiviert.' : 'Konto deaktiviert – Anmeldung nicht mehr möglich.');
        }
        redirect('benutzer.php');
    } elseif ($aktion === 'passwort') {
        $pw = is_string($_POST['passwort'] ?? null) ? $_POST['passwort'] : '';
        if (mb_strlen($pw) < 12) {
            flash_set('fehler', 'Das neue Passwort muss mindestens 12 Zeichen haben.');
        } else {
            db()->prepare('UPDATE benutzer SET passwort_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
            flash_set('ok', 'Passwort neu gesetzt. Bitte persönlich weitergeben.');
        }
        redirect('benutzer.php');
    }
}

$benutzer = db()->query('SELECT id, benutzername, rolle, aktiv, letzter_login FROM benutzer ORDER BY benutzername')->fetchAll();

admin_kopf('Benutzer', $user, 'benutzer');
?>
<h1 style="font-size:26px">Benutzer</h1>
<p class="hinweis">Gelten für alle Rennen. Administratoren dürfen alles. Rennleiter dürfen alles rund um die Rennen (anlegen, bearbeiten, Anmeldungen korrigieren, Klassen, Ergebnisse freigeben), aber keine Benutzer verwalten und keine Datensicherung. Auswerter sehen Listen und Wertungen, exportieren und importieren Zeiten und haken Nenngeld ab.</p>

<div class="tabelle-box" style="margin-bottom:20px">
  <table class="liste">
    <thead><tr><th>Benutzer</th><th>Rolle</th><th>Status</th><th>Letzter Login</th><th>Aktionen</th></tr></thead>
    <tbody>
    <?php foreach ($benutzer as $b):
        $selbst = (int) $b['id'] === $user['id']; ?>
      <tr>
        <td><strong><?= e($b['benutzername']) ?></strong><?= $selbst ? ' <span class="klein">(du)</span>' : '' ?></td>
        <td><?= e(rolle_name($b['rolle'])) ?></td>
        <td><?= (int) $b['aktiv'] === 1 ? 'aktiv' : '<span class="klein">deaktiviert</span>' ?></td>
        <td class="klein"><?= $b['letzter_login'] ? e(date('d.m.Y H:i', strtotime($b['letzter_login']))) : '–' ?></td>
        <td class="umbruch">
          <?php if (!$selbst): ?>
            <form method="post" action="benutzer.php" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="aktion" value="rolle">
              <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
              <select class="eingabe" style="width:auto;min-height:34px;padding:5px 8px;font-size:13px" name="wert" aria-label="Rolle von <?= e($b['benutzername']) ?>">
                <?php foreach (ROLLEN as $schluessel => $name): ?>
                  <option value="<?= e($schluessel) ?>"<?= $b['rolle'] === $schluessel ? ' selected' : '' ?>><?= e($name) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn2 btn-klein" type="submit">Rolle ändern</button>
            </form>
            <?= post_button('benutzer.php', ['aktion' => 'aktiv', 'id' => $b['id'], 'wert' => (int) $b['aktiv'] === 1 ? '0' : '1'],
                (int) $b['aktiv'] === 1 ? 'Deaktivieren' : 'Aktivieren', 'btn2 btn-klein') ?>
            <form method="post" action="benutzer.php" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="aktion" value="passwort">
              <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
              <input class="eingabe" style="width:180px;min-height:34px;padding:5px 8px;font-size:13px" type="password" name="passwort" placeholder="neues Passwort" autocomplete="new-password" aria-label="Neues Passwort für <?= e($b['benutzername']) ?>">
              <button class="btn2 btn-klein" type="submit">Passwort setzen</button>
            </form>
          <?php else: ?>
            <a class="btn2 btn-klein" href="passwort.php">Eigenes Passwort ändern</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<form method="post" action="benutzer.php" class="box">
  <?= csrf_field() ?>
  <input type="hidden" name="aktion" value="anlegen">
  <h2>Benutzer anlegen</h2>
  <?php if ($fehler): ?><div class="meldung fehler" role="alert"><ul><?php foreach ($fehler as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <div class="felder">
    <label class="feld">Benutzername<input class="eingabe" name="benutzername" value="<?= e($neu['benutzername']) ?>" maxlength="50" required></label>
    <label class="feld">Rolle
      <select class="eingabe" name="rolle">
        <?php foreach (array_reverse(ROLLEN, true) as $schluessel => $name): ?>
          <option value="<?= e($schluessel) ?>"<?= $neu['rolle'] === $schluessel ? ' selected' : '' ?>><?= e($name) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="feld">Startpasswort (mind. 12 Zeichen)<input class="eingabe" type="password" name="passwort" autocomplete="new-password" required></label>
  </div>
  <p><button class="btn" type="submit">Benutzer anlegen</button></p>
</form>
<?php admin_fuss();

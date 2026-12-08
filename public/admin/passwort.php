<?php
/**
 * Eigenes Passwort ändern (alle Rollen).
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login();
$fehler = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $alt = is_string($_POST['alt'] ?? null) ? $_POST['alt'] : '';
    $neu1 = is_string($_POST['neu1'] ?? null) ? $_POST['neu1'] : '';
    $neu2 = is_string($_POST['neu2'] ?? null) ? $_POST['neu2'] : '';

    $stmt = db()->prepare('SELECT passwort_hash FROM benutzer WHERE id = ?');
    $stmt->execute([$user['id']]);
    $hash = (string) $stmt->fetchColumn();

    if (!password_verify($alt, $hash)) {
        $fehler[] = 'Das bisherige Passwort stimmt nicht.';
    }
    if (mb_strlen($neu1) < 12) {
        $fehler[] = 'Das neue Passwort muss mindestens 12 Zeichen haben.';
    }
    if ($neu1 !== $neu2) {
        $fehler[] = 'Die beiden neuen Passwörter stimmen nicht überein.';
    }
    if (!$fehler) {
        db()->prepare('UPDATE benutzer SET passwort_hash = ? WHERE id = ?')->execute([password_hash($neu1, PASSWORD_DEFAULT), $user['id']]);
        session_regenerate_id(true);
        flash_set('ok', 'Dein Passwort wurde geändert.');
        redirect('index.php');
    }
}

admin_kopf('Mein Passwort', $user, 'passwort');
?>
<form method="post" action="passwort.php" class="box login-box">
  <?= csrf_field() ?>
  <h1 style="font-size:26px">Passwort ändern</h1>
  <?php if ($fehler): ?><div class="meldung fehler" role="alert"><ul><?php foreach ($fehler as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <div class="felder" style="grid-template-columns:1fr">
    <label class="feld">Bisheriges Passwort<input class="eingabe" type="password" name="alt" autocomplete="current-password" required></label>
    <label class="feld">Neues Passwort (mind. 12 Zeichen)<input class="eingabe" type="password" name="neu1" autocomplete="new-password" required></label>
    <label class="feld">Neues Passwort wiederholen<input class="eingabe" type="password" name="neu2" autocomplete="new-password" required></label>
    <button class="btn" type="submit">Passwort ändern</button>
  </div>
</form>
<?php admin_fuss();

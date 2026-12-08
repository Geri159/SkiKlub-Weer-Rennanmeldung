<?php
/**
 * Anmeldung zur Verwaltung.
 */
declare(strict_types=1);

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

if (current_user() !== null) {
    redirect('index.php');
}

$fehler = null;
$name = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = feld($_POST, 'benutzername', 50);
    $pw = is_string($_POST['passwort'] ?? null) ? $_POST['passwort'] : '';
    if ($name === '' || $pw === '') {
        $fehler = 'Bitte Benutzername und Passwort eingeben.';
    } else {
        $fehler = login($name, $pw);
        if ($fehler === null) {
            redirect('index.php');
        }
    }
}

admin_kopf('Login', null);
?>
<div class="box login-box">
  <h1 style="font-size:26px">Login Verwaltung</h1>
  <?php if ($fehler): ?><div class="meldung fehler" role="alert"><?= e($fehler) ?></div><?php endif; ?>
  <form method="post" action="login.php">
    <?= csrf_field() ?>
    <div class="felder" style="grid-template-columns:1fr">
      <label class="feld">Benutzername<input class="eingabe" name="benutzername" value="<?= e($name) ?>" autocomplete="username" required autofocus></label>
      <label class="feld">Passwort<input class="eingabe" type="password" name="passwort" autocomplete="current-password" required></label>
      <button class="btn" type="submit">Anmelden</button>
    </div>
  </form>
  <p class="klein">Passwort vergessen? Bitte bei einem Administrator melden.</p>
</div>
<?php admin_fuss();

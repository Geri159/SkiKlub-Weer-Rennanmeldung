<?php
/**
 * Seitenrahmen der Verwaltung (/admin/).
 */
declare(strict_types=1);

function admin_kopf(string $titel, ?array $user, string $aktiv = ''): void
{
    $verein = (string) cfg('app.vereinsname', '');
    ?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titel) ?> – Verwaltung <?= e($verein) ?></title>
<link rel="stylesheet" href="../assets/style.css">
<link rel="stylesheet" href="../assets/admin.css">
</head>
<body>
<header class="admin-kopf">
  <div class="admin-kopf-innen">
    <div class="admin-titel">
      <span class="verein"><?= e(mb_strtoupper($verein)) ?></span>
      <span class="bereich">Verwaltung Rennanmeldung</span>
    </div>
    <?php if ($user): ?>
    <nav class="admin-nav" aria-label="Verwaltung">
      <a class="<?= $aktiv === 'rennen' ? 'btn' : 'btn2' ?>" href="index.php">Rennen</a>
      <?php if ($user['rolle'] === 'admin'): ?>
        <a class="<?= $aktiv === 'benutzer' ? 'btn' : 'btn2' ?>" href="benutzer.php">Benutzer</a>
      <?php endif; ?>
      <a class="<?= $aktiv === 'passwort' ? 'btn' : 'btn2' ?>" href="passwort.php">Mein Passwort</a>
      <form method="post" action="logout.php" class="inline">
        <?= csrf_field() ?>
        <button class="btn2" type="submit">Abmelden</button>
      </form>
    </nav>
    <?php endif; ?>
  </div>
  <?php if ($user): ?>
  <div class="admin-wer">Angemeldet als <strong><?= e($user['benutzername']) ?></strong> · <?= $user['rolle'] === 'admin' ? 'Administrator' : 'Auswerter' ?></div>
  <?php endif; ?>
</header>
<main class="seite">
<?php
    foreach (['ok', 'fehler'] as $art) {
        $m = flash_get($art);
        if ($m) {
            echo '<div class="meldung ' . $art . '" role="' . ($art === 'ok' ? 'status' : 'alert') . '">' . e($m) . '</div>';
        }
    }
}

function admin_fuss(): void
{
    ?>
</main>
</body>
</html>
<?php
}

/** POST-Button mit CSRF und optionaler Rückfrage. */
function post_button(string $action, array $felder, string $text, string $klasse = 'btn2', string $rueckfrage = ''): string
{
    $html = '<form method="post" action="' . e($action) . '" class="inline"'
        . ($rueckfrage !== '' ? ' onsubmit="return confirm(' . e(json_encode($rueckfrage, JSON_UNESCAPED_UNICODE)) . ')"' : '') . '>'
        . csrf_field();
    foreach ($felder as $k => $v) {
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return $html . '<button class="' . e($klasse) . '" type="submit">' . e($text) . '</button></form>';
}

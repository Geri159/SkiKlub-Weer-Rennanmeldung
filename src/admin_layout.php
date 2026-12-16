<?php
/**
 * Seitenrahmen der Verwaltung (/admin/).
 */
declare(strict_types=1);

function admin_kopf(string $titel, ?array $user, string $aktiv = ''): void
{
    $verein = (string) cfg('app.vereinsname', '');
    $home = (string) cfg('app.homepage_url', 'https://www.skweer.at/');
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
<link rel="icon" type="image/png" sizes="32x32" href="../assets/bilder/favicon-32.png">
<script src="../assets/admin.js" defer></script>
</head>
<body class="admin">
<header class="admin-kopf">
  <div class="admin-kopf-innen">
   <div class="admin-marke">
    <?php if ($home !== ''): ?>
    <a class="logo-link" href="<?= e($home) ?>" target="_top" title="Zur Homepage des <?= e($verein) ?>">
      <img class="admin-logo" src="../assets/bilder/logo.svg" alt="Logo <?= e($verein) ?> – zur Homepage" width="44" height="53">
    </a>
    <?php else: ?>
    <img class="admin-logo" src="../assets/bilder/logo.svg" alt="Logo <?= e($verein) ?>" width="44" height="53">
    <?php endif; ?>
    <div class="admin-titel">
      <span class="verein"><?= e(mb_strtoupper($verein)) ?></span>
      <span class="bereich">Verwaltung Rennanmeldung</span>
    </div>
   </div>
    <a class="btn btn-ausgang" href="../" target="_top">← Zur Anmeldeseite</a>
    <?php if ($user): ?>
    <nav class="admin-nav" aria-label="Verwaltung">
      <a class="<?= $aktiv === 'rennen' ? 'btn' : 'btn2' ?>" href="index.php">Rennen</a>
      <?php if ($user['rolle'] === 'admin'): ?>
        <a class="<?= $aktiv === 'benutzer' ? 'btn' : 'btn2' ?>" href="benutzer.php">Benutzer</a>
      <?php endif; ?>
      <?php if (darf_rennen_verwalten($user)): ?>
        <a class="<?= $aktiv === 'vorlagen' ? 'btn' : 'btn2' ?>" href="vorlagen.php">Vorlagen</a>
        <a class="<?= $aktiv === 'klassen' ? 'btn' : 'btn2' ?>" href="klassen.php">Klassen</a>
      <?php endif; ?>
      <?php if ($user['rolle'] === 'admin'): ?>
        <a class="<?= $aktiv === 'sicherung' ? 'btn' : 'btn2' ?>" href="sicherung.php">Datensicherung</a>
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
  <div class="admin-wer">Angemeldet als <strong><?= e($user['benutzername']) ?></strong> · <?= e(rolle_name($user['rolle'])) ?></div>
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

/** Stift-Symbol für „Bearbeiten“. */
const ICON_BEARBEITEN = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>';

const ICON_LOESCHEN = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/></svg>';

/**
 * POST-Button mit CSRF und optionaler Rückfrage.
 * Mit $icon (SVG) wird nur das Symbol gezeigt; $text dient dann als Beschriftung für Screenreader und Tooltip.
 */
function post_button(string $action, array $felder, string $text, string $klasse = 'btn2', string $rueckfrage = '', string $icon = ''): string
{
    $html = '<form method="post" action="' . e($action) . '" class="inline"'
        . ($rueckfrage !== '' ? ' onsubmit="return confirm(' . e(json_encode($rueckfrage, JSON_UNESCAPED_UNICODE)) . ')"' : '') . '>'
        . csrf_field();
    foreach ($felder as $k => $v) {
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    if ($icon !== '') {
        return $html . '<button class="' . e($klasse) . '" type="submit" title="' . e($text) . '" aria-label="' . e($text) . '">' . $icon . '</button></form>';
    }
    return $html . '<button class="' . e($klasse) . '" type="submit">' . e($text) . '</button></form>';
}

/** Umschalter "Nenngeld bezahlt" (POST, CSRF). $art: 'teilnehmer' oder 'mannschaft'. */
function nenngeld_knopf(string $art, int $id, int $rennenId, bool $bezahlt, string $wer): string
{
    $tab = $art === 'mannschaft' ? 'team' : 'tn';
    return post_button('index.php',
        ['aktion' => 'nenngeld', 'art' => $art, 'id' => $id, 'rennen' => $rennenId, 'wert' => $bezahlt ? 0 : 1, 'tab' => $tab],
        $bezahlt ? '✓ bezahlt' : 'offen',
        $bezahlt ? 'nenngeld-knopf ja' : 'nenngeld-knopf',
        $bezahlt ? "Nenngeld von {$wer} wieder auf „offen“ setzen?" : '');
}

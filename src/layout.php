<?php
/**
 * Gemeinsamer Seitenrahmen für die öffentlichen Seiten.
 * Kein eigener Kopf mit Menü: Die Seiten laufen eingebettet in die Siquando-Homepage
 * bzw. als eigene Seite mit Logo-Zeile und Link zurück zur Homepage.
 */
declare(strict_types=1);

function seite_kopf(string $titel): void
{
    $verein = (string) cfg('app.vereinsname', '');
    $home = (string) cfg('app.homepage_url', 'https://www.skweer.at/');
    ?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titel) ?> – <?= e($verein) ?></title>
<link rel="stylesheet" href="assets/style.css">
<link rel="icon" type="image/png" sizes="32x32" href="assets/bilder/favicon-32.png">
<link rel="apple-touch-icon" href="assets/bilder/apple-touch-icon.png">
</head>
<body>
<main class="seite">
<?php if (cfg('app.kopf_logo', true)): ?>
<div class="seiten-kopf">
  <a class="logo-link" href="<?= e($home !== '' ? $home : 'index.php') ?>" target="_top" title="Zur Homepage des <?= e($verein) ?>">
    <img src="assets/bilder/logo.svg" alt="Logo <?= e($verein) ?>" width="60" height="72">
  </a>
  <?php if ($home !== ''): ?>
  <a class="zurueck-home" href="<?= e($home) ?>" target="_top">← Zur Homepage des <?= e($verein) ?></a>
  <?php endif; ?>
</div>
<?php elseif ($home !== ''): ?>
<p class="zurueck-home"><a href="<?= e($home) ?>" target="_top">← Zur Homepage des <?= e($verein) ?></a></p>
<?php endif; ?>
<?php
}

function seite_fuss(): void
{
    ?>
<p class="fusszeile">
  <a href="<?= e(datenschutz_link()) ?>">Datenschutz</a>
<?php if (cfg('app.verwaltung_link', true)): ?>
  · <a href="admin/" target="_top">Verwaltung</a>
<?php endif; ?>
</p>
</main>
</body>
</html>
<?php
}

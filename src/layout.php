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
    $home = (string) cfg('app.homepage_url', '');
    ?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titel) ?> – <?= e($verein) ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<main class="seite">
<?php if ($home !== ''): ?>
<p class="zurueck-home"><a href="<?= e($home) ?>" target="_top">← Zur Homepage des <?= e($verein) ?></a></p>
<?php endif; ?>
<?php
}

function seite_fuss(): void
{
    ?>
<?php if (cfg('app.verwaltung_link', true)): ?>
<p class="fusszeile"><a href="admin/" target="_top">Verwaltung</a></p>
<?php endif; ?>
</main>
</body>
</html>
<?php
}

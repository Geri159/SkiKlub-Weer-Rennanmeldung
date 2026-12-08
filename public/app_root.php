<?php
/**
 * Wo liegt der App-Ordner (mit src/, vendor/, config.php) relativ zu public/?
 * Standard: eine Ebene über public/. Beim Hoster anpassen, falls die Ordner woanders liegen,
 * z. B. return '/home/kunde/skweer-app';
 */
declare(strict_types=1);

return dirname(__DIR__);

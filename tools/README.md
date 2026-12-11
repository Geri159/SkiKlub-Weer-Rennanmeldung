# Hilfsskripte

Skripte für wiederkehrende Aufgaben: Bauen, Veröffentlichen, Testdaten erzeugen, Export.
Jedes Skript beginnt mit einem Kommentar, was es tut und wie man es aufruft.

| Skript | Zweck | Aufruf |
|---|---|---|
| `create_admin.php` | Benutzer für die Verwaltung anlegen oder Passwort neu setzen | `php tools/create_admin.php` (`--auswerter` bzw. `--rennleiter` für diese Rollen) |
| `update-rennanmeldung.ps1` | Neuen Stand auf die Test-VM bringen: `git pull`, Tests, `scp`, Rechte setzen (optional `composer install`) | `.\tools\update-rennanmeldung.ps1` (Optionen `-Composer`, `-OhnePull`, `-Server`, `-Pfad`) |

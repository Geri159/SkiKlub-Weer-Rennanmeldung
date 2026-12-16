# Testumgebung und Übergabe

Getestet wird auf der Test-VM `test` am Heimserver, nur im Heimnetz erreichbar:
`http://192.168.1.21:8081/` (Verwaltung unter `/admin/`). Server, Firewall und Sicherung betreut das Projekt
„HomeServer_Einrichtung“; hier wird nur die App gebaut.

## Ordner auf der VM

```
/var/www/skweer-anmeldung/
├── public/        DocumentRoot (Apache-Site auf Port 8081)
├── src/  tools/  sql/
├── vendor/        composer install --no-dev (in der VM)
├── logs/          für PHP beschreibbar (Gruppe www-data)
└── config.php     Zugangsdaten, nur auf der VM
```

Besitzer `geri:www-data`; Ordner `750`, Dateien `640` (PHP liest alles, schreibt nur in `logs/`).

## Neue Version hochladen (vom Windows-Laptop)

Kurzweg mit Skript (im Projektordner, PowerShell):

```powershell
.\tools\update-rennanmeldung.ps1            # git pull, Tests, kopieren, Rechte setzen
.\tools\update-rennanmeldung.ps1 -Composer  # wenn composer.json geändert wurde
```

Falls Windows das Skript blockiert, einmalig `Set-ExecutionPolicy -Scope CurrentUser RemoteSigned`.
Von Hand geht es so:

```powershell
scp -r public src test:/var/www/skweer-anmeldung/
```

Danach in der VM (`ssh test`) die Rechte richtigstellen – `scp` von Windows setzt sie falsch:

```bash
cd /var/www/skweer-anmeldung
sudo chown -R geri:www-data public src
find public src -type d -exec chmod 750 {} +
find public src -type f -exec chmod 640 {} +
```

Bei Änderungen an `composer.json`: `composer install --no-dev` in der VM, dann dieselben Rechte für `vendor`.
Bei Änderungen am Schema: die neue Migration einspielen, z. B.
`mysql -u skweer_user -p skweer_test < sql/migration_001_klassen.sql` und danach `…/migration_002_familienwertung.sql` und `…/migration_003_nenngeld.sql` und `…/migration_004_startzeit_nennschluss.sql` und `…/migration_005_snowboard.sql` und `…/migration_006_rolle_rennleiter.sql` und `…/migration_007_wohnort_handy.sql` und `…/migration_008_rennvorlagen.sql` (`schema.sql` löscht alle Tabellen – nur für leere Datenbanken).

## Fehlersuche

| Was | Wo |
|---|---|
| PHP-/Apache-Fehler | `tail -f /var/log/apache2/skweer-error.log`, `logs/php-error.log` |
| „versendete“ Mails | `tail -f logs/mail.log` |
| Installation prüfen | `/status.php` (nur bei `app.debug = true`) |

## Konfiguration Test-VM gegen Hoster

| Schlüssel | Test-VM | Hoster |
|---|---|---|
| `mail.mode` | `log` | `send` |
| `session.cookie_secure` | `false` (http) | `true` |
| `app.debug` | `true` | `false` |
| `paths.vendor`, `paths.logs` | Standard | anpassen, falls woanders |

## Übergabe an das Vereins-Hosting

1. Inhalt von `public/` per SFTP in den Web-Ordner, z. B. `/anmeldung/`.
2. `src/`, `vendor/`, `logs/`, `config.php` möglichst außerhalb des Web-Ordners; Pfad in `public/app_root.php`
   eintragen. Geht das nicht: daneben ablegen, `src/`, `logs/`, `tools/`, `sql/` sind per `.htaccess` gesperrt;
   für `vendor/` selbst anlegen: `printf 'Require all denied\n' > vendor/.htaccess`.
3. PHP-Version nur für das Verzeichnis `www/anmeldung` auf 8.3 stellen (Control Panel → Entwicklung →
   Webserver Einstellungen hinzufügen → Verzeichnis); wirkt sofort, die Homepage bleibt unverändert.
   `config.php` mit den Zugangsdaten des Hosters, `mail.mode = 'send'`, `cookie_secure = true`, `debug = false`.
4. Datenbank im Control Panel mit **MySQL 5.7** anlegen. MySQL 8.0/8.4 geht beim Hoster nicht: PHP ist dort gegen
   `libmysqlclient18` gebaut und meldet `[2059] Authentication plugin 'caching_sha2_password' cannot be loaded`.
   In `config.php` als `db.host` den Hostnamen aus dem Control Panel eintragen (nicht `localhost`).
   `sql/schema.sql` per MySQL Workbench einspielen (nicht `testdaten.sql`).
5. Ersten Administrator anlegen: Hash erzeugen mit
   `php -r "echo password_hash('PASSWORT', PASSWORD_DEFAULT), PHP_EOL;"`, dann in MySQL Workbench
   `INSERT INTO benutzer (benutzername, passwort_hash, rolle) VALUES ('admin', 'HASH', 'admin');`
6. In Siquando Link oder iframe auf `/anmeldung/` setzen; bei iframe `app.frame_ancestors` prüfen.

# SkiKlub Weer – Rennanmeldung

Online-Anmeldung für Skirennen des Skiklub Weer: Teilnehmer:innen melden sich einzeln oder als Mannschaft an,
der Verein verwaltet Rennen und Teilnehmer, exportiert Listen nach Excel, importiert die Zeiten und
veröffentlicht Einzel-, Mannschafts- und Familienwertung. Eingebunden in die Siquando-Homepage
[skweer.at](https://www.skweer.at/) per Link oder iframe.

## Status
| Version | Stand | Bemerkung |
|---|---|---|
| v0.2 | in Entwicklung | Anmeldung, Verwaltung, Excel-Export/-Import und Ergebnislisten fertig; Test auf der VM |

## Aufbau
- **Sprache / Framework:** PHP ohne Framework, HTML/CSS ohne JavaScript-Bibliothek
- **Läuft auf:** Webhosting mit Apache, PHP 8.1 bis 8.4, MySQL 8.0/8.4 (Verein: PHP 8.1, MySQL 8.4; Test-VM: PHP 8.3, MySQL 8.0)
- **Abhängigkeiten:** [PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet) über Composer (auf PHP 8.1 festgelegt)
- **Schnittstellen:** MySQL-Datenbank (`sql/schema.sql`), Excel-Dateien (.xlsx) für Export und Zeit-Import, Bestätigungsmails

## Ordner
| Ordner | Inhalt |
|---|---|
| `public/` | Web-Ordner (DocumentRoot): öffentliche Seiten, `admin/` für die Verwaltung, `assets/` für CSS |
| `src/` | PHP-Code ohne direkten Aufruf: Start, Hilfsfunktionen, Wertung, Seitenrahmen |
| `sql/` | Datenbankschema und erfundene Testdaten |
| `tests/` | automatische Tests der Fachlogik (`php tests/run.php`) |
| `docs/` | Bedienung, Testumgebung, Entscheidungen, Bilder |
| `CLAUDE.md` | Projektwissen für Claude (neuer Chat, Projekt, Claude Code) |
| `tools/` | Hilfsskripte (ersten Administrator anlegen) |
| `logs/` | Laufzeit-Logs (`mail.log`, `php-error.log`), nicht im Repo |

`config.php` (Zugangsdaten) und `vendor/` (Composer) sind nicht im Repo. Vorlage: `config.example.php`.

## Starten / Bauen
```bash
cp config.example.php config.php        # Zugangsdaten eintragen
composer install --no-dev
mysql -u skweer_user -p skweer_test < sql/schema.sql
mysql -u skweer_user -p skweer_test < sql/testdaten.sql   # nur Test
php tools/create_admin.php
```
Danach `/status.php` aufrufen: alle Zeilen müssen **OK** zeigen. Einstieg öffentlich: `public/index.php`,
Verwaltung: `public/admin/index.php`. Einrichtung auf der Test-VM und beim Hoster: [`docs/testumgebung.md`](docs/testumgebung.md).

## Tests
```bash
php tests/run.php
```

## Bekannte Probleme / Änderungen
- siehe [`CHANGELOG.md`](CHANGELOG.md)

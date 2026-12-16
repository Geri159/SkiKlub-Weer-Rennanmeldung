# CLAUDE.md – Rennanmeldung Skiklub Weer

Kontext für Claude (neuer Chat, Projekt, Claude Code). Sprache mit dem Entwickler: **Deutsch**, kurz, Schritt für Schritt.
Er arbeitet am **Windows-Laptop (PowerShell)** und auf der Test-VM per `ssh test`.

## Worum es geht
- Online-Anmeldung für Skirennen des **Skiklub Weer** (Homepage https://www.skweer.at, gebaut mit **Siquando**).
- **Kundenauftrag** (über GMS). Der Entwickler richtet ein und übergibt; die Verwaltung macht der Verein selbst im Browser.
  Er greift nur bei Fehlern ein (Korrekturen). Alles muss ohne Datenbank-Werkzeug bedienbar sein.
- Klickbares Mockup (Stand der Abstimmung): https://claude.ai/artifact/RrjccddDKx9bYduqAHDzFr

## Technik und harte Grenzen
- PHP **ohne Framework**, HTML/CSS, wenig JavaScript ohne Bibliothek (`public/assets/admin.js`).
- **PHP 8.1 ist die Untergrenze** (Verein: 8.3 für `/www/anmeldung` per Verzeichnis-Einstellung, Test-VM: 8.3). Keine Sprachmittel ab 8.2 (z. B. `readonly`-Klassen,
  typisierte Klassenkonstanten, `json_validate()`). `composer.json` ist per `config.platform.php = 8.1.0` festgelegt.
- **MySQL 5.7 (Hoster) und 8.0 (VM)**: SQL muss auf beiden laufen; jedes `CREATE TABLE` mit
  `DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`; kein `DEFINER`, keine Rechte-Befehle. Keine Sprachmittel ab
  MySQL 8.0 in der App (Fensterfunktionen, `WITH`, `JSON_TABLE`, `ON DUPLICATE KEY … AS neu`, Ausdrücke als `DEFAULT`).
  CHECK-Regeln ignoriert 5.7 → Werte immer in PHP prüfen. Warum 5.7: PHP beim Hoster ist gegen `libmysqlclient18` gebaut
  und kann `caching_sha2_password` (Standard ab 8.0) nicht → Fehler 2059; 5.7 nutzt `mysql_native_password`.
  Nur `tools/create_admin.php` (läuft nur auf der VM) nutzt `AS neu`.
- Einzige Abhängigkeit: **PhpSpreadsheet** (Composer). Beim Hoster gibt es kein Composer → `vendor/` wird mitkopiert.
- Kein Laden von externen Diensten (Google Fonts, CDNs): DSGVO. Open Sans liegt in `public/assets/fonts/` (OFL).
- Logo: `public/assets/bilder/logo.svg` (aus dem Vereins-JPG vektorisiert, Farbe #20134B), Favicon/Apple-Touch-Icon als PNG daneben;
  Logo-Kopf auf öffentlichen Seiten abschaltbar mit `app.kopf_logo` (z. B. bei iframe-Einbindung).
- Zeilenenden LF (`.gitattributes`), Einrückung 4 Leerzeichen, CSS/JS/JSON 2 (`.editorconfig`).

## Aufbau
| Pfad | Inhalt |
|---|---|
| `public/` | DocumentRoot. `index.php` (Rennübersicht), `anmelden.php`, `danke.php`, `startliste.php` (heißt in der Oberfläche „Nennliste“), `ergebnisse.php`, `datenschutz.php` (Angaben aus `verein` in config), `status.php` (nur bei debug) |
| `public/admin/` | Verwaltung: `login`, `logout`, `index` (Rennen/Teilnehmer/Wertungen), `rennen` (anlegen/bearbeiten/löschen, `?vorlage=ID`, „Als Vorlage speichern“), `vorlagen`/`vorlage` (Rennvorlagen), `anmeldung` (Person/Mannschaft korrigieren), `benutzer`, `passwort`, `klassen` (Vorlage bzw. `?rennen=ID`), `export`, `import`, `sicherung` |
| `public/app_root.php` | Pfad zum App-Ordner (beim Hoster anpassbar, wenn `src/` außerhalb des Web-Ordners liegt) |
| `src/bootstrap.php` | Config laden, `cfg()`, Fehleranzeige, Autoload, Sicherheits-Header, lädt alle Module |
| `src/helpers.php` | `db()` (PDO), `e()`, Session, CSRF, Login/Rollen, Mail (`log`/`send`), Log, Flash, Klassen (`klasse()`, `klassen_des_rennens()`, `klasse_aus_tabelle()`, `klassen_pruefen()`, `klassen_luecken()`, `klassen_aus_vorlage()`), `feld()`, `zeit_parse()`, `zeit_text()` |
| `src/anmeldung.php` | `person_pruefen()`, `person_leer()`, `schon_angemeldet()` – gemeinsam für Anmeldeformular und Verwaltung |
| `src/rennvorlage.php` | `RENN_EINSTELLUNGEN` (gemeinsam für Rennen und Vorlage), `einstellungen_lesen/pruefen/felder()`, Vorlagen (`vorlage_aus_rennen()`, `rennen_klassen_aus_vorlage()`, `jahrgaenge_verschieben()`), Schalter `mannschaft_min()`, `mit_verein()`, `mannschaft_nach_klasse()`, `mit_einzelwertung()` |
| `src/wertung.php` | `teilnehmer_liste()`, `einzelwertung()`, `gruppenwertung()`, `mannschaftswertung()`, `mannschaftswertungen()` (je Klasse), `mannschaftsklassen()`, `familienwertung()` |
| `src/zeitimport.php` | `import_pruefen()`, `startnummer_parse()` – Prüfung der Excel-Zeilen (Zeit, Startnr.), ohne PhpSpreadsheet (testbar) |
| `src/excel.php` | `excel_zeile/kopf/blatt/senden()` – Text immer als Text (kein Formel-Einschleusen) |
| `src/layout.php`, `src/admin_layout.php` | Seitenrahmen; `post_button()` mit CSRF, Rückfrage, optional Icon |
| `sql/schema.sql` | Neuaufbau – **löscht alle Tabellen**, nur für leere Datenbank |
| `sql/testdaten.sql` | Erfundene Testdaten, nie beim Hoster |
| `sql/migration_NNN_*.sql` | Änderungen für bestehende Datenbanken (001: Klassentabellen, 002: Familienwertung schaltbar, 003: Nenngeld, 004: Startzeit, Anmeldestart/-schluss mit Uhrzeit, 005: Snowboard, 006: Rolle Rennleiter, 007: Wohnort und Handynummer, 008: Rennvorlagen, Startnummer, Verein, Mannschaft min./max.) |
| `tools/create_admin.php` | Admin anlegen (CLI) |
| `tools/update-rennanmeldung.ps1` | Update der Test-VM: pull, Tests, scp, Rechte (`-Composer`, `-OhnePull`) |
| `tests/run.php` | Automatische Tests der Fachlogik: `php tests/run.php` |
| `docs/` | `testumgebung.md`, `entscheidungen.md`, `bedienung.md`, `datenschutz-homepage.md` (Vorlage für Siquando) |
| `config.example.php` | Vorlage; echte `config.php` nie ins Repo |

Datenbank: `rennen`, `mannschaft`, `teilnehmer`, `benutzer`, `login_fehlversuch`, `klasse_vorlage`, `rennen_klasse`, `rennen_vorlage`, `vorlage_klasse`.

## Regeln im Code
- Datenbank nur mit Prepared Statements; jede Ausgabe durch `e()`.
- Jedes POST-Formular: `csrf_field()` + `csrf_check()`; nach POST Weiterleitung (PRG) mit `flash_set()`.
- Rechte: `require_login()`, `require_login('admin')` bzw. `require_login('admin', 'rennleiter')`; `darf_rennen_verwalten()`,
  Rollen in `ROLLEN` (`rolle_name()`); Rolle wird bei jedem Aufruf aus der DB gelesen.
- Excel: nur über `src/excel.php`; Benutzereingaben nie als Formel schreiben.
- Code, Bezeichner und Oberfläche auf Deutsch.

## Fachliche Regeln (mit dem Verein abgestimmt)
- **Rennart** je Rennen: `einzel`, `team`, `kombi`; das Anmeldeformular zeigt nur Passendes.
- **Drei Rennen des Vereins** (Kriterienliste Dez. 2026) als **Rennvorlagen** (`rennen_vorlage` + `vorlage_klasse`, mit `saison`):
  Klubmeisterschaft, Schülerskirennen, 3-Dörfer-Kombination. Neues Rennen aus Vorlage verschiebt die Jahrgänge um (Rennjahr − Saison).
- **Mannschaft**: zuerst Mannschaft (Name eindeutig je Rennen, Ansprechperson, optional Pflichtfeld Verein/Körperschaft `mannschaft.verein`
  bei `verein_abfragen`), darunter `mannschaft_min` bis `mannschaft_groesse` Fahrer (2–10; über der Mindestzahl optional).
  Wertung: Summe der `mannschaft_wertung` besten Zeiten; bei `mannschaft_klasse` je Klasse, Mannschaft in der höchsten (ältesten)
  Klasse ihrer Mitglieder, keine Trennung m/w. `einzelwertung_aktiv` = 0: nur Mannschaftswertung in Ergebnissen/Excel.
- **Familie**: je Rennen ein-/ausschaltbar (`rennen.familienwertung_aktiv`, Helfer `mit_familienwertung()`); wenn aktiv:
  Häkchen je Person + Familienname (leer → „Familie <Nachname>“), Hinweistext je Rennen `familie_hinweis` (wird nicht geprüft); Wertung: Summe der `familie_wertung` besten Zeiten.
  Wenn aus: keine Familienfelder im Formular, kein Reiter/Excel-Blatt; vorhandene Familiendaten bleiben gespeichert.
- **Snowboard**: je Rennen schaltbar (`rennen.snowboard_aktiv`, Helfer `mit_snowboard()`); dann je Person Ski/Snowboard
  (`teilnehmer.sportgeraet`). Snowboarder haben **keine Altersklasse** (Klasse „Snowboard“, `klasse_der_person()`), Wertung nur
  nach Kategorie (Gruppen „Snowboard weiblich/männlich“, eigener Reiter/Excel-Blatt). Je Rennen schaltbar: in Mannschaften erlaubt
  (`snowboard_mannschaft`, `snowboard_in_mannschaft()`; Zeit zählt normal), zählt zur Familienwertung (`snowboard_familie`, live in `familienwertung()`).
- Weniger Zeiten als gefordert → „nicht gewertet“. DNF/DNS/DSQ zählen nicht. Gleiche Zeit = gleicher Rang.
- **Klassen nach Jahrgangstabelle** (Jahrgang von–bis → Klasse), nicht nach Alter. Der Verein pflegt eine **Vorlage**
  (Verwaltung → Klassen, mit „Alle Jahrgänge + 1“ für die neue Saison); jedes Rennen bekommt beim Anlegen eine **Kopie**
  (`rennen_klasse`) und kann sie einzeln ändern – alte Ergebnisse bleiben so stabil. Klasse wird live berechnet
  (nicht beim Teilnehmer gespeichert). Keine Überschneidungen erlaubt; Lücken und Personen ohne Klasse („–“) werden angezeigt.
  Reihenfolge: jüngste Klasse zuerst. **Kategorie (m/w) und Klasse bleiben getrennte Spalten.**
- **Einwilligung** zur Veröffentlichung in Start- und Ergebnisliste ist Pflicht; öffentlich nur Name, Jahrgang, Kategorie, Klasse,
  Mannschaft (Startliste) bzw. zusätzlich Zeit (Ergebnisse) – nie E-Mail, nie Nenngeld.
- **Startzeit** je Rennen (`rennen.startzeit`, optional). **Anmeldestart** und **Anmeldeschluss** je Rennen mit Datum und Uhrzeit
  (`anmeldestart`/`anmeldeschluss` DATETIME, Ortszeit `app.timezone`); leer = sofort offen bzw. bis Rennbeginn (Datum + Startzeit,
  ohne Startzeit 23:59:59). Helfer `anmeldung_status()` ('bald'/'offen'/'zu'), `anmeldeschluss()`; außerhalb wird serverseitig nichts gespeichert.
- **Korrekturen** an Anmeldungen nur durch Administratoren und Rennleiter (`admin/anmeldung.php`), auch nach Anmeldeschluss; Zeit, Nenngeld und
  Mannschafts-Zuordnung bleiben dort unverändert.
- **Wohnort und Handynummer** je Person (`teilnehmer.wohnort`, `teilnehmer.handy`), bei Mannschaften Handy der Ansprechperson
  (`mannschaft.kontakt_handy`, Pflicht); Einzel: beides Pflicht; Mitglied: Wohnort Pflicht, Handy leer = Ansprechperson. Prüfung `handy_normal()`.
  Nie öffentlich (nur Verwaltung, Export, Sicherung).
- **Nennliste** (früher „Startliste“, Datei `startliste.php`) öffentlich, automatisch ab der ersten Anmeldung (Button auf der Rennkarte), ohne Freigabe.
- **Startnummer** (`teilnehmer.startnummer`) vergibt das Zeitnehmungsprogramm; nur per Excel-Import (Spalte „Startnr.“), je Rennen eindeutig.
- **Nenngeld**: in der Verwaltung abhaken (alle Rollen), Einzel je Person (`teilnehmer.bezahlt_am`),
  Mannschaft je Mannschaft (`mannschaft.bezahlt_am`, gilt für alle Mitglieder); Helfer `nenngeld_bezahlt()`. Nie öffentlich.
- **Ergebnisse** erst öffentlich, wenn ein Administrator oder Rennleiter freigibt.
- **Benutzer** gelten global (nicht pro Rennen). Rollen: Administrator (alles), Rennleiter (alles rund um Rennen: anlegen, bearbeiten, löschen, Anmeldungen korrigieren,
  Klassen, Ergebnisse freigeben; **keine** Benutzerverwaltung, **keine** Datensicherung) und Auswerter (ansehen, Export, Import, Nenngeld abhaken).
  Mindestens ein aktiver Admin bleibt immer; eigenes Konto nicht selbst änderbar; Passwort ≥ 12 Zeichen; 5 Fehlversuche/15 min sperren.
- **Zeiten**: Export mit ID-Spalte, Zeit-Spalte als Text; Import mit Vorschau. Formate: `0:58,42`, `58,42`, `0:58.42`,
  Excel-Zeitwert, `DNF/DNS/DSQ`; leer = unverändert.

## Umgebungen
- **Test-VM** `test` (Heimserver, nur Heimnetz/Tailscale): `http://192.168.1.21:8081/` bzw. `http://test:8081/`,
  Verwaltung `/admin/`. Ordner `/var/www/skweer-anmeldung/` (public, src, tools, sql, vendor, logs, config.php).
  Rechte `geri:www-data`, Ordner 750, Dateien 640; `logs/` für www-data beschreibbar. Mails im Test → `logs/mail.log`.
  Server/Firewall/Backup betreut das Projekt „HomeServer_Einrichtung“, nicht dieses.
- **Hoster** domaintechnik.at (Control Panel von ledl.net), Webspace `/var/home/skweer_at/`: `www/anmeldung/` = `public/`,
  `rennanmeldung-app/` = App-Ordner (außerhalb `www`). PHP 8.3 nur für das Verzeichnis `www/anmeldung` eingestellt
  (Entwicklung → Webserver Einstellungen), die Siquando-Seite bleibt auf der Domain-Einstellung. Datenbank im
  Kundenbereich des **Vereins** mit **MySQL 5.7** anlegen (8.x geht nicht, siehe oben); als `db.host` den Hostnamen
  aus dem Control Panel eintragen, nicht `localhost` (landet bei einem 8er-Server); Tabellen per MySQL Workbench (`schema.sql`), erster Admin per Hash-INSERT.
  `config.php`: `mail.mode='send'`, `cookie_secure=true`, `debug=false`. Einbindung in Siquando als Link auf `/anmeldung/`
  (empfohlen) oder iframe. Siquando darf beim Veröffentlichen den Ordner `anmeldung` nicht löschen. Schritte: `docs/testumgebung.md`.
- Zugangsdaten nur in KeePassXC, nie in Dateien, Chats oder Repos.

## Arbeitsweise
- Jede Änderung auf eigenem **Branch mit Pull Request** (Vorlage `.github/pull_request_template.md`), CHANGELOG-Eintrag,
  `php tests/run.php` grün. Der Entwickler testet auf der VM und merged.
- Update der VM am Laptop: `git switch main; git pull; .\tools\update-rennanmeldung.ps1`.
- Im Claude-Sandbox gibt es kein MySQL und kein Composer-Internet: PhpSpreadsheet-Teile (Export, Import, Sicherung) dort
  nicht ausführbar → im PR als „auf der VM prüfen“ markieren. Abläufe mit DB lassen sich mit einer SQLite-Ersatzdatenbank
  und `php -S` durchspielen (Spalten typisiert anlegen, sonst greifen Vergleiche nicht).
- Schema-Änderungen nach dem Go-live nie über `schema.sql`, sondern als eigenes Skript `sql/migration_NNN_<was>.sql`.

## Offen
- Excel-Export/-Import und Datensicherung auf der Test-VM durchtesten.
- Mit dem Verein klären: Klassen und Jahrgänge (Startwerte in `schema.sql` sind ein Beispiel), Wertungsregeln, Einwilligungstext.
- Datenschutz: Verein prüft Text von `datenschutz.php` und `docs/datenschutz-homepage.md`, trägt ZVR/Anschrift/Kontakt ein (`verein` in config) und legt die Speicherdauer fest (Löschen alter E-Mail-Adressen gibt es noch nicht als Funktion).
- Hoster klären: Web-Ordner/Ordner außerhalb, PHP-Version (8.3 empfohlen), `mail()` oder SMTP nötig, HTTPS.
- Bei iframe-Einbindung: automatische Höhe (postMessage) noch einbauen.
- Bedienungsanleitung für den Verein (mit Screenshots, als PDF), wenn alles fertig ist.
- `info.php` auf der VM löschen; beim Hoster nie anlegen.

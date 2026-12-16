# Änderungen

Neueste Version oben. Format: [Keep a Changelog](https://keepachangelog.com/de/1.1.0/),
Versionsnummern nach dem Schema Haupt.Neben.Korrektur.

## [Unveröffentlicht]
### Neu
- **Rennvorlagen** (Verwaltung → Vorlagen): alle Einstellungen eines Rennens mit eigener Klassentabelle und Saison, ohne Termine.
  „Neues Rennen daraus“ mit Vorschau der Klassen; die Jahrgänge werden um (Rennjahr − Saison) verschoben. Beim Rennen
  „Als Vorlage speichern“ (ersetzt eine Vorlage mit gleichem Namen). Die drei Rennen des Vereins sind als Vorlagen angelegt
  (Klubmeisterschaft, Schülerskirennen, 3-Dörfer-Kombination); Klassen von Klubmeisterschaft und Schülerskirennen = Kopie der
  allgemeinen Klassen-Vorlage, bitte laut Ausschreibung anpassen.
- **Mannschaft mit mindestens/höchstens** Fahrern (z. B. 3 bis 4): Personen über der Mindestzahl sind im Formular optional.
- **Verein / Körperschaft** je Mannschaft (beim Rennen einschaltbar, dann Pflicht): Formular, Korrektur, Nennliste (am Handy
  ausgeblendet), Ergebnisse, Verwaltung, Excel-Export und Datensicherung.
- **Mannschaft in der höchsten Klasse werten** (beim Rennen schaltbar): eine Mannschaftswertung je Klasse, die älteste Person
  bestimmt die Klasse, keine Trennung nach m/w (Ergebnisse, Verwaltung, Excel, Nennliste).
- **Einzelwertung veröffentlichen** beim Rennen abschaltbar (bei Mannschaftsrennen nur Mannschaftswertung in Ergebnissen und Excel).
- **Hinweis zur Familienwertung** je Rennen (z. B. „Nur gemeinsam mit einem Elternteil.“), steht im Anmeldeformular.
- **Startnummer** je Person: kommt aus der Zeitnehmung über den Excel-Import (neue Spalte O „Startnr.“, Zeit bleibt in Spalte K);
  Prüfung auf doppelte Nummern; angezeigt in Nennliste, Verwaltung, Export und Sicherung.
- `sql/migration_008_rennvorlagen.sql` (bestehende Rennen: feste Mannschaftsgröße wie bisher, Einzelwertung an)
- Tests für Vorlagen, Jahrgänge verschieben, Mannschaft je Klasse, optionale Mitglieder und Startnummern-Import (146 Prüfungen)
### Geändert
- „Startliste“ heißt jetzt **„Nennliste“** (Button, Überschrift, Einwilligungstext, Datenschutz); die Adresse `startliste.php` bleibt.
- Verwaltung „Rennen“: „+ Neues Rennen aus Vorlage“ und „+ Neues Rennen (leer)“; „Klassen“ heißt „Klassen (allgemeine Vorlage)“
  und gilt nur noch für Rennen ohne Rennvorlage.
- Import heißt „Zeiten/Startnr. importieren“; eine Datei nur mit Startnummern (ohne Spalte „Zeit“) geht auch.
- **Wohnort und Handynummer** bei der Anmeldung: Einzel je Person beides Pflicht; Mannschaft: Handynummer der Ansprechperson
  Pflicht, je Mitglied Wohnort Pflicht und Handynummer optional (leer = Ansprechperson). Nie öffentlich; sichtbar in der
  Teilnehmerliste der Verwaltung (Spalte Wohnort, Handy unter der E-Mail), korrigierbar unter „Anmeldung bearbeiten“, im
  Excel-Export (Spalten M/N, die Zeit bleibt in Spalte K) und in der Datensicherung. Einwilligungstext und Datenschutzseite ergänzt.
- `sql/migration_007_wohnort_handy.sql` (bestehende Anmeldungen: Felder leer)
- Neue Rolle **Rennleiter** zwischen Auswerter und Administrator: darf alles rund um die Rennen (anlegen, bearbeiten, löschen,
  Anmeldungen korrigieren und löschen, Klassen pflegen, Ergebnisse veröffentlichen, Export/Import, Nenngeld), aber keine Benutzer
  verwalten und keine Datensicherung herunterladen
- Benutzerverwaltung: Rolle per Auswahl (Administrator/Rennleiter/Auswerter) statt Umschalt-Knopf; `tools/create_admin.php --rennleiter`
- `sql/migration_006_rolle_rennleiter.sql` (bestehende Benutzer behalten ihre Rolle)
- Snowboard je Rennen anbieten („Snowboard anbieten“ beim Rennen): Auswahl Ski/Snowboard im Anmeldeformular; Snowboarder ohne
  Altersklasse, Wertung nur weiblich/männlich – eigener Reiter „Snowboard“ in den Ergebnissen, Klasse „Snowboard“ in Startliste
  und Verwaltung, Spalte „Ski/Snowboard“ und Blatt „Snowboard“ im Excel-Export, Spalte in der Datensicherung
- Je Rennen schaltbar: Snowboarder in Mannschaften erlaubt, Snowboarder zählen zur Familienwertung (beides Standard ja)
- Anmeldung korrigieren: Ski/Snowboard änderbar
- `sql/migration_005_snowboard.sql` (bestehende Rennen: Snowboard aus; bestehende Anmeldungen: Ski)
- Datenschutzerklärung der Anmeldung (`datenschutz.php`); Vereinsangaben in `config.php` unter `verein` (leere Felder sichtbar als „[bitte eintragen]“); Link „Datenschutz“ in der Fußzeile aller öffentlichen Seiten
- `app.datenschutz_url` leer = eigene Seite `datenschutz.php` (Helfer `datenschutz_link()`)
- Vorlage für eine Datenschutzseite der ganzen Homepage in Siquando: `docs/datenschutz-homepage.md`
- Fehlgeschlagene Login-Versuche (mit IP-Adresse) werden nach einem Tag gelöscht
- Startzeit je Rennen; angezeigt auf Rennübersicht, Anmeldeseite, Startliste, Ergebnissen, in der Bestätigungsmail und im Export
- Anmeldestart (Datum + Uhrzeit): erst ab dann ist die Online-Anmeldung offen; davor „Anmeldung ab …“
- Anmeldeschluss mit Uhrzeit (bisher nur Datum); ohne Eintrag gilt er bis zum Rennbeginn; vor dem Start und nach dem Schluss speichert der Server keine Anmeldung
- Verwaltung: Anmeldungen korrigieren (nur Administratoren) – Person (Name, Jahrgang, Kategorie, E-Mail, Familie) und Mannschaft (Name, E-Mail Ansprechperson), auch nach dem Anmeldeschluss; Änderungen in `logs/app.log`
- `sql/migration_004_startzeit_nennschluss.sql` (bestehende Anmeldeschlüsse gelten weiter bis 23:59 Uhr)
- Tests für Anmeldestart/-schluss, Startzeit und Prüfung der Personendaten
### Geändert
- Excel-Export Blatt „Teilnehmer“: neue Spalte „Ski/Snowboard“, die Zeit steht jetzt in Spalte K (der Import findet sie weiter über die Überschrift)
- Prüfung der Personendaten von `anmelden.php` nach `src/anmeldung.php` verschoben (gemeinsam mit der Verwaltung)
- Verwaltung „Rennen bearbeiten“: Formular in zwei Blöcke geteilt – links Renndetails, rechts Termine (Anmeldestart und -schluss, Datum und Uhrzeit nebeneinander); unter 960 px untereinander
### Geändert
- Verwaltung: gut sichtbarer Button „← Zur Anmeldeseite“ im Kopf (auch auf der Login-Seite), um die Verwaltung zu verlassen
- Logo verlinkt auf die Vereins-Homepage (`app.homepage_url`, ohne Eintrag https://www.skweer.at/), jetzt auch in der Verwaltung; öffnet mit `target="_top"` (iframe-tauglich)
- Hoster: Datenbank auf MySQL 5.7 (PHP beim Hoster kann `caching_sha2_password` von MySQL 8 nicht), PHP 8.3 per Verzeichnis-Einstellung; Doku und CLAUDE.md angepasst

### Neu
- Vereinslogo als Vektorgrafik (`public/assets/bilder/logo.svg`, aus dem JPG nachgezeichnet) im Kopf der öffentlichen Seiten und der Verwaltung; Favicon und Apple-Touch-Icon; Schalter `app.kopf_logo`
- Öffentliche Startliste je Rennen (`startliste.php`), Button „Startliste“ auf der Rennkarte ab der ersten Anmeldung; gruppiert nach Klasse und Kategorie, Reiter „Mannschaften“
- Nenngeld in der Verwaltung abhaken: Einzelanmeldung je Person, Mannschaft je Mannschaft; Zähler beim Rennen; Spalte in Export und Sicherung
- `sql/migration_003_nenngeld.sql`
- Familienwertung je Rennen ein- und ausschaltbar (Rennen bearbeiten); ohne Familienwertung keine Familienfelder im Formular, kein Reiter, kein Excel-Blatt
- `sql/migration_002_familienwertung.sql`
- Klassen nach Jahrgangstabelle: Vorlage in der Verwaltung (Klassen), Kopie je Rennen, „Alle Jahrgänge ±1“, Prüfung auf Überschneidungen und Lücken, Hinweis bei Personen ohne Klasse
- `sql/migration_001_klassen.sql` für bestehende Datenbanken
- `CLAUDE.md` mit Projektwissen (Technik, Regeln, Umgebungen, Arbeitsweise, offene Punkte)
- Datensicherung in der Verwaltung (nur Administratoren): alle Rennen, Mannschaften, Teilnehmer und Benutzer als Excel-Datei, ohne Passwörter
- `tools/update-rennanmeldung.ps1`: neuen Stand mit einem Befehl auf die Test-VM bringen (Pull, Tests, Kopieren, Rechte)
- Excel-Export eines Rennens: Blätter Info, Teilnehmer (mit ID und Zeit-Spalte), Einzel-, Mannschafts- und Familienwertung
- Zeit-Import aus der exportierten Datei mit Vorschau, Prüfung (Format, unbekannte/doppelte ID, falsches Rennen) und Übernahme
- Öffentliche Ergebnislisten (Einzel nach Klasse, Mannschaft, Familie), nur nach Freigabe
- Schrift Open Sans selbst ausgeliefert (keine Verbindung zu Google)
- Link „Verwaltung“ unten auf den öffentlichen Seiten (abschaltbar mit `app.verwaltung_link`)
- Tests für Zeiten lesen und Zeit-Import
### Geändert
- Einwilligungstext: Veröffentlichung in Start- **und** Ergebnisliste
- Klasse wird nicht mehr aus Altersgrenzen in `config.php` berechnet (`klassen` aus der Konfiguration entfernt)
- Excel-Hilfsfunktionen nach `src/excel.php` ausgelagert (Export und Sicherung nutzen sie gemeinsam)
- Teilnehmertabelle der Verwaltung kompakter: Name und E-Mail in einer Spalte, Familie nur wenn gesetzt, Löschen als Symbol, gestreift, Kopf bleibt stehen; Suchfeld und Sortieren per Klick
- Werkzeugleiste beim Rennen in zwei Gruppen (Veröffentlichen | Bearbeiten, Import, Export); Verwaltung breiter (1440 px)
- Tabellen-Styles von `admin.css` nach `style.css` verschoben (auch für öffentliche Ergebnisse)
### Behoben
-

## [0.1.0] – 2026-12-08
### Neu
- Projekt angelegt aus dem Software-Template
- Datenbankschema: Rennen, Mannschaften, Teilnehmer, Benutzer, Login-Fehlversuche
- Öffentliche Rennübersicht, Einzel- und Mannschaftsanmeldung mit Prüfungen, Einwilligung und Bestätigungsmail
- Verwaltung mit Login (Rollen Administrator und Auswerter): Rennen anlegen, bearbeiten, löschen;
  Teilnehmerliste; Mannschafts- und Familienwertung; Ergebnisse freigeben; Benutzerverwaltung; eigenes Passwort
- Statusseite zur Installationsprüfung, Skript zum Anlegen des ersten Administrators
- Automatische Tests für Zeitformat, Altersklassen, Formularfelder und Wertungen

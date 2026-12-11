# Bedienung

## Anmeldung (öffentlich)

1. Rennübersicht: Rennen wählen → „Einzeln anmelden“ oder „Mannschaft anmelden“ (je nach Rennart).
2. **Einzeln:** Vorname, Nachname, Geburtsjahr, Kategorie (m/w), E-Mail, Wohnort, Handynummer (alle Pflicht; bei Kindern
   die Nummer eines Elternteils); optional Familienwertung mit Familienname. „Absenden & weitere Person“ behält Nachname,
   E-Mail, Wohnort, Handynummer und Familie für das nächste Familienmitglied.
3. **Mannschaft:** Mannschaftsname, E-Mail und Handynummer der Ansprechperson, darunter alle Fahrer (Anzahl je Rennen)
   mit Wohnort (Pflicht). Leere E-Mail bzw. Handynummer bei einer Person = die der Ansprechperson.
   Wohnort und Handynummer stehen nur in der Verwaltung und im Excel-Export, nie öffentlich.
4. Häkchen zur Veröffentlichung in den Ergebnislisten setzen (Pflicht; bei Minderjährigen ein Elternteil).
5. Bestätigungsmail an die angegebene Adresse.
6. Ab der ersten Anmeldung zeigt die Rennkarte den Button **„Startliste“**: alle Angemeldeten nach Klasse und Kategorie, bei Mannschaftsrennen zusätzlich die Mannschaften. Ohne E-Mail und Nenngeld.

Die Online-Anmeldung ist nur zwischen **Anmeldestart** und **Anmeldeschluss** (je Datum und Uhrzeit, Ortszeit Wien) offen;
vorher und danach speichert der Server nichts, auch wenn ein Formular noch offen ist. Ohne Anmeldestart ist sie sofort offen,
ohne Anmeldeschluss bis zum Rennbeginn (Datum + Startzeit). Doppelte Personen und vergebene Mannschaftsnamen werden abgelehnt.

## Verwaltung (`/admin/`)

| Funktion | Administrator | Rennleiter | Auswerter |
|---|---|---|---|
| Rennen, Teilnehmer, Wertungen ansehen | ja | ja | ja |
| Excel exportieren, Zeiten importieren | ja | ja | ja |
| Nenngeld abhaken | ja | ja | ja |
| Rennen anlegen, bearbeiten, löschen | ja | ja | – |
| Anmeldungen korrigieren (Personen, Mannschaften) | ja | ja | – |
| Personen und Mannschaften löschen | ja | ja | – |
| Ergebnisse veröffentlichen | ja | ja | – |
| Klassen pflegen | ja | ja | – |
| Benutzer verwalten | ja | – | – |
| Datensicherung herunterladen | ja | – | – |
| Eigenes Passwort ändern | ja | ja | ja |

- **Rennen bearbeiten:** Sind schon Anmeldungen da, bleiben bestehende Mannschaften bei einer Änderung von
  Rennart oder Mannschaftsgröße unverändert (Hinweis erscheint).
- **Startzeit, Anmeldestart, Anmeldeschluss:** beim Rennen. Die Startzeit steht auf der Rennübersicht, der Anmeldeseite,
  der Startliste und in der Bestätigungsmail. Anmeldestart ohne Uhrzeit = ab 00:00 Uhr, Anmeldeschluss ohne Uhrzeit = bis 23:59 Uhr.
- **Anmeldung korrigieren:** In der Teilnehmerliste beim Stift-Symbol: Vorname, Nachname, Geburtsjahr, Kategorie, E-Mail,
  Wohnort, Handynummer und Familie ändern. Bei Mannschaften (Reiter „Mannschaftswertung“, Stift) Name, E-Mail und Handynummer der Ansprechperson; dort auch
  die Mitglieder. Geht auch nach dem Anmeldeschluss. Zeit und Nenngeld bleiben unverändert; die Klasse folgt dem Geburtsjahr.
  Jede Änderung steht in `logs/app.log`.
- **Familienwertung:** beim Rennen ein- oder ausschaltbar. Ohne Familienwertung fragt das Anmeldeformular nicht nach der Familie.
- **Snowboard:** beim Rennen „Snowboard anbieten“ anhaken. Dann wählt jede Person im Formular Ski oder Snowboard.
  Snowboarder haben keine Altersklasse (Klasse „Snowboard“) und werden nur nach weiblich/männlich gewertet
  (eigener Reiter „Snowboard“ bei den Ergebnissen, eigenes Blatt im Excel). Zwei weitere Häkchen: „Snowboarder dürfen in
  Mannschaften fahren“ (Zeit zählt wie bei Ski) und „Snowboarder zählen zur Familienwertung“. Ski/Snowboard lässt sich beim
  Korrigieren einer Anmeldung ändern.
- **Rennen löschen:** löscht alle Anmeldungen mit; zur Bestätigung `LÖSCHEN` eintippen.
- **Benutzer:** Es bleibt immer mindestens ein aktiver Administrator. Ein deaktiviertes Konto ist sofort abgemeldet.
- **Passwort vergessen:** Ein Administrator setzt unter „Benutzer“ ein neues Passwort.

## Zeiten erfassen

1. Beim Rennen „Excel exportieren“. Die Datei hat die Blätter Info, Teilnehmer, Einzelwertung, Snowboard (wenn angeboten), Mannschafts- und Familienwertung.
2. Im Blatt „Teilnehmer“ die gelbe Spalte „Zeit“ ausfüllen: `0:58,42` (auch `58,42` oder `0:58.42`) oder `DNF`, `DNS`, `DSQ`.
   Die Spalte „ID“ nicht verändern. Leere Zeit = bleibt unverändert.
3. „Zeiten importieren“ → Datei hochladen → Vorschau prüfen: grün = wird übernommen, grau = unverändert, rot = Fehler.
4. „… Zeiten übernehmen“. Zeilen mit Fehler werden ausgelassen; korrigierte Datei einfach noch einmal hochladen.

## Ergebnisse veröffentlichen

Ein Administrator klickt beim Rennen „Ergebnisse veröffentlichen“. Dann erscheint in der Rennübersicht der Button
„Ergebnisse“ mit Einzelwertung (nach Klasse und Kategorie), Snowboard (nur nach Kategorie), Mannschafts- und Familienwertung. Öffentlich sind nur
Name, Jahrgang, Mannschaft und Zeit. „Veröffentlichung zurückziehen“ blendet sie wieder aus.

## Datensicherung

Unter „Datensicherung“ lädt ein Administrator alle Daten als eine Excel-Datei herunter (Blätter Info, Rennen,
Mannschaften, Teilnehmer, Benutzer; ohne Passwörter). Empfehlung: vor und nach jedem Rennen. Die Datei enthält
personenbezogene Daten und gehört an einen sicheren Ort. Unabhängig davon sichert der Hoster die Datenbank.

## Klassen

Die Klasse ergibt sich aus dem Jahrgang nach einer Tabelle (z. B. Schüler: Jahrgang 2012 bis 2016).

- **Vorlage** (Verwaltung → Klassen): gilt für neu angelegte Rennen. Zur neuen Saison „Alle Jahrgänge + 1“.
- **Je Rennen** (beim Rennen → Klassen): Kopie der Vorlage, die nur für dieses Rennen gilt. Änderungen wirken sofort auf
  Teilnehmerliste, Wertungen und Ergebnisse dieses Rennens; „Aus Vorlage übernehmen“ setzt sie zurück.
- Neue Klasse: in eine leere Zeile eintragen. Klasse entfernen: Zeile leeren. Jahrgänge dürfen sich nicht überschneiden.
- Passt jemand in keine Klasse, steht bei ihm „–“ und beim Rennen erscheint ein gelber Hinweis.

## Nenngeld

- **Einzelanmeldung:** In der Teilnehmerliste beim Rennen in der Spalte „Nenngeld“ auf „offen“ klicken → „✓ bezahlt“.
- **Mannschaft:** Im Reiter „Mannschaftswertung“ je Mannschaft abhaken; in der Teilnehmerliste steht dann bei allen Mitgliedern „bezahlt (Mannschaft)“.
- Zurücksetzen: auf „✓ bezahlt“ klicken (mit Rückfrage). Oben beim Rennen steht, wie viele Einzel und Mannschaften bezahlt haben.
- Mit „Nenngeld“ im Suchfeld bzw. Klick auf den Spaltenkopf sortieren lassen sich offene Zahlungen schnell finden.

## Datenschutz

Die Seite **Datenschutz** (Link unten auf jeder öffentlichen Seite, `datenschutz.php`) nimmt Vereinsname, Anschrift, ZVR-Zahl,
Vertretung, E-Mail, Hoster und Speicherdauer aus `config.php` (Abschnitt `verein`). Fehlende Angaben stehen gelb als
„[bitte eintragen]“ auf der Seite. Hat der Verein später eine eigene Datenschutzseite auf der Homepage, deren Adresse in
`app.datenschutz_url` eintragen; leer = `datenschutz.php`.

Widerruft jemand die Einwilligung zur Veröffentlichung: in der Verwaltung beim Rennen die Person (Papierkorb) löschen.

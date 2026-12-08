# Bedienung

## Anmeldung (öffentlich)

1. Rennübersicht: Rennen wählen → „Einzeln anmelden“ oder „Mannschaft anmelden“ (je nach Rennart).
2. **Einzeln:** Vorname, Nachname, Geburtsjahr, Kategorie (m/w), E-Mail; optional Familienwertung mit
   Familienname. „Absenden & weitere Person“ behält Nachname, E-Mail und Familie für das nächste Familienmitglied.
3. **Mannschaft:** Mannschaftsname und E-Mail der Ansprechperson, darunter alle Fahrer (Anzahl je Rennen).
   Leere E-Mail bei einer Person = Adresse der Ansprechperson.
4. Häkchen zur Veröffentlichung in den Ergebnislisten setzen (Pflicht; bei Minderjährigen ein Elternteil).
5. Bestätigungsmail an die angegebene Adresse.

Nach dem Anmeldeschluss ist keine Anmeldung mehr möglich. Doppelte Personen und vergebene Mannschaftsnamen werden abgelehnt.

## Verwaltung (`/admin/`)

| Funktion | Administrator | Auswerter |
|---|---|---|
| Rennen, Teilnehmer, Wertungen ansehen | ja | ja |
| Excel exportieren, Zeiten importieren | ja | ja |
| Rennen anlegen, bearbeiten, löschen | ja | – |
| Personen und Mannschaften löschen | ja | – |
| Ergebnisse veröffentlichen | ja | – |
| Benutzer verwalten | ja | – |
| Eigenes Passwort ändern | ja | ja |

- **Rennen bearbeiten:** Sind schon Anmeldungen da, bleiben bestehende Mannschaften bei einer Änderung von
  Rennart oder Mannschaftsgröße unverändert (Hinweis erscheint).
- **Rennen löschen:** löscht alle Anmeldungen mit; zur Bestätigung `LÖSCHEN` eintippen.
- **Benutzer:** Es bleibt immer mindestens ein aktiver Administrator. Ein deaktiviertes Konto ist sofort abgemeldet.
- **Passwort vergessen:** Ein Administrator setzt unter „Benutzer“ ein neues Passwort.

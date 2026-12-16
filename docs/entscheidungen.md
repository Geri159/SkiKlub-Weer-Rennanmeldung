# Entscheidungen

| Thema | Entscheidung | Warum |
|---|---|---|
| Technik | PHP ohne Framework, MySQL | Verein hat nur Webhosting mit PHP und MySQL, keinen eigenen Server |
| PHP-Version | Code für PHP 8.1, Composer auf 8.1 festgelegt | Verein läuft auf 8.1, Test-VM auf 8.3 – Code muss auf beiden laufen |
| Einbindung | Link (empfohlen) oder iframe in Siquando | Siquando erzeugt statische Seiten; die Anmeldung läuft als eigener PHP-Ordner daneben |
| Optik | Open Sans, Blau #0F35B7/#004DA5, eckige Buttons, Hintergrund #EBEBEB | übernommen von skweer.at, damit die Anmeldung wie ein Teil der Homepage wirkt |
| Mannschaften | Mannschaft wird zuerst angelegt, darunter die Fahrer | keine Zuordnungsfehler durch Tippfehler im Mannschaftsnamen |
| Mannschaftsgröße | pro Rennen einstellbar (2–10), alle Plätze Pflicht; Zahl der gewerteten Zeiten ebenfalls einstellbar | Wunsch Verein; Wertung muss zur Größe passen |
| Rennart | Einzel, Mannschaft oder kombiniert pro Rennen | Anmeldeformular zeigt nur die passenden Möglichkeiten |
| Wertung | Mannschaft und Familie: Summe der n besten Zeiten; weniger Zeiten = nicht gewertet; DNF/DNS/DSQ zählen nicht | einfache, nachvollziehbare Regel; n pro Rennen einstellbar |
| Klassen | Tabelle Jahrgang von–bis → Klasse; Vorlage + Kopie je Rennen; live berechnet | Wunsch Verein (Einteilung nach Jahrgängen, vom Verein selbst pflegbar); Kopie je Rennen, damit Ergebnisse vergangener Saisonen nicht umgeschrieben werden |
| Benutzer | global für alle Rennen; Rollen Administrator, Rennleiter (alles rund um Rennen, keine Benutzer, keine Datensicherung) und Auswerter | Wunsch Verein; Rennleiter seit 12/2026 |
| Passwörter | `password_hash`, mind. 12 Zeichen; Sperre nach 5 Fehlversuchen in 15 Minuten | Schutz gegen Raten |
| Zurücksetzen | Administrator setzt neues Passwort, kein Mail-Link | weniger Aufwand am Hosting, für wenige Vereinsleute ausreichend |
| Datenschutz | Pflicht-Einwilligung zur Veröffentlichung in Ergebnislisten; öffentlich nur Name, Jahrgang, Klasse, Mannschaft, Zeit | DSGVO; E-Mail-Adressen nie öffentlich. Mit der Datenschutzerklärung des Vereins abgleichen |
| Ergebnisse | erst nach Freigabe durch einen Administrator oder Rennleiter öffentlich | Auswerter können in Ruhe Zeiten eintragen |
| Zeiten | Export mit ID-Spalte, Zeiten in Excel eintragen, Import mit Vorschau | Zuordnung über die ID statt über Namen |
| Spam | CSRF-Token und unsichtbares Honeypot-Feld, kein Captcha | ohne externe Dienste und ohne Hürde für Menschen |
| Testumgebung | eigene VM am Heimserver statt SQL Server am Laptop | gleiche Datenbank (MySQL) wie beim Hoster |
| Schrift | Open Sans als Datei in `public/assets/fonts/` (OFL-Lizenz), nicht von Google geladen | keine Datenübertragung an Google (DSGVO), gleiche Schrift wie skweer.at |
| Zeit-Spalte im Export | als Text formatiert | Excel wandelt „0:58,42“ sonst in eine Uhrzeit um; der Import versteht trotzdem beides |
| Verwaltungs-Link | kleiner Link unten auf den öffentlichen Seiten, abschaltbar | Wunsch Verein; der Login schützt die Verwaltung, nicht das Verstecken der Adresse |
| Nennliste (früher „Startliste“) | öffentlich ab der ersten Anmeldung, ohne Freigabe; Einwilligungstext deckt Nenn- und Ergebnisliste ab | Wunsch Verein; Teilnehmer sehen, wer schon angemeldet ist |
| Startnummer | vergibt das Zeitnehmungsprogramm; Übernahme per Excel-Import (Spalte „Startnr.“), nicht im Anmeldeformular | Verein, Dezember 2026 |
| Rennvorlagen | je Rennen des Vereins eine Vorlage mit eigener Klassentabelle und Saison; beim Anlegen werden die Jahrgänge auf das Rennjahr verschoben | genau 3 gleichbleibende Rennen pro Jahr (Kriterienliste Verein, Dezember 2026) |
| 3-Dörfer-Kombination | 3 bis 4 Fahrer, Verein/Körperschaft Pflicht, nur Mannschaftswertung, Mannschaft in der höchsten Klasse ihrer Mitglieder, keine Trennung m/w | Verein, Dezember 2026 |

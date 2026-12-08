# Tests

Automatische Tests. Jeder Test soll ohne Handarbeit laufen und am Ende klar
„bestanden“ oder „fehlgeschlagen“ melden. Befehl zum Ausführen im Haupt-README eintragen.

`php tests/run.php` prüft die Fachlogik ohne Datenbank: Zeitformat, Altersklassen, Anmeldeschluss,
Formularfelder, Einzel-, Mannschafts- und Familienwertung (inkl. DNF und gleicher Zeiten).
Abläufe mit Datenbank (Anmeldung, Verwaltung) werden auf der Test-VM von Hand geprüft.

-- Migration 004: Startzeit je Rennen, Anmeldestart (Freischaltung) und Anmeldeschluss (Nennschluss) mit Uhrzeit.
-- Läuft auf MySQL 5.7 und 8.0.
-- NUR EINMAL ausführen (ein zweites Mal meldet "Duplicate column name" – dann ist sie schon da).
-- Einspielen: mysql -u skweer_user -p skweer_test < sql/migration_004_startzeit_nennschluss.sql

ALTER TABLE rennen ADD COLUMN startzeit TIME NULL AFTER datum;

-- Ab wann die Online-Anmeldung offen ist; NULL = sofort.
ALTER TABLE rennen ADD COLUMN anmeldestart DATETIME NULL AFTER ort;

-- Anmeldeschluss bisher nur Datum (galt bis Ende des Tages) → jetzt Datum mit Uhrzeit.
ALTER TABLE rennen MODIFY anmeldeschluss DATETIME NULL;

-- Bisherige Einträge sollen weiter bis Ende des Tages gelten (sonst wäre schon um 0:00 Schluss).
UPDATE rennen SET anmeldeschluss = ADDTIME(anmeldeschluss, '23:59:00')
 WHERE anmeldeschluss IS NOT NULL AND TIME(anmeldeschluss) = '00:00:00';

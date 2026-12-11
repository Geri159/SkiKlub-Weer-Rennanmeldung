-- Migration 006: neue Rolle "Rennleiter" zwischen Auswerter und Administrator.
-- Rennleiter dürfen alles rund um die Rennen, aber keine Benutzer verwalten und keine Datensicherung.
-- Läuft auf MySQL 5.7 und 8.0. Bestehende Benutzer behalten ihre Rolle.
-- Kann gefahrlos auch ein zweites Mal ausgeführt werden.
-- Reihenfolge beim Update: ZUERST diese Migration, DANN die neuen Dateien hochladen.
-- Einspielen: mysql -u skweer_user -p skweer_test < sql/migration_006_rolle_rennleiter.sql

ALTER TABLE benutzer
    MODIFY rolle ENUM('admin','rennleiter','auswerter') NOT NULL DEFAULT 'auswerter';

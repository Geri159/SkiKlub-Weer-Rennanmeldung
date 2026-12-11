-- Migration 007: Wohnort und Handynummer bei der Anmeldung.
-- Je Person Wohnort und Handynummer, je Mannschaft die Handynummer der Ansprechperson.
-- Beides wird nie veröffentlicht (nur Verwaltung und Excel-Export).
-- Läuft auf MySQL 5.7 und 8.0. Bestehende Anmeldungen bekommen leere Felder.
-- NUR EINMAL ausführen (ein zweites Mal meldet "Duplicate column name" – dann ist sie schon da).
-- Reihenfolge beim Update: ZUERST diese Migration, DANN die neuen Dateien hochladen.
-- Einspielen: mysql -u skweer_user -p skweer_test < sql/migration_007_wohnort_handy.sql

ALTER TABLE mannschaft
    ADD COLUMN kontakt_handy VARCHAR(30) NOT NULL DEFAULT '' AFTER kontakt_email;

ALTER TABLE teilnehmer
    ADD COLUMN wohnort VARCHAR(100) NOT NULL DEFAULT '' AFTER email,
    ADD COLUMN handy   VARCHAR(30)  NOT NULL DEFAULT '' AFTER wohnort;

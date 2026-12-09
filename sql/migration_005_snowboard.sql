-- Migration 005: Snowboard je Rennen anbieten. Snowboarder haben keine Altersklassen,
-- sie werden nur nach Kategorie (weiblich/männlich) gewertet.
-- Läuft auf MySQL 5.7 und 8.0.
-- NUR EINMAL ausführen (ein zweites Mal meldet "Duplicate column name" – dann ist sie schon da).
-- Reihenfolge beim Update: ZUERST diese Migration, DANN die neuen Dateien hochladen.
-- Einspielen: mysql -u skweer_user -p skweer_test < sql/migration_005_snowboard.sql

-- Je Rennen: Snowboard anbieten (Standard aus, bestehende Rennen bleiben wie bisher),
-- Snowboarder in Mannschaften erlaubt, Snowboarder zählen zur Familienwertung (beides Standard ja).
ALTER TABLE rennen
    ADD COLUMN snowboard_aktiv      TINYINT(1) NOT NULL DEFAULT 0 AFTER familienwertung_aktiv,
    ADD COLUMN snowboard_mannschaft TINYINT(1) NOT NULL DEFAULT 1 AFTER snowboard_aktiv,
    ADD COLUMN snowboard_familie    TINYINT(1) NOT NULL DEFAULT 1 AFTER snowboard_mannschaft;

-- Je Person: Ski oder Snowboard. Alle bisherigen Anmeldungen sind Ski.
ALTER TABLE teilnehmer
    ADD COLUMN sportgeraet ENUM('ski','snowboard') NOT NULL DEFAULT 'ski' AFTER kategorie;

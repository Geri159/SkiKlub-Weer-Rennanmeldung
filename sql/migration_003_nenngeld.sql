-- Migration 003: Nenngeld bezahlt – bei Einzelanmeldung je Person, bei Mannschaften je Mannschaft.
-- NUR EINMAL ausführen (ein zweites Mal meldet "Duplicate column name" – dann ist sie schon da).
-- Einspielen: mysql -u skweer_user -p skweer_test < sql/migration_003_nenngeld.sql

ALTER TABLE teilnehmer ADD COLUMN bezahlt_am DATETIME NULL AFTER einwilligung_am;
ALTER TABLE mannschaft ADD COLUMN bezahlt_am DATETIME NULL AFTER kontakt_email;

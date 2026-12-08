-- Migration 002: Familienwertung je Rennen ein- und ausschaltbar.
-- NUR EINMAL ausführen (ein zweites Mal meldet "Duplicate column name" – dann ist sie schon da).
-- Einspielen: mysql -u skweer_user -p skweer_test < sql/migration_002_familienwertung.sql

ALTER TABLE rennen
    ADD COLUMN familienwertung_aktiv TINYINT(1) NOT NULL DEFAULT 1 AFTER familie_wertung;

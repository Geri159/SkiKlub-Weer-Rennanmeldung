-- Migration 008: Rennvorlagen, Startnummer, Verein/Körperschaft, Mannschaft min./max., Wertung je Klasse.
-- - rennen: mannschaft_min (Fahrer mindestens; mannschaft_groesse = höchstens), familie_hinweis (Text im Formular),
--   verein_abfragen (Verein/Körperschaft je Mannschaft), mannschaft_klasse (Mannschaft in der höchsten Klasse ihrer
--   Mitglieder werten), einzelwertung_aktiv (Reiter Einzelwertung in den Ergebnissen)
-- - mannschaft.verein, teilnehmer.startnummer (kommt aus der Zeitnehmung per Excel-Import)
-- - neue Tabellen rennen_vorlage und vorlage_klasse, dazu die drei Rennen des Vereins als Vorlagen
-- Läuft auf MySQL 5.7 und 8.0. Bestehende Rennen verhalten sich wie bisher (feste Mannschaftsgröße, Einzelwertung an).
-- NUR EINMAL ausführen (ein zweites Mal meldet "Duplicate column name" – dann ist sie schon da).
-- Reihenfolge beim Update: ZUERST diese Migration, DANN die neuen Dateien hochladen.
-- Einspielen: mysql -u skweer_user -p skweer_test < sql/migration_008_rennvorlagen.sql

SET NAMES utf8mb4;

ALTER TABLE rennen
    ADD COLUMN mannschaft_min      TINYINT UNSIGNED NOT NULL DEFAULT 4  AFTER typ,
    ADD COLUMN familie_hinweis     VARCHAR(255)     NOT NULL DEFAULT '' AFTER familienwertung_aktiv,
    ADD COLUMN verein_abfragen     TINYINT(1)       NOT NULL DEFAULT 0  AFTER snowboard_familie,
    ADD COLUMN mannschaft_klasse   TINYINT(1)       NOT NULL DEFAULT 0  AFTER verein_abfragen,
    ADD COLUMN einzelwertung_aktiv TINYINT(1)       NOT NULL DEFAULT 1  AFTER mannschaft_klasse;

-- Bisher feste Größe: mindestens = höchstens (WHERE mit Schlüssel, damit es auch im "Safe Update"-Modus läuft)
UPDATE rennen SET mannschaft_min = mannschaft_groesse WHERE id > 0;

ALTER TABLE mannschaft
    ADD COLUMN verein VARCHAR(150) NOT NULL DEFAULT '' AFTER name;

ALTER TABLE teilnehmer
    ADD COLUMN startnummer SMALLINT UNSIGNED NULL AFTER mannschaft_id;

CREATE TABLE rennen_vorlage (
    id                    INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    name                  VARCHAR(150)      NOT NULL,
    saison                SMALLINT UNSIGNED NOT NULL,   -- Jahr, für das die Jahrgänge der Klassen gelten
    startzeit             TIME              NULL,
    ort                   VARCHAR(150)      NOT NULL DEFAULT '',
    typ                   ENUM('einzel','team','kombi') NOT NULL DEFAULT 'kombi',
    mannschaft_min        TINYINT UNSIGNED  NOT NULL DEFAULT 4,
    mannschaft_groesse    TINYINT UNSIGNED  NOT NULL DEFAULT 4,
    mannschaft_wertung    TINYINT UNSIGNED  NOT NULL DEFAULT 3,
    familie_wertung       TINYINT UNSIGNED  NOT NULL DEFAULT 2,
    familienwertung_aktiv TINYINT(1)        NOT NULL DEFAULT 1,
    familie_hinweis       VARCHAR(255)      NOT NULL DEFAULT '',
    snowboard_aktiv       TINYINT(1)        NOT NULL DEFAULT 0,
    snowboard_mannschaft  TINYINT(1)        NOT NULL DEFAULT 1,
    snowboard_familie     TINYINT(1)        NOT NULL DEFAULT 1,
    verein_abfragen       TINYINT(1)        NOT NULL DEFAULT 0,
    mannschaft_klasse     TINYINT(1)        NOT NULL DEFAULT 0,
    einzelwertung_aktiv   TINYINT(1)        NOT NULL DEFAULT 1,
    erstellt_am           DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    geaendert_am          DATETIME          NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vorlage_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vorlage_klasse (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    vorlage_id     INT UNSIGNED      NOT NULL,
    name           VARCHAR(60)       NOT NULL,
    jahrgang_von   SMALLINT UNSIGNED NOT NULL,
    jahrgang_bis   SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_vorlage_klasse_vorlage (vorlage_id),
    CONSTRAINT fk_vorlage_klasse_vorlage FOREIGN KEY (vorlage_id)
        REFERENCES rennen_vorlage (id) ON DELETE CASCADE,
    CONSTRAINT chk_vorlage_klasse_jahre CHECK (jahrgang_von <= jahrgang_bis)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Die drei Rennen des Vereins (Kriterienliste Dezember 2026). Klassen der Klubmeisterschaft und des Schülerskirennens
-- sind eine Kopie der Klassen-Vorlage – bitte in der Verwaltung unter "Vorlagen" laut Ausschreibung anpassen.
INSERT INTO rennen_vorlage (name, saison, typ, familienwertung_aktiv, familie_hinweis, snowboard_aktiv, snowboard_familie)
VALUES ('Klubmeisterschaft', 2027, 'einzel', 1, 'Nur gemeinsam mit einem Elternteil.', 1, 1);
SET @vorlage = LAST_INSERT_ID();
INSERT INTO vorlage_klasse (vorlage_id, name, jahrgang_von, jahrgang_bis)
SELECT @vorlage, name, jahrgang_von, jahrgang_bis FROM klasse_vorlage;

INSERT INTO rennen_vorlage (name, saison, typ, familienwertung_aktiv, familie_hinweis, snowboard_aktiv, snowboard_familie)
VALUES ('Schülerskirennen', 2027, 'einzel', 1, 'Zur Familie zählen Eltern, Onkel, Tante, Oma und Opa.', 1, 1);
SET @vorlage = LAST_INSERT_ID();
INSERT INTO vorlage_klasse (vorlage_id, name, jahrgang_von, jahrgang_bis)
SELECT @vorlage, name, jahrgang_von, jahrgang_bis FROM klasse_vorlage;

INSERT INTO rennen_vorlage (name, saison, typ, mannschaft_min, mannschaft_groesse, mannschaft_wertung, familienwertung_aktiv,
                            snowboard_aktiv, verein_abfragen, mannschaft_klasse, einzelwertung_aktiv)
VALUES ('3-Dörfer-Kombination', 2027, 'team', 3, 4, 3, 0, 0, 1, 1, 0);
SET @vorlage = LAST_INSERT_ID();
INSERT INTO vorlage_klasse (vorlage_id, name, jahrgang_von, jahrgang_bis) VALUES
 (@vorlage, 'Kinder',    2016, 2021),
 (@vorlage, 'Jugend',    2012, 2015),
 (@vorlage, 'Allg. Kl.', 1935, 2011);

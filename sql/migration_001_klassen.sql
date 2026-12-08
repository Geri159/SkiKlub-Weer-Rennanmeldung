-- Migration 001: Klassen nach Jahrgangstabelle statt nach Altersgrenzen.
-- Für Datenbanken, die schon mit dem alten schema.sql angelegt wurden (Test-VM).
-- Einspielen: mysql -u skweer_user -p skweer_test < sql/migration_001_klassen.sql
-- Mehrfaches Ausführen schadet nicht.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS klasse_vorlage (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    name           VARCHAR(60)       NOT NULL,
    jahrgang_von   SMALLINT UNSIGNED NOT NULL,
    jahrgang_bis   SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    CONSTRAINT chk_vorlage_jahre CHECK (jahrgang_von <= jahrgang_bis)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rennen_klasse (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    rennen_id      INT UNSIGNED      NOT NULL,
    name           VARCHAR(60)       NOT NULL,
    jahrgang_von   SMALLINT UNSIGNED NOT NULL,
    jahrgang_bis   SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_rennen_klasse_rennen (rennen_id),
    CONSTRAINT fk_rennen_klasse_rennen FOREIGN KEY (rennen_id)
        REFERENCES rennen (id) ON DELETE CASCADE,
    CONSTRAINT chk_rennen_klasse_jahre CHECK (jahrgang_von <= jahrgang_bis)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vorlage nur füllen, wenn sie leer ist
INSERT INTO klasse_vorlage (name, jahrgang_von, jahrgang_bis)
SELECT * FROM (
    SELECT 'Kinder' AS name, 2017 AS von, 2026 AS bis UNION ALL
    SELECT 'Schüler', 2012, 2016 UNION ALL
    SELECT 'Jugend', 2008, 2011 UNION ALL
    SELECT 'Allgemein', 1978, 2007 UNION ALL
    SELECT 'Senioren', 1920, 1977
) AS start
WHERE NOT EXISTS (SELECT 1 FROM klasse_vorlage);

-- Jedes Rennen ohne eigene Klassen bekommt eine Kopie der Vorlage
INSERT INTO rennen_klasse (rennen_id, name, jahrgang_von, jahrgang_bis)
SELECT r.id, v.name, v.jahrgang_von, v.jahrgang_bis
  FROM rennen r
  CROSS JOIN klasse_vorlage v
 WHERE NOT EXISTS (SELECT 1 FROM rennen_klasse rk WHERE rk.rennen_id = r.id);

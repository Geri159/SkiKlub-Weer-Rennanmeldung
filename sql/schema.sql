-- Rennanmeldung Skiklub Weer – Datenbankschema
-- Läuft auf MySQL 8.0 und 8.4. Keine DEFINER, keine Rechte-Befehle.
-- Einspielen: mysql -u skweer_user -p skweer_test < schema.sql
-- ACHTUNG: Löscht vorhandene Tabellen der Anmeldung (nur für Neuaufbau verwenden).

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS login_fehlversuch;
DROP TABLE IF EXISTS vorlage_klasse;
DROP TABLE IF EXISTS rennen_vorlage;
DROP TABLE IF EXISTS rennen_klasse;
DROP TABLE IF EXISTS klasse_vorlage;
DROP TABLE IF EXISTS teilnehmer;
DROP TABLE IF EXISTS mannschaft;
DROP TABLE IF EXISTS rennen;
DROP TABLE IF EXISTS benutzer;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE rennen (
    id                          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    name                        VARCHAR(150)      NOT NULL,
    datum                       DATE              NOT NULL,
    startzeit                   TIME              NULL,
    ort                         VARCHAR(150)      NOT NULL DEFAULT '',
    anmeldestart                DATETIME          NULL,   -- Freischaltung der Anmeldung; NULL = sofort
    anmeldeschluss              DATETIME          NULL,   -- Nennschluss mit Uhrzeit; NULL = bis Rennbeginn
    typ                         ENUM('einzel','team','kombi') NOT NULL DEFAULT 'kombi',
    mannschaft_min              TINYINT UNSIGNED  NOT NULL DEFAULT 4,   -- Fahrer pro Mannschaft mindestens
    mannschaft_groesse          TINYINT UNSIGNED  NOT NULL DEFAULT 4,   -- … höchstens
    mannschaft_wertung          TINYINT UNSIGNED  NOT NULL DEFAULT 3,
    familie_wertung             TINYINT UNSIGNED  NOT NULL DEFAULT 2,
    familienwertung_aktiv       TINYINT(1)        NOT NULL DEFAULT 1,
    familie_hinweis             VARCHAR(255)      NOT NULL DEFAULT '',  -- Hinweis im Formular, z. B. "nur mit Elternteil"
    snowboard_aktiv             TINYINT(1)        NOT NULL DEFAULT 0,   -- Snowboard bei diesem Rennen anbieten
    snowboard_mannschaft        TINYINT(1)        NOT NULL DEFAULT 1,   -- Snowboarder dürfen in Mannschaften fahren
    snowboard_familie           TINYINT(1)        NOT NULL DEFAULT 1,   -- Snowboarder zählen zur Familienwertung
    verein_abfragen             TINYINT(1)        NOT NULL DEFAULT 0,   -- Verein/Körperschaft je Mannschaft (Pflicht)
    mannschaft_klasse           TINYINT(1)        NOT NULL DEFAULT 0,   -- Mannschaft in der höchsten Klasse ihrer Mitglieder werten
    einzelwertung_aktiv         TINYINT(1)        NOT NULL DEFAULT 1,   -- Einzelwertung in den Ergebnissen zeigen
    ergebnisse_veroeffentlicht  TINYINT(1)        NOT NULL DEFAULT 0,
    erstellt_am                 DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    geaendert_am                DATETIME          NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rennen_datum (datum),
    CONSTRAINT chk_rennen_groesse CHECK (mannschaft_groesse BETWEEN 2 AND 10),
    CONSTRAINT chk_rennen_min CHECK (mannschaft_min BETWEEN 2 AND mannschaft_groesse),
    CONSTRAINT chk_rennen_wertung CHECK (mannschaft_wertung BETWEEN 1 AND mannschaft_groesse),
    CONSTRAINT chk_rennen_familie CHECK (familie_wertung >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Name ist je Rennen eindeutig; die Collation unterscheidet nicht zwischen
-- Groß- und Kleinschreibung, "Bergfex" und "bergfex" gelten also als gleich.
CREATE TABLE mannschaft (
    id              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    rennen_id       INT UNSIGNED  NOT NULL,
    name            VARCHAR(100)  NOT NULL,
    verein          VARCHAR(150)  NOT NULL DEFAULT '',   -- Verein/Körperschaft (wenn beim Rennen abgefragt)
    kontakt_email   VARCHAR(190)  NOT NULL,
    kontakt_handy   VARCHAR(30)   NOT NULL DEFAULT '',   -- Handynummer der Ansprechperson
    bezahlt_am      DATETIME      NULL,           -- Nenngeld je Mannschaft
    erstellt_am     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_mannschaft_rennen_name (rennen_id, name),
    CONSTRAINT fk_mannschaft_rennen FOREIGN KEY (rennen_id)
        REFERENCES rennen (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- zeit: Sekunden mit Hundertstel (z. B. 58.42 = 0:58,42); NULL = noch keine Zeit.
-- status: DNF/DNS/DSQ statt einer Zeit.
CREATE TABLE teilnehmer (
    id               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    rennen_id        INT UNSIGNED      NOT NULL,
    mannschaft_id    INT UNSIGNED      NULL,
    startnummer      SMALLINT UNSIGNED NULL,       -- aus der Zeitnehmung (Excel-Import)
    vorname          VARCHAR(100)      NOT NULL,
    nachname         VARCHAR(100)      NOT NULL,
    geburtsjahr      SMALLINT UNSIGNED NOT NULL,
    kategorie        ENUM('m','w')     NOT NULL,
    sportgeraet      ENUM('ski','snowboard') NOT NULL DEFAULT 'ski',   -- Snowboard: keine Klasse, nur m/w
    email            VARCHAR(190)      NOT NULL,
    wohnort          VARCHAR(100)      NOT NULL DEFAULT '',   -- nie öffentlich
    handy            VARCHAR(30)       NOT NULL DEFAULT '',   -- nie öffentlich; Mannschaft: leer = Ansprechperson
    familienwertung  TINYINT(1)        NOT NULL DEFAULT 0,
    familie          VARCHAR(100)      NULL,
    einwilligung_am  DATETIME          NOT NULL,
    bezahlt_am       DATETIME          NULL,       -- Nenngeld (nur Einzelanmeldung; bei Mannschaften zählt mannschaft.bezahlt_am)
    zeit             DECIMAL(7,2)      NULL,
    status           ENUM('DNF','DNS','DSQ') NULL,
    erstellt_am      DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    geaendert_am     DATETIME          NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_teilnehmer_rennen (rennen_id),
    KEY idx_teilnehmer_mannschaft (mannschaft_id),
    CONSTRAINT fk_teilnehmer_rennen FOREIGN KEY (rennen_id)
        REFERENCES rennen (id) ON DELETE CASCADE,
    CONSTRAINT fk_teilnehmer_mannschaft FOREIGN KEY (mannschaft_id)
        REFERENCES mannschaft (id) ON DELETE CASCADE,
    CONSTRAINT chk_teilnehmer_jahr CHECK (geburtsjahr BETWEEN 1900 AND 2100),
    CONSTRAINT chk_teilnehmer_zeit CHECK (zeit IS NULL OR zeit > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Benutzer der Verwaltung, gelten für alle Rennen.
CREATE TABLE benutzer (
    id              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    benutzername    VARCHAR(50)   NOT NULL,
    passwort_hash   VARCHAR(255)  NOT NULL,
    rolle           ENUM('admin','rennleiter','auswerter') NOT NULL DEFAULT 'auswerter',
    aktiv           TINYINT(1)    NOT NULL DEFAULT 1,
    letzter_login   DATETIME      NULL,
    erstellt_am     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_benutzer_name (benutzername)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fehlgeschlagene Logins, zum Bremsen von Passwort-Raten.
CREATE TABLE login_fehlversuch (
    id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    benutzername  VARCHAR(50)   NOT NULL,
    ip            VARCHAR(45)   NOT NULL,
    zeitpunkt     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fehlversuch_ip_zeit (ip, zeitpunkt),
    KEY idx_fehlversuch_name_zeit (benutzername, zeitpunkt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Klassen: Jahrgang von–bis → Klasse.
-- klasse_vorlage = Vorlage des Vereins (in der Verwaltung unter "Klassen" pflegbar);
-- rennen_klasse  = Kopie je Rennen (beim Anlegen aus der Vorlage), damit alte Ergebnisse gleich bleiben.
CREATE TABLE klasse_vorlage (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    name           VARCHAR(60)       NOT NULL,
    jahrgang_von   SMALLINT UNSIGNED NOT NULL,
    jahrgang_bis   SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    CONSTRAINT chk_vorlage_jahre CHECK (jahrgang_von <= jahrgang_bis)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rennen_klasse (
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

-- Rennvorlagen: alle Einstellungen eines Rennens ohne Termine, mit eigener Klassentabelle (vorlage_klasse).
-- Beim Anlegen eines Rennens aus einer Vorlage werden die Jahrgänge um (Rennjahr − saison) verschoben.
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

-- Startwerte der Vorlage (Saison 2026/27) – mit dem Verein abstimmen und in der Verwaltung anpassen.
INSERT INTO klasse_vorlage (name, jahrgang_von, jahrgang_bis) VALUES
 ('Kinder',    2017, 2026),
 ('Schüler',   2012, 2016),
 ('Jugend',    2008, 2011),
 ('Allgemein', 1978, 2007),
 ('Senioren',  1920, 1977);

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

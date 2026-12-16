-- Erfundene Testdaten, NUR für die Test-VM. Nie beim Hoster einspielen.
-- Einspielen nach schema.sql: mysql -u skweer_user -p skweer_test < testdaten.sql

SET NAMES utf8mb4;

INSERT INTO rennen (id, name, datum, startzeit, ort, anmeldeschluss, typ, mannschaft_min, mannschaft_groesse, mannschaft_wertung, familie_wertung, snowboard_aktiv, ergebnisse_veroeffentlicht) VALUES
 (1, 'Vereinsmeisterschaft (Test)',     '2027-01-23', '10:00:00', 'Testpiste · Riesentorlauf',  '2027-01-20 18:00:00', 'kombi',  4, 4, 3, 2, 1, 1),
 (2, 'Kinder- & Familienrennen (Test)', '2027-02-13', '13:30:00', 'Testpiste · Slalom',         '2027-02-10 20:00:00', 'einzel', 4, 4, 3, 2, 0, 0),
 (3, 'Firmen-Teamcup (Test)',           '2027-03-06', NULL,       'Testpiste · Parallelslalom', '2027-03-01 23:59:00', 'team',   3, 3, 3, 2, 0, 0);

INSERT INTO mannschaft (id, rennen_id, name, kontakt_email, kontakt_handy) VALUES
 (1, 1, 'Testteam Bergfex',       'bergfex@example.org', '0660 1000001'),
 (2, 1, 'Testteam Pistenflitzer', 'flitzer@example.org', '0660 1000002');

INSERT INTO teilnehmer (rennen_id, mannschaft_id, vorname, nachname, geburtsjahr, kategorie, sportgeraet, email, familienwertung, familie, einwilligung_am, zeit, status) VALUES
 (1, 1,    'Anna',   'Testerin',   1985, 'w', 'ski', 'anna@example.org',   1, 'Familie Testerin', NOW(), 58.42, NULL),
 (1, 1,    'Max',    'Testerin',   2014, 'm', 'ski', 'anna@example.org',   1, 'Familie Testerin', NOW(), 61.07, NULL),
 (1, 1,    'Tobias', 'Beispiel',   1978, 'm', 'ski', 'tobias@example.org', 0, NULL,               NOW(), 56.13, NULL),
 (1, 1,    'Klara',  'Muster',     1992, 'w', 'ski', 'klara@example.org',  0, NULL,               NOW(), NULL,  'DNF'),
 (1, 2,    'Lena',   'Probe',      2001, 'w', 'ski', 'lena@example.org',   0, NULL,               NOW(), 54.88, NULL),
 (1, 2,    'Sophie', 'Versuch',    2010, 'w', 'ski', 'versuch@example.org',1, 'Familie Versuch',  NOW(), 59.96, NULL),
 (1, 2,    'Jonas',  'Probe',      1999, 'm', 'ski', 'jonas@example.org',  0, NULL,               NOW(), 57.30, NULL),
 (1, 2,    'Paul',   'Demo',       1988, 'm', 'ski', 'paul@example.org',   0, NULL,               NOW(), 55.02, NULL),
 (1, NULL, 'Jakob',  'Versuch',    1980, 'm', 'ski', 'versuch@example.org',1, 'Familie Versuch',  NOW(), 55.71, NULL),
 (2, NULL, 'Emma',   'Beispiel',   2016, 'w', 'ski', 'emma@example.org',   1, 'Familie Beispiel', NOW(), NULL,  NULL),
 (2, NULL, 'Felix',  'Beispiel',   1984, 'm', 'ski', 'emma@example.org',   1, 'Familie Beispiel', NOW(), NULL,  NULL),
 (1, NULL, 'Mia',    'Brettl',     2006, 'w', 'snowboard', 'mia@example.org', 0, NULL,           NOW(), 52.18, NULL),
 (1, NULL, 'Leon',   'Brettl',     1975, 'm', 'snowboard', 'mia@example.org', 0, NULL,           NOW(), 49.91, NULL),
 (1, NULL, 'Theo',   'Versuch',    2012, 'm', 'snowboard', 'versuch@example.org', 1, 'Familie Versuch', NOW(), 53.40, NULL);

-- Klassen der Testrennen aus der Vorlage kopieren
INSERT INTO rennen_klasse (rennen_id, name, jahrgang_von, jahrgang_bis)
SELECT r.id, v.name, v.jahrgang_von, v.jahrgang_bis
  FROM rennen r CROSS JOIN klasse_vorlage v
 WHERE NOT EXISTS (SELECT 1 FROM rennen_klasse rk WHERE rk.rennen_id = r.id);

-- Wohnort und Handynummer (erfunden); bei Mannschaftsmitgliedern bleibt die Nummer teils leer = Ansprechperson
UPDATE teilnehmer SET wohnort = 'Testdorf';
UPDATE teilnehmer SET wohnort = 'Beispielstadt' WHERE nachname IN ('Versuch', 'Brettl');
UPDATE teilnehmer SET handy = '0660 2000001' WHERE mannschaft_id IS NULL OR vorname = 'Anna';

-- Firmen-Teamcup ohne Familienwertung
UPDATE rennen SET familienwertung_aktiv = 0 WHERE id = 3;

-- Nenngeld: eine Mannschaft und zwei Einzelstarter bezahlt
UPDATE mannschaft SET bezahlt_am = NOW() WHERE id = 1;
UPDATE teilnehmer SET bezahlt_am = NOW() WHERE mannschaft_id IS NULL AND vorname IN ('Jakob', 'Emma');

-- Firmen-Teamcup wie die 3-Dörfer-Kombination: 3 bis 4 Fahrer, Verein/Körperschaft, Wertung je Klasse, keine Einzelwertung
UPDATE rennen SET mannschaft_min = 3, mannschaft_groesse = 4, verein_abfragen = 1, mannschaft_klasse = 1, einzelwertung_aktiv = 0 WHERE id = 3;
INSERT INTO mannschaft (id, rennen_id, name, verein, kontakt_email, kontakt_handy) VALUES
 (3, 3, 'Testfeuerwehr 1',  'Freiwillige Feuerwehr Testdorf', 'ff@example.org',     '0660 1000003'),
 (4, 3, 'Gemeinderat Test', 'Gemeinde Beispielstadt',         'gemeinde@example.org', '0660 1000004'),
 (5, 3, 'Musik Jugend',     'Musikkapelle Testdorf',          'musik@example.org',  '0660 1000005');
INSERT INTO teilnehmer (rennen_id, mannschaft_id, startnummer, vorname, nachname, geburtsjahr, kategorie, sportgeraet, email, wohnort, einwilligung_am, zeit, status) VALUES
 (3, 3, 11, 'Martin', 'Hauser',   1984, 'm', 'ski', 'ff@example.org',       'Testdorf',      NOW(), 40.88, NULL),
 (3, 3, 12, 'Lena',   'Hauser',   2013, 'w', 'ski', 'ff@example.org',       'Testdorf',      NOW(), 44.10, NULL),
 (3, 3, 13, 'Tobias', 'Kofler',   2018, 'm', 'ski', 'ff@example.org',       'Testdorf',      NOW(), 47.30, NULL),
 (3, 4, 21, 'Anna',   'Gasser',   1990, 'w', 'ski', 'gemeinde@example.org', 'Beispielstadt', NOW(), 43.05, NULL),
 (3, 4, 22, 'Peter',  'Gasser',   1988, 'm', 'ski', 'gemeinde@example.org', 'Beispielstadt', NOW(), 41.20, NULL),
 (3, 4, 23, 'Eva',    'Moser',    1975, 'w', 'ski', 'gemeinde@example.org', 'Beispielstadt', NOW(), 44.90, NULL),
 (3, 4, 24, 'Karl',   'Moser',    1972, 'm', 'ski', 'gemeinde@example.org', 'Beispielstadt', NOW(), 46.00, NULL),
 (3, 5, 31, 'Jonas',  'Strasser', 2012, 'm', 'ski', 'musik@example.org',    'Testdorf',      NOW(), 42.61, NULL),
 (3, 5, 32, 'Mia',    'Plank',    2014, 'w', 'ski', 'musik@example.org',    'Testdorf',      NOW(), 45.02, NULL),
 (3, 5, 33, 'Leo',    'Plank',    2016, 'm', 'ski', 'musik@example.org',    'Testdorf',      NOW(), 48.77, NULL);
DELETE FROM rennen_klasse WHERE rennen_id = 3;
INSERT INTO rennen_klasse (rennen_id, name, jahrgang_von, jahrgang_bis) VALUES
 (3, 'Kinder', 2016, 2021), (3, 'Jugend', 2012, 2015), (3, 'Allg. Kl.', 1935, 2011);

-- Startnummern für das Rennen 1
UPDATE teilnehmer SET startnummer = id + 100 WHERE rennen_id = 1;

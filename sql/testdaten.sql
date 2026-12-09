-- Erfundene Testdaten, NUR für die Test-VM. Nie beim Hoster einspielen.
-- Einspielen nach schema.sql: mysql -u skweer_user -p skweer_test < testdaten.sql

SET NAMES utf8mb4;

INSERT INTO rennen (id, name, datum, startzeit, ort, anmeldeschluss, typ, mannschaft_groesse, mannschaft_wertung, familie_wertung, ergebnisse_veroeffentlicht) VALUES
 (1, 'Vereinsmeisterschaft (Test)',     '2027-01-23', '10:00:00', 'Testpiste · Riesentorlauf',  '2027-01-20 18:00:00', 'kombi',  4, 3, 2, 1),
 (2, 'Kinder- & Familienrennen (Test)', '2027-02-13', '13:30:00', 'Testpiste · Slalom',         '2027-02-10 20:00:00', 'einzel', 4, 3, 2, 0),
 (3, 'Firmen-Teamcup (Test)',           '2027-03-06', NULL,       'Testpiste · Parallelslalom', '2027-03-01 23:59:00', 'team',   3, 3, 2, 0);

INSERT INTO mannschaft (id, rennen_id, name, kontakt_email) VALUES
 (1, 1, 'Testteam Bergfex',       'bergfex@example.org'),
 (2, 1, 'Testteam Pistenflitzer', 'flitzer@example.org');

INSERT INTO teilnehmer (rennen_id, mannschaft_id, vorname, nachname, geburtsjahr, kategorie, email, familienwertung, familie, einwilligung_am, zeit, status) VALUES
 (1, 1,    'Anna',   'Testerin',   1985, 'w', 'anna@example.org',   1, 'Familie Testerin', NOW(), 58.42, NULL),
 (1, 1,    'Max',    'Testerin',   2014, 'm', 'anna@example.org',   1, 'Familie Testerin', NOW(), 61.07, NULL),
 (1, 1,    'Tobias', 'Beispiel',   1978, 'm', 'tobias@example.org', 0, NULL,               NOW(), 56.13, NULL),
 (1, 1,    'Klara',  'Muster',     1992, 'w', 'klara@example.org',  0, NULL,               NOW(), NULL,  'DNF'),
 (1, 2,    'Lena',   'Probe',      2001, 'w', 'lena@example.org',   0, NULL,               NOW(), 54.88, NULL),
 (1, 2,    'Sophie', 'Versuch',    2010, 'w', 'versuch@example.org',1, 'Familie Versuch',  NOW(), 59.96, NULL),
 (1, 2,    'Jonas',  'Probe',      1999, 'm', 'jonas@example.org',  0, NULL,               NOW(), 57.30, NULL),
 (1, 2,    'Paul',   'Demo',       1988, 'm', 'paul@example.org',   0, NULL,               NOW(), 55.02, NULL),
 (1, NULL, 'Jakob',  'Versuch',    1980, 'm', 'versuch@example.org',1, 'Familie Versuch',  NOW(), 55.71, NULL),
 (2, NULL, 'Emma',   'Beispiel',   2016, 'w', 'emma@example.org',   1, 'Familie Beispiel', NOW(), NULL,  NULL),
 (2, NULL, 'Felix',  'Beispiel',   1984, 'm', 'emma@example.org',   1, 'Familie Beispiel', NOW(), NULL,  NULL);

-- Klassen der Testrennen aus der Vorlage kopieren
INSERT INTO rennen_klasse (rennen_id, name, jahrgang_von, jahrgang_bis)
SELECT r.id, v.name, v.jahrgang_von, v.jahrgang_bis
  FROM rennen r CROSS JOIN klasse_vorlage v
 WHERE NOT EXISTS (SELECT 1 FROM rennen_klasse rk WHERE rk.rennen_id = r.id);

-- Firmen-Teamcup ohne Familienwertung
UPDATE rennen SET familienwertung_aktiv = 0 WHERE id = 3;

-- Nenngeld: eine Mannschaft und zwei Einzelstarter bezahlt
UPDATE mannschaft SET bezahlt_am = NOW() WHERE id = 1;
UPDATE teilnehmer SET bezahlt_am = NOW() WHERE mannschaft_id IS NULL AND vorname IN ('Jakob', 'Emma');

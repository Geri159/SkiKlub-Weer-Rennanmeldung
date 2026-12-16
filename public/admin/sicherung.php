<?php
/**
 * Gesamtsicherung: alle Rennen, Mannschaften, Teilnehmer und Benutzer als Excel-Datei.
 * Nur für Administratoren. Passwörter (Hashes) werden nicht exportiert.
 */
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Spreadsheet;

require (require __DIR__ . '/../app_root.php') . '/src/bootstrap.php';

$user = require_login('admin');

$anzahl = [];
foreach (['rennen', 'mannschaft', 'teilnehmer', 'benutzer'] as $tabelle) {
    $anzahl[$tabelle] = (int) db()->query("SELECT COUNT(*) FROM $tabelle")->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    excel_verfuegbar();

    $ss = new Spreadsheet();
    $ss->getProperties()->setCreator((string) cfg('app.vereinsname'))->setTitle('Gesamtsicherung Rennanmeldung');

    $jetzt = date('d.m.Y H:i');
    excel_blatt($ss, 'Info', ['Gesamtsicherung Rennanmeldung', ''], [
        ['Verein', (string) cfg('app.vereinsname')],
        ['Erstellt', $jetzt . ' von ' . $user['benutzername']],
        ['Rennen', $anzahl['rennen']],
        ['Mannschaften', $anzahl['mannschaft']],
        ['Teilnehmer', $anzahl['teilnehmer']],
        ['Benutzer', $anzahl['benutzer']],
        ['', ''],
        ['Hinweis', 'Enthält personenbezogene Daten (Namen, Jahrgänge, E-Mail-Adressen). Sicher aufbewahren und nicht weitergeben.'],
        ['', 'Passwörter sind nicht enthalten.'],
    ], true);

    $rennen = db()->query('SELECT * FROM rennen ORDER BY datum, id')->fetchAll();
    excel_blatt($ss, 'Rennen',
        ['ID', 'Name', 'Datum', 'Startzeit', 'Ort', 'Anmeldestart', 'Anmeldeschluss', 'Rennart', 'Fahrer pro Mannschaft', 'Gewertet Mannschaft', 'Familienwertung', 'Gewertet Familie', 'Ergebnisse veröffentlicht', 'Angelegt', 'Weitere Einstellungen'],
        array_map(fn($r) => [
            (int) $r['id'], $r['name'], datum_format($r['datum']), uhrzeit_format($r['startzeit'] ?? null), $r['ort'],
            anmeldestart_text($r), $r['anmeldeschluss'] ? anmeldeschluss_text($r) : '',
            RENNART_TEXT[$r['typ']] ?? $r['typ'], mannschaft_groesse_text($r), (int) $r['mannschaft_wertung'],
            mit_familienwertung($r) ? 'ja' : 'nein', (int) $r['familie_wertung'], (int) $r['ergebnisse_veroeffentlicht'] === 1 ? 'ja' : 'nein', (string) $r['erstellt_am'],
            einstellungen_text($r),
        ], $rennen)
    );

    $mannschaften = db()->query(
        'SELECT m.*, r.name AS rennen, (SELECT COUNT(*) FROM teilnehmer t WHERE t.mannschaft_id = m.id) AS anzahl
           FROM mannschaft m JOIN rennen r ON r.id = m.rennen_id ORDER BY r.datum, m.name'
    )->fetchAll();
    excel_blatt($ss, 'Mannschaften',
        ['ID', 'Rennen-ID', 'Rennen', 'Mannschaft', 'Verein / Körperschaft', 'E-Mail Ansprechperson', 'Handy Ansprechperson', 'Mitglieder', 'Nenngeld bezahlt am', 'Angemeldet'],
        array_map(fn($m) => [
            (int) $m['id'], (int) $m['rennen_id'], $m['rennen'], $m['name'], $m['verein'] ?? '', $m['kontakt_email'], $m['kontakt_handy'] ?? '', (int) $m['anzahl'], (string) ($m['bezahlt_am'] ?? ''), (string) $m['erstellt_am'],
        ], $mannschaften)
    );

    $teilnehmer = db()->query(
        'SELECT t.*, r.name AS rennen, r.datum AS renndatum, m.name AS mannschaft
           FROM teilnehmer t
           JOIN rennen r ON r.id = t.rennen_id
           LEFT JOIN mannschaft m ON m.id = t.mannschaft_id
          ORDER BY r.datum, t.nachname, t.vorname'
    )->fetchAll();
    excel_blatt($ss, 'Teilnehmer',
        ['ID', 'Rennen-ID', 'Rennen', 'Nachname', 'Vorname', 'Jahrgang', 'Kategorie', 'Ski/Snowboard', 'Klasse', 'E-Mail', 'Wohnort', 'Handy', 'Mannschaft',
         'Familienwertung', 'Familie', 'Zeit', 'Status', 'Nenngeld', 'Einwilligung am', 'Angemeldet', 'Startnr.'],
        array_map(fn($t) => [
            (int) $t['id'], (int) $t['rennen_id'], $t['rennen'], $t['nachname'], $t['vorname'], (int) $t['geburtsjahr'],
            $t['kategorie'], SPORTGERAET_TEXT[$t['sportgeraet']] ?? '', klasse_der_person($t, klassen_des_rennens((int) $t['rennen_id'])), $t['email'], $t['wohnort'] ?? '', $t['handy'] ?? '', $t['mannschaft'] ?? '',
            (int) $t['familienwertung'] === 1 ? 'ja' : 'nein', $t['familie'] ?? '',
            $t['zeit'] !== null ? zeit_format((float) $t['zeit']) : '', $t['status'] ?? '',
            $t['mannschaft_id'] ? 'über Mannschaft' : ($t['bezahlt_am'] ? 'bezahlt ' . $t['bezahlt_am'] : 'offen'),
            (string) $t['einwilligung_am'], (string) $t['erstellt_am'], $t['startnummer'] !== null ? (int) $t['startnummer'] : '',
        ], $teilnehmer)
    );

    $vorlagen = vorlagen_liste();
    $vorlageKlassen = [];
    foreach ($vorlagen as $v) {
        $vorlageKlassen[] = implode(', ', array_map(fn($k) => "{$k['name']} {$k['von']}–{$k['bis']}", klassen_der_vorlage((int) $v['id'])));
    }
    excel_blatt($ss, 'Vorlagen',
        ['ID', 'Name', 'Saison', 'Startzeit', 'Ort', 'Einstellungen', 'Klassen'],
        array_map(fn($v, $k) => [
            (int) $v['id'], $v['name'], (int) $v['saison'], uhrzeit_format($v['startzeit'] ?? null), $v['ort'], einstellungen_text($v), $k,
        ], $vorlagen, $vorlageKlassen)
    );

    $benutzer = db()->query('SELECT id, benutzername, rolle, aktiv, letzter_login, erstellt_am FROM benutzer ORDER BY benutzername')->fetchAll();
    excel_blatt($ss, 'Benutzer',
        ['ID', 'Benutzername', 'Rolle', 'Aktiv', 'Letzter Login', 'Angelegt'],
        array_map(fn($b) => [
            (int) $b['id'], $b['benutzername'], rolle_name($b['rolle']),
            (int) $b['aktiv'] === 1 ? 'ja' : 'nein', (string) ($b['letzter_login'] ?? ''), (string) $b['erstellt_am'],
        ], $benutzer)
    );

    $ss->setActiveSheetIndex(0);
    app_log('app.log', "Gesamtsicherung heruntergeladen von {$user['benutzername']}");
    excel_senden($ss, 'Rennanmeldung_Sicherung_' . date('Y-m-d_Hi') . '.xlsx');
}

admin_kopf('Datensicherung', $user, 'sicherung');
?>
<h1 style="font-size:26px">Datensicherung</h1>
<div class="box" style="max-width:760px">
  <p>Lädt alle Daten der Rennanmeldung als Excel-Datei herunter: <?= $anzahl['rennen'] ?> Rennen,
     <?= $anzahl['mannschaft'] ?> Mannschaften, <?= $anzahl['teilnehmer'] ?> Teilnehmer:innen und
     <?= $anzahl['benutzer'] ?> Benutzer (ohne Passwörter).</p>
  <p class="hinweis">Empfehlung: vor und nach jedem Rennen eine Sicherung ziehen und an einem sicheren Ort ablegen.
     Die Datei enthält Namen, Jahrgänge und E-Mail-Adressen – nicht weitergeben und nicht unverschlüsselt per Mail verschicken.</p>
  <form method="post" action="sicherung.php">
    <?= csrf_field() ?>
    <button class="btn btn-gruen" type="submit">Gesamtsicherung herunterladen</button>
  </form>
  <p class="klein" style="margin-top:16px">Zusätzlich sichert der Hoster die Datenbank. Eine Wiederherstellung aus dieser Datei
     macht bei Bedarf der technische Betreuer.</p>
</div>
<?php admin_fuss();

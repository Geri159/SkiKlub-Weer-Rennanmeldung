<?php
/**
 * Datenschutzerklärung der Online-Rennanmeldung.
 * Vereinsangaben kommen aus config.php ('verein'); leere Felder werden als „[bitte eintragen]“ markiert.
 * Text ist ein Vorschlag und vom Verein vor dem Einsatz zu prüfen (keine Rechtsberatung).
 */
declare(strict_types=1);

require (require __DIR__ . '/app_root.php') . '/src/bootstrap.php';

/** Wert aus 'verein' oder deutlich sichtbarer Platzhalter. */
function verein_angabe(string $feld): string
{
    $wert = trim((string) cfg('verein.' . $feld, ''));
    return $wert !== '' ? e($wert) : '<mark>[bitte eintragen]</mark>';
}

$name = trim((string) cfg('verein.name', '')) !== '' ? (string) cfg('verein.name') : (string) cfg('app.vereinsname', 'Skiklub Weer');
$email = trim((string) cfg('verein.email', ''));
$speicherdauer = trim((string) cfg('verein.speicherdauer', ''));

seite_kopf('Datenschutzerklärung');
?>
<div class="box text" style="max-width:820px">
  <h1>Datenschutzerklärung</h1>
  <p class="klein">für die Online-Rennanmeldung des <?= e($name) ?></p>

  <h2>Verantwortlich</h2>
  <p>
    <?= e($name) ?><br>
    <?= verein_angabe('anschrift') ?><br>
    ZVR-Zahl: <?= verein_angabe('zvr') ?><br>
    vertreten durch: <?= verein_angabe('vertretung') ?><br>
    E-Mail: <?php if ($email !== ''): ?><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a><?php else: ?><mark>[bitte eintragen]</mark><?php endif; ?>
  </p>
  <p>Der Verein hat keine Datenschutzbeauftragte bzw. keinen Datenschutzbeauftragten bestellt (gesetzlich nicht erforderlich).
    Anfragen zum Datenschutz bitte an die oben genannte E-Mail-Adresse.</p>

  <h2>Welche Daten wir verarbeiten</h2>
  <p>Bei der Anmeldung zu einem Rennen:</p>
  <ul>
    <li>Vorname, Nachname, Jahrgang und Kategorie (m/w) jeder angemeldeten Person</li>
    <li>E-Mail-Adresse (bei Mannschaften die der Ansprechperson)</li>
    <li>Wohnort jeder angemeldeten Person</li>
    <li>Handynummer (bei Kindern die eines Elternteils; bei Mannschaften die der Ansprechperson)</li>
    <li>bei Mannschaften der Mannschaftsname, bei der Familienwertung der Familienname</li>
    <li>Zeitpunkt der Einwilligung zur Veröffentlichung</li>
    <li>später: Laufzeit bzw. DNF/DNS/DSQ und ob das Nenngeld bezahlt ist</li>
  </ul>
  <p>Die Klasse wird aus dem Jahrgang berechnet und nicht eigens gespeichert.</p>

  <h2>Wozu und auf welcher Grundlage</h2>
  <ul>
    <li><strong>Durchführung des Rennens</strong> (Nennliste, Startnummern, Zeitnehmung, Wertung, Nenngeld, Bestätigungsmail, Rückfragen):
      zur Erfüllung der Teilnahme, die Sie mit der Anmeldung anfragen (Art. 6 Abs. 1 lit. b DSGVO).</li>
    <li><strong>Veröffentlichung</strong> von Name, Jahrgang, Kategorie, Klasse, Mannschaft (bei Mannschaftsrennen mit Verein/Körperschaft), Startnummer und Zeit in der Nennliste und in den
      Ergebnislisten auf der Homepage des Vereins: auf Grund Ihrer Einwilligung (Art. 6 Abs. 1 lit. a DSGVO).
      Bei Minderjährigen erteilt die Einwilligung ein Elternteil. E-Mail-Adressen, Wohnort, Handynummern und Nenngeld werden nie veröffentlicht.</li>
    <li><strong>Sicherheit der Verwaltung</strong> (Anmeldung der Vereinsverantwortlichen, Sperre nach Fehlversuchen mit IP-Adresse,
      Protokoll von Änderungen): berechtigtes Interesse an einem sicheren Betrieb (Art. 6 Abs. 1 lit. f DSGVO).</li>
  </ul>

  <h2>Wer die Daten sieht</h2>
  <p>Alle Angaben sehen nur die dafür zuständigen Vereinsverantwortlichen in der passwortgeschützten Verwaltung
    (Anmeldung, Zeitnehmung, Kassa). Öffentlich ist nur, was oben unter „Veröffentlichung“ steht.
    Die Daten werden nicht verkauft und nicht für Werbung verwendet.</p>
  <p>Die Anwendung läuft auf einem Server von <?= verein_angabe('hoster') ?>, der als Auftragsverarbeiter für den Verein tätig ist.
    Eine Übermittlung in Länder außerhalb der EU findet nicht statt.</p>

  <h2>Wie lange wir die Daten speichern</h2>
  <p><?= $speicherdauer !== '' ? e($speicherdauer) : '<mark>[bitte eintragen]</mark>' ?></p>
  <p>Fehlgeschlagene Anmeldeversuche in der Verwaltung (Benutzername, IP-Adresse) dienen nur dem Schutz vor Passwort-Raten
    und werden spätestens nach einem Tag gelöscht. Änderungen in der Verwaltung werden mit Name des Vereinsbenutzers protokolliert.</p>

  <h2>Cookies, Schriften, externe Dienste</h2>
  <p>Die Anmeldung setzt nur ein technisch notwendiges Sitzungs-Cookie, das beim Schließen des Browsers verfällt.
    Es dient dem Schutz der Formulare und der Anzeige von Meldungen. Es gibt kein Tracking, keine Statistik-Dienste und keine Werbung.
    Schriften und Bilder liegen auf unserem Server; es werden keine Inhalte von Google oder anderen Drittanbietern geladen.</p>
  <p>Beim Aufruf jeder Webseite speichert der Server des Hosters technisch bedingt Zugriffsdaten (u. a. IP-Adresse, Zeitpunkt,
    aufgerufene Seite, Browser) in Protokolldateien, um den Betrieb und die Sicherheit zu gewährleisten (Art. 6 Abs. 1 lit. f DSGVO).</p>

  <h2>Ihre Rechte</h2>
  <p>Sie haben das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung, Datenübertragbarkeit und Widerspruch.
    Eine Einwilligung zur Veröffentlichung können Sie jederzeit per E-Mail an uns widerrufen; wir entfernen Sie dann aus
    Start- und Ergebnisliste. Die Verarbeitung bis zum Widerruf bleibt rechtmäßig.</p>
  <p>Wenn Sie meinen, dass wir Ihre Daten nicht richtig verarbeiten, können Sie sich bei der Aufsichtsbehörde beschweren:
    Österreichische Datenschutzbehörde, Barichgasse 40–42, 1030 Wien, <a href="https://www.dsb.gv.at/" target="_blank" rel="noopener">www.dsb.gv.at</a>.</p>

  <p class="klein">Stand: <?= e((string) cfg('verein.stand', 'Dezember 2026')) ?></p>
</div>
<p><a class="btn2" href="index.php">Zur Rennübersicht</a></p>
<?php seite_fuss();

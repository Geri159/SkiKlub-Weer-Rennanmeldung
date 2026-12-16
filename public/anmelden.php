<?php
/**
 * Anmeldeformular: Einzelanmeldung (art=einzel) oder Mannschaft (art=team).
 * Ablauf: GET zeigt das Formular, POST prüft und speichert, danach Weiterleitung (PRG).
 */
declare(strict_types=1);

require (require __DIR__ . '/app_root.php') . '/src/bootstrap.php';

session_start_secure();

/* ---------- Rennen und Art bestimmen ---------- */

$rennenId = (int) ($_POST['rennen'] ?? $_GET['rennen'] ?? 0);
$rennen = $rennenId > 0 ? rennen_laden($rennenId) : null;
if ($rennen === null) {
    http_response_code(404);
    seite_kopf('Rennen nicht gefunden');
    echo '<h1>Rennen nicht gefunden</h1><p><a class="btn2" href="index.php">Zur Rennübersicht</a></p>';
    seite_fuss();
    exit;
}

$erlaubt = match ($rennen['typ']) {
    'einzel' => ['einzel'],
    'team'   => ['team'],
    default  => ['einzel', 'team'],
};
$art = (string) ($_POST['art'] ?? $_GET['art'] ?? $erlaubt[0]);
if (!in_array($art, $erlaubt, true)) {
    $art = $erlaubt[0];
}

$groesse = (int) $rennen['mannschaft_groesse'];   // Fahrer pro Mannschaft höchstens
$mindestens = mannschaft_min($rennen);            // … mindestens (darüber sind die Personen optional)
$verein = mit_verein($rennen);                    // Verein/Körperschaft je Mannschaft abfragen
$familie = mit_familienwertung($rennen);   // Familienwertung bei diesem Rennen?
$snowboard = mit_snowboard($rennen);       // Auswahl Ski/Snowboard bei der Einzelanmeldung
$snowboardTeam = snowboard_in_mannschaft($rennen);   // … und bei Mannschaftsmitgliedern
$jahrMin = 1920;
$jahrMax = (int) date('Y');
$fehler = [];          // Meldungen für den Kasten oben
$markiert = [];        // Feldnamen mit Fehler (rote Umrandung)
$werte = [];           // Formularwerte für die erneute Anzeige

function teilnehmer_speichern(int $rennenId, ?int $mannschaftId, array $p): void
{
    db()->prepare(
        'INSERT INTO teilnehmer
            (rennen_id, mannschaft_id, vorname, nachname, geburtsjahr, kategorie, sportgeraet, email, wohnort, handy, familienwertung, familie, einwilligung_am)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    )->execute([
        $rennenId, $mannschaftId, $p['vorname'], $p['nachname'], (int) $p['geburtsjahr'], $p['kategorie'], $p['sportgeraet'],
        $p['email'], $p['wohnort'], $p['handy'], $p['familienwertung'] ? 1 : 0, $p['familie'] !== '' ? $p['familie'] : null,
    ]);
}

/* ---------- Absenden ---------- */

// Serverseitige Sperre: vor dem Anmeldestart und nach dem Anmeldeschluss wird nichts gespeichert,
// auch wenn jemand das Formular von früher noch offen hat oder direkt absendet.
$status = anmeldung_status($rennen);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $status !== 'offen') {
    $fehler[] = $status === 'bald'
        ? 'Die Anmeldung ist noch nicht freigeschaltet. Es wurde nichts gespeichert.'
        : 'Der Anmeldeschluss ist vorbei. Es wurde nichts gespeichert.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $status === 'offen') {
    csrf_check();
    $werte = $_POST;

    // Honeypot: Menschen sehen das Feld nicht, Bots füllen es aus.
    if (feld($_POST, 'website') !== '') {
        redirect('danke.php');
    }

    $einwilligung = !empty($_POST['einwilligung']);
    if (!$einwilligung) {
        $fehler[] = 'Bitte der Veröffentlichung in Nenn- und Ergebnisliste zustimmen.';
        $markiert[] = 'einwilligung';
    }

    if ($art === 'einzel') {
        $p = person_pruefen($_POST, '', 'Angaben', true, $fehler, $markiert, $jahrMin, $jahrMax, $familie, $snowboard, true, true);
        if (!$fehler && schon_angemeldet($rennenId, $p)) {
            $fehler[] = sprintf('%s %s (Jahrgang %s) ist für dieses Rennen bereits angemeldet.', $p['vorname'], $p['nachname'], $p['geburtsjahr']);
        }

        if (!$fehler) {
            teilnehmer_speichern($rennenId, null, $p);

            $klasse = klasse_der_person($p, klassen_des_rennens($rennenId));
            mail_senden(
                $p['email'],
                'Anmeldung: ' . $rennen['name'],
                "Hallo {$p['vorname']},\n\n"
                . "deine Anmeldung ist eingegangen:\n\n"
                . "Rennen:    {$rennen['name']}\n"
                . 'Datum:     ' . renntermin_text($rennen) . " · {$rennen['ort']}\n"
                . "Name:      {$p['vorname']} {$p['nachname']}\n"
                . "Jahrgang:  {$p['geburtsjahr']} ({$klasse}, {$p['kategorie']})\n"
                . "Wohnort:   {$p['wohnort']}\n"
                . "Handy:     {$p['handy']}\n"
                . ($p['familienwertung'] ? "Familie:   {$p['familie']}\n" : '')
                . "\nSportliche Grüße\n" . cfg('app.vereinsname') . "\n"
            );

            if (isset($_POST['weitere'])) {
                flash_set('ok', "{$p['vorname']} {$p['nachname']} ist angemeldet. Jetzt die nächste Person eintragen.");
                flash_set('vorlage', [
                    'nachname' => $p['nachname'], 'email' => $p['email'],
                    'wohnort' => $p['wohnort'], 'handy' => $p['handy'],
                    'familienwertung' => $p['familienwertung'], 'familie' => $p['familie'],
                ]);
                redirect('anmelden.php?rennen=' . $rennenId . '&art=einzel');
            }
            flash_set('danke', [
                'titel' => "Danke, {$p['vorname']}!",
                'text'  => "Die Anmeldung für {$rennen['name']} ist eingegangen. Eine Bestätigung geht an {$p['email']}.",
                'rennen' => $rennenId,
                'art' => 'einzel',
            ]);
            redirect('danke.php');
        }
    } else {
        $teamName = feld($_POST, 'team_name');
        $teamVerein = $verein ? feld($_POST, 'team_verein', 150) : '';
        if ($verein && $teamVerein === '') {
            $fehler[] = 'Verein / Körperschaft fehlt.';
            $markiert[] = 'team_verein';
        }
        $kontakt = mb_strtolower(feld($_POST, 'team_email', 190));
        if ($teamName === '') {
            $fehler[] = 'Mannschaftsname fehlt.';
            $markiert[] = 'team_name';
        }
        if (!filter_var($kontakt, FILTER_VALIDATE_EMAIL)) {
            $fehler[] = 'Bitte eine gültige E-Mail-Adresse der Ansprechperson angeben.';
            $markiert[] = 'team_email';
        }
        $kontaktHandy = handy_normal(feld($_POST, 'team_handy', 40));
        if ($kontaktHandy === null || $kontaktHandy === '') {
            $fehler[] = $kontaktHandy === null
                ? 'Die Handynummer der Ansprechperson ist ungültig (nur Ziffern, Leerzeichen, + / -).'
                : 'Bitte die Handynummer der Ansprechperson angeben.';
            $markiert[] = 'team_handy';
            $kontaktHandy = '';
        }

        $personen = [];
        for ($i = 1; $i <= $groesse; $i++) {
            if ($i > $mindestens && person_leer($_POST, "p{$i}_")) {
                continue;   // optionale Person nicht ausgefüllt
            }
            $personen[$i] = person_pruefen($_POST, "p{$i}_", "Person $i", false, $fehler, $markiert, $jahrMin, $jahrMax, $familie, $snowboardTeam, true, false);
        }

        // Doppelte Personen innerhalb der Mannschaft oder schon beim Rennen angemeldet
        if (!$fehler) {
            $gesehen = [];
            foreach ($personen as $i => $p) {
                $key = mb_strtolower($p['vorname'] . '|' . $p['nachname'] . '|' . $p['geburtsjahr']);
                if (isset($gesehen[$key])) {
                    $fehler[] = "Person $i ist doppelt eingetragen (gleich wie Person {$gesehen[$key]}).";
                } elseif (schon_angemeldet($rennenId, $p)) {
                    $fehler[] = sprintf('Person %d: %s %s ist für dieses Rennen bereits angemeldet.', $i, $p['vorname'], $p['nachname']);
                }
                $gesehen[$key] = $i;
            }
        }

        if (!$fehler) {
            $stmt = db()->prepare('SELECT 1 FROM mannschaft WHERE rennen_id = ? AND name = ?');
            $stmt->execute([$rennenId, $teamName]);
            if ($stmt->fetchColumn()) {
                $fehler[] = "Die Mannschaft „{$teamName}“ ist für dieses Rennen schon angemeldet.";
                $markiert[] = 'team_name';
            }
        }

        if (!$fehler) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO mannschaft (rennen_id, name, verein, kontakt_email, kontakt_handy) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$rennenId, $teamName, $teamVerein, $kontakt, $kontaktHandy]);
                $mannschaftId = (int) $pdo->lastInsertId();
                foreach ($personen as $p) {
                    if ($p['email'] === '') {
                        $p['email'] = $kontakt;
                    }
                    if ($p['handy'] === '') {
                        $p['handy'] = $kontaktHandy;
                    }
                    teilnehmer_speichern($rennenId, $mannschaftId, $p);
                }
                $pdo->commit();
            } catch (PDOException $ex) {
                $pdo->rollBack();
                if ($ex->getCode() === '23000') {   // gleichzeitig angemeldet: Name inzwischen vergeben
                    $fehler[] = "Die Mannschaft „{$teamName}“ ist für dieses Rennen schon angemeldet.";
                    $markiert[] = 'team_name';
                } else {
                    throw $ex;
                }
            }
        }

        if (!$fehler) {
            $liste = '';
            $klassen = klassen_des_rennens($rennenId);
            foreach ($personen as $i => $p) {
                $liste .= sprintf("%d. %s %s, %s (%s, %s), %s\n", $i, $p['vorname'], $p['nachname'], $p['geburtsjahr'],
                    klasse_der_person($p, $klassen), $p['kategorie'], $p['wohnort']);
            }
            mail_senden(
                $kontakt,
                'Mannschaftsanmeldung: ' . $rennen['name'],
                "Hallo,\n\n"
                . "die Mannschaft „{$teamName}“ ist angemeldet:\n\n"
                . "Rennen:  {$rennen['name']}\n"
                . 'Datum:   ' . renntermin_text($rennen) . " · {$rennen['ort']}\n"
                . ($teamVerein !== '' ? "Verein:  {$teamVerein}\n" : '')
                . "Handy Ansprechperson: {$kontaktHandy}\n\n"
                . $liste
                . "\nSportliche Grüße\n" . cfg('app.vereinsname') . "\n"
            );
            flash_set('danke', [
                'titel' => "Mannschaft „{$teamName}“ angemeldet!",
                'text'  => count($personen) . " Personen sind für {$rennen['name']} angemeldet. Eine Bestätigung geht an {$kontakt}.",
                'rennen' => $rennenId,
                'art' => 'team',
            ]);
            redirect('danke.php');
        }
    }
}

/* ---------- Anzeige ---------- */

$ok = flash_get('ok');
if (!$werte) {
    $werte = (array) flash_get('vorlage', []);
}

/** Wert eines Feldes für value="…" */
function w(array $werte, string $name): string
{
    $v = $werte[$name] ?? '';
    return is_scalar($v) ? e((string) $v) : '';
}

/** CSS-Klasse für ein Eingabefeld (rot bei Fehler). */
function k(array $markiert, string $name): string
{
    return in_array($name, $markiert, true) ? 'eingabe fehlerhaft' : 'eingabe';
}

/** Hinweis zu Snowboard (keine Klassen; ggf. nicht in der Familienwertung). */
function snowboard_hinweis(array $rennen, bool $familie): string
{
    $text = 'Snowboard: keine Altersklassen, eigene Wertung nur nach <strong>weiblich</strong> und <strong>männlich</strong>.';
    if ($familie && !snowboard_in_familie($rennen)) {
        $text .= ' Snowboarder zählen bei diesem Rennen nicht zur Familienwertung.';
    }
    return $text;
}

/** Auswahl Ski oder Snowboard für eine Person. */
function sportgeraet_wahl(array $werte, array $markiert, string $prefix, string $titel): void
{
    $sg = (string) ($werte[$prefix . 'sportgeraet'] ?? 'ski');
    $fehlerhaft = in_array($prefix . 'sportgeraet', $markiert, true);
    ?>
    <fieldset class="wahl-feld">
      <legend><?= e($titel) ?> *</legend>
      <div class="wahl<?= $fehlerhaft ? ' fehlerhaft' : '' ?>">
        <?php foreach (SPORTGERAET_TEXT as $k => $text): ?>
          <label><input type="radio" name="<?= $prefix ?>sportgeraet" value="<?= $k ?>"<?= $sg === $k ? ' checked' : '' ?> required> <?= e($text) ?></label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <?php
}

/** Gibt die Felder einer Person aus. */
function person_felder(array $werte, array $markiert, string $prefix, bool $emailPflicht, string $emailHinweis, int $jahrMin, int $jahrMax, bool $familie = true, bool $snowboard = false, string $hinweis = '', bool $handyPflicht = true, bool $optional = false): void
{
    $st = $optional ? '' : ' *';            // optionale Mannschaftsmitglieder: keine Pflichtfelder
    $req = $optional ? '' : ' required';
    $kat = $werte[$prefix . 'kategorie'] ?? '';
    $fam = !empty($werte[$prefix . 'familienwertung']);
    if ($snowboard) {
        sportgeraet_wahl($werte, $markiert, $prefix, $prefix === '' ? 'Ski oder Snowboard?' : 'Ski oder Snowboard');
    }
    if ($hinweis !== '') {
        echo '<p class="info">' . $hinweis . '</p>';   // $hinweis ist fester HTML-Text aus snowboard_hinweis()
    }
    ?>
    <div class="felder eng">
      <label class="feld">Vorname<?= $st ?><input class="<?= k($markiert, $prefix . 'vorname') ?>" name="<?= $prefix ?>vorname" value="<?= w($werte, $prefix . 'vorname') ?>" maxlength="100" autocomplete="given-name"<?= $req ?>></label>
      <label class="feld">Nachname<?= $st ?><input class="<?= k($markiert, $prefix . 'nachname') ?>" name="<?= $prefix ?>nachname" value="<?= w($werte, $prefix . 'nachname') ?>" maxlength="100" autocomplete="family-name"<?= $req ?>></label>
      <label class="feld">Geburtsjahr<?= $st ?><input class="<?= k($markiert, $prefix . 'geburtsjahr') ?>" name="<?= $prefix ?>geburtsjahr" value="<?= w($werte, $prefix . 'geburtsjahr') ?>" inputmode="numeric" pattern="[0-9]{4}" min="<?= $jahrMin ?>" max="<?= $jahrMax ?>" placeholder="z. B. 2012"<?= $req ?>></label>
      <label class="feld">Kategorie<?= $st ?>
        <select class="<?= k($markiert, $prefix . 'kategorie') ?>" name="<?= $prefix ?>kategorie"<?= $req ?>>
          <option value="">– bitte wählen –</option>
          <option value="m"<?= $kat === 'm' ? ' selected' : '' ?>>m – männlich</option>
          <option value="w"<?= $kat === 'w' ? ' selected' : '' ?>>w – weiblich</option>
        </select>
      </label>
      <label class="feld">E-Mail<?= $emailPflicht ? ' *' : '' ?><input class="<?= k($markiert, $prefix . 'email') ?>" type="email" name="<?= $prefix ?>email" value="<?= w($werte, $prefix . 'email') ?>" maxlength="190" autocomplete="email" placeholder="<?= e($emailHinweis) ?>"<?= $emailPflicht ? ' required' : '' ?>></label>
    </div>
    <div class="felder" style="margin-top:12px">
      <label class="feld">Wohnort<?= $st ?><input class="<?= k($markiert, $prefix . 'wohnort') ?>" name="<?= $prefix ?>wohnort" value="<?= w($werte, $prefix . 'wohnort') ?>" maxlength="100" autocomplete="address-level2" placeholder="z. B. Weer"<?= $req ?>></label>
      <label class="feld">Handynummer<?= $handyPflicht ? ' *' : '' ?><input class="<?= k($markiert, $prefix . 'handy') ?>" type="tel" name="<?= $prefix ?>handy" value="<?= w($werte, $prefix . 'handy') ?>" maxlength="30" autocomplete="tel" placeholder="<?= $handyPflicht ? 'z. B. 0664 1234567' : 'leer = Ansprechperson' ?>"<?= $handyPflicht ? ' required' : '' ?>></label>
    </div>
    <?php if ($handyPflicht): ?>
    <p class="klein" style="margin:8px 0 0">Bei Kindern die Nummer eines Elternteils. Nur für Rückfragen und kurzfristige Änderungen (z. B. Rennabsage), wird nicht veröffentlicht.</p>
    <?php endif; ?>
    <?php if ($familie): ?>
    <div class="felder" style="margin-top:12px">
      <label class="haekchen"><input type="checkbox" name="<?= $prefix ?>familienwertung" value="1"<?= $fam ? ' checked' : '' ?>> Familienwertung</label>
      <label class="feld">Familie (Gruppenname, bei Familienwertung)
        <input class="eingabe" name="<?= $prefix ?>familie" value="<?= w($werte, $prefix . 'familie') ?>" maxlength="100" placeholder="leer = „Familie &lt;Nachname&gt;“">
      </label>
    </div>
    <?php endif; ?>
    <?php
}

seite_kopf('Anmeldung ' . $rennen['name']);
?>
<p><a class="btn2" href="index.php">← Zur Rennübersicht</a></p>
<h1>Anmeldung: <?= e($rennen['name']) ?></h1>
<p class="hinweis"><?= e(renntermin_text($rennen)) ?> · <?= e($rennen['ort']) ?> · <?= e(RENNART_TEXT[$rennen['typ']] ?? '') ?></p>

<?php if ($status === 'bald'): ?>
  <div class="meldung fehler">Die Online-Anmeldung für dieses Rennen ist ab <?= e(anmeldestart_text($rennen)) ?> möglich.</div>
<?php elseif ($status === 'zu'): ?>
  <div class="meldung fehler">Die Anmeldung für dieses Rennen ist geschlossen (Anmeldeschluss <?= e(anmeldeschluss_text($rennen)) ?>).</div>
<?php else: ?>
<p class="hinweis">Anmeldeschluss: <?= e(anmeldeschluss_text($rennen)) ?></p>

<?php if (count($erlaubt) > 1): ?>
  <p class="knoepfe">
    <a class="<?= $art === 'einzel' ? 'btn' : 'btn2' ?>" href="anmelden.php?rennen=<?= $rennenId ?>&amp;art=einzel">Einzelanmeldung</a>
    <a class="<?= $art === 'team' ? 'btn' : 'btn2' ?>" href="anmelden.php?rennen=<?= $rennenId ?>&amp;art=team">Mannschaft (<?= e(mannschaft_groesse_text($rennen)) ?>)</a>
  </p>
<?php endif; ?>

<?php if ($ok): ?>
  <div class="meldung ok" role="status"><?= e($ok) ?></div>
<?php endif; ?>
<?php if ($fehler): ?>
  <div class="meldung fehler" role="alert">
    <strong>Bitte prüfen:</strong>
    <ul><?php foreach (array_unique($fehler) as $f): ?><li><?= e($f) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<form method="post" action="anmelden.php" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="rennen" value="<?= $rennenId ?>">
  <input type="hidden" name="art" value="<?= e($art) ?>">
  <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>

<?php $familieHinweis = $familie ? trim((string) ($rennen['familie_hinweis'] ?? '')) : ''; ?>
<?php if ($art === 'einzel'): ?>
  <?php if ($familieHinweis !== ''): ?><p class="info"><strong>Familienwertung:</strong> <?= e($familieHinweis) ?></p><?php endif; ?>
  <div class="box">
    <?php person_felder($werte, $markiert, '', true, '', $jahrMin, $jahrMax, $familie, $snowboard, $snowboard ? snowboard_hinweis($rennen, $familie) : ''); ?>
  </div>
<?php else: ?>
  <div class="box">
    <p class="schritt">Schritt 1 · Mannschaft</p>
    <div class="felder">
      <?php if ($verein): ?>
      <label class="feld">Verein / Körperschaft *<input class="<?= k($markiert, 'team_verein') ?>" name="team_verein" value="<?= w($werte, 'team_verein') ?>" maxlength="150" placeholder="z. B. Freiwillige Feuerwehr Weer" required></label>
      <?php endif; ?>
      <label class="feld">Mannschaftsname *<input class="<?= k($markiert, 'team_name') ?>" name="team_name" value="<?= w($werte, 'team_name') ?>" maxlength="100" required></label>
      <label class="feld">E-Mail Ansprechperson *<input class="<?= k($markiert, 'team_email') ?>" type="email" name="team_email" value="<?= w($werte, 'team_email') ?>" maxlength="190" autocomplete="email" required></label>
      <label class="feld">Handynummer Ansprechperson *<input class="<?= k($markiert, 'team_handy') ?>" type="tel" name="team_handy" value="<?= w($werte, 'team_handy') ?>" maxlength="30" autocomplete="tel" placeholder="z. B. 0664 1234567" required></label>
    </div>
  </div>
  <?php if ($mindestens < $groesse): ?>
  <p class="schritt">Schritt 2 · <?= $mindestens ?> bis <?= $groesse ?> Mannschaftsmitglieder (<?= $groesse - $mindestens === 1 ? 'Person ' . $groesse : 'Personen ' . ($mindestens + 1) . ' bis ' . $groesse ?> optional)</p>
  <?php else: ?>
  <p class="schritt">Schritt 2 · <?= $groesse ?> Mannschaftsmitglieder (alle Pflicht)</p>
  <?php endif; ?>
  <p class="info">Gewertet wird die Summe der <?= (int) $rennen['mannschaft_wertung'] ?> besten Zeiten.<?php if (mannschaft_nach_klasse($rennen)):
      $kl = array_column(klassen_des_rennens($rennenId), 'name'); ?>
    Die Mannschaft startet in der <strong>höchsten Klasse</strong> ihrer Mitglieder<?= $kl ? ' (' . e(implode(' → ', $kl)) . ')' : '' ?>.<?php endif; ?></p>
  <?php if ($familieHinweis !== ''): ?><p class="info"><strong>Familienwertung:</strong> <?= e($familieHinweis) ?></p><?php endif; ?>
  <?php if ($snowboardTeam): ?><p class="info"><?= snowboard_hinweis($rennen, $familie) ?> In der Mannschaftswertung zählt die Zeit wie bei Ski.</p><?php endif; ?>
  <?php for ($i = 1; $i <= $groesse; $i++): $optional = $i > $mindestens; ?>
  <div class="box">
    <div class="person-kopf"><strong>Person <?= $i ?><?php if ($optional): ?> <span class="klein" style="font-weight:400">(optional)</span><?php endif; ?></strong>
      <?php if ($optional): ?><span class="klein">Leer lassen, wenn ihr zu <?= $i - 1 ?> fahrt</span><?php endif; ?></div>
    <?php person_felder($werte, $markiert, "p{$i}_", false, 'leer = Ansprechperson', $jahrMin, $jahrMax, $familie, $snowboardTeam, '', false, $optional); ?>
  </div>
  <?php endfor; ?>
<?php endif; ?>

  <div class="box">
    <label class="haekchen">
      <input type="checkbox" name="einwilligung" value="1"<?= !empty($werte['einwilligung']) ? ' checked' : '' ?>>
      <span>Ich bin einverstanden, dass Name, Jahrgang, Klasse, Startnummer, <?= $art === 'team' ? ($verein ? 'Mannschaft mit Verein/Körperschaft ' : 'Mannschaft ') : '' ?>und Zeit
        <?= $art === 'team' ? 'aller angemeldeten Personen ' : '' ?>in der Nennliste und in den Ergebnislisten auf der Homepage des
        <?= e(cfg('app.vereinsname')) ?> veröffentlicht werden. E-Mail-Adressen, Wohnort und Handynummern werden nicht veröffentlicht.
        Bei Minderjährigen bestätigt das ein Elternteil.
        <a href="<?= e(datenschutz_link()) ?>" target="_blank" rel="noopener">Datenschutzerklärung</a> *</span>
    </label>
    <div class="knoepfe" style="margin-top:16px">
      <?php if ($art === 'einzel'): ?>
        <button class="btn" type="submit">Anmeldung absenden</button>
        <button class="btn2" type="submit" name="weitere" value="1">Absenden &amp; weitere Person</button>
      <?php else: ?>
        <button class="btn" type="submit">Mannschaft anmelden</button>
      <?php endif; ?>
    </div>
    <p class="klein">* Pflichtfeld</p>
  </div>
</form>
<?php endif; ?>
<?php seite_fuss();

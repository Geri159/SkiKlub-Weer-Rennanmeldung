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

$groesse = (int) $rennen['mannschaft_groesse'];
$familie = mit_familienwertung($rennen);   // Familienwertung bei diesem Rennen?
$jahrMin = 1920;
$jahrMax = (int) date('Y');
$fehler = [];          // Meldungen für den Kasten oben
$markiert = [];        // Feldnamen mit Fehler (rote Umrandung)
$werte = [];           // Formularwerte für die erneute Anzeige

/* ---------- Prüffunktionen ---------- */

/**
 * Prüft die Daten einer Person. $prefix kennzeichnet die Felder (z. B. "p1_").
 * @return array<string, mixed> bereinigte Werte
 */
function person_pruefen(array $q, string $prefix, string $label, bool $emailPflicht, array &$fehler, array &$markiert, int $jahrMin, int $jahrMax, bool $familie = true): array
{
    $p = [
        'vorname'         => feld($q, $prefix . 'vorname'),
        'nachname'        => feld($q, $prefix . 'nachname'),
        'geburtsjahr'     => feld($q, $prefix . 'geburtsjahr', 4),
        'kategorie'       => feld($q, $prefix . 'kategorie', 1),
        'email'           => mb_strtolower(feld($q, $prefix . 'email', 190)),
        'familienwertung' => $familie && !empty($q[$prefix . 'familienwertung']),
        'familie'         => feld($q, $prefix . 'familie'),
    ];

    if ($p['vorname'] === '') {
        $fehler[] = "$label: Vorname fehlt.";
        $markiert[] = $prefix . 'vorname';
    }
    if ($p['nachname'] === '') {
        $fehler[] = "$label: Nachname fehlt.";
        $markiert[] = $prefix . 'nachname';
    }
    if (!ctype_digit($p['geburtsjahr']) || (int) $p['geburtsjahr'] < $jahrMin || (int) $p['geburtsjahr'] > $jahrMax) {
        $fehler[] = "$label: Geburtsjahr bitte vierstellig angeben (z. B. 2012).";
        $markiert[] = $prefix . 'geburtsjahr';
    }
    if (!in_array($p['kategorie'], ['m', 'w'], true)) {
        $fehler[] = "$label: Kategorie bitte auswählen.";
        $markiert[] = $prefix . 'kategorie';
    }
    if ($p['email'] !== '' && !filter_var($p['email'], FILTER_VALIDATE_EMAIL)) {
        $fehler[] = "$label: Die E-Mail-Adresse ist ungültig.";
        $markiert[] = $prefix . 'email';
    } elseif ($p['email'] === '' && $emailPflicht) {
        $fehler[] = "$label: E-Mail-Adresse fehlt.";
        $markiert[] = $prefix . 'email';
    }
    if ($p['familienwertung'] && $p['familie'] === '') {
        $p['familie'] = 'Familie ' . $p['nachname'];
    }
    if (!$p['familienwertung']) {
        $p['familie'] = '';
    }
    return $p;
}

/** Ist diese Person (Vorname, Nachname, Jahrgang) bei dem Rennen schon angemeldet? */
function schon_angemeldet(int $rennenId, array $p): bool
{
    $stmt = db()->prepare(
        'SELECT 1 FROM teilnehmer WHERE rennen_id = ? AND vorname = ? AND nachname = ? AND geburtsjahr = ? LIMIT 1'
    );
    $stmt->execute([$rennenId, $p['vorname'], $p['nachname'], (int) $p['geburtsjahr']]);
    return (bool) $stmt->fetchColumn();
}

function teilnehmer_speichern(int $rennenId, ?int $mannschaftId, array $p): void
{
    db()->prepare(
        'INSERT INTO teilnehmer
            (rennen_id, mannschaft_id, vorname, nachname, geburtsjahr, kategorie, email, familienwertung, familie, einwilligung_am)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
    )->execute([
        $rennenId, $mannschaftId, $p['vorname'], $p['nachname'], (int) $p['geburtsjahr'], $p['kategorie'],
        $p['email'], $p['familienwertung'] ? 1 : 0, $p['familie'] !== '' ? $p['familie'] : null,
    ]);
}

/* ---------- Absenden ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && anmeldung_offen($rennen)) {
    csrf_check();
    $werte = $_POST;

    // Honeypot: Menschen sehen das Feld nicht, Bots füllen es aus.
    if (feld($_POST, 'website') !== '') {
        redirect('danke.php');
    }

    $einwilligung = !empty($_POST['einwilligung']);
    if (!$einwilligung) {
        $fehler[] = 'Bitte der Veröffentlichung in Start- und Ergebnisliste zustimmen.';
        $markiert[] = 'einwilligung';
    }

    if ($art === 'einzel') {
        $p = person_pruefen($_POST, '', 'Angaben', true, $fehler, $markiert, $jahrMin, $jahrMax, $familie);
        if (!$fehler && schon_angemeldet($rennenId, $p)) {
            $fehler[] = sprintf('%s %s (Jahrgang %s) ist für dieses Rennen bereits angemeldet.', $p['vorname'], $p['nachname'], $p['geburtsjahr']);
        }

        if (!$fehler) {
            teilnehmer_speichern($rennenId, null, $p);

            $klasse = klasse((int) $p['geburtsjahr'], $rennenId);
            mail_senden(
                $p['email'],
                'Anmeldung: ' . $rennen['name'],
                "Hallo {$p['vorname']},\n\n"
                . "deine Anmeldung ist eingegangen:\n\n"
                . "Rennen:    {$rennen['name']}\n"
                . 'Datum:     ' . datum_format($rennen['datum']) . " · {$rennen['ort']}\n"
                . "Name:      {$p['vorname']} {$p['nachname']}\n"
                . "Jahrgang:  {$p['geburtsjahr']} ({$klasse}, {$p['kategorie']})\n"
                . ($p['familienwertung'] ? "Familie:   {$p['familie']}\n" : '')
                . "\nSportliche Grüße\n" . cfg('app.vereinsname') . "\n"
            );

            if (isset($_POST['weitere'])) {
                flash_set('ok', "{$p['vorname']} {$p['nachname']} ist angemeldet. Jetzt die nächste Person eintragen.");
                flash_set('vorlage', [
                    'nachname' => $p['nachname'], 'email' => $p['email'],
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
        $kontakt = mb_strtolower(feld($_POST, 'team_email', 190));
        if ($teamName === '') {
            $fehler[] = 'Mannschaftsname fehlt.';
            $markiert[] = 'team_name';
        }
        if (!filter_var($kontakt, FILTER_VALIDATE_EMAIL)) {
            $fehler[] = 'Bitte eine gültige E-Mail-Adresse der Ansprechperson angeben.';
            $markiert[] = 'team_email';
        }

        $personen = [];
        for ($i = 1; $i <= $groesse; $i++) {
            $personen[$i] = person_pruefen($_POST, "p{$i}_", "Person $i", false, $fehler, $markiert, $jahrMin, $jahrMax, $familie);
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
                $pdo->prepare('INSERT INTO mannschaft (rennen_id, name, kontakt_email) VALUES (?, ?, ?)')
                    ->execute([$rennenId, $teamName, $kontakt]);
                $mannschaftId = (int) $pdo->lastInsertId();
                foreach ($personen as $p) {
                    if ($p['email'] === '') {
                        $p['email'] = $kontakt;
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
            foreach ($personen as $i => $p) {
                $liste .= sprintf("%d. %s %s, %s (%s, %s)\n", $i, $p['vorname'], $p['nachname'], $p['geburtsjahr'],
                    klasse((int) $p['geburtsjahr'], $rennenId), $p['kategorie']);
            }
            mail_senden(
                $kontakt,
                'Mannschaftsanmeldung: ' . $rennen['name'],
                "Hallo,\n\n"
                . "die Mannschaft „{$teamName}“ ist angemeldet:\n\n"
                . "Rennen:  {$rennen['name']}\n"
                . 'Datum:   ' . datum_format($rennen['datum']) . " · {$rennen['ort']}\n\n"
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

/** Gibt die Felder einer Person aus. */
function person_felder(array $werte, array $markiert, string $prefix, bool $emailPflicht, string $emailHinweis, int $jahrMin, int $jahrMax, bool $familie = true): void
{
    $kat = $werte[$prefix . 'kategorie'] ?? '';
    $fam = !empty($werte[$prefix . 'familienwertung']);
    ?>
    <div class="felder eng">
      <label class="feld">Vorname *<input class="<?= k($markiert, $prefix . 'vorname') ?>" name="<?= $prefix ?>vorname" value="<?= w($werte, $prefix . 'vorname') ?>" maxlength="100" autocomplete="given-name" required></label>
      <label class="feld">Nachname *<input class="<?= k($markiert, $prefix . 'nachname') ?>" name="<?= $prefix ?>nachname" value="<?= w($werte, $prefix . 'nachname') ?>" maxlength="100" autocomplete="family-name" required></label>
      <label class="feld">Geburtsjahr *<input class="<?= k($markiert, $prefix . 'geburtsjahr') ?>" name="<?= $prefix ?>geburtsjahr" value="<?= w($werte, $prefix . 'geburtsjahr') ?>" inputmode="numeric" pattern="[0-9]{4}" min="<?= $jahrMin ?>" max="<?= $jahrMax ?>" placeholder="z. B. 2012" required></label>
      <label class="feld">Kategorie *
        <select class="<?= k($markiert, $prefix . 'kategorie') ?>" name="<?= $prefix ?>kategorie" required>
          <option value="">– bitte wählen –</option>
          <option value="m"<?= $kat === 'm' ? ' selected' : '' ?>>m – männlich</option>
          <option value="w"<?= $kat === 'w' ? ' selected' : '' ?>>w – weiblich</option>
        </select>
      </label>
      <label class="feld">E-Mail<?= $emailPflicht ? ' *' : '' ?><input class="<?= k($markiert, $prefix . 'email') ?>" type="email" name="<?= $prefix ?>email" value="<?= w($werte, $prefix . 'email') ?>" maxlength="190" autocomplete="email" placeholder="<?= e($emailHinweis) ?>"<?= $emailPflicht ? ' required' : '' ?>></label>
    </div>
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
<p class="hinweis"><?= e(datum_format($rennen['datum'])) ?> · <?= e($rennen['ort']) ?> · <?= e(RENNART_TEXT[$rennen['typ']] ?? '') ?></p>

<?php if (!anmeldung_offen($rennen)): ?>
  <div class="meldung fehler">Die Anmeldung für dieses Rennen ist geschlossen (Anmeldeschluss <?= e(datum_format($rennen['anmeldeschluss'] ?: $rennen['datum'])) ?>).</div>
<?php else: ?>

<?php if (count($erlaubt) > 1): ?>
  <p class="knoepfe">
    <a class="<?= $art === 'einzel' ? 'btn' : 'btn2' ?>" href="anmelden.php?rennen=<?= $rennenId ?>&amp;art=einzel">Einzelanmeldung</a>
    <a class="<?= $art === 'team' ? 'btn' : 'btn2' ?>" href="anmelden.php?rennen=<?= $rennenId ?>&amp;art=team">Mannschaft (<?= $groesse ?> Fahrer)</a>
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

<?php if ($art === 'einzel'): ?>
  <div class="box">
    <?php person_felder($werte, $markiert, '', true, '', $jahrMin, $jahrMax, $familie); ?>
  </div>
<?php else: ?>
  <div class="box">
    <p class="schritt">Schritt 1 · Mannschaft</p>
    <div class="felder">
      <label class="feld">Mannschaftsname *<input class="<?= k($markiert, 'team_name') ?>" name="team_name" value="<?= w($werte, 'team_name') ?>" maxlength="100" required></label>
      <label class="feld">E-Mail Ansprechperson *<input class="<?= k($markiert, 'team_email') ?>" type="email" name="team_email" value="<?= w($werte, 'team_email') ?>" maxlength="190" autocomplete="email" required></label>
    </div>
  </div>
  <p class="schritt">Schritt 2 · <?= $groesse ?> Mannschaftsmitglieder (alle Pflicht)</p>
  <?php for ($i = 1; $i <= $groesse; $i++): ?>
  <div class="box">
    <div class="person-kopf"><strong>Person <?= $i ?></strong></div>
    <?php person_felder($werte, $markiert, "p{$i}_", false, 'leer = Ansprechperson', $jahrMin, $jahrMax, $familie); ?>
  </div>
  <?php endfor; ?>
<?php endif; ?>

  <div class="box">
    <label class="haekchen">
      <input type="checkbox" name="einwilligung" value="1"<?= !empty($werte['einwilligung']) ? ' checked' : '' ?>>
      <span>Ich bin einverstanden, dass Name, Jahrgang, Klasse, <?= $art === 'team' ? 'Mannschaft ' : '' ?>und Zeit
        <?= $art === 'team' ? 'aller angemeldeten Personen ' : '' ?>in der Startliste und in den Ergebnislisten auf der Homepage des
        <?= e(cfg('app.vereinsname')) ?> veröffentlicht werden. E-Mail-Adressen werden nicht veröffentlicht.
        Bei Minderjährigen bestätigt das ein Elternteil.
        <a href="<?= e(cfg('app.datenschutz_url')) ?>" target="_blank" rel="noopener">Datenschutzerklärung</a> *</span>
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

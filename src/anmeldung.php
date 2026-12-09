<?php
/**
 * Prüfung der Anmeldedaten einer Person – gemeinsam für das Anmeldeformular
 * (public/anmelden.php) und das Bearbeiten in der Verwaltung (public/admin/anmeldung.php).
 */
declare(strict_types=1);

/**
 * Prüft die Daten einer Person. $prefix kennzeichnet die Felder (z. B. "p1_").
 * $snowboard: Auswahl Ski/Snowboard wird angeboten; sonst ist die Person immer Ski.
 * @return array<string, mixed> bereinigte Werte
 */
function person_pruefen(array $q, string $prefix, string $label, bool $emailPflicht, array &$fehler, array &$markiert, int $jahrMin, int $jahrMax, bool $familie = true, bool $snowboard = false): array
{
    $p = [
        'vorname'         => feld($q, $prefix . 'vorname'),
        'nachname'        => feld($q, $prefix . 'nachname'),
        'geburtsjahr'     => feld($q, $prefix . 'geburtsjahr', 4),
        'kategorie'       => feld($q, $prefix . 'kategorie', 1),
        'email'           => mb_strtolower(feld($q, $prefix . 'email', 190)),
        'familienwertung' => $familie && !empty($q[$prefix . 'familienwertung']),
        'familie'         => feld($q, $prefix . 'familie'),
        'sportgeraet'     => $snowboard ? feld($q, $prefix . 'sportgeraet', 10) : 'ski',
    ];

    if (!isset(SPORTGERAET_TEXT[$p['sportgeraet']])) {
        $fehler[] = "$label: Bitte Ski oder Snowboard auswählen.";
        $markiert[] = $prefix . 'sportgeraet';
    }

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

/**
 * Ist diese Person (Vorname, Nachname, Jahrgang) bei dem Rennen schon angemeldet?
 * $ohneId: diesen Teilnehmer nicht mitzählen (beim Bearbeiten in der Verwaltung).
 */
function schon_angemeldet(int $rennenId, array $p, int $ohneId = 0): bool
{
    $stmt = db()->prepare(
        'SELECT 1 FROM teilnehmer WHERE rennen_id = ? AND vorname = ? AND nachname = ? AND geburtsjahr = ? AND id <> ? LIMIT 1'
    );
    $stmt->execute([$rennenId, $p['vorname'], $p['nachname'], (int) $p['geburtsjahr'], $ohneId]);
    return (bool) $stmt->fetchColumn();
}

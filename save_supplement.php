<?php
/**
 * save_supplement.php - Nahrungsergaenzung eines Klienten pflegen (A5, A6)
 * Wird per fetch() aus der Kundenuebersicht aufgerufen.
 * Der Supabase-Schluessel bleibt auf dem Server.
 *
 * Aktionen: anlegen | aendern | status | loeschen
 * Jede Aenderung schreibt eine Zeile nach client_supplement_verlauf.
 */

require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

function sbReq($methode, $pfad, $body = null, $prefer = 'return=representation') {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $pfad);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $methode);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
        'Prefer: ' . $prefer
    ));
    $antwort = curl_exec($ch);
    $code    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr    = curl_error($ch);
    curl_close($ch);
    if ($antwort === false || $cerr !== '') {
        return array('ok' => false, 'code' => 0, 'daten' => null);
    }
    $daten = json_decode($antwort, true);
    return array('ok' => ($code < 400), 'code' => $code, 'daten' => $daten);
}

function fehler($text) {
    echo json_encode(array('ok' => false, 'fehler' => $text));
    exit;
}

function datumOderNull($s) {
    $s = is_string($s) ? trim($s) : '';
    if ($s === '') return null;
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    if (!$d || $d->format('Y-m-d') !== $s) fehler('Das Datum bei "Einnahme seit" ist ungültig');
    return $s;
}

$roh   = file_get_contents('php://input');
$daten = json_decode($roh, true);

if (!is_array($daten)) fehler('Keine Daten empfangen');

$aktion = isset($daten['aktion']) ? trim($daten['aktion']) : '';
if (!in_array($aktion, array('anlegen', 'aendern', 'status', 'loeschen'), true)) {
    fehler('Aktion unbekannt');
}

$erlaubteStatus = array('aktiv', 'pausiert', 'beendet');

// ── Anlegen ────────────────────────────────────────────────────
if ($aktion === 'anlegen') {
    $clientId = isset($daten['client_id']) ? trim($daten['client_id']) : '';
    if ($clientId === '') fehler('Klient fehlt');

    $katalogId = isset($daten['katalog_id']) && trim($daten['katalog_id']) !== ''
               ? trim($daten['katalog_id']) : null;
    $freitext  = isset($daten['praeparat_freitext']) ? trim($daten['praeparat_freitext']) : '';

    if ($katalogId === null && $freitext === '') fehler('Praeparat fehlt');

    // Dasselbe Praeparat mehrfach aktiv ist meist ein Versehen, aber nicht immer
    // falsch (etwa 4.000 IE morgens und 2.000 IE abends). Deshalb Rueckfrage
    // statt Sperre. Der zweite Aufruf kommt mit bestaetigt = true.
    $bestaetigt = isset($daten['bestaetigt']) && $daten['bestaetigt'] === true;
    if (!$bestaetigt) {
        $filter = 'client_supplemente?client_id=eq.' . rawurlencode($clientId)
                . '&status=in.(aktiv,pausiert)&select=id,menge,einheit,dosierung_text';
        if ($katalogId !== null) {
            $filter .= '&katalog_id=eq.' . rawurlencode($katalogId);
        } else {
            $filter .= '&praeparat_freitext=ilike.' . rawurlencode($freitext);
        }
        $vorhanden = sbReq('GET', $filter, null, 'count=none');
        if ($vorhanden['ok'] && is_array($vorhanden['daten']) && count($vorhanden['daten']) > 0) {
            $alt = $vorhanden['daten'][0];
            $bisher = '';
            if ($alt['menge'] !== null && $alt['menge'] !== '') {
                $bisher = rtrim(rtrim(number_format((float)$alt['menge'], 2, ',', '.'), '0'), ',')
                        . (empty($alt['einheit']) ? '' : ' ' . $alt['einheit']);
            } elseif (!empty($alt['dosierung_text'])) {
                $bisher = $alt['dosierung_text'];
            }
            echo json_encode(array(
                'ok'      => false,
                'doppelt' => true,
                'fehler'  => 'Dieses Präparat ist bereits eingetragen'
                             . ($bisher === '' ? '' : ' mit ' . $bisher)
                             . '. Soll trotzdem ein zweiter Eintrag angelegt werden?'
            ));
            exit;
        }
    }

    $satz = array(
        'client_id'          => $clientId,
        'katalog_id'         => $katalogId,
        'praeparat_freitext' => ($freitext === '' ? null : $freitext),
        'menge'              => (isset($daten['menge']) && $daten['menge'] !== '' && is_numeric($daten['menge']))
                                ? (float)$daten['menge'] : null,
        'einheit'            => (isset($daten['einheit']) && trim($daten['einheit']) !== '')
                                ? trim($daten['einheit']) : null,
        'dosierung_text'     => (isset($daten['dosierung_text']) && trim($daten['dosierung_text']) !== '')
                                ? trim($daten['dosierung_text']) : null,
        'einnahme_zeitpunkt' => (isset($daten['einnahme_zeitpunkt']) && trim($daten['einnahme_zeitpunkt']) !== '')
                                ? trim($daten['einnahme_zeitpunkt']) : null,
        'status'             => 'aktiv',
        'beginn'             => datumOderNull($daten['beginn'] ?? null) ?? date('Y-m-d'),
        'quelle'             => 'Workbench'
    );

    $r = sbReq('POST', 'client_supplemente', array($satz));
    if (!$r['ok'] || !is_array($r['daten']) || !isset($r['daten'][0]['id'])) {
        fehler('Anlegen fehlgeschlagen');
    }
    $neu = $r['daten'][0];

    sbReq('POST', 'client_supplement_verlauf', array(array(
        'client_supplement_id' => $neu['id'],
        'client_id'            => $clientId,
        'aktion'               => 'begonnen',
        'menge_neu'            => $satz['menge'],
        'einheit_neu'          => $satz['einheit'],
        'dosierung_neu'        => $satz['dosierung_text'],
        'kommentar'            => (isset($daten['kommentar']) && trim($daten['kommentar']) !== '')
                                  ? trim($daten['kommentar']) : null,
        'geaendert_von'        => 'Workbench'
    )), 'return=minimal');

    echo json_encode(array('ok' => true, 'id' => $neu['id']));
    exit;
}

// ── Ab hier wird ein bestehender Eintrag gebraucht ─────────────
$id = isset($daten['id']) ? trim($daten['id']) : '';
if ($id === '') fehler('Eintrag fehlt');

$alt = sbReq('GET', 'client_supplemente?id=eq.' . rawurlencode($id) . '&select=*', null, 'count=none');
if (!$alt['ok'] || !is_array($alt['daten']) || count($alt['daten']) === 0) {
    fehler('Eintrag nicht gefunden');
}
$alt = $alt['daten'][0];

// ── Loeschen ───────────────────────────────────────────────────
if ($aktion === 'loeschen') {
    $r = sbReq('DELETE', 'client_supplemente?id=eq.' . rawurlencode($id), null, 'return=minimal');
    // Der Verlauf haengt per ON DELETE CASCADE daran und verschwindet mit.
    echo json_encode(array('ok' => $r['ok'], 'code' => $r['code']));
    exit;
}

// ── Status setzen ──────────────────────────────────────────────
if ($aktion === 'status') {
    $neuStatus = isset($daten['status']) ? trim($daten['status']) : '';
    if (!in_array($neuStatus, $erlaubteStatus, true)) fehler('Status unbekannt');
    if ($neuStatus === $alt['status']) {
        echo json_encode(array('ok' => true, 'hinweis' => 'unveraendert'));
        exit;
    }

    $patch = array('status' => $neuStatus, 'updated_at' => gmdate('c'));
    if ($neuStatus === 'beendet') {
        $patch['ende'] = date('Y-m-d');
    } else {
        $patch['ende'] = null;
    }

    $r = sbReq('PATCH', 'client_supplemente?id=eq.' . rawurlencode($id), $patch, 'return=minimal');
    if (!$r['ok']) fehler('Status nicht gespeichert');

    if ($neuStatus === 'pausiert')      $verlaufAktion = 'pausiert';
    elseif ($neuStatus === 'beendet')   $verlaufAktion = 'beendet';
    else                                $verlaufAktion = 'fortgesetzt';

    sbReq('POST', 'client_supplement_verlauf', array(array(
        'client_supplement_id' => $id,
        'client_id'            => $alt['client_id'],
        'aktion'               => $verlaufAktion,
        'kommentar'            => (isset($daten['kommentar']) && trim($daten['kommentar']) !== '')
                                  ? trim($daten['kommentar']) : null,
        'geaendert_von'        => 'Workbench'
    )), 'return=minimal');

    echo json_encode(array('ok' => true));
    exit;
}

// ── Aendern ────────────────────────────────────────────────────
$menge = (isset($daten['menge']) && $daten['menge'] !== '' && is_numeric($daten['menge']))
       ? (float)$daten['menge'] : null;
$einheit = (isset($daten['einheit']) && trim($daten['einheit']) !== '')
         ? trim($daten['einheit']) : null;
$dosText = (isset($daten['dosierung_text']) && trim($daten['dosierung_text']) !== '')
         ? trim($daten['dosierung_text']) : null;
$zeitpunkt = (isset($daten['einnahme_zeitpunkt']) && trim($daten['einnahme_zeitpunkt']) !== '')
           ? trim($daten['einnahme_zeitpunkt']) : null;

// Beginn: leer lassen heisst unveraendert. Ein Datum wird nur gespeichert, wenn es sich aendert.
$beginnNeu  = datumOderNull($daten['beginn'] ?? null);
$beginnAlt  = !empty($alt['beginn']) ? substr($alt['beginn'], 0, 10) : null;
$beginnGeaendert = ($beginnNeu !== null && $beginnNeu !== $beginnAlt);

$patch = array(
    'menge'              => $menge,
    'einheit'            => $einheit,
    'dosierung_text'     => $dosText,
    'einnahme_zeitpunkt' => $zeitpunkt,
    'updated_at'         => gmdate('c')
);
if ($beginnGeaendert) $patch['beginn'] = $beginnNeu;

$r = sbReq('PATCH', 'client_supplemente?id=eq.' . rawurlencode($id), $patch, 'return=minimal');
if (!$r['ok']) fehler('Aenderung nicht gespeichert');

$altMenge = isset($alt['menge']) && $alt['menge'] !== null ? (float)$alt['menge'] : null;
$dosisGleich = ($altMenge === $menge)
            && (($alt['einheit'] ?? null) === $einheit)
            && (($alt['dosierung_text'] ?? null) === $dosText);

$kommentar = (isset($daten['kommentar']) && trim($daten['kommentar']) !== '')
           ? trim($daten['kommentar']) : null;
if ($beginnGeaendert) {
    $hinweis = 'Beginn: ' . ($beginnAlt ? date('d.m.Y', strtotime($beginnAlt)) : 'leer')
             . ' auf ' . date('d.m.Y', strtotime($beginnNeu));
    $kommentar = ($kommentar === null) ? $hinweis : $kommentar . ' (' . $hinweis . ')';
}

sbReq('POST', 'client_supplement_verlauf', array(array(
    'client_supplement_id' => $id,
    'client_id'            => $alt['client_id'],
    'aktion'               => $dosisGleich ? 'korrigiert' : 'dosis_geaendert',
    'menge_alt'            => $altMenge,
    'einheit_alt'          => isset($alt['einheit']) ? $alt['einheit'] : null,
    'dosierung_alt'        => isset($alt['dosierung_text']) ? $alt['dosierung_text'] : null,
    'menge_neu'            => $menge,
    'einheit_neu'          => $einheit,
    'dosierung_neu'        => $dosText,
    'kommentar'            => $kommentar,
    'geaendert_von'        => 'Workbench'
)), 'return=minimal');

echo json_encode(array('ok' => true));
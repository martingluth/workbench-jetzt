<?php
/**
 * save_supplementkatalog.php - Supplement-Katalog pflegen (A24)
 * Aktionen: aendern | status | anlegen. Loeschen gibt es bewusst nicht,
 * Praeparate werden deaktiviert.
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
    return array('ok' => ($code < 400), 'code' => $code, 'daten' => json_decode($antwort, true));
}

function fehler($text) {
    echo json_encode(array('ok' => false, 'fehler' => $text));
    exit;
}

function feld($daten, $key) {
    return (isset($daten[$key]) && trim($daten[$key]) !== '') ? trim($daten[$key]) : null;
}

$daten = json_decode(file_get_contents('php://input'), true);
if (!is_array($daten)) fehler('Keine Daten empfangen');

$aktion = isset($daten['aktion']) ? trim($daten['aktion']) : '';
if (!in_array($aktion, array('anlegen', 'aendern', 'status'), true)) fehler('Aktion unbekannt');

$felder = array('name', 'kategorie', 'einheit', 'marker_key', 'dosis_optimal',
                'dosis_suboptimal', 'dosis_mangel', 'einnahme_hinweis', 'interne_notiz', 'quelle');

if ($aktion === 'anlegen') {
    $satz = array('aktiv' => true);
    foreach ($felder as $f) $satz[$f] = feld($daten, $f);
    if ($satz['name'] === null) fehler('Name fehlt');
    $dupl = sbReq('GET', 'supplement_katalog?name=ilike.' . rawurlencode($satz['name']) . '&select=id', null, 'count=none');
    if ($dupl['ok'] && is_array($dupl['daten']) && count($dupl['daten']) > 0) fehler('Dieses Präparat gibt es schon');
    $r = sbReq('POST', 'supplement_katalog', array($satz));
    if (!$r['ok'] || !isset($r['daten'][0]['id'])) fehler('Anlegen fehlgeschlagen');
    echo json_encode(array('ok' => true, 'id' => $r['daten'][0]['id']));
    exit;
}

$id = isset($daten['id']) ? trim($daten['id']) : '';
if ($id === '') fehler('Eintrag fehlt');

if ($aktion === 'status') {
    $aktiv = isset($daten['aktiv']) && $daten['aktiv'] === true;
    $r = sbReq('PATCH', 'supplement_katalog?id=eq.' . rawurlencode($id),
        array('aktiv' => $aktiv, 'updated_at' => gmdate('c')), 'return=minimal');
    echo json_encode(array('ok' => $r['ok']));
    exit;
}

// aendern
$patch = array('updated_at' => gmdate('c'));
foreach ($felder as $f) $patch[$f] = feld($daten, $f);
if ($patch['name'] === null) fehler('Name fehlt');
$r = sbReq('PATCH', 'supplement_katalog?id=eq.' . rawurlencode($id), $patch, 'return=minimal');
echo json_encode(array('ok' => $r['ok']));
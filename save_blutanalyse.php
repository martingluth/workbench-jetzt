<?php
/**
 * save_blutanalyse.php - Blutanalyse-Status eines Kunden speichern
 * Wird per fetch() aus der Kundenuebersicht aufgerufen.
 * Werte: 'ja' = inklusive, 'nein' = nicht inklusive, '' = nicht gesetzt
 */

require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$roh   = file_get_contents('php://input');
$daten = json_decode($roh, true);

if (!is_array($daten) || empty($daten['id'])) {
    echo json_encode(array('ok' => false, 'fehler' => 'Kunde fehlt'));
    exit;
}

$id   = $daten['id'];
$roh_wert = isset($daten['blutanalyse']) ? trim($daten['blutanalyse']) : '';

if ($roh_wert !== '' && $roh_wert !== 'ja' && $roh_wert !== 'nein') {
    echo json_encode(array('ok' => false, 'fehler' => 'Wert unbekannt'));
    exit;
}

if ($roh_wert === 'ja') {
    $wert = true;
} elseif ($roh_wert === 'nein') {
    $wert = false;
} else {
    $wert = null;
}

$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . rawurlencode($id));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(array('blutanalyse_inkl' => $wert)));
curl_setopt($ch, CURLOPT_TIMEOUT, 20);
curl_setopt($ch, CURLOPT_HTTPHEADER, array(
    'apikey: ' . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    'Content-Type: application/json',
    'Prefer: return=minimal'
));
$antwort = curl_exec($ch);
$code    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$cerr    = curl_error($ch);
curl_close($ch);

if ($antwort === false || $cerr !== '') {
    echo json_encode(array('ok' => false, 'fehler' => 'Datenbank nicht erreichbar'));
    exit;
}

echo json_encode(array('ok' => ($code < 400), 'code' => $code));
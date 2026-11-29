<?php
/**
 * save_program.php - Programm eines Kunden speichern
 * Wird per fetch() aus der Kundenuebersicht aufgerufen.
 * Der Supabase-Schluessel bleibt auf dem Server.
 */

require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

require_once __DIR__ . '/programme_jp.php';
$erlaubt = array_keys(programme()); // Liste in programme_jp.php (KADENZ 29.11.2026, Trello #28)

$roh   = file_get_contents('php://input');
$daten = json_decode($roh, true);

if (!is_array($daten) || empty($daten['id'])) {
    echo json_encode(array('ok' => false, 'fehler' => 'Kunde fehlt'));
    exit;
}

$id      = $daten['id'];
$program = isset($daten['program']) ? trim($daten['program']) : '';

// Leerer Wert loescht die Zuordnung, sonst muss das Programm bekannt sein
if ($program !== '' && !in_array($program, $erlaubt, true)) {
    echo json_encode(array('ok' => false, 'fehler' => 'Programm unbekannt'));
    exit;
}

$wert = ($program === '') ? null : $program;

$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . rawurlencode($id));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(array('program' => $wert)));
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
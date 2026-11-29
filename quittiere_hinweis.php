<?php
/**
 * quittiere_hinweis.php - Betriebshinweis als erledigt markieren (A19)
 */

require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$roh   = file_get_contents('php://input');
$daten = json_decode($roh, true);

if (!is_array($daten) || empty($daten['id'])) {
    echo json_encode(array('ok' => false, 'fehler' => 'Hinweis fehlt'));
    exit;
}

$ch = curl_init(SUPABASE_URL . '/rest/v1/system_hinweise?id=eq.' . rawurlencode($daten['id']));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(array(
    'quittiert_am'  => gmdate('c'),
    'quittiert_von' => 'Workbench'
)));
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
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
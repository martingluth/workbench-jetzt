<?php
header('Content-Type: application/json');
date_default_timezone_set('Europe/Berlin');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/hubspot_notes.php';

$client_id = $_GET['client'] ?? '';
if (!$client_id) {
    echo json_encode(['ok' => false, 'error' => 'no client']);
    exit;
}

// Deal-ID des Kunden holen
$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . urlencode($client_id) . '&select=hubspot_deal_id&limit=1');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: ' . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
]);
$deal = json_decode(curl_exec($ch), true);
curl_close($ch);

$deal_id = $deal[0]['hubspot_deal_id'] ?? '';
if (!$deal_id) {
    echo json_encode(['ok' => false, 'error' => 'no deal']);
    exit;
}

// Aus HubSpot holen
$note = getHubspotBesonderheiten($deal_id);
// Server-Uhr geht 2h nach → korrigieren, dann nach Berlin
$nowDt = new DateTime('now', new DateTimeZone('UTC'));
$nowDt->modify('+2 hours');
$nowDt->setTimezone(new DateTimeZone('Europe/Berlin'));
$now = $nowDt->format('c');

// In Supabase speichern (Notiz + Zeitstempel)
$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . urlencode($client_id));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'hubspot_notes' => $note,
    'hubspot_notes_updated_at' => $now,
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: ' . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    'Content-Type: application/json',
]);
curl_exec($ch);
curl_close($ch);

echo json_encode([
    'ok'         => true,
    'notes'      => $note,
    'updated_at' => $now,
]);
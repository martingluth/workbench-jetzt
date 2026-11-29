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

// aktuellen Stand aus Supabase holen (ziele + deal_id)
$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . urlencode($client_id) . '&select=ziele,hubspot_deal_id&limit=1');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: ' . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
]);
$row = json_decode(curl_exec($ch), true);
curl_close($ch);

$row     = $row[0] ?? [];
$ziele   = $row['ziele'] ?? null;
$deal_id = $row['hubspot_deal_id'] ?? '';

// Bereits befüllt? Dann nichts tun – Supabase ist führend.
if ($ziele !== null && trim($ziele) !== '') {
    echo json_encode(['ok' => true, 'skipped' => 'already_filled', 'ziele' => $ziele]);
    exit;
}

// Kein Deal? Dann nichts zu holen.
if (!$deal_id) {
    echo json_encode(['ok' => false, 'error' => 'no deal']);
    exit;
}

// Einmalig aus HubSpot holen
$hsZiele = getHubspotZiele($deal_id);
if ($hsZiele === null) {
    echo json_encode(['ok' => true, 'skipped' => 'hubspot_empty']);
    exit;
}

$nowDt = new DateTime('now', new DateTimeZone('UTC'));
$nowDt->modify('+2 hours');
$nowDt->setTimezone(new DateTimeZone('Europe/Berlin'));
$now = $nowDt->format('c');

// In Supabase schreiben
$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . urlencode($client_id));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'ziele'            => $hsZiele,
    'ziele_updated_at' => $now,
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: ' . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    'Content-Type: application/json',
]);
curl_exec($ch);
curl_close($ch);

echo json_encode(['ok' => true, 'filled' => true, 'ziele' => $hsZiele, 'updated_at' => $now]);
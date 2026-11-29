<?php
date_default_timezone_set('Europe/Berlin');
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);

if (empty($data['client_id'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'client_id fehlt']);
    exit;
}

// Zeitstempel (Server-Uhr geht 2h nach → korrigieren)
$nowDt = new DateTime('now', new DateTimeZone('UTC'));
$nowDt->modify('+2 hours');
$nowDt->setTimezone(new DateTimeZone('Europe/Berlin'));
$now = $nowDt->format('c');

$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . urlencode($data['client_id']));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'ziele'            => $data['ziele'] ?? '',
    'ziele_updated_at' => $now,
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: '               . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    'Content-Type: application/json',
    'Prefer: return=minimal',
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo json_encode(['ok' => $code === 204, 'updated_at' => $now]);
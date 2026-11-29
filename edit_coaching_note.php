<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);

if (empty($data['note_id']) || empty(trim($data['note_text'] ?? ''))) {
    http_response_code(400);
    echo json_encode(['error' => 'note_id oder note_text fehlt']);
    exit;
}

// Zeitstempel (Server-Uhr geht 2h nach → korrigieren, wie im restlichen Projekt üblich)
$nowDt = new DateTime('now', new DateTimeZone('UTC'));
$nowDt->modify('+2 hours');
$now = $nowDt->format('c');

$ch = curl_init(SUPABASE_URL . '/rest/v1/coaching_notes?id=eq.' . urlencode($data['note_id']));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'note_text' => trim($data['note_text']),
    'edited_at' => $now,
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: '               . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    'Content-Type: application/json',
    'Prefer: return=representation',
]);
$r = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo json_encode(['ok' => $code === 200]);
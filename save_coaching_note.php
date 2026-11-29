<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);

if (empty($data['client_id']) || empty(trim($data['note_text'] ?? ''))) {
    http_response_code(400);
    echo json_encode(['error' => 'client_id oder note_text fehlt']);
    exit;
}

$ch = curl_init(SUPABASE_URL . '/rest/v1/coaching_notes');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'client_id' => $data['client_id'],
    'note_text' => trim($data['note_text']),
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

$result = json_decode($r, true);

if ($code === 201 && !empty($result[0]['id'])) {
    echo json_encode([
        'ok'         => true,
        'id'         => $result[0]['id'],
        'created_at' => $result[0]['created_at'],
    ]);
} else {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $r]);
}
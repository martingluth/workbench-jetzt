<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);

if (empty($data['note_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'note_id fehlt']);
    exit;
}

$ch = curl_init(SUPABASE_URL . '/rest/v1/blood_value_notes?id=eq.' . urlencode($data['note_id']));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: '               . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo json_encode(['ok' => $code === 204]);
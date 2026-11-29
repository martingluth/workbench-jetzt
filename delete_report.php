<?php
require_once __DIR__ . '/config.php';
if (!defined('SUPABASE_ANON_KEY')) define('SUPABASE_ANON_KEY', SUPABASE_SERVICE_KEY);

header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);

if (empty($data['report_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'report_id fehlt']);
    exit;
}

// Dank ON DELETE CASCADE werden Items + Maßnahmen automatisch mitgelöscht
$ch = curl_init(SUPABASE_URL . '/rest/v1/client_reports?id=eq.' . urlencode($data['report_id']));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: '               . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    'Prefer: return=minimal',
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo json_encode(['ok' => $code === 204]);
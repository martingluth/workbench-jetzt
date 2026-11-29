<?php
date_default_timezone_set('Europe/Berlin');
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);

$client_id = $data['client_id'] ?? '';
$feld      = (int)($data['feld'] ?? 0);
$wert      = $data['wert'] ?? '';

if (!$client_id || $feld < 1 || $feld > 5) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'ungültige Parameter']);
    exit;
    }
    
    // Spalten-Namen je Feld
    $spalten = [
    1 => 'feld1_allgemein',
    2 => 'feld2_unvertraeglichkeiten',
    3 => 'feld3_gesundheit',
    4 => 'feld4_medikamente',
    5 => 'feld5_supplemente',
    ];
$spalte      = $spalten[$feld];
$editedSpalte = 'feld' . $feld . '_edited';

$patch = [
    $spalte       => $wert,
    $editedSpalte => true,   // Feld ist jetzt manuell bestätigt → kein Auto-Split mehr
];

$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . urlencode($client_id));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($patch));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: '               . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    'Content-Type: application/json',
    'Prefer: return=minimal',
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo json_encode(['ok' => $code === 204]);
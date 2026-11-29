<?php
/**
 * delete_client.php – Kunden löschen
 * JETZT Performance CRM
 */

require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$input     = json_decode(file_get_contents('php://input'), true);
$client_id = $input['client_id'] ?? '';

if (!$client_id) {
    echo json_encode(['ok' => false, 'error' => 'Keine client_id']);
    exit;
}

function sbDelete(string $path): bool {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: '               . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code >= 200 && $code < 300;
}

$id = urlencode($client_id);

// Reihenfolge wichtig – erst abhängige Tabellen, dann clients
sbDelete('client_report_massnahmen?report_id=in.(select id from client_reports where client_id=eq.' . $id . ')');
sbDelete('client_report_items?report_id=in.(select id from client_reports where client_id=eq.' . $id . ')');
sbDelete('client_reports?client_id=eq.'        . $id);
sbDelete('blood_values?client_id=eq.'          . $id);
sbDelete('client_massnahmen?client_id=eq.'     . $id);
sbDelete('client_documents?client_id=eq.'      . $id);
sbDelete('client_integrations?client_id=eq.'   . $id);
sbDelete('client_wearable_data?client_id=eq.'  . $id);

// Zuletzt den Kunden selbst
$ok = sbDelete('clients?id=eq.' . $id);

echo json_encode(['ok' => $ok]);
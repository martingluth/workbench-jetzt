<?php
header('Content-Type: application/json');
date_default_timezone_set('Europe/Berlin');
require_once __DIR__ . '/config.php';

function sbUpsert(string $path, array $body): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
        'Prefer: resolution=merge-duplicates,return=minimal',
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code];
}

$input = json_decode(file_get_contents('php://input'), true);
$client_id    = $input['client_id']    ?? '';
$question_key = $input['question_key'] ?? '';
$wert         = $input['wert']         ?? '';
$edited_by    = $input['edited_by']    ?? '';

if (!$client_id || !$question_key) {
    echo json_encode(['ok' => false, 'error' => 'missing_params']);
    exit;
}

// Zeitstempel (Server-Uhr geht 2h nach -> korrigieren, wie im Rest des Projekts)
$nowDt = new DateTime('now', new DateTimeZone('UTC'));
$nowDt->modify('+2 hours');
$nowDt->setTimezone(new DateTimeZone('Europe/Berlin'));
$now = $nowDt->format('c');

$body = [
    'client_id'       => $client_id,
    'question_key'    => $question_key,
    'manual_value'    => $wert,
    'manual_edited_at'=> $now,
    'manual_edited_by'=> $edited_by,
];

$res  = sbUpsert('client_onboarding_answers?on_conflict=client_id,question_key', $body);
$ok   = in_array($res['code'], [200, 201, 204], true);

echo json_encode(['ok' => $ok, 'updated_at' => $now, 'http' => $res['code']]);
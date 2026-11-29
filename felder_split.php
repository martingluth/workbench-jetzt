<?php
header('Content-Type: application/json');
date_default_timezone_set('Europe/Berlin');
require_once __DIR__ . '/config.php';

$client_id = $_GET['client'] ?? '';
if (!$client_id) {
    echo json_encode(['ok' => false, 'error' => 'no client']);
    exit;
}

// aktuellen Stand aus Supabase holen
$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . urlencode($client_id)
    . '&select=hubspot_notes,felder_split_at&limit=1');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: ' . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
]);
$row = json_decode(curl_exec($ch), true);
curl_close($ch);

$row       = $row[0] ?? [];
$notes     = $row['hubspot_notes'] ?? '';
$split_at  = $row['felder_split_at'] ?? null;

// Schon gesplittet? Dann nichts tun.
if ($split_at !== null) {
    echo json_encode(['ok' => true, 'skipped' => 'already_split']);
    exit;
}

// Kein Text da? Nichts zu splitten.
if (trim(strip_tags($notes)) === '') {
    echo json_encode(['ok' => true, 'skipped' => 'no_notes']);
    exit;
}

// ── Claude-API: Text auf 4 Kategorien aufteilen ──
$prompt = "Du bekommst eine unstrukturierte Notiz über einen Coaching-Kunden.\n"
    . "Teile den Inhalt auf genau vier Kategorien auf:\n\n"
    . "1. allgemein: Alles Organisatorische, Motivation, Termine, Rahmen – und alles, was in keine andere Kategorie sicher passt.\n"
    . "2. unvertraeglichkeiten: Unverträglichkeiten, Allergien, Lebensmittel die gemieden werden, Ernährungseinschränkungen.\n"
    . "3. gesundheit: Beschwerden, Diagnosen, Krankheiten, Symptome, Operationen, gesundheitliche Auffälligkeiten.\n"
    . "4. medikamente: Medikamente, Supplemente, NEM, Dosierungen.\n\n"
    . "Regeln:\n"
    . "- Ordne jeden inhaltlichen Punkt genau EINER Kategorie zu.\n"
    . "- Bei Unsicherheit kommt der Punkt nach \"allgemein\". Nichts weglassen, nichts erfinden.\n"
    . "- Behalte die ursprüngliche Formulierung bei (keine Umformulierung).\n"
    . "- Behalte die ursprüngliche Zeilenstruktur bei: Jeder Aufzählungspunkt bleibt eine eigene Zeile. Trenne Zeilen innerhalb einer Kategorie mit \\n. Fasse KEINE Punkte zu Fließtext zusammen.\n"
    . "- Antworte AUSSCHLIESSLICH mit JSON in diesem Format, ohne weiteren Text:\n"
    . "{\"allgemein\":\"...\",\"unvertraeglichkeiten\":\"...\",\"gesundheit\":\"...\",\"medikamente\":\"...\"}\n\n"
    . "Hier die Notiz:\n\n" . strip_tags($notes);

$payload = [
    'model'      => CLAUDE_MODEL,
    'max_tokens' => 2000,
    'messages'   => [
        ['role' => 'user', 'content' => $prompt],
    ],
];

$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'x-api-key: ' . CLAUDE_API_KEY,
    'anthropic-version: 2023-06-01',
    'Content-Type: application/json',
]);
$apiRaw = curl_exec($ch);
$apiCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$api = json_decode($apiRaw, true);
$text = $api['content'][0]['text'] ?? '';

// JSON aus der Antwort holen (falls Modell doch was drumrum schreibt)
$json = null;
if (preg_match('/\{.*\}/s', $text, $mm)) {
    $json = json_decode($mm[0], true);
}

if (!$json) {
    echo json_encode(['ok' => false, 'error' => 'parse_failed', 'http' => $apiCode, 'raw' => $text]);
    exit;
}

// Zeitstempel (Server-Uhr geht 2h nach → korrigieren)
$nowDt = new DateTime('now', new DateTimeZone('UTC'));
$nowDt->modify('+2 hours');
$nowDt->setTimezone(new DateTimeZone('Europe/Berlin'));
$now = $nowDt->format('c');

// Ergebnis in Supabase schreiben
$patch = [
    'feld1_allgemein'            => $json['allgemein']            ?? '',
    'feld2_unvertraeglichkeiten' => $json['unvertraeglichkeiten'] ?? '',
    'feld3_gesundheit'           => $json['gesundheit']           ?? '',
    'feld4_medikamente'          => $json['medikamente']          ?? '',
    'felder_split_at'            => $now,
];

$ch = curl_init(SUPABASE_URL . '/rest/v1/clients?id=eq.' . urlencode($client_id));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($patch));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'apikey: ' . SUPABASE_ANON_KEY,
    'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    'Content-Type: application/json',
    'Prefer: return=minimal',
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo json_encode(['ok' => $code === 204, 'result' => $json, 'saved' => $code === 204]);
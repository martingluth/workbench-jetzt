<?php
// Speichert das Startdatum eines Klienten und legt die Maßnahmenliste an.
// Ersetzt die frühere Speicherung im Browser, damit der Datenbankschlüssel
// nicht mehr im Quelltext der Seite steht. KADENZ, 24.09.2026 (A9).
declare(strict_types=1);
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

function sb_call(string $method, string $path, array $body = null, array $extraHeaders = []) {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    $headers = array_merge([
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ], $extraHeaders);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'data' => json_decode((string)$res, true)];
}

$input      = json_decode(file_get_contents('php://input'), true);
$client_id  = isset($input['client_id']) ? trim((string)$input['client_id']) : '';
$start_date = isset($input['start_date']) ? trim((string)$input['start_date']) : '';

if ($client_id === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
    echo json_encode(['ok' => false, 'error' => 'Ungueltige Eingabe']);
    exit;
}

$patch = sb_call('PATCH', 'clients?id=eq.' . urlencode($client_id), ['start_date' => $start_date]);
if ($patch['code'] >= 400) {
    echo json_encode(['ok' => false, 'error' => 'Startdatum nicht gespeichert']);
    exit;
}

$vorhanden = sb_call('GET', 'client_massnahmen?client_id=eq.' . urlencode($client_id) . '&limit=1&select=id');
if (!empty($vorhanden['data'])) {
    echo json_encode(['ok' => true, 'massnahmen' => 0]);
    exit;
}

$plan = [
    ['1. Blutentnahme', 2], ['NEM Allgemein', 4], ['NEM spezifisch', 6],
    ['Stabi-Trainingsplan', 10], ['Präventionsplan zuschicken', 12], ['Mobility-Trainingsplan', 14],
    ['Kraft-Trainingsplan', 16], ['Ausdauer-Trainingsplan', 18], ['HIIT-Trainingsplan', 22],
    ['2. Blutentnahme', 24], ['NEM verfeinern', 26], ['Stufe 3 Präventionsplan', 28],
    ['Mobility 2', 30], ['Kraft 2', 34], ['Ausdauer 2', 36],
    ['Stufe 4 Präventionsplan', 42], ['3. Blutentnahme', 46], ['NEM Spezifisch 3', 48],
];

$rows = [];
foreach ($plan as $m) {
    $due = new DateTime($start_date);
    $due->modify('+' . ($m[1] * 7) . ' days');
    $rows[] = [
        'client_id' => $client_id,
        'massnahme' => $m[0],
        'woche'     => $m[1],
        'stufe'     => 1,
        'status'    => 'zu_besprechen',
        'due_date'  => $due->format('Y-m-d'),
    ];
}

$insert = sb_call('POST', 'client_massnahmen', $rows, ['Prefer: return=minimal']);
if ($insert['code'] >= 400) {
    echo json_encode(['ok' => false, 'error' => 'Massnahmen nicht angelegt']);
    exit;
}

echo json_encode(['ok' => true, 'massnahmen' => count($rows)]);
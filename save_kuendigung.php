<?php
/**
 * save_kuendigung.php - Speichert "gekuendigt zum" eines Klienten.
 * Ist das Datum heute oder frueher, wechselt das Programm sofort auf "ehemals ... Kunde"
 * (Datenbankfunktion kadenz_kuendigungen_anwenden). Wird das Datum geloescht und war das
 * Programm schon umgestellt, kommt das alte Programm zurueck (Ruecknahme der Kuendigung).
 * KADENZ, 29.11.2026 (Trello #37)
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/programme_jp.php';
header('Content-Type: application/json; charset=utf-8');

function sbk(string $method, string $path, $body = null, array $extra = []): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge([
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ], $extra));
    if ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'data' => json_decode((string)$res, true)];
}

$in    = json_decode((string)file_get_contents('php://input'), true);
$id    = isset($in['client_id']) ? trim((string)$in['client_id']) : '';
$datum = isset($in['gekuendigt_zum']) ? trim((string)$in['gekuendigt_zum']) : '';

if (!preg_match('/^[0-9a-f-]{36}$/i', $id) || ($datum !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum))) {
    echo json_encode(['ok' => false, 'fehler' => 'Ungueltige Eingabe']);
    exit;
}

$alt = sbk('GET', 'clients?id=eq.' . urlencode($id) . '&select=program,program_vor_kuendigung&limit=1');
if ($alt['code'] >= 400 || empty($alt['data'][0])) {
    echo json_encode(['ok' => false, 'fehler' => 'Klient nicht gefunden']);
    exit;
}
$k = $alt['data'][0];

$patch = ['gekuendigt_zum' => ($datum === '' ? null : $datum)];
if ($datum === '' && programIstEhemals($k['program'] ?? null) && !empty($k['program_vor_kuendigung'])) {
    $patch['program'] = $k['program_vor_kuendigung'];
    $patch['program_vor_kuendigung'] = null;
}

$r = sbk('PATCH', 'clients?id=eq.' . urlencode($id), $patch, ['Prefer: return=minimal']);
if ($r['code'] >= 400) {
    echo json_encode(['ok' => false, 'fehler' => 'Nicht gespeichert']);
    exit;
}

// Faellige Kuendigungen sofort anwenden (gilt fuer alle Klienten, aendert nur faellige)
sbk('POST', 'rpc/kadenz_kuendigungen_anwenden', new stdClass());

$neu = sbk('GET', 'clients?id=eq.' . urlencode($id) . '&select=program,gekuendigt_zum&limit=1');
echo json_encode([
    'ok'             => true,
    'program'        => $neu['data'][0]['program'] ?? null,
    'gekuendigt_zum' => $neu['data'][0]['gekuendigt_zum'] ?? null,
]);

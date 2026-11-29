<?php
/**
 * feedback_api.php - Datenbankzugriff fuer feedback_speichern.php ueber den Server.
 * Vorher stand ein Datenbankschluessel im Quelltext der Seite und der Browser sprach
 * direkt mit Supabase. Jetzt nur noch feste, benannte Aktionen.
 * KADENZ, 29.11.2026 (Trello #34)
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';
date_default_timezone_set('Europe/Berlin');
header('Content-Type: application/json; charset=utf-8');

function fbsb(string $method, string $path, $body = null): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $h = [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ];
    if ($method === 'POST') $h[] = 'Prefer: return=representation';
    curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
    if ($method !== 'GET') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'data' => json_decode((string)$res, true)];
}
function antwort($daten, int $code = 200): void { http_response_code($code); echo json_encode($daten); exit; }
function istId($v): bool { return is_string($v) && preg_match('/^[0-9a-f-]{36}$/i', $v) === 1; }
function txt($v, int $max = 20000): ?string { if ($v === null) return null; $s = trim((string)$v); return $s === '' ? null : mb_substr($s, 0, $max); }

$in     = json_decode((string)file_get_contents('php://input'), true) ?: [];
$aktion = $in['aktion'] ?? '';

switch ($aktion) {

    case 'kunden':
        $r = fbsb('GET', 'clients?select=id,full_name&active=eq.true&order=full_name');
        antwort($r['code'] < 400 ? ($r['data'] ?: []) : ['fehler' => 'Kunden nicht geladen'], $r['code'] < 400 ? 200 : 502);

    case 'massnahmen':
        if (!istId($in['client_id'] ?? null)) antwort(['fehler' => 'Kunde fehlt'], 400);
        $r = fbsb('GET', 'client_massnahmen?client_id=eq.' . $in['client_id'] . '&select=id,massnahme,stufe,status,due_date');
        antwort($r['code'] < 400 ? ($r['data'] ?: []) : ['fehler' => 'Massnahmen nicht geladen'], $r['code'] < 400 ? 200 : 502);

    case 'massnahme_status':
        $erlaubt = ['zu_besprechen', 'besprochen', 'geplant', 'erinnert_1', 'erinnert_2', 'erledigt'];
        if (!istId($in['id'] ?? null) || !in_array($in['status'] ?? '', $erlaubt, true)) antwort(['fehler' => 'Ungueltig'], 400);
        $r = fbsb('PATCH', 'client_massnahmen?id=eq.' . $in['id'], ['status' => $in['status']]);
        antwort(['ok' => $r['code'] < 400]);

    case 'report_speichern':
        if (!istId($in['client_id'] ?? null)) antwort(['fehler' => 'Kunde fehlt'], 400);
        $rep = fbsb('POST', 'client_reports', [
            'client_id'   => $in['client_id'],
            'report_date' => date('Y-m-d'),
            'report_text' => txt($in['report_text'] ?? '', 50000),
        ]);
        $reportId = $rep['data'][0]['id'] ?? null;
        if ($rep['code'] >= 400 || !$reportId) antwort(['ok' => false, 'fehler' => 'Bericht nicht gespeichert'], 502);

        $items = [];
        foreach ((array)($in['items'] ?? []) as $it) {
            $items[] = [
                'report_id'    => $reportId,
                'category'     => txt($it['category'] ?? null, 200),
                'topic'        => txt($it['topic'] ?? null, 200),
                'option_value' => txt($it['option_value'] ?? null, 200),
                'feedback'     => txt($it['feedback'] ?? null, 2000),
                'video_link'   => txt($it['video_link'] ?? null, 1000),
                'kommentar'    => txt($it['kommentar'] ?? null, 4000),
            ];
        }
        $mass = [];
        foreach ((array)($in['massnahmen'] ?? []) as $m) {
            $mass[] = [
                'report_id' => $reportId,
                'massnahme' => txt($m['massnahme'] ?? null, 200),
                'stufe'     => isset($m['stufe']) ? (int)$m['stufe'] : null,
                'text'      => txt($m['text'] ?? null, 4000),
            ];
        }
        $okItems = !$items || fbsb('POST', 'client_report_items', $items)['code'] < 400;
        $okMass  = !$mass  || fbsb('POST', 'client_report_massnahmen', $mass)['code'] < 400;
        antwort(['ok' => $okItems && $okMass, 'report_id' => $reportId, 'items' => $okItems, 'massnahmen' => $okMass]);

    default:
        antwort(['fehler' => 'Unbekannte Aktion'], 400);
}

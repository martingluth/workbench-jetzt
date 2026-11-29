<?php
// hubspot_notes.php – holt die "Besonderheiten"-Notiz eines Deals aus HubSpot
require_once __DIR__ . '/config.php';

function getHubspotBesonderheiten(string $deal_id): ?string {
    if (!$deal_id) return null;

    $hs = function(string $url) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . HUBSPOT_TOKEN,
            'Content-Type: application/json',
        ]);
        $r = curl_exec($ch);
        curl_close($ch);
        return json_decode($r, true);
    };

    // 1. Verknüpfte Notizen zum Deal holen
    $assoc = $hs("https://api.hubapi.com/crm/v4/objects/deals/{$deal_id}/associations/notes?limit=100");
    if (empty($assoc['results'])) return null;

    // 2. Jede Notiz prüfen, ob "Besonderheiten" drin steht (neueste zuerst behalten)
    $found = null;
    $found_date = '';
    foreach ($assoc['results'] as $note) {
        $note_id = $note['toObjectId'];
        $detail = $hs("https://api.hubapi.com/crm/v3/objects/notes/{$note_id}?properties=hs_note_body,hs_createdate");
        $body = $detail['properties']['hs_note_body'] ?? '';
        $date = $detail['properties']['hs_createdate'] ?? '';

        if (stripos($body, 'Besonderheiten') !== false) {
            if ($date > $found_date) {
                $found = $body;
                $found_date = $date;
            }
        }
    }
    return $found;
}
function getHubspotZiele(string $deal_id): ?string {
    if (!$deal_id) return null;

    $ch = curl_init("https://api.hubapi.com/crm/v3/objects/deals/{$deal_id}?properties=ziele");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . HUBSPOT_TOKEN,
        'Content-Type: application/json',
    ]);
    $r = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($r, true);
    $ziele = $data['properties']['ziele'] ?? null;

    return ($ziele !== null && trim($ziele) !== '') ? $ziele : null;
}
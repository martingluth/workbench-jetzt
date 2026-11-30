<?php
// Blutwerte_Pruefung_JP.php (KADENZ, 07.11.2026, Karte A1)
// v2: Pruefen (Einzelprüfung und Sammellauf) liest nur. NEU: Einzelprüfung hat 'Korrigieren' fuer eindeutige Faelle
// (Ursache 'nicht umgerechnet' / 'Vit D wie nmol/l behandelt'). Schreibt nur value (+unit_original).
error_reporting(E_ALL);
ini_set('display_errors', '0');   // nur waehrend der Pruefung, danach auf 0
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/marker_layout_jp.php';
set_time_limit(180);
ini_set('max_execution_time', 180);

function supabase(string $method, string $path, array $body = null): array {
    $url = SUPABASE_URL . '/rest/v1/' . $path;
    $headers = [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
        'Prefer: return=representation',
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    } elseif ($method === 'PATCH') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    } elseif ($method === 'DELETE') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    }
    $result = curl_exec($ch);
    curl_close($ch);
    return json_decode($result, true) ?? [];
}


function getSignedUrl(string $storagePath): ?string {
    $url     = SUPABASE_URL . '/storage/v1/object/sign/labor-befunde/' . $storagePath;
    $headers = [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['expiresIn' => 3600]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $result = json_decode(curl_exec($ch), true);
    curl_close($ch);
    error_log("Signed URL response: " . json_encode($result));
    return isset($result['signedURL'])
        ? SUPABASE_URL . '/storage/v1' . $result['signedURL']
        : null;
}


// ── Einheiten-Prüfung beim Import (A14, KADENZ 09/2026) ─────────
// Je Marker: Einheit => Faktor auf eine gemeinsame Basis.
// Umrechnung: Wert_Ziel = Wert * Faktor[Quelle] / Faktor[Ziel].
// Ziel ist immer die Einheit aus blood_marker_definitions.
function unitScales(): array {
    return [
        'ldl'                => ['mg/dl' => 1, 'mmol/l' => 38.67],
        'hdl'                => ['mg/dl' => 1, 'mmol/l' => 38.67],
        'non_hdl'            => ['mg/dl' => 1, 'mmol/l' => 38.67],
        'triglyceride'       => ['mg/dl' => 1, 'mmol/l' => 88.57],
        'glucose_fasting'    => ['mg/dl' => 1, 'mmol/l' => 18.016],
        'creatinine'         => ['mg/dl' => 1, 'umol/l' => 0.01131],
        'hemoglobin'         => ['g/dl' => 1, 'g/l' => 0.1, 'mmol/l' => 1.611],
        'hematocrit'         => ['%' => 1, 'l/l' => 100],
        'iron'               => ['ug/dl' => 1, 'umol/l' => 5.585],
        'ferritin'           => ['ng/ml' => 1, 'ug/l' => 1],
        'apolipoprotein_b'   => ['mg/dl' => 1, 'g/l' => 100],
        'vitamin_d'          => ['nmol/l' => 1, 'ng/ml' => 2.496, 'ug/l' => 2.496],
        'testosteron_m'      => ['nmol/l' => 1, 'ng/ml' => 3.467, 'ug/l' => 3.467, 'ng/dl' => 0.03467],
        'free_testosterone'  => ['pg/ml' => 1, 'ng/l' => 1, 'pmol/l' => 0.2884, 'ng/dl' => 10],
        'zinc'               => ['umol/l' => 1, 'ug/dl' => 0.153, 'mg/l' => 15.3, 'ug/l' => 0.0153],
        'selenium'           => ['ug/l' => 1, 'umol/l' => 78.96],
        'magnesium'          => ['mmol/l' => 1, 'mg/dl' => 0.4114, 'meq/l' => 0.5],
        'calcium'            => ['mmol/l' => 1, 'mg/dl' => 0.2495, 'meq/l' => 0.5],
        'potassium'          => ['mmol/l' => 1, 'meq/l' => 1],
        'dhea_sulfat_m'      => ['ug/dl' => 1, 'umol/l' => 36.85, 'ng/ml' => 0.1, 'ug/ml' => 100],
        'dhea_sulfat_w'      => ['ug/dl' => 1, 'umol/l' => 36.85, 'ng/ml' => 0.1, 'ug/ml' => 100],
        'rt3'                => ['ng/dl' => 1, 'pg/ml' => 0.1, 'ng/ml' => 100, 'pmol/l' => 0.0651],
        'ft4'                => ['ng/l' => 1, 'pg/ml' => 1, 'ng/dl' => 10, 'pmol/l' => 0.777],
        'tsh'                => ['miu/l' => 1, 'uiu/ml' => 1],
        'cortisol'           => ['nmol/l' => 1, 'ug/dl' => 27.59],
        'prolaktin_m'        => ['ng/ml' => 1, 'ug/l' => 1, 'miu/l' => 0.0472, 'uiu/ml' => 0.0472],
        'prolaktin_w'        => ['ng/ml' => 1, 'ug/l' => 1, 'miu/l' => 0.0472, 'uiu/ml' => 0.0472],
        'oestradiol_m'       => ['pg/ml' => 1, 'ng/l' => 1, 'pmol/l' => 0.2724],
        'oestradiol_w'       => ['pg/ml' => 1, 'ng/l' => 1, 'pmol/l' => 0.2724],
        'progesteron_m'      => ['ng/ml' => 1, 'ug/l' => 1, 'nmol/l' => 0.3145],
        'progesteron_w'      => ['ng/ml' => 1, 'ug/l' => 1, 'nmol/l' => 0.3145],
        'folate'             => ['ng/ml' => 1, 'ug/l' => 1, 'nmol/l' => 0.4413],
        'alpha1_antitrypsin' => ['g/l' => 1, 'mg/dl' => 0.01],
        'reticulocytes'      => ['%' => 1, '‰' => 0.1, 'promille' => 0.1],
        'crp'                => ['mg/l' => 1, 'mg/dl' => 10],
        'insulin_fasting'    => ['uu/ml' => 1, 'miu/l' => 1, 'uiu/ml' => 1, 'pmol/l' => 0.144],
        'holo_tc'            => ['pmol/l' => 1],
        'thrombocytes'       => ['g/l' => 1, '/nl' => 1, 'tsd/ul' => 1, '10^3/ul' => 1, '10^9/l' => 1],
        'shbg_m'             => ['nmol/l' => 1],
        'shbg_w'             => ['nmol/l' => 1],
        'urea'               => ['mg/dl' => 1, 'mmol/l' => 6.006, 'g/l' => 100, 'mg/l' => 0.1],
        'albumin'            => ['g/l' => 1, 'g/dl' => 10, 'mg/dl' => 0.01, 'umol/l' => 0.0665],
        'total_protein'      => ['g/dl' => 1, 'g/l' => 0.1, 'mg/dl' => 0.001],
        'bilirubin'          => ['mg/dl' => 1, 'umol/l' => 0.0585, 'mg/l' => 0.1],
        'vitamin_b6'         => ['ug/l' => 1, 'ng/ml' => 1, 'nmol/l' => 0.247, 'ug/dl' => 10, 'ng/l' => 0.001, 'pg/ml' => 0.001],
        'biotin'             => ['ng/l' => 1, 'pg/ml' => 1, 'ng/ml' => 1000, 'ug/l' => 1000, 'pmol/l' => 0.244, 'nmol/l' => 244.3, 'ng/dl' => 10],
    ];
}

function normalizeUnit($u): string {
    $u = strtolower(trim((string)$u));
    $u = str_replace(array('µ', 'μ', 'mc', ' '), array('u', 'u', 'u', ''), $u);
    $u = str_replace('/liter', '/l', $u);
    return $u;
}

// Rechnet einen Wert von $fromUnit in $toUnit um. Gibt null zurück, wenn unbekannt.
function convertUnit(string $key, $value, $fromUnit, $toUnit) {
    $from = normalizeUnit($fromUnit);
    $to   = normalizeUnit($toUnit);
    if ($from === '' ) return null;
    if ($from === $to) return (float)$value;
    $scales = unitScales();
    // Geschlechts-Varianten (z. B. erythrocytes_w) nutzen die Faktoren des Grundmarkers (KADENZ 30.11.2026)
    if (!isset($scales[$key])) $key = preg_replace('/_(m|w)$/', '', $key);
    if (!isset($scales[$key][$from]) || !isset($scales[$key][$to])) return null;
    $r = (float)$value * $scales[$key][$from] / $scales[$key][$to];
    // Rundung: ab 1 zwei Nachkommastellen, darunter drei (Laborwerte sind nicht genauer)
    return round($r, abs($r) >= 1 ? 2 : 3);
}

// Ergänzt jede erkannte Zeile um Prüfstatus und umgerechneten Wert.
// status: ok | umgerechnet | einheit_unklar | vollblut | unplausibel | unbekannt
function annotateExtracted(array $items, array $markerMap): array {
    $out = [];
    foreach ($items as $item) {
        $key  = $item['key'] ?? '';
        $raw  = $item['value'] ?? null;
        $unit = $item['unit'] ?? '';
        $spec = strtolower((string)($item['specimen'] ?? 'serum'));
        $item['unit_original']  = $unit;
        $item['value_original'] = $raw;
        $item['status']         = 'ok';

        if (!isset($markerMap[$key]) || !is_numeric($raw)) {
            $item['status'] = 'unbekannt';
            $out[] = $item;
            continue;
        }
        $m = $markerMap[$key];
        if (strpos($spec, 'voll') !== false && substr($key, -3) !== '_vb') {
            $item['status'] = 'vollblut';
            $out[] = $item;
            continue;
        }
        $conv = convertUnit($key, $raw, $unit, $m['unit']);
        if ($conv === null) {
            $item['status'] = 'einheit_unklar';
            $out[] = $item;
            continue;
        }
        if (abs($conv - (float)$raw) > 0.0001) $item['status'] = 'umgerechnet';
        $item['value'] = $conv;

        // Plausibilität: mehr als Faktor 5 außerhalb des hinterlegten Bereichs
        $min = isset($m['range_min']) && $m['range_min'] !== null ? (float)$m['range_min'] : null;
        $max = isset($m['range_max']) && $m['range_max'] !== null ? (float)$m['range_max'] : null;
        if (($min !== null && $min > 0 && $conv < $min / 5) || ($max !== null && $max > 0 && $conv > $max * 5)) {
            $item['status'] = 'unplausibel';
        }
        $out[] = $item;
    }
    return $out;
}


function extractBloodValues(string $pdfBase64, array $markers, string $mediaType = 'application/pdf', &$apiFehler = null): array {
    $markerList = '';
    foreach ($markers as $m) {
        $markerList .= "- key: \"{$m['key']}\", label: \"{$m['label']}\", unit: \"{$m['unit']}\"\n";
    }
    $prompt = "Du bist ein medizinischer Laborwert-Assistent. Analysiere diesen Laborbefund und extrahiere alle Messwerte.\n\nVerfügbare Marker (Zieleinheit in Klammern):\n$markerList\nAntworte NUR mit einem JSON-Array, kein anderer Text, keine Backticks:\n[{\"key\":\"ferritin\",\"value\":87.5,\"unit\":\"ng/mL\",\"specimen\":\"serum\",\"measured_at\":\"2025-03-15\",\"lab_name\":\"Synlab\"}]\n\nRegeln:\n- value und unit genau so, wie sie im Befund stehen. Nicht selbst umrechnen.\n- specimen: \"vollblut\", wenn der Befund Vollblut nennt (z. B. \\\"im Vollblut\\\", \\\"i. VB\\\"), sonst \"serum\".\n- Nur den gemessenen Wert übernehmen, nie den Referenzbereich.\n- Nur keys aus obiger Liste verwenden. Passt kein key eindeutig, den Wert weglassen.\n- Datum: YYYY-MM-DD, heute falls unbekannt: " . date('Y-m-d') . "\n- lab_name: null falls unbekannt\n- Nur numerische Werte";

    $payload = [
        'model'      => CLAUDE_MODEL,
        'max_tokens' => 8191,
        'messages'   => [[
            'role'    => 'user',
            'content' => (strpos($mediaType, 'image/') === 0) ? [
                ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mediaType, 'data' => $pdfBase64]],
                ['type' => 'text', 'text' => $prompt]
            ] : [
                ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $pdfBase64]],
                ['type' => 'text', 'text' => $prompt]
            ]
        ]]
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
    $result   = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr     = curl_error($ch);
    curl_close($ch);
    $code     = $httpCode;
    $data   = json_decode((string)$result, true);
    if ($cerr !== '') {
        $apiFehler = 'Die KI war nicht erreichbar (' . $cerr . ').';
        return [];
    }
    if (isset($data['error'])) {
        $meldung = (string)($data['error']['message'] ?? '');
        if (stripos($meldung, 'credit balance') !== false) {
            $apiFehler = 'Das Guthaben des KI-Zugangs ist aufgebraucht. Bitte in den Plans & Billing des Anthropic-Kontos aufladen.';
            // A19: Der Hinweis bleibt auf der Kundenuebersicht stehen, bis er quittiert wird.
            if (function_exists('hinweisMelden')) hinweisMelden('ki_guthaben', $apiFehler);
        } else {
            $apiFehler = 'Die KI hat den Befund abgelehnt (HTTP ' . $code . '): ' . $meldung;
        }
        return [];
    }
    $text   = $data['content'][0]['text'] ?? '';
    $parsed = json_decode(trim($text), true);
    if (!is_array($parsed)) {
        $apiFehler = 'Die Antwort der KI war nicht lesbar. Bitte erneut versuchen.';
    }
    if ($parsed === null) error_log("Blutwerte-Import: Antwort nicht lesbar, Laenge " . strlen((string)$result));
   
    return is_array($parsed) ? $parsed : [];
}




function storageListe(string $clientId): array {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/list/labor-befunde');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(array('prefix' => $clientId . '/', 'limit' => 200)));
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ));
    $res = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    $out = array();
    if (is_array($res)) {
        foreach ($res as $f) {
            if (!empty($f['name']) && $f['name'] !== '.emptyFolderPlaceholder') $out[] = $f['name'];
        }
    }
    return $out;
}

function ladeBefund(string $path): ?string {
    $url = getSignedUrl($path);
    if (!$url) return null;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $data = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code === 200 && $data !== false) ? $data : null;
}

function h($s): string { return htmlspecialchars((string)$s); }

// Prueft EINEN Befund gegen die gespeicherten Altwerte. Schreibt nichts.
function pruefeDatei(array $client, string $datei, array $all_markers, array $stored): array {
    $gk = '';
    if (($client['gender'] ?? '') === 'männlich') $gk = 'm';
    if (($client['gender'] ?? '') === 'weiblich')  $gk = 'w';
    $markers = array_values(array_filter($all_markers, function($m) use ($gk) {
        return markerPasstZuGeschlecht($m, $gk);
    }));
    $marker_map = array_column($markers, null, 'key');
    $inhalt = ladeBefund($client['id'] . '/' . $datei);
    if ($inhalt === null) return array('fehler' => 'Befund konnte nicht geladen werden.', 'zeilen' => array(), 'ohne_pdf' => 0);
    $ext  = strtolower(pathinfo($datei, PATHINFO_EXTENSION));
    $mime = ($ext === 'jpg' || $ext === 'jpeg') ? 'image/jpeg' : (($ext === 'png') ? 'image/png' : 'application/pdf');
    $apiFehler = null;
    $ex = extractBloodValues(base64_encode($inhalt), $markers, $mime, $apiFehler);
    if ($apiFehler) return array('fehler' => $apiFehler, 'zeilen' => array(), 'ohne_pdf' => 0);
    $ex = annotateExtracted($ex, $marker_map);
    $zeilen = array(); $gefunden = array(); $daten = array();
    foreach ($ex as $it) {
        $key = $it['key'] ?? '';
        $st  = $it['status'] ?? 'unbekannt';
        $dat = $it['measured_at'] ?? '';
        if ($dat !== '') $daten[$dat] = true;
        if (!isset($marker_map[$key])) continue;
        $mid = $marker_map[$key]['id'];
        $alt = null;
        foreach ($stored as $s) {
            if ($s['marker_id'] == $mid && $s['measured_at'] === $dat) { $alt = $s; break; }
        }
        $raw = $it['value_original'] ?? null;
        $z = array('key' => $key, 'befund' => trim(($raw ?? '') . ' ' . ($it['unit_original'] ?? '')),
                   'erwartet' => $it['value'] ?? null, 'ziel' => $marker_map[$key]['unit'] ?? '',
                   'alt' => $alt ? $alt['value'] : null, 'id' => $alt ? $alt['id'] : null,
                   'datum' => $dat, 'status' => '', 'quote' => '', 'ursache' => '', 'lab_einheit' => (string)($it['unit_original'] ?? ''));
        if ($alt) $gefunden[$alt['id']] = true;
        if (!$alt) {
            $z['status'] = 'kein Altwert';
        } elseif ($st !== 'ok' && $st !== 'umgerechnet') {
            $z['status'] = 'manuell prüfen (' . $st . ')';
        } else {
            $exp = (float)$it['value']; $is = (float)$alt['value'];
            $tol = max(0.015 * abs($exp), 0.011);
            if (abs($exp - $is) <= $tol) {
                $z['status'] = 'gleich';
            } else {
                $z['status'] = 'abweichend';
                $z['quote']  = ($exp != 0) ? round($is / $exp, 3) : '';
                $z['ursache'] = 'anders';
                if (is_numeric($raw)) {
                    $r = (float)$raw;
                    if (abs($is - $r) <= max(0.015 * abs($r), 0.011)) {
                        $z['ursache'] = 'nicht umgerechnet';
                    } elseif ($key === 'vitamin_d' && abs($is - $r / 2.496) <= max(0.015 * abs($r / 2.496), 0.011)) {
                        $z['ursache'] = 'Vit D wie nmol/l behandelt';
                    }
                }
            }
        }
        $zeilen[] = $z;
    }
    $ohne = 0;
    foreach ($stored as $s) {
        if (isset($daten[$s['measured_at']]) && !isset($gefunden[$s['id']])) $ohne++;
    }
    return array('fehler' => '', 'zeilen' => $zeilen, 'ohne_pdf' => $ohne);
}

function korrigierbar(array $z): bool {
    return $z['status'] === 'abweichend'
        && in_array($z['ursache'], array('nicht umgerechnet', 'Vit D wie nmol/l behandelt'), true)
        && !empty($z['id']) && is_numeric($z['erwartet']) && is_numeric($z['alt']);
}

function backupZeilen(): int {
    $n = 0;
    for ($off = 0; $off < 10000; $off += 1000) {
        $r = supabase('GET', 'blood_values_backup_261107?select=id&order=id&limit=1000&offset=' . $off);
        if (!is_array($r) || !$r) break;
        $n += count($r);
        if (count($r) < 1000) break;
    }
    return $n;
}

function altwerteJeKunde(): array {
    $cnt = array();
    for ($off = 0; $off < 8000; $off += 1000) {
        $r = supabase('GET', 'blood_values?source=eq.pdf&unit_original=is.null&select=client_id&order=id&limit=1000&offset=' . $off);
        if (!$r) break;
        foreach ($r as $x) { if (isset($x['client_id'])) $cnt[$x['client_id']] = ($cnt[$x['client_id']] ?? 0) + 1; }
        if (count($r) < 1000) break;
    }
    return $cnt;
}

function holeAlt(string $clientId): array {
    return supabase('GET', 'blood_values?client_id=eq.' . urlencode($clientId)
        . '&source=eq.pdf&unit_original=is.null&select=id,marker_id,value,measured_at');
}

$clients     = supabase('GET', 'clients?select=id,full_name,gender&order=full_name&active=eq.true');
$all_markers = supabase('GET', 'blood_marker_definitions?select=*&order=sort_order');
$api         = $_GET['api'] ?? '';

// ── API fuer den Sammellauf (JSON) ───────────────────────────
if ($api !== '') {
    ini_set('display_errors', 0);
    header('Content-Type: application/json; charset=utf-8');
    if ($api === 'liste') {
        $cnt = altwerteJeKunde(); $liste = array();
        foreach ($clients as $c) {
            if (empty($cnt[$c['id']])) continue;
            $liste[] = array('id' => $c['id'], 'name' => $c['full_name'], 'altwerte' => $cnt[$c['id']], 'dateien' => storageListe($c['id']));
        }
        echo json_encode($liste); exit;
    }
    if ($api === 'pruef' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $cid = (string)($_POST['client'] ?? ''); $datei = basename((string)($_POST['datei'] ?? ''));
        $client = null;
        foreach ($clients as $c) { if ($c['id'] === $cid) { $client = $c; break; } }
        if (!$client || $datei === '') { echo json_encode(array('fehler' => 'Kunde oder Datei fehlt.')); exit; }
        echo json_encode(pruefeDatei($client, $datei, $all_markers, holeAlt($cid))); exit;
    }
    echo json_encode(array('fehler' => 'unbekannt')); exit;
}

$client_id = $_GET['client'] ?? '';
$client    = null;
foreach ($clients as $c) { if ($c['id'] === $client_id) { $client = $c; break; } }
$alle      = isset($_GET['alle']);
$cnt       = (!$client && !$alle) ? altwerteJeKunde() : array();
$ergebnis  = null; $fehler = ''; $stored = array(); $dateien = array(); $korr = null;

if ($client) {
    $stored  = holeAlt($client_id);
    $dateien = storageListe($client_id);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['datei'])) {
        $datei = basename((string)$_POST['datei']);
        if (!in_array($datei, $dateien, true)) {
            $fehler = 'Datei nicht im Archiv dieses Kunden.';
        } else {
            $res = pruefeDatei($client, $datei, $all_markers, $stored);
            if ($res['fehler']) $fehler = $res['fehler'];
            else {
                $ergebnis = array('datei' => $datei, 'zeilen' => $res['zeilen'], 'ohne_pdf' => $res['ohne_pdf']);
                if (!empty($_POST['korrigieren'])) {
                    $bk = backupZeilen();
                    if ($bk < 3096) {
                        $fehler = 'Nicht korrigiert: Sicherungstabelle hat nur ' . $bk . ' Zeilen (erwartet mindestens 3096).';
                    } else {
                        $korr = array('ok' => 0, 'fehl' => 0, 'backup' => $bk);
                        foreach ($res['zeilen'] as $z) {
                            if (!korrigierbar($z)) continue;
                            $payload = array('value' => (float)$z['erwartet']);
                            if ($z['lab_einheit'] !== '') $payload['unit_original'] = $z['lab_einheit'];
                            $r = supabase('PATCH', 'blood_values?id=eq.' . urlencode((string)$z['id']) . '&source=eq.pdf&unit_original=is.null', $payload);
                            if (is_array($r) && count($r) === 1 && isset($r[0]['id'])) $korr['ok']++; else $korr['fehl']++;
                        }
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><title>Blutwerte prüfen (A1, nur lesend)</title>
<style>
body{font-family:system-ui,sans-serif;margin:24px;max-width:1100px;color:#222}
table{border-collapse:collapse;width:100%;margin:12px 0}th,td{border-bottom:1px solid #ddd;padding:6px 8px;text-align:left;font-size:14px}
.ab{color:#A32D2D;font-weight:600}.ok{color:#0F6E56}.hint{background:#fff7e0;padding:10px;border-radius:6px;font-size:14px}
button{padding:6px 12px;cursor:pointer}
</style></head><body>
<h1>Blutwerte prüfen (A1)</h1>
<p class="hint">Prüfen liest nur (jeder Befund geht über die KI und kostet Guthaben). Geschrieben wird nur über „Korrigieren" in der Einzelprüfung, nach Bestätigung.</p>
<?php if ($alle): ?>
  <p><a href="?">← Einzelprüfung</a></p>
  <h2>Sammellauf</h2>
  <p>Dieses Fenster offen lassen, bis der Lauf fertig ist. Pro Befund dauert es etwa eine halbe bis eine Minute.</p>
  <p><button id="go">Start / Weiter</button> <button id="stop">Stopp</button> <span id="stat"></span></p>
  <p id="sum"><strong></strong></p>
  <table id="tab"><thead><tr><th>Kunde</th><th>Marker</th><th>Datum</th><th>Befund</th><th>erwartet</th><th>gespeichert</th><th>Verhältnis</th><th>Ursache</th></tr></thead><tbody></tbody></table>
  <p id="fehl" class="ab"></p>
<script>
var jobs = [], pos = 0, laufend = false, z = {gleich:0, abw:0, man:0, kein:0, ohne:0, fehler:0};
function esc(s){ return String(s==null?'':s).replace(/[&<>"]/g, function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); }
function sum(){ document.querySelector('#sum strong').textContent = 'gleich '+z.gleich+' · abweichend '+z.abw+' · manuell prüfen '+z.man+' · kein Altwert '+z.kein+' · Altwert ohne PDF-Zeile '+z.ohne+' · Fehler '+z.fehler; document.getElementById('stat').textContent = pos+' von '+jobs.length+' Befunden'; }
async function laden(){
  if (jobs.length) return;
  document.getElementById('stat').textContent = 'Liste wird geladen ...';
  var L = await (await fetch('?api=liste')).json();
  L.forEach(function(k){ k.dateien.forEach(function(d){ jobs.push({id:k.id, name:k.name, datei:d}); }); });
}
async function lauf(){
  if (laufend) return; laufend = true;
  try { await laden(); } catch(e){ document.getElementById('fehl').textContent = 'Liste konnte nicht geladen werden.'; laufend = false; return; }
  while (laufend && pos < jobs.length) {
    var j = jobs[pos]; var fd = new FormData(); fd.append('client', j.id); fd.append('datei', j.datei);
    try {
      var r = await (await fetch('?api=pruef', {method:'POST', body:fd})).json();
      if (r.fehler) { z.fehler++; document.getElementById('fehl').textContent += ' ['+pos+'] '+j.name+' / '+j.datei+': '+r.fehler+' |'; }
      else {
        z.ohne += r.ohne_pdf||0;
        r.zeilen.forEach(function(x){
          if (x.status === 'gleich') z.gleich++;
          else if (x.status === 'abweichend') z.abw++;
          else if (x.status === 'kein Altwert') z.kein++;
          else z.man++;
          if (x.status === 'abweichend' || x.status.indexOf('manuell') === 0) {
            var tr = document.createElement('tr');
            tr.innerHTML = '<td>'+esc(j.name)+'</td><td>'+esc(x.key)+'</td><td>'+esc(x.datum)+'</td><td>'+esc(x.befund)+'</td><td>'+esc(x.erwartet)+' '+esc(x.ziel)+'</td><td>'+esc(x.alt)+'</td><td>'+esc(x.quote)+'</td><td class="'+(x.status==='abweichend'?'ab':'')+'">'+esc(x.status==='abweichend'?x.ursache:x.status)+'</td>';
            document.querySelector('#tab tbody').appendChild(tr);
          }
        });
      }
    } catch(e) { z.fehler++; document.getElementById('fehl').textContent += ' ['+pos+'] '+j.name+' / '+j.datei+': Abbruch/Zeitüberschreitung |'; }
    pos++; sum();
  }
  laufend = false; sum();
}
document.getElementById('go').onclick = lauf;
document.getElementById('stop').onclick = function(){ laufend = false; };
</script>
<?php elseif (!$client): ?>
  <p><a href="?alle=1">Sammellauf über alle Befunde →</a></p>
  <h2>Kunden</h2>
  <table><tr><th>Kunde</th><th>Altwerte ohne Einheit</th></tr>
  <?php foreach ($clients as $c):
      $n = $cnt[$c['id']] ?? 0;
      if ($n === 0) continue; ?>
    <tr><td><a href="?client=<?= h($c['id']) ?>"><?= h($c['full_name']) ?></a></td><td><?= $n ?></td></tr>
  <?php endforeach; ?>
  </table>
<?php else: ?>
  <p><a href="?">← alle Kunden</a></p>
  <h2><?= h($client['full_name']) ?></h2>
  <p>Altwerte ohne Einheit: <?= count($stored) ?>. Befunde im Archiv: <?= count($dateien) ?>.</p>
  <?php if ($fehler): ?><p class="ab"><?= h($fehler) ?></p><?php endif; ?>
  <table><tr><th>Datei</th><th></th></tr>
  <?php foreach ($dateien as $d): ?>
    <tr><td><?= h($d) ?></td><td>
      <form method="POST" action="?client=<?= h($client_id) ?>"><input type="hidden" name="datei" value="<?= h($d) ?>"><button>Prüfen</button></form>
    </td></tr>
  <?php endforeach; ?>
  </table>
  <?php if ($ergebnis):
      $n = array('gleich' => 0, 'abweichend' => 0, 'kein Altwert' => 0, 'manuell' => 0);
      foreach ($ergebnis['zeilen'] as $z) {
          if ($z['status'] === 'gleich') $n['gleich']++;
          elseif ($z['status'] === 'abweichend') $n['abweichend']++;
          elseif ($z['status'] === 'kein Altwert') $n['kein Altwert']++;
          else $n['manuell']++;
      } ?>
    <h3>Ergebnis: <?= h($ergebnis['datei']) ?></h3>
    <p><strong>gleich <?= $n['gleich'] ?> · abweichend <?= $n['abweichend'] ?> · kein Altwert <?= $n['kein Altwert'] ?> · manuell prüfen <?= $n['manuell'] ?> · Altwert ohne PDF-Zeile <?= (int)$ergebnis['ohne_pdf'] ?></strong></p>
    <table><tr><th>Marker</th><th>Datum</th><th>Befund</th><th>erwartet</th><th>gespeichert</th><th>Verhältnis</th><th>Status</th></tr>
    <?php foreach ($ergebnis['zeilen'] as $z): ?>
      <tr><td><?= h($z['key']) ?></td><td><?= h($z['datum']) ?></td><td><?= h($z['befund']) ?></td>
      <td><?= h($z['erwartet']) ?> <?= h($z['ziel']) ?></td><td><?= h($z['alt']) ?></td><td><?= h($z['quote']) ?></td>
      <td class="<?= $z['status'] === 'abweichend' ? 'ab' : ($z['status'] === 'gleich' ? 'ok' : '') ?>"><?= h($z['status']) ?><?= $z['ursache'] ? ' · ' . h($z['ursache']) : '' ?></td></tr>
    <?php endforeach; ?>
    </table>
    <?php $kz = array_values(array_filter($ergebnis['zeilen'], 'korrigierbar')); ?>
    <?php if ($korr): ?>
      <p class="hint"><strong>Korrigiert: <?= (int)$korr['ok'] ?> Zeilen, nicht geschrieben: <?= (int)$korr['fehl'] ?>.</strong> (Sicherung: <?= (int)$korr['backup'] ?> Zeilen.) Die Tabelle oben zeigt den Stand vor der Korrektur. Zur Kontrolle den Befund erneut prüfen: korrigierte Werte erscheinen nicht mehr als Altwerte.</p>
    <?php elseif ($kz): ?>
      <h3>Korrigieren (<?= count($kz) ?> Zeilen mit eindeutiger Ursache)</h3>
      <table><tr><th>Marker</th><th>Datum</th><th>gespeichert</th><th>neu</th><th>Ursache</th></tr>
      <?php foreach ($kz as $z): ?>
        <tr><td><?= h($z['key']) ?></td><td><?= h($z['datum']) ?></td><td><?= h($z['alt']) ?></td><td><?= h($z['erwartet']) ?> <?= h($z['ziel']) ?></td><td><?= h($z['ursache']) ?></td></tr>
      <?php endforeach; ?>
      </table>
      <form method="POST" action="?client=<?= h($client_id) ?>" onsubmit="return confirm('Diese <?= count($kz) ?> Werte jetzt in der Datenbank ändern?');">
        <input type="hidden" name="datei" value="<?= h($ergebnis['datei']) ?>"><input type="hidden" name="korrigieren" value="1">
        <button>Diese <?= count($kz) ?> Zeilen korrigieren (schreibt in die Datenbank)</button>
      </form>
      <p style="font-size:13px;color:#666">Der Befund wird dabei nochmal über die KI gelesen. Es werden nur diese Zeilen geändert (Wert und Einheit aus dem Befund). Alles andere bleibt unberührt. Sicherung: blood_values_backup_261107.</p>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
</body></html>

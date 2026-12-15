<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);
// ============================================================
// KONFIGURATION – diese drei Werte in Supabase nachschauen:
// supabase.com → dein Projekt → Settings → API
// ============================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/system_hinweise.php';
require_once __DIR__ . '/autosave_jp.php';
require_once __DIR__ . '/dokumentname_jp.php';
require_once __DIR__ . '/marker_layout_jp.php';


set_time_limit(120);  // 2 Minuten Zeit
ini_set('max_execution_time', 120);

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

/**
 * Prueft, ob im Archiv des Klienten bereits eine Datei dieses Namens liegt (A22).
 */
function befundVorhanden(string $clientId, string $filename): bool {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/list/labor-befunde');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(array('prefix' => $clientId . '/')));
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ));
    $res = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if (!is_array($res)) return false;
    foreach ($res as $f) {
        if (!empty($f['name']) && $f['name'] === $filename) return true;
    }
    return false;
}

function uploadPdfToStorage(string $pdfContent, string $clientId, string $filename, string $mediaType = 'application/pdf', &$httpCode = null): ?string {
    $path    = $clientId . '/' . $filename;
    $url     = SUPABASE_URL . '/storage/v1/object/labor-befunde/' . $clientId . '/' . rawurlencode($filename);
    $headers = [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: ' . $mediaType,
        // Kein stilles Ueberschreiben: eine vorhandene Datei bleibt erhalten (A22)
        'x-upsert: false',
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $pdfContent);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $result = curl_exec($ch);
    $code   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $httpCode = $code;
    return ($code === 200 || $code === 201) ? $path : null;
}

function compressPdf(string $tmpPath): string {
    $compressed = tempnam(sys_get_temp_dir(), 'pdf_compressed_') . '.pdf';
    $cmd = "gs -sDEVICE=pdfwrite -dCompatibilityLevel=1.4 -dPDFSETTINGS=/screen -dNOPAUSE -dQUIET -dBATCH -sOutputFile=" . escapeshellarg($compressed) . " " . escapeshellarg($tmpPath) . " 2>&1";
    exec($cmd, $output, $returnCode);
    
    // Nur verwenden wenn kleiner als Original
    if ($returnCode === 0 && file_exists($compressed) && filesize($compressed) < filesize($tmpPath)) {
        return $compressed;
    }
    return $tmpPath;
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
        'calcium'            => ['mmol/l' => 1, 'mg/dl' => 0.2495, 'mg/l' => 0.02495, 'meq/l' => 0.5],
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
        'crp_standard'       => ['mg/l' => 1, 'mg/dl' => 10],
        'testosteron_w'      => ['nmol/l' => 1, 'ng/ml' => 3.467, 'ug/l' => 3.467, 'ng/dl' => 0.03467],
        'alp'                => ['u/l' => 1, 'ukat/l' => 60],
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
        // Trello #55 Rest (KADENZ 29.11.2026). Quellen: Einheitenregeln im Wiki jetzt-a1-befund-import (12.11.), molare Massen.
        'erythrocytes'       => ['t/l' => 1, '10^12/l' => 1, 'tpt/l' => 1, 'mio/ul' => 1, '10^6/ul' => 1, '/pl' => 1, '/ul' => 1],
        'vitamin_b12'        => ['pg/ml' => 1, 'pmol/l' => 1.355],          // B12 1 pmol/l = 1,355 pg/ml
        'lh_m'               => ['iu/l' => 1, 'miu/ml' => 1],                // mIU/ml = IU/l
        'lh_w'               => ['iu/l' => 1, 'miu/ml' => 1],
        'fsh_m'              => ['iu/l' => 1, 'miu/ml' => 1],
        'fsh_w'              => ['iu/l' => 1, 'miu/ml' => 1],
        'sodium'             => ['mmol/l' => 1, 'meq/l' => 1, 'mg/l' => 0.0435, 'mg/dl' => 0.435],   // Na 22,99 g/mol
        'sodium_vb'          => ['mmol/l' => 1, 'meq/l' => 1, 'mg/l' => 0.0435, 'mg/dl' => 0.435],
        'calcium_vb'         => ['mmol/l' => 1, 'mg/dl' => 0.2495, 'mg/l' => 0.02495, 'meq/l' => 0.5],
        // Vollblut-Marker (Trello HCFY3zgo, KADENZ 11.12.2026). Molare Massen: Zn 65,38, Se 78,96, Mg 24,305, K 39,098.
        'zinc_vb'            => ['mg/l' => 1, 'ug/l' => 0.001, 'ug/dl' => 0.01, 'umol/l' => 0.06538],
        'selenium_vb'        => ['ug/l' => 1, 'ug/dl' => 10, 'umol/l' => 78.96],
        'magnesium_vb'       => ['mg/l' => 1, 'mg/dl' => 10, 'mmol/l' => 24.305],
        'potassium_vb'       => ['mg/l' => 1, 'mg/dl' => 10, 'mmol/l' => 39.098],
        // Lp(a) bewusst ohne Faktor: nmol/l und mg/dl sind nicht sauber umrechenbar (eigener Marker, Wiki 12.11.)
    ];
}

function normalizeUnit($u): string {
    $u = strtolower(trim((string)$u));
    $u = str_replace(array('µ', 'μ', 'mc', ' '), array('u', 'u', 'u', ''), $u);
    $u = str_replace('/liter', '/l', $u);
    // Synonyme mit Faktor 1 (Trello #55, KADENZ 29.11.2026)
    $u = str_replace(',', '.', $u);
    $u = preg_replace('#^ml/min/1\.73(qm|m2|m²|m\^2)?(kof)?$#u', 'ml/min', $u);   // eGFR, auch "1,73 m² KOF"
    $u = preg_replace('#(^|[munp])iu/#', '$1u/', $u);                        // mIU/l = mU/l, IU/L = U/L
    $u = preg_replace('#(^|[munp])e/#', '$1u/', $u);                         // deutsch E = Einheit: µE/ml = µU/ml
    $gleich = array('pg/ml' => 'ng/l', 'ng/ml' => 'ug/l', 'ug/ml' => 'mg/l', 'mg/ml' => 'g/l');  // Masse je Volumen, Faktor 1
    if (isset($gleich[$u])) $u = $gleich[$u];
    return $u;
}

// Rechnet einen Wert von $fromUnit in $toUnit um. Gibt null zurück, wenn unbekannt.
function convertUnit(string $key, $value, $fromUnit, $toUnit) {
    $from = normalizeUnit($fromUnit);
    $to   = normalizeUnit($toUnit);
    if ($from === '' ) return null;
    if ($from === $to) return (float)$value;
    $scales = unitScales();
    // Geschlechts-Varianten (z. B. erythrocytes_w, ferritin_w) nutzen die Faktoren des Grundmarkers (KADENZ 30.11.2026)
    if (!isset($scales[$key])) $key = preg_replace('/_(m|w)$/', '', $key);
    if (!isset($scales[$key])) return null;
    $s = array();
    foreach ($scales[$key] as $einheit => $faktor) $s[normalizeUnit($einheit)] = $faktor;
    if (!isset($s[$from]) || !isset($s[$to])) return null;
    $r = (float)$value * $s[$from] / $s[$to];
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
        // Umgekehrt: Befund nennt kein Vollblut, die KI hat aber einen Vollblut-Marker gewaehlt (Zink 18.11., Trello HCFY3zgo)
        if (strpos($spec, 'voll') === false && substr($key, -3) === '_vb') {
            $item['status'] = 'probe_pruefen';
            $conv = convertUnit($key, $raw, $unit, $m['unit']);
            if ($conv !== null) $item['value'] = $conv;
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
    $prompt = "Du bist ein medizinischer Laborwert-Assistent. Analysiere diesen Laborbefund und extrahiere alle Messwerte.\n\nVerfügbare Marker (Zieleinheit in Klammern):\n$markerList\nAntworte NUR mit einem JSON-Array, kein anderer Text, keine Backticks:\n[{\"key\":\"ferritin\",\"value\":87.5,\"unit\":\"ng/mL\",\"specimen\":\"serum\",\"measured_at\":\"2025-03-15\",\"lab_name\":\"Synlab\"}]\n\nRegeln:\n- value und unit genau so, wie sie im Befund stehen. Nicht selbst umrechnen.\n- specimen: \"vollblut\", wenn der Befund Vollblut nennt (z. B. \\\"im Vollblut\\\", \\\"i. VB\\\"), sonst \"serum\".\n- Nur den gemessenen Wert übernehmen, nie den Referenzbereich.\n- Nur keys aus obiger Liste verwenden. Passt kein key eindeutig, den Wert weglassen.\n- CRP: \"CRP ultrasensitiv\", \"hs-CRP\" oder \"hsCRP\" gehört zu key \"crp\". CRP ohne diesen Zusatz gehört zu key \"crp_standard\".\n- Datum: YYYY-MM-DD, heute falls unbekannt: " . date('Y-m-d') . "\n- lab_name: null falls unbekannt\n- Nur numerische Werte";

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
    // Ohne KI-Zugang (z. B. Testumgebung) sauber abbrechen statt mit PHP-Fehler (KADENZ 29.11.2026)
    if (!defined('CLAUDE_API_KEY') || CLAUDE_API_KEY === '') {
        $apiFehler = 'Kein KI-Zugang eingerichtet (CLAUDE_API_KEY fehlt in config.php).';
        return [];
    }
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



// ── Daten laden ──────────────────────────────────────────────
$clients      = supabase('GET', 'clients?select=id,full_name,gender,birthdate&order=full_name&active=eq.true');
$all_markers  = supabase('GET', 'blood_marker_definitions?select=*&order=sort_order');

$client_id   = $_GET['client'] ?? '';
$tab         = $_GET['tab'] ?? 'manual';
$client_name = '';
$client_gender_key = '';
$client_birthdate  = null;
foreach ($clients as $c) {
    if ($c['id'] === $client_id) {
        $client_name = $c['full_name'];
        $client_birthdate = $c['birthdate'] ?? null;
        if (($c['gender'] ?? '') === 'männlich') $client_gender_key = 'm';
        if (($c['gender'] ?? '') === 'weiblich')  $client_gender_key = 'w';
        break;
    }
}

// Nur die zum Kunden passende Gender-Variante anzeigen (bzw. alle geschlechtsneutralen Marker)
$markers = array_values(array_filter($all_markers, function($m) use ($client_gender_key) {
    return markerPasstZuGeschlecht($m, $client_gender_key);
}));
// A8: Reihenfolge und Gruppen laut PDF Fabian (marker_layout_jp.php), uebrige Marker am Ende unter "Weitere Marker"
$markers    = markerNachLayoutSortieren($markers);
$marker_map = array_column($markers, null, 'key');
$categories = markerGruppen($markers);

$msg              = '';
$error            = '';
$extracted        = [];
$edit             = null;
$pdf_storage_path = null;
$pdf_schon_im_archiv = false;

// ── Manuell speichern ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['manual_save']) && $client_id) {
    $mid = (int)$_POST['marker_id'];
    $val = floatval($_POST['value']);
    $mk  = null;
    foreach ($all_markers as $am) {
        if ((int)$am['id'] === $mid) { $mk = $am; break; }
    }
    // Einheiten-Prüfung (A14): mehr als Faktor 5 außerhalb des hinterlegten Bereichs
    $unplausibel = false;
    if ($mk) {
        $pmin = (isset($mk['range_min']) && $mk['range_min'] !== null) ? (float)$mk['range_min'] : null;
        $pmax = (isset($mk['range_max']) && $mk['range_max'] !== null) ? (float)$mk['range_max'] : null;
        if (($pmin !== null && $pmin > 0 && $val < $pmin / 5) || ($pmax !== null && $pmax > 0 && $val > $pmax * 5)) {
            $unplausibel = true;
        }
    }
    if ($unplausibel && empty($_POST['override'])) {
        $error = 'Nicht gespeichert: ' . $val . ' passt nicht zur Einheit ' . $mk['unit']
               . ' bei ' . $mk['label'] . ' (Zielbereich ' . $mk['range_min'] . ' bis ' . $mk['range_max']
               . '). Bitte Einheit prüfen. Wenn der Wert stimmt, das Häkchen "Trotzdem speichern" setzen.';
    } else {
        $payload = [
            'client_id'   => $client_id,
            'marker_id'   => $mid,
            'value'       => $val,
            'measured_at' => $_POST['measured_at'],
            'source'      => 'manual',
            'lab_name'    => $_POST['lab_name'] ?: null,
            'notes'       => $_POST['notes'] ?: null,
            'unit_original' => $mk ? $mk['unit'] : null,
        ];
        if (!empty($_POST['edit_id'])) {
            supabase('PATCH', 'blood_values?id=eq.' . urlencode($_POST['edit_id']), $payload);
            $msg = 'Wert aktualisiert.';
        } else {
            supabase('POST', 'blood_values', $payload);
            $msg = 'Wert gespeichert.';
        }
    }
    $tab = 'manual';
}

// ── Wert löschen ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    supabase('DELETE', 'blood_values?id=eq.' . urlencode($_POST['delete_id']));
    $msg = 'Wert gelöscht.';
    $tab = 'manual';
}

// ── Edit-Modus ───────────────────────────────────────────────
if (!empty($_GET['edit'])) {
    $res  = supabase('GET', 'blood_values?id=eq.' . urlencode($_GET['edit']) . '&select=*');
    $edit = $res[0] ?? null;
    $tab  = 'manual';
}

// ── PDF hochladen + KI-Analyse ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf']) && $client_id) {
    $tab = 'pdf';
    $allowedTypes = ['application/pdf', 'image/jpeg', 'image/png', 'image/heic', 'image/heif'];
if ($_FILES['pdf']['error'] === 0 && in_array($_FILES['pdf']['type'], $allowedTypes)) {
        $pdfContent       = file_get_contents($_FILES['pdf']['tmp_name']);
        $pdfBase64        = base64_encode($pdfContent);
        $origName         = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $_FILES['pdf']['name']);
        // Kein zweites Datumspraefix, wenn der Name bereits mit einem Datum beginnt (A22)
        if (preg_match('/^\d{4}-\d{2}-\d{2}_/', $origName)) {
            $pdf_filename = $origName;
        } else {
            $pdf_filename = date('Y-m-d') . '_' . $origName;
        }
        $uploadCode       = null;
        $pdf_storage_path = uploadPdfToStorage($pdfContent, $client_id, $pdf_filename, $_FILES['pdf']['type'], $uploadCode);
        // Datei liegt bereits im Archiv: nicht erneut speichern, vorhandene weiterverwenden (A22)
        if ($pdf_storage_path === null && befundVorhanden($client_id, $pdf_filename)) {
            $pdf_storage_path    = $client_id . '/' . $pdf_filename;
            $pdf_schon_im_archiv = true;
        }
        $apiFehler = null;
        $extracted = extractBloodValues($pdfBase64, $markers, $_FILES['pdf']['type'], $apiFehler);
        $extracted = annotateExtracted($extracted, $marker_map);
        if ($apiFehler) {
            $error = $apiFehler;
        } elseif (empty($extracted)) {
            $error = 'Die KI hat in diesem Befund keine der hinterlegten Blutwerte gefunden.';
        }
    } else {
        $error = 'Bitte nur PDF-Dateien hochladen.';
    }
}

// ── PDF-Werte bestätigen & speichern ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pdf_confirm']) && $client_id) {
    $saved            = 0;
    $skipped          = 0;
    $abgelehnt        = [];
    $storage_path_ref = $_POST['storage_path'] ?? null;

    // A2: Befund nach Name, Dokumentart und Abnahmedatum benennen (Trello A2, KADENZ 29.11.2026).
    // Nicht umbenennen, wenn schon Werte auf den alten Namen verweisen (Archiv-Zuordnung bliebe sonst haengen).
    if ($storage_path_ref && $client_name !== '' && strpos($storage_path_ref, $client_id . '/') === 0) {
        $gewaehlteDaten = [];
        foreach ($_POST['values'] ?? [] as $i => $v) {
            if (isset($_POST['save'][$i])) $gewaehlteDaten[] = $_POST['dates'][$i] ?? '';
        }
        if ($gewaehlteDaten) {
            $altName = basename($storage_path_ref);
            $verknuepft = supabase('GET', 'blood_values?client_id=eq.' . urlencode($client_id)
                . '&notes=like.' . rawurlencode('*' . $altName) . '&select=id&limit=1');
            if (empty($verknuepft)) {
                $neuName = dokumentName($client_name, 'Blutwerte', dokHaeufigstesDatum($gewaehlteDaten),
                    pathinfo($altName, PATHINFO_EXTENSION) ?: 'pdf');
                $neuPfad = dokStorageUmbenennen('labor-befunde', $storage_path_ref, $neuName);
                if ($neuPfad !== null) $storage_path_ref = $neuPfad;
            }
        }
    }

    // Bestehende Werte für diesen Kunden laden zum Duplikat-Check
    $existing = supabase('GET', 'blood_values?client_id=eq.' . urlencode($client_id)
        . '&select=marker_id,measured_at');

    // Lookup-Set: "marker_id|datum" → true
    $existing_set = [];
    foreach ($existing as $e) {
        $existing_set[$e['marker_id'] . '|' . $e['measured_at']] = true;
    }

    foreach ($_POST['values'] ?? [] as $i => $val) {
        if (!isset($_POST['save'][$i])) continue;
        $key = $_POST['keys'][$i] ?? '';
        if (!isset($marker_map[$key])) continue;

        $marker_id   = $marker_map[$key]['id'];
        $measured_at = $_POST['dates'][$i] ?? date('Y-m-d');
        $lookup_key  = $marker_id . '|' . $measured_at;

        // Rot markierte Zeilen (Einheit unklar, unplausibel, Probe pruefen) nur speichern, wenn der Wert
        // korrigiert oder die Zeile als geprueft angekreuzt wurde. Sonst landet der Rohwert ohne Umrechnung
        // in der Datenbank (Zink 900 mg/L, Trello HCFY3zgo, KADENZ 11.12.2026).
        $st_zeile = $_POST['st'][$i] ?? 'ok';
        if (!in_array($st_zeile, ['ok', 'umgerechnet'], true)
            && empty($_POST['ok_rot'][$i])
            && abs((float)$val - (float)($_POST['kiwert'][$i] ?? 'NAN')) < 1e-9) {
            $abgelehnt[] = $marker_map[$key]['label'];
            continue;
        }

        // Duplikat überspringen
        if (isset($existing_set[$lookup_key])) {
            $skipped++;
            continue;
        }

        supabase('POST', 'blood_values', [
            'client_id'   => $client_id,
            'marker_id'   => $marker_id,
            'value'       => floatval($val),
            'measured_at' => $measured_at,
            'lab_name'    => $_POST['labs'][$i] ?: null,
            'unit_original' => ($_POST['units'][$i] ?? '') !== '' ? $_POST['units'][$i] : null,
            'value_original' => ($_POST['originals'][$i] ?? '') !== '' ? (string)$_POST['originals'][$i] : null,
            'source'      => 'pdf',
            // Foto-Befunde kennzeichnen (Trello #55): Werte aus Bildern sind fehleranfaelliger
            'notes'       => $storage_path_ref
                ? (preg_match('/\.(jpe?g|png|heic|heif)$/i', $storage_path_ref) ? 'KI-Import (Foto) · ' : 'KI-Import · ') . basename($storage_path_ref)
                : 'KI-Import aus PDF',
        ]);
        $saved++;
        $existing_set[$lookup_key] = true; // gegen doppelte im selben Upload
    }

    $msg  = "$saved Werte gespeichert.";
    if ($skipped > 0) $msg .= " $skipped übersprungen (bereits vorhanden).";
    if ($abgelehnt) {
        $error = count($abgelehnt) . ' rot markierte Werte nicht gespeichert: ' . implode(', ', $abgelehnt)
               . '. Bitte mit dem Befund abgleichen und erneut hochladen: Wert korrigieren oder "geprüft" ankreuzen.';
    }
    if ($storage_path_ref) $msg .= ' PDF archiviert.';
    $extracted = [];
    $tab       = 'manual';
}

// ── Archiv laden ─────────────────────────────────────────────
$stored_pdfs = [];
$archiv_geladen = false; // nur wenn die Archivliste wirklich kam, darf "nicht belegt" erscheinen
if ($client_id) {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/list/labor-befunde');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['prefix' => $client_id . '/']));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ]);
    $res = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if (is_array($res) && !isset($res['error']) && !isset($res['statusCode'])) {
        $archiv_geladen = true;
        foreach ($res as $file) {
            if (!empty($file['name'])) $stored_pdfs[] = $client_id . '/' . $file['name'];
        }
    }
}

// ── Download ─────────────────────────────────────────────────
if (!empty($_GET['download'])) {
    $url = getSignedUrl($_GET['download']);
    if ($url) { header('Location: ' . $url); exit; }
}

// ── PDF löschen ──────────────────────────────────────────────
if (!empty($_POST['delete_pdf']) && $client_id) {
    $path = $_POST['delete_pdf'];
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/labor-befunde/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    ]);
    curl_exec($ch);
    curl_close($ch);
    $msg = 'Datei gelöscht.';
    $tab = 'archive';
}

// ── Blutwerte laden ──────────────────────────────────────────
$values = [];
if ($client_id) {
    $values = supabase('GET', 'blood_values?client_id=eq.' . urlencode($client_id)
        . '&select=*,blood_marker_definitions(*)&order=measured_at.desc');
    foreach ($values as $i => $v) {
        if (isset($v['blood_marker_definitions'])) {
            $values[$i]['blood_marker_definitions'] = alpBereichNachAlter($v['blood_marker_definitions'], $client_gender_key, $client_birthdate, $v['measured_at'] ?? null);
        }
    }
}

/**
 * Zaehlt, wie viele Messwerte aus einer bestimmten Befunddatei stammen (A22).
 * Beim Import wird der Dateiname in die Notiz des Werts geschrieben.
 */
function werteAusDatei(array $values, string $dateiname): int {
    $treffer = 0;
    foreach ($values as $v) {
        $notiz = isset($v['notes']) ? (string)$v['notes'] : '';
        if ($notiz !== '' && strpos($notiz, $dateiname) !== false) {
            $treffer++;
        }
    }
    return $treffer;
}

// Normbereich als Text: einseitige Bereiche als "≥ min" bzw. "≤ max"
function formatRange($min, $max): string {
    if ($min === null && $max === null) return '–';
    if ($min === null) return '≤ ' . $max;
    if ($max === null) return '≥ ' . $min;
    return $min . ' – ' . $max;
}

// ALP: Bereich nach Alter (Fabian Blachny, Trello 30.10.2026). Marker-Standard 80 bis 100 U/l,
// Frauen unter 50 Jahren (Alter am Messtag) 60 bis 80 U/l. Ohne Geburtsdatum gilt der Standard. (KADENZ 22.11.2026)
function alpBereichNachAlter($m, string $genderKey, ?string $birthdate, ?string $datum = null) {
    if (!is_array($m) || ($m['key'] ?? '') !== 'alp' || $genderKey !== 'w' || !$birthdate) return $m;
    try {
        $alter = (new DateTime($birthdate))->diff(new DateTime($datum ?: 'now'))->y;
    } catch (Exception $e) {
        return $m;
    }
    if ($alter < 50) { $m['range_min'] = 60; $m['range_max'] = 80; }
    return $m;
}

function statusColor($val, $min, $max): string {
    if ($min !== null && $val < $min) return '#E24B4A';
    if ($max !== null && $val > $max) return '#E24B4A';
    return '#1D9E75';
}

function formatNoteText(string $raw): string {
  $lines  = preg_split('/\r\n|\r|\n/', $raw);
  $html   = '';
  $inList = false;
  foreach ($lines as $line) {
    $trimmed = trim($line);
    if ($trimmed === '') {
      if ($inList) { $html .= '</ul>'; $inList = false; }
      $html .= '<div class="cn-para-space"></div>';
      continue;
    }
    if (preg_match('/^[-*•]\s+(.*)$/', $trimmed, $m)) {
      if (!$inList) { $html .= '<ul class="cn-list">'; $inList = true; }
      $html .= '<li>' . htmlspecialchars($m[1]) . '</li>';
    } else {
      if ($inList) { $html .= '</ul>'; $inList = false; }
      $html .= '<div class="cn-line">' . htmlspecialchars($trimmed) . '</div>';
    }
  }
  if ($inList) $html .= '</ul>';
  return $html;
}

$blood_notes = [];
if ($client_id) {
    $blood_notes = supabase('GET', 'blood_value_notes?client_id=eq.' . urlencode($client_id)
        . '&select=id,created_at,note_text,edited_at&order=created_at.desc&limit=100');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Blutwerte – JETZT Performance</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, sans-serif; background: #f5f5f3; color: #1a1a1a; font-size: 14px; }
.wrap { max-width: 960px; margin: 0 auto; padding: 24px 16px; }
h1 { font-size: 22px; font-weight: 600; margin-bottom: 4px; }
h2 { font-size: 15px; font-weight: 600; margin-bottom: 14px; }
.sub { color: #888; font-size: 13px; margin-bottom: 24px; }
.card { background: #fff; border-radius: 12px; border: 1px solid #eee; padding: 20px; margin-bottom: 24px; }
label { display: block; font-size: 12px; color: #666; margin-bottom: 4px; }
input, select { width: 100%; padding: 8px 10px; border-radius: 8px; border: 1px solid #ddd; font-size: 14px; font-family: inherit; background: #fff; }
input:focus, select:focus { outline: 2px solid #1D9E75; border-color: transparent; }
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; }
.span2 { grid-column: span 2; }
.btns { display: flex; gap: 8px; margin-top: 16px; flex-wrap: wrap; }
.btn { padding: 9px 20px; border-radius: 8px; border: none; font-size: 14px; font-weight: 500; cursor: pointer; }
.btn-primary { background: #1D9E75; color: #fff; }
.btn-secondary { background: transparent; color: #666; border: 1px solid #ddd; cursor: pointer; border-radius: 8px; padding: 9px 20px; font-size: 14px; }
.btn-sm { padding: 3px 10px; border-radius: 4px; font-size: 12px; cursor: pointer; border: 1px solid #ddd; background: #fff; }
.btn-del { color: #E24B4A; border-color: #fcc; }
.msg { background: #E1F5EE; color: #0F6E56; border-radius: 8px; padding: 10px 16px; margin-bottom: 16px; font-size: 13px; }
.err { background: #FCEBEB; color: #A32D2D; border-radius: 8px; padding: 10px 16px; margin-bottom: 16px; font-size: 13px; }
.tabs { display: flex; gap: 0; margin-bottom: 24px; border-bottom: 2px solid #eee; }
.tab-btn { padding: 10px 20px; border: none; background: none; font-size: 14px; cursor: pointer; color: #888; border-bottom: 3px solid transparent; margin-bottom: -2px; font-family: inherit; transition: color .15s; }
.tab-btn:hover { color: #333; }
.tab-btn.active { color: #1D9E75; border-bottom-color: #1D9E75; font-weight: 500; }
.tab-content { display: none; }
.tab-content.active { display: block; }
.upload-area { border: 2px dashed #ddd; border-radius: 12px; padding: 40px; text-align: center; cursor: pointer; transition: border-color .2s, background .2s; }
.upload-area:hover { border-color: #1D9E75; }
.spinner { width: 28px; height: 28px; border: 3px solid #eee; border-top-color: #1D9E75; border-radius: 50%; animation: spin .8s linear infinite; margin: 0 auto 8px; }
@keyframes spin { to { transform: rotate(360deg); } }
.loading { display: none; text-align: center; padding: 32px; color: #888; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { text-align: left; padding: 8px 10px; font-weight: 500; font-size: 12px; color: #666; border-bottom: 2px solid #f0f0f0; }
td { padding: 9px 10px; border-bottom: 1px solid #f5f5f5; vertical-align: middle; }
td input { padding: 5px 8px; font-size: 13px; }
.badge { display: inline-block; border-radius: 4px; padding: 2px 8px; font-size: 12px; font-weight: 500; }
/* Prio B (Trello, Fabian 09.11.): grosse Checkboxen im KI-Import, Auswahl deutlich sichtbar (KADENZ 30.11.2026) */
.rc, #selectAll { width: 22px; height: 22px; accent-color: #1D9E75; cursor: pointer; margin: 0; vertical-align: middle; }
.rc-feld { display: flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; cursor: pointer; border-radius: 6px; }
.rc-feld:hover { background: #00000008; }
tr.ki-zeile td:first-child { border-left: 4px solid transparent; }
tr.ki-zeile.gewaehlt td { background: #E1F5EE; }
tr.ki-zeile.gewaehlt td:first-child { border-left-color: #1D9E75; }
tr.ki-zeile[data-rot="1"]:not(.gewaehlt) td:first-child { border-left-color: #E24B4A; }
.ki-hinweis { font-size: 10px; font-weight: 600; letter-spacing: .02em; margin-top: 2px; text-align: center; }
tr.ki-zeile .ki-hinweis::after { content: "nicht übernehmen"; color: #aaa; }
tr.ki-zeile.gewaehlt .ki-hinweis::after { content: "übernehmen"; color: #0F6E56; }
/* A8: Kennzeichnung Kern/Erweitert und Gruppenzeilen im Verlauf */
.panel-badge { display: inline-block; border-radius: 3px; padding: 0 5px; font-size: 10px; font-weight: 600; vertical-align: middle; letter-spacing: .02em; }
.panel-k { background: #1D9E7522; color: #1D9E75; }
.panel-e { background: #88888822; color: #777; }
tr.gruppe-zeile td { background: #f5f5f3; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #666; padding-top: 10px; }
.badge-ok { background: #E1F5EE; color: #0F6E56; }
.badge-unk { background: #f0f0f0; color: #888; }
.client-bar { display: flex; align-items: center; gap: 12px; margin-bottom: 24px; flex-wrap: wrap;
  position: sticky; top: 0; z-index: 50; background: #f5f5f3; padding: 8px 0; } /* Kunde bleibt beim Scrollen sichtbar (Trello FVIaJhVA) */
.nicht-belegt { background:#FDF3E3; color:#8A5A0B; border-radius:8px; padding:10px 14px; margin-bottom:16px; font-size:13px }
.client-bar select { max-width: 280px; width: auto; }
.filters { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
.filter-btn { padding: 3px 12px; border-radius: 20px; border: 1px solid #ddd; font-size: 12px; background: #fff; cursor: pointer; }
.filter-btn.active { background: #1D9E75; color: #fff; border-color: #1D9E75; }
.pdf-item { display: flex; align-items: center; justify-content: space-between; padding: 8px 12px; border: 1px solid #eee; border-radius: 8px; margin-bottom: 8px; font-size: 13px; }
a.back { color: #1D9E75; text-decoration: none; font-size: 13px; display: inline-block; margin-bottom: 16px; }
.cn-entry{margin-bottom:14px}
.cn-date{font-size:11px;color:#aaa;font-weight:600;margin-bottom:4px}
.cn-box{background:#f9f9f7;border-radius:8px;padding:10px 12px;font-size:13px;line-height:1.5;color:#333}
.cn-box.clamped{max-height:7.6em;overflow:hidden}
.cn-more{font-size:12px;color:#1D9E75;cursor:pointer;margin-top:4px;display:inline-block}
.cn-list{margin:0 0 6px 18px;padding:0}
.cn-list li{margin-bottom:2px}
.cn-line{margin-bottom:2px}
.cn-para-space{height:6px}
@media (max-width: 600px) { .span2 { grid-column: span 1; } }
</style>
</head>
<body>
<div class="wrap">

<a href="/Kundenuebersicht_JP.php<?= $client_id ? '?client='.$client_id : '' ?>" class="back">← Zurück</a>
<h1>Blutwerte erfassen 2</h1>
<p class="sub">JETZT Performance · <?= $client_name ? htmlspecialchars($client_name) : 'Workbench' ?></p>

<?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($pdf_schon_im_archiv): ?><div class="msg" style="background:#FDF3E3;color:#8A5A0B;margin-bottom:16px">Diese Datei liegt bereits im Archiv und wurde nicht erneut gespeichert: <?= htmlspecialchars(basename($pdf_storage_path)) ?></div><?php endif; ?>

<div class="client-bar">
  <label style="margin:0;white-space:nowrap">Kunde:</label>
  <select onchange="location='?client='+this.value+'&tab=manual'">
    <option value="">– bitte wählen –</option>
    <?php foreach ($clients as $c): ?>
      <option value="<?= htmlspecialchars($c['id']) ?>" <?= $c['id'] === $client_id ? 'selected' : '' ?>>
        <?= htmlspecialchars($c['full_name']) ?>
      </option>
    <?php endforeach; ?>
  </select>
</div>

<?php if ($client_id): ?>

<?php if ($archiv_geladen && count($stored_pdfs) === 0): // Trello WMJO0ZmQ: Werte ohne Befund behalten und kennzeichnen (Fabi 15.12.2026) ?>
<div class="nicht-belegt"><strong>Nicht belegt:</strong> Für diesen Kunden liegt kein Befund im Archiv. Die gespeicherten Werte lassen sich deshalb nicht mit einem Laborbericht vergleichen. Sobald ein Befund hochgeladen ist, verschwindet dieser Hinweis.</div>
<?php endif; ?>

<div class="tabs">
  <button type="button" class="tab-btn <?= $tab==='manual'     ? 'active' : '' ?>" onclick="switchTab('manual')">Manuell eingeben</button>
  <button type="button" class="tab-btn <?= $tab==='pdf'        ? 'active' : '' ?>" onclick="switchTab('pdf')">PDF hochladen (KI)</button>
  <button type="button" class="tab-btn <?= $tab==='archive'    ? 'active' : '' ?>" onclick="switchTab('archive')">Archiv (<?= count($stored_pdfs) ?>)</button>
  <button type="button" class="tab-btn <?= $tab==='verlauf'    ? 'active' : '' ?>" onclick="switchTab('verlauf')">Verlauf</button>
</div>

<!-- ══ TAB MANUELL ══ -->
<div id="tab-manual" class="tab-content <?= $tab==='manual' ? 'active' : '' ?>">

  <div class="card">
    <h2>Blutwerte-Notizen</h2>
    <textarea class="notes-ta" rows="3" id="bloodNoteNewTA" placeholder="Notiz oder Analyseergebnis zu den Blutwerten…" style="width:100%;border:1px solid #ddd;border-radius:8px;padding:10px;font-size:14px;font-family:inherit;resize:vertical;background:#f9f9f7;color:#1a1a1a"></textarea>
    <div style="margin-top:8px">
      <button type="button" class="btn btn-primary" id="bloodNoteSaveBtn" onclick="saveBloodNote()">Eintrag speichern</button>
    </div>

    <?php if (!empty($blood_notes)):
      $bn_visible = array_slice($blood_notes, 0, 3);
      $bn_hidden  = array_slice($blood_notes, 3);
    ?>
    <div style="margin-top:16px;border-top:1px solid #f0f0f0;padding-top:14px">
      <?php foreach ($bn_visible as $n):
        $bnDt = new DateTime($n['created_at']);
        $bnDt->setTimezone(new DateTimeZone('Europe/Berlin'));
      ?>
      <div class="cn-entry" id="bnentry-<?= htmlspecialchars($n['id']) ?>">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
          <div class="cn-date">
            <?= $bnDt->format('d.m.Y H:i') ?>
            <?php if (!empty($n['edited_at'])):
              $beDt = new DateTime($n['edited_at']);
              $beDt->setTimezone(new DateTimeZone('Europe/Berlin'));
            ?>
              <span style="color:#BA7517;font-weight:400">(bearbeitet am <?= $beDt->format('d.m.Y H:i') ?>)</span>
            <?php endif; ?>
          </div>
          <div style="display:flex;gap:10px">
            <span onclick="editBloodNote('<?= htmlspecialchars($n['id']) ?>')" style="font-size:11px;color:#1D9E75;cursor:pointer">Bearbeiten</span>
            <span onclick="deleteBloodNote('<?= htmlspecialchars($n['id']) ?>')" style="font-size:11px;color:#E24B4A;cursor:pointer">Löschen</span>
          </div>
        </div>
        <div class="cn-box clamped" id="bnbox-<?= htmlspecialchars($n['id']) ?>" data-raw="<?= htmlspecialchars($n['note_text']) ?>"><?= formatNoteText($n['note_text']) ?></div>
        <span class="cn-more" data-for="bnbox-<?= htmlspecialchars($n['id']) ?>" onclick="toggleBloodNoteBox(this)">mehr</span>
      </div>
      <?php endforeach; ?>

      <?php if ($bn_hidden): ?>
      <button type="button" class="btn-secondary" onclick="toggleOlderBloodNotes(this)">
        <?= count($bn_hidden) ?> ältere Einträge anzeigen
      </button>
      <div id="olderBloodNotes" style="display:none;margin-top:10px">
        <?php foreach ($bn_hidden as $n):
          $bnDt = new DateTime($n['created_at']);
          $bnDt->setTimezone(new DateTimeZone('Europe/Berlin'));
        ?>
        <div class="cn-entry" id="bnentry-<?= htmlspecialchars($n['id']) ?>">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
            <div class="cn-date">
              <?= $bnDt->format('d.m.Y H:i') ?>
              <?php if (!empty($n['edited_at'])):
                $beDt = new DateTime($n['edited_at']);
                $beDt->setTimezone(new DateTimeZone('Europe/Berlin'));
              ?>
                <span style="color:#BA7517;font-weight:400">(bearbeitet am <?= $beDt->format('d.m.Y H:i') ?>)</span>
              <?php endif; ?>
            </div>
            <div style="display:flex;gap:10px">
              <span onclick="editBloodNote('<?= htmlspecialchars($n['id']) ?>')" style="font-size:11px;color:#1D9E75;cursor:pointer">Bearbeiten</span>
              <span onclick="deleteBloodNote('<?= htmlspecialchars($n['id']) ?>')" style="font-size:11px;color:#E24B4A;cursor:pointer">Löschen</span>
            </div>
          </div>
          <div class="cn-box clamped" id="bnbox-<?= htmlspecialchars($n['id']) ?>" data-raw="<?= htmlspecialchars($n['note_text']) ?>"><?= formatNoteText($n['note_text']) ?></div>
          <span class="cn-more" data-for="bnbox-<?= htmlspecialchars($n['id']) ?>" onclick="toggleBloodNoteBox(this)">mehr</span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2><?= $edit ? 'Wert bearbeiten' : 'Neuen Wert eingeben' ?></h2>
    <form method="POST" action="?client=<?= htmlspecialchars($client_id) ?>&tab=manual" onsubmit="var b=this.querySelector('button[type=submit]'); if(b){b.disabled=true;b.textContent='Wird gespeichert …';}">
      <input type="hidden" name="manual_save" value="1">
      <?php if ($edit): ?>
        <input type="hidden" name="edit_id" value="<?= htmlspecialchars($edit['id']) ?>">
      <?php endif; ?>
      <div class="grid">
        <div>
          <label>Marker *</label>
          <select name="marker_id" required>
            <option value="">– wählen –</option>
            <?php foreach ($categories as $cat): ?>
              <optgroup label="<?= htmlspecialchars($cat) ?>">
                <?php foreach ($markers as $m): ?>
                  <?php $lay = markerLayout($m['key'] ?? null, $m['sort_order'] ?? null); if ($lay['gruppe'] !== $cat) continue; ?>
                  <option value="<?= $m['id'] ?>" <?= ($edit && $edit['marker_id'] == $m['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($m['label']) ?> (<?= htmlspecialchars($m['unit']) ?>)<?= $lay['panel'] === 'K' ? ' · Kern' : ($lay['panel'] === 'E' ? ' · Erw.' : '') ?>
                  </option>
                <?php endforeach; ?>
              </optgroup>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label>Wert *</label>
          <input type="number" step="0.01" name="value" required placeholder="z.B. 87.5"
            value="<?= $edit ? htmlspecialchars($edit['value']) : '' ?>">
        </div>
        <div>
          <label>Datum der Blutabnahme *</label>
          <input type="date" name="measured_at" required
            value="<?= $edit ? htmlspecialchars($edit['measured_at']) : date('Y-m-d') ?>">
        </div>
        <div>
          <label>Labor (optional)</label>
          <input type="text" name="lab_name" placeholder="z.B. Synlab"
            value="<?= $edit ? htmlspecialchars($edit['lab_name'] ?? '') : '' ?>">
        </div>
        <div class="span2">
          <label>Notizen (optional)</label>
          <input type="text" name="notes" placeholder="z.B. nüchtern, morgens 8 Uhr..."
            value="<?= $edit ? htmlspecialchars($edit['notes'] ?? '') : '' ?>">
        </div>
      </div>
      <div style="margin:10px 0;font-size:12px;color:#888">
        <label style="display:inline"><input type="checkbox" name="override" value="1"> Trotzdem speichern, falls der Wert stark vom Zielbereich abweicht</label>
      </div>
      <div class="btns">
        <button type="submit" class="btn btn-primary"><?= $edit ? 'Änderung speichern' : 'Wert speichern' ?></button>
        <?php if ($edit): ?>
          <a href="?client=<?= htmlspecialchars($client_id) ?>&tab=manual" class="btn-secondary">Abbrechen</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <?php if (!empty($values)): ?>
  <div class="card">
    <h2>Verlauf</h2>
    <div class="filters">
      <button type="button" class="filter-btn active" onclick="filterCat('Alle',this)">Alle</button>
      <?php foreach ($categories as $cat): ?>
        <button type="button" class="filter-btn" onclick="filterCat('<?= htmlspecialchars($cat) ?>',this)">
          <?= htmlspecialchars($cat) ?>
        </button>
      <?php endforeach; ?>
    </div>
    <div style="overflow-x:auto">
    <table id="valTable">
      <thead>
        <tr>
          <th>Datum</th><th>Marker</th><th>Wert</th><th>Einheit</th>
          <th>Normbereich</th><th>Status</th><th>Quelle</th><th>Labor</th><th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($values as $v):
          $m      = $v['blood_marker_definitions'] ?? null;
          $col    = $m ? statusColor($v['value'], $m['range_min'], $m['range_max']) : '#888';
          $status = ($col === '#1D9E75') ? 'Normal' : 'Außerhalb';
          $norm   = $m ? formatRange($m['range_min'] ?? null, $m['range_max'] ?? null) : '–';
        ?>
        <?php $lay = markerLayout($m['key'] ?? null, $m['sort_order'] ?? null); ?>
        <tr data-cat="<?= htmlspecialchars($lay['gruppe']) ?>">
          <td><?= htmlspecialchars($v['measured_at']) ?></td>
          <td><?= htmlspecialchars($m['label'] ?? '') ?> <?= markerPanelBadge($lay['panel']) ?></td>
          <td style="font-weight:700;color:<?= $col ?>"><?= htmlspecialchars($v['value']) ?></td>
          <td style="color:#888"><?= htmlspecialchars($m['unit'] ?? '') ?></td>
          <td style="color:#aaa;font-size:12px"><?= $norm ?></td>
          <td><span class="badge" style="background:<?= $col ?>22;color:<?= $col ?>"><?= $status ?></span></td>
          <td style="color:#aaa;font-size:12px"><?= htmlspecialchars($v['source']) ?></td>
          <td><?= htmlspecialchars($v['lab_name'] ?? '–') ?></td>
          <td style="white-space:nowrap">
            <a href="?client=<?= htmlspecialchars($client_id) ?>&edit=<?= htmlspecialchars($v['id']) ?>&tab=manual" class="btn-sm">Edit</a>
            <form method="POST" style="display:inline" action="?client=<?= htmlspecialchars($client_id) ?>&tab=manual">
              <input type="hidden" name="delete_id" value="<?= htmlspecialchars($v['id']) ?>">
              <button type="submit" class="btn-sm btn-del" onclick="return confirm('Wert löschen?')">Löschen</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- ══ TAB PDF ══ -->
<div id="tab-pdf" class="tab-content <?= $tab==='pdf' ? 'active' : '' ?>">
  <?php if (empty($extracted)): ?>
  <div class="card">
    <h2>Laborbefund als PDF hochladen</h2>
    <p style="color:#888;font-size:13px;margin-bottom:16px">Das PDF wird sicher in der EU gespeichert und der KI zur Analyse übergeben.</p>
    <form method="POST" enctype="multipart/form-data" action="?client=<?= htmlspecialchars($client_id) ?>&tab=pdf" id="pdfForm">
      <div class="upload-area" id="dropZone" onclick="document.getElementById('pdfInput').click()">
        <div style="font-size:32px;margin-bottom:8px">📄</div>
        <div id="fileName" style="color:#888;font-size:13px">PDF oder Foto (JPG/PNG) hier ablegen oder klicken</div>
        <input type="file" id="pdfInput" name="pdf" accept="application/pdf,image/jpeg,image/png,image/heic" style="display:none" onchange="fileSelected(this)">
      </div>
      <div class="btns" style="margin-top:16px">
        <button type="button" class="btn btn-primary" onclick="startAnalyse()">KI-Analyse starten</button>
        <button type="button" class="btn-secondary" id="resetBtn" style="display:none" onclick="resetFile()">Datei entfernen</button>
      </div>
    </form>
    <div class="loading" id="loading">
      <div class="spinner"></div>
      <div>PDF wird gespeichert &amp; KI analysiert...</div>
    </div>
  </div>

  <?php else: ?>
  <div class="card">
    <h2>Erkannte Werte – bitte prüfen</h2>
    <?php if ($pdf_storage_path && !$pdf_schon_im_archiv): ?>
      <div class="msg" style="margin-bottom:16px">PDF gespeichert: <?= htmlspecialchars(basename($pdf_storage_path)) ?></div>
    <?php endif; ?>
    <p style="color:#888;font-size:13px;margin-bottom:16px">Hake ab was gespeichert werden soll. Werte können noch korrigiert werden. Rot markierte Zeilen sind nicht vorausgewählt: bitte mit dem Befund abgleichen.</p>
    <form method="POST" action="?client=<?= htmlspecialchars($client_id) ?>&tab=pdf" onsubmit="return kiVorSpeichern(this)">
      <input type="hidden" name="pdf_confirm" value="1">
      <input type="hidden" name="storage_path" value="<?= htmlspecialchars($pdf_storage_path ?? '') ?>">
      <!-- Auswahl-Knoepfe fuer den KI-Import (Trello #31, KADENZ 29.11.2026) -->
      <div id="kiAuswahlLeiste" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:10px">
        <button type="button" class="btn-secondary" onclick="kiAuswahl('alle')">Alle auswählen</button>
        <button type="button" class="btn-secondary" onclick="kiAuswahl('gruen')">Nur sicher erkannte</button>
        <button type="button" class="btn-secondary" onclick="kiAuswahl('keine')">Keine</button>
        <span id="kiAuswahlZahl" style="font-size:12px;color:#888"></span>
      </div>
      <div id="kiAuswahlWarnung" style="display:none;font-size:12px;color:#A32D2D;background:#FCEBEB;border-radius:6px;padding:6px 10px;margin-bottom:10px"></div>
      <table>
        <thead>
          <tr>
            <th><input type="checkbox" id="selectAll" title="Alle auswählen oder abwählen" onchange="kiAuswahl(this.checked ? 'alle' : 'keine')"></th>
            <th>Marker</th><th>Wert</th><th>Datum</th><th>Labor</th><th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php
            $status_label = [
              'ok'             => ['Erkannt', '#0F6E56', '#E1F5EE'],
              'umgerechnet'    => ['Umgerechnet', '#0F6E56', '#E1F5EE'],
              'einheit_unklar' => ['Einheit unklar', '#A32D2D', '#FCEBEB'],
              'vollblut'       => ['Vollblut, kein Marker', '#A32D2D', '#FCEBEB'],
              'unplausibel'    => ['Unplausibel', '#A32D2D', '#FCEBEB'],
              'probe_pruefen'  => ['Serum oder Vollblut?', '#A32D2D', '#FCEBEB'],
              'unbekannt'      => ['Unbekannt', '#888', '#f0f0f0'],
            ];
            foreach ($extracted as $i => $item):
            $key    = $item['key'] ?? '';
            $known  = isset($marker_map[$key]);
            $label  = $known ? $marker_map[$key]['label'] : $key;
            $unit   = $known ? $marker_map[$key]['unit']  : ($item['unit'] ?? '');
            $st     = $item['status'] ?? ($known ? 'ok' : 'unbekannt');
            $pre    = ($st === 'ok' || $st === 'umgerechnet');
            $sl     = $status_label[$st] ?? $status_label['unbekannt'];
          ?>
          <tr class="ki-zeile<?= $pre ? ' gewaehlt' : '' ?>" data-rot="<?= $pre ? '0' : '1' ?>">
            <td><label class="rc-feld" title="Wert übernehmen"><input type="checkbox" name="save[<?= $i ?>]" class="rc" onchange="kiAuswahlZaehlen()" <?= $pre ? 'checked' : '' ?>></label><div class="ki-hinweis"></div></td>
            <td>
              <strong><?= htmlspecialchars($label) ?></strong>
              <div style="font-size:11px;color:#aaa"><?= htmlspecialchars($unit) ?></div>
              <?php if ($st !== 'ok'): ?>
                <div style="font-size:11px;color:#888">Befund: <?= htmlspecialchars((string)($item['value_original'] ?? '')) ?> <?= htmlspecialchars((string)($item['unit_original'] ?? '')) ?></div>
              <?php endif; ?>
              <input type="hidden" name="keys[<?= $i ?>]" value="<?= htmlspecialchars($key) ?>">
              <input type="hidden" name="units[<?= $i ?>]" value="<?= htmlspecialchars((string)($item['unit_original'] ?? '')) ?>">
              <input type="hidden" name="originals[<?= $i ?>]" value="<?= htmlspecialchars((string)($item['value_original'] ?? '')) ?>">
              <input type="hidden" name="st[<?= $i ?>]" value="<?= htmlspecialchars($st) ?>">
              <input type="hidden" name="kiwert[<?= $i ?>]" value="<?= htmlspecialchars((string)($item['value'] ?? '')) ?>">
            </td>
            <td><input type="number" step="0.001" name="values[<?= $i ?>]" value="<?= htmlspecialchars((string)($item['value'] ?? '')) ?>" style="width:90px"></td>
            <td><input type="date" name="dates[<?= $i ?>]" value="<?= htmlspecialchars($item['measured_at'] ?? date('Y-m-d')) ?>" style="width:140px"></td>
            <td><input type="text" name="labs[<?= $i ?>]" value="<?= htmlspecialchars($item['lab_name'] ?? '') ?>" placeholder="Labor" style="width:100px"></td>
            <td><span class="badge" style="background:<?= $sl[2] ?>;color:<?= $sl[1] ?>"><?= $sl[0] ?></span>
              <?php if (!$pre): ?>
                <label style="display:block;font-size:11px;color:#A32D2D;margin-top:4px;white-space:nowrap"><input type="checkbox" name="ok_rot[<?= $i ?>]" value="1" class="ok-rot"> geprüft</label>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="btns">
        <button type="submit" class="btn btn-primary">Ausgewählte speichern</button>
        <a href="?client=<?= htmlspecialchars($client_id) ?>&tab=pdf" class="btn-secondary">Abbrechen</a>
      </div>
    </form>
  </div>
  <?php endif; ?>
</div>

<!-- ══ TAB ARCHIV ══ -->
<div id="tab-archive" class="tab-content <?= $tab==='archive' ? 'active' : '' ?>">
  <div class="card">
    <h2>Gespeicherte Laborbefunde</h2>
    <?php if (empty($stored_pdfs)): ?>
      <p style="color:#aaa;font-size:13px">Noch keine PDFs gespeichert.</p>
    <?php else: ?>
      <?php foreach ($stored_pdfs as $path): ?>
        <?php $anz = werteAusDatei($values, basename($path)); ?>
        <div class="pdf-item">
    <span><?= preg_match('/\.(jpe?g|png|heic|heif)$/i', $path) ? '📷' : '📄' ?> <?= htmlspecialchars(basename($path)) ?>
      <?php if (preg_match('/\.(jpe?g|png|heic|heif)$/i', $path)): ?>
        <span style="font-size:10px;color:#8A5A0B;background:#FDF3E3;border-radius:4px;padding:1px 6px;margin-left:4px">Foto-Befund, Werte genau prüfen</span>
      <?php endif; ?>
      <?php if ($anz > 0): ?>
        <span style="display:block;font-size:11px;color:#1D9E75;margin-top:2px"><?= $anz ?> <?= $anz === 1 ? 'Wert' : 'Werte' ?> übernommen</span>
      <?php else: ?>
        <span style="display:block;font-size:11px;color:#BA7517;margin-top:2px">keine Werte übernommen</span>
      <?php endif; ?>
    </span>
    <div style="display:flex;gap:6px;align-items:flex-start">
        <a href="?client=<?= htmlspecialchars($client_id) ?>&tab=archive&download=<?= urlencode($path) ?>"
           class="btn-sm" target="_blank">Herunterladen</a>
        <form method="POST" style="display:inline">
            <input type="hidden" name="delete_pdf" value="<?= htmlspecialchars($path) ?>">
            <button type="submit" class="btn-sm btn-del" onclick="return confirm('Datei löschen?')">Löschen</button>
        </form>
    </div>
</div>
        
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
<!-- ══ TAB VERLAUF ══ -->
<div id="tab-verlauf" class="tab-content <?= $tab==='verlauf' ? 'active' : '' ?>">
  <div class="card">
    <h2>Blutwert-Verlauf</h2>
    <?php
    $pivot = [];
    $pivot_meta = [];
    $all_dates = [];
    foreach ($values as $v) {
        $m = $v['blood_marker_definitions'] ?? null;
        if (!$m) continue;
        $label = $m['label'];
        $date  = $v['measured_at'];
        $all_dates[$date] = true;
        $col = statusColor($v['value'], $m['range_min'], $m['range_max']);
        $pivot[$label][$date] = ['value' => $v['value'], 'col' => $col];
        if (!isset($pivot_meta[$label])) {
            $norm = formatRange($m['range_min'] ?? null, $m['range_max'] ?? null);
            $lay  = markerLayout($m['key'] ?? null, $m['sort_order'] ?? null);
            $pivot_meta[$label] = [
                'unit'   => $m['unit'] ?? '',
                'norm'   => $norm,
                'sort'   => [$lay['gruppe_nr'], $lay['pos'], $m['key'] ?? ''],
                'gruppe' => $lay['gruppe'],
                'panel'  => $lay['panel'],
            ];
        }
    }
    $dates = array_keys($all_dates);
    sort($dates);
    uksort($pivot, function($a, $b) use ($pivot_meta) {
        return ($pivot_meta[$a]['sort'] ?? [999, 9999, '']) <=> ($pivot_meta[$b]['sort'] ?? [999, 9999, '']);
    });
    ?>
    <?php if (empty($pivot)): ?>
      <p style="color:#aaa;font-size:13px">Noch keine Blutwerte vorhanden.</p>
    <?php else: ?>
    <div style="overflow-x:auto">
      <table style="min-width:520px">
        <thead>
          <tr>
            <th style="position:sticky;left:0;background:#fff">Marker</th>
            <th>Einheit</th>
            <th>Normbereich</th>
            <?php foreach ($dates as $d): ?>
              <th style="text-align:right"><?= date('d.m.y', strtotime($d)) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php $pivot_gruppe = null; foreach ($pivot as $label => $row): ?>
          <?php if ($pivot_meta[$label]['gruppe'] !== $pivot_gruppe): $pivot_gruppe = $pivot_meta[$label]['gruppe']; ?>
          <tr class="gruppe-zeile">
            <td colspan="<?= 3 + count($dates) ?>" style="position:sticky;left:0"><?= htmlspecialchars($pivot_gruppe) ?></td>
          </tr>
          <?php endif; ?>
          <tr>
            <td style="position:sticky;left:0;background:#fff;font-weight:600"><?= htmlspecialchars($label) ?> <?= markerPanelBadge($pivot_meta[$label]['panel']) ?></td>
            <td style="color:#aaa;font-size:12px"><?= htmlspecialchars($pivot_meta[$label]['unit']) ?></td>
            <td style="color:#aaa;font-size:12px"><?= htmlspecialchars($pivot_meta[$label]['norm']) ?></td>
            <?php foreach ($dates as $d): ?>
              <?php if (isset($row[$d])): ?>
                <td style="text-align:right;font-weight:700;color:<?= $row[$d]['col'] ?>"><?= htmlspecialchars($row[$d]['value']) ?></td>
              <?php else: ?>
                <td style="text-align:right;color:#ccc">–</td>
              <?php endif; ?>
            <?php endforeach; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php else: ?>
<div class="card" style="color:#888;text-align:center;padding:40px">Bitte oben einen Kunden wählen.</div>
<?php endif; ?>

</div>
<script>
function switchTab(t) {
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
  document.querySelector('.tab-btn[onclick="switchTab(\''+t+'\')"]').classList.add('active');
  document.getElementById('tab-'+t).classList.add('active');
}
function saveBloodNote() {
  const btn  = document.getElementById('bloodNoteSaveBtn');
  const ta   = document.getElementById('bloodNoteNewTA');
  const text = ta.value.trim();
  if (!text) return;
  btn.textContent = 'Speichert…';
  btn.disabled    = true;
  fetch('save_blood_note.php', {
    method:  'POST',
    headers: {'Content-Type': 'application/json'},
    body:    JSON.stringify({client_id: '<?= addslashes($client_id) ?>', note_text: text})
  })
  .then(r => r.json())
  .then(d => {
    if (d.ok) {
      if (window.wbEntwurfLoeschen) wbEntwurfLoeschen('bloodNoteNewTA');
      location.reload();
    } else {
      btn.textContent = 'Fehler!';
      btn.disabled = false;
    }
  })
  .catch(() => {
    btn.textContent = 'Fehler!';
    btn.disabled = false;
  });
}

async function deleteBloodNote(id) {
  if (!confirm('Eintrag wirklich löschen?')) return;
  const r = await fetch('delete_blood_note.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({note_id: id})
  });
  const d = await r.json();
  if (d.ok) {
    document.getElementById('bnentry-' + id).remove();
  } else {
    alert('Fehler beim Löschen');
  }
}

function editBloodNote(id) {
  const box   = document.getElementById('bnbox-' + id);
  const entry = document.getElementById('bnentry-' + id);
  const more  = entry.querySelector('.cn-more');

  box.style.display = 'none';
  if (more) more.style.display = 'none';

  const ta = document.createElement('textarea');
  ta.className = 'notes-ta';
  ta.rows = 4;
  ta.id = 'bnedit-' + id;
  ta.value = box.dataset.raw;
  ta.style.cssText = 'width:100%;border:1px solid #ddd;border-radius:8px;padding:10px;font-size:14px;font-family:inherit';
  entry.appendChild(ta);

  const saveBtn = document.createElement('button');
  saveBtn.className = 'btn btn-primary';
  saveBtn.style.cssText = 'font-size:12px;margin-top:6px;margin-right:6px';
  saveBtn.textContent = 'Speichern';
  saveBtn.onclick = () => saveBloodNoteEdit(id);
  entry.appendChild(saveBtn);

  const cancelBtn = document.createElement('button');
  cancelBtn.className = 'btn-secondary';
  cancelBtn.style.cssText = 'font-size:12px;margin-top:6px';
  cancelBtn.textContent = 'Abbrechen';
  cancelBtn.onclick = () => location.reload();
  entry.appendChild(cancelBtn);
}

async function saveBloodNoteEdit(id) {
  const ta = document.getElementById('bnedit-' + id);
  const text = ta.value.trim();
  if (!text) return;
  const r = await fetch('edit_blood_note.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({note_id: id, note_text: text})
  });
  const d = await r.json();
  if (d.ok) {
    location.reload();
  } else {
    alert('Fehler beim Speichern');
  }
}

function toggleOlderBloodNotes(btn) {
  const el = document.getElementById('olderBloodNotes');
  const hidden = el.style.display === 'none';
  el.style.display = hidden ? 'block' : 'none';
  btn.textContent = hidden
    ? 'Ältere Einträge ausblenden'
    : btn.textContent.replace('ausblenden', 'anzeigen');
}

function toggleBloodNoteBox(link) {
  const box = document.getElementById(link.dataset.for);
  const isClamped = box.classList.contains('clamped');
  box.classList.toggle('clamped', !isClamped);
  link.textContent = isClamped ? 'weniger' : 'mehr';
}


function filterCat(cat, btn) {
  document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('#valTable tbody tr[data-cat]').forEach(row => {
    row.style.display = (cat === 'Alle' || row.dataset.cat === cat) ? '' : 'none';
  });
}

function fileSelected(input) {
  if (input.files[0]) {
    document.getElementById('fileName').textContent = input.files[0].name;
    document.getElementById('resetBtn').style.display = 'inline-block';
  }
}

function resetFile() {
  document.getElementById('pdfInput').value = '';
  document.getElementById('fileName').textContent = 'PDF hier ablegen oder klicken zum Auswählen';
  document.getElementById('resetBtn').style.display = 'none';
}

function startAnalyse() {
  if (!document.getElementById('pdfInput').files[0]) {
    alert('Bitte zuerst eine PDF-Datei auswählen.');
    return;
  }
  document.getElementById('dropZone').style.display  = 'none';
  document.getElementById('resetBtn').style.display  = 'none';
  document.querySelector('#pdfForm .btns').style.display = 'none';
  document.getElementById('loading').style.display   = 'block';
  document.getElementById('pdfForm').submit();
}

// Drag & Drop
const dz = document.getElementById('dropZone');
if (dz) {
  ['dragenter','dragover'].forEach(e => dz.addEventListener(e, ev => {
    ev.preventDefault(); ev.stopPropagation();
    dz.style.borderColor = '#1D9E75';
    dz.style.background  = '#f0fdf8';
  }));
  ['dragleave','drop'].forEach(e => dz.addEventListener(e, ev => {
    ev.preventDefault(); ev.stopPropagation();
    dz.style.borderColor = '#ddd';
    dz.style.background  = '';
  }));
  dz.addEventListener('drop', ev => {
    const file = ev.dataTransfer.files[0];
    const allowed = ['application/pdf','image/jpeg','image/png','image/heic','image/heif'];
if (!file || !allowed.includes(file.type)) {
    document.getElementById('fileName').textContent = 'Nur PDF oder Bild-Dateien erlaubt.';
      return;
    }
    const dt = new DataTransfer();
    dt.items.add(file);
    document.getElementById('pdfInput').files = dt.files;
    document.getElementById('fileName').textContent = file.name;
    document.getElementById('resetBtn').style.display = 'inline-block';
  });
}
</script>
<?php autosaveJP($client_id ?? '', [], ['bloodNoteNewTA'], [['prefix' => 'bnedit-', 'url' => 'edit_blood_note.php']]); // Trello #32 ?>

<script>
// KI-Import: Auswahl aller erkannten Werte (Trello #31, KADENZ 29.11.2026)
function kiAuswahl(modus) {
  document.querySelectorAll('.rc').forEach(function (c) {
    var rot = c.closest('tr') && c.closest('tr').dataset.rot === '1';
    c.checked = (modus === 'alle') || (modus === 'gruen' && !rot);
  });
  kiAuswahlZaehlen();
}
function kiAuswahlZaehlen() {
  var alle = document.querySelectorAll('.rc');
  if (!alle.length) return;
  var an = 0, rotAn = 0;
  alle.forEach(function (c) {
    var zeile = c.closest('tr');
    if (zeile) zeile.classList.toggle('gewaehlt', c.checked);   // Auswahl farbig hervorheben (Prio B)
    if (c.checked) { an++; if (zeile && zeile.dataset.rot === '1') rotAn++; }
  });
  var kopf = document.getElementById('selectAll');
  if (kopf) { kopf.checked = an === alle.length; kopf.indeterminate = an > 0 && an < alle.length; }
  var z = document.getElementById('kiAuswahlZahl');
  if (z) z.textContent = an + ' von ' + alle.length + ' ausgewählt';
  var w = document.getElementById('kiAuswahlWarnung');
  if (w) {
    w.style.display = rotAn ? 'block' : 'none';
    w.textContent = rotAn ? (rotAn === 1 ? '1 rot markierter Wert ist ausgewählt.' : rotAn + ' rot markierte Werte sind ausgewählt.') +
      ' Bitte Wert und Einheit vor dem Speichern mit dem Befund abgleichen.' : '';
  }
}
document.addEventListener('DOMContentLoaded', kiAuswahlZaehlen);

// Rot markierte Zeilen nur mit korrigiertem Wert oder Haken "geprüft" speichern (Trello HCFY3zgo, KADENZ 11.12.2026)
function kiVorSpeichern(form) {
  var offen = [];
  form.querySelectorAll('tr.ki-zeile').forEach(function (z) {
    if (z.dataset.rot !== '1') return;
    var rc = z.querySelector('.rc'), ok = z.querySelector('.ok-rot');
    var wert = z.querySelector('input[name^="values["]'), ki = z.querySelector('input[name^="kiwert["]');
    if (!rc || !rc.checked || (ok && ok.checked)) return;
    if (wert && ki && String(parseFloat(wert.value)) !== String(parseFloat(ki.value))) return;
    var name = z.querySelector('strong');
    offen.push(name ? name.textContent.trim() : '?');
  });
  var w = document.getElementById('kiAuswahlWarnung');
  if (offen.length) {
    if (w) {
      w.style.display = 'block';
      w.textContent = 'Nicht gespeichert. Diese rot markierten Werte bitte mit dem Befund abgleichen, '
        + 'dann den Wert korrigieren oder "geprüft" ankreuzen: ' + offen.join(', ');
      w.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    return false;
  }
  var b = form.querySelector('button[type=submit]');
  if (b) { b.disabled = true; b.textContent = 'Wird gespeichert …'; }
  return true;
}
</script>
</body>
</html>
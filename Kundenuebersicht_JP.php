<?php
date_default_timezone_set('Europe/Berlin');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/system_hinweise.php';
require_once __DIR__ . '/hubspot_notes.php';
require_once __DIR__ . '/programme_jp.php';
require_once __DIR__ . '/autosave_jp.php';

$GLOBALS['db_fehler'] = '';

function sb(string $path): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ]);
    $r    = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($r === false || $cerr !== '') {
        $GLOBALS['db_fehler'] = 'Die Datenbank ist gerade nicht erreichbar (' . $cerr . ').';
        return [];
    }
    if ($code >= 400) {
        $GLOBALS['db_fehler'] = 'Die Datenbank hat die Anfrage abgelehnt (Status ' . $code . ').';
        return [];
    }
    $data = json_decode($r, true);
    if (!is_array($data)) {
        $GLOBALS['db_fehler'] = 'Die Antwort der Datenbank war nicht lesbar.';
        return [];
    }
    return $data;
}
function sbPatch(string $path, array $body): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ]);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode($r, true) ?? [];
}
// Faellige Kuendigungen anwenden (Trello #37). Fehler werden ignoriert, die Seite laedt trotzdem.
function sbRpcStill(string $fn): void {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/rpc/' . $fn);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, '{}');
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ]);
    curl_exec($ch);
    curl_close($ch);
}
function initials(string $n): string {
    $p = explode(' ', trim($n));
    return strtoupper(substr($p[0],0,1) . (isset($p[1]) ? substr($p[1],0,1) : ''));
}

// Programme und Farben: programme_jp.php (KADENZ 29.11.2026, Trello #28)

function programFarbe(?string $p): string {
    $liste = programme();
    if ($p !== null && isset($liste[$p])) return $liste[$p];
    return '#C9C9C9';
}

function getAge(?string $bd): string {
    if (!$bd) return '';
    return (new DateTime())->diff(new DateTime($bd))->y . ' Jahre';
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

function statusColor($v, $min, $max): string {
  if ($min !== null && $v < $min) return '#E24B4A';
  if ($max !== null && $v > $max) return '#E24B4A';
  return '#1D9E75';
}

function optimalColor($v, $min, $max): string {
  if ($min !== null && $v < $min) return '#BA7517';
  if ($max !== null && $v > $max) return '#BA7517';
  return '#1D9E75';
}

function genderKey(?string $g): string {
  // Unempfindlich gegen Schreibweise und Leerzeichen, damit ein Eintrag
  // wie "Weiblich" oder "W" nicht durchfaellt (A20)
  $g = trim((string)$g);
  if ($g === '') return '';
  $g = function_exists('mb_strtolower') ? mb_strtolower($g, 'UTF-8') : strtolower($g);
  if ($g === 'männlich' || $g === 'maennlich' || $g === 'mann' || $g === 'm') return 'm';
  if ($g === 'weiblich' || $g === 'frau' || $g === 'w') return 'w';
  return '';
}

function findOptimal(string $label, string $genderKey, array $map, string $actualUnit = ''): ?array {
  $entry = null;
  if (isset($map[$label][$genderKey])) $entry = $map[$label][$genderKey];
  elseif (isset($map[$label][''])) $entry = $map[$label][''];
  if (!$entry) return null;
  // Sicherheits-Check: nur anzeigen, wenn Einheiten exakt übereinstimmen
  if (strcasecmp(trim($entry['unit'] ?? ''), trim($actualUnit)) !== 0) return null;
  return $entry;
}

// Automatische Formatierung für Notiz-Anzeigen: "-"/"*"/"•"-Zeilen werden zu echten Aufzählungspunkten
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

// Onboarding-Antwort zu einem question_key aus dem geladenen Array finden
function findOnboardingAnswer(array $answers, string $key) {
    foreach ($answers as $a) {
        if ($a['question_key'] === $key) return $a;
    }
    return null;
}

$client_id = $_GET['client'] ?? '';

// ── HubSpot-Notiz aktualisieren ──
if (($_POST['action'] ?? '') === 'refresh_hubspot' && $client_id) {
    $deal = sb('clients?id=eq.' . urlencode($client_id) . '&select=hubspot_deal_id&limit=1');
    $deal_id = $deal[0]['hubspot_deal_id'] ?? '';
    if ($deal_id) {
        $note = getHubspotBesonderheiten($deal_id);
        sbPatch('clients?id=eq.' . urlencode($client_id), ['hubspot_notes' => $note]);
    }
    header('Location: ?client=' . urlencode($client_id));
    exit;
}

// ── Daten laden ──────────────────────────────────────────────
sbRpcStill('kadenz_kuendigungen_anwenden');
$clients   = sb('clients?select=id,full_name,birthdate,lead_source,active,hubspot_deal_id,hubspot_notes,hubspot_notes_updated_at,coach_notes,start_date,ziele,ziele_updated_at,feld1_allgemein,feld2_unvertraeglichkeiten,feld3_gesundheit,feld4_medikamente,feld5_supplemente,feld1_edited,feld2_edited,feld3_edited,feld4_edited,feld5_edited,felder_split_at,gender,program,blutanalyse_inkl,gekuendigt_zum,program_vor_kuendigung&order=full_name');
$client    = null;
$bw_tiles  = [];
$bw_count  = 0;

if ($client_id) {
    foreach ($clients as $c) {
        if ($c['id'] === $client_id) { $client = $c; break; }
    }
    if ($client) {
        $all = sb('blood_values?client_id=eq.' . urlencode($client_id)
            . '&select=value,measured_at,blood_marker_definitions(key,label,unit,range_min,range_max)'
            . '&order=measured_at.desc&limit=200');
        foreach ($all as $i => $v) {
            if (isset($v['blood_marker_definitions'])) {
                $all[$i]['blood_marker_definitions'] = alpBereichNachAlter($v['blood_marker_definitions'], genderKey($client['gender'] ?? null), $client['birthdate'] ?? null, $v['measured_at'] ?? null);
            }
        }
        $seen = [];
        foreach ($all as $v) {
            $lbl = $v['blood_marker_definitions']['label'] ?? '';
            if ($lbl && !isset($seen[$lbl])) { $seen[$lbl] = $v; }
        }
        $bw_count = count($seen);
        $bw_tiles = array_slice(array_values($seen), 0, 6);

       // Abweichende Werte (außerhalb Referenzbereich) – aus ALLEN Markern
       $bw_abweichend = [];
       foreach ($seen as $v) {
           $m = $v['blood_marker_definitions'] ?? null;
           if (!$m) continue;
           $col = statusColor($v['value'], $m['range_min'] ?? null, $m['range_max'] ?? null);
           if ($col === '#E24B4A') { $bw_abweichend[] = $v; }
       }
   }
}

// ── Optimalwerte laden (für Anzeige neben den Blutwert-Kacheln) ──
$optimalsMap = [];
$optRows = sb('blood_value_optimals?select=parameter,target_min,target_max,unit,gender');
foreach ($optRows as $o) {
   $optimalsMap[$o['parameter']][$o['gender'] ?? ''] = [
       'min'  => $o['target_min'],
       'max'  => $o['target_max'],
       'unit' => $o['unit'],
   ];
}
$clientGenderKey = $client ? genderKey($client['gender'] ?? null) : '';

$palette = ['#534AB7','#1D9E75','#D85A30','#185FA5','#993556','#BA7517','#0F6E56','#A32D2D'];
$cidx    = 0;
foreach ($clients as $i => $c) { if ($c['id'] === $client_id) { $cidx = $i; break; } }
$accent  = $palette[$cidx % count($palette)];

// ── Feedback-Reports laden ───────────────────────────────────
$reports = [];
if ($client) {
    $reports = sb('client_reports?client_id=eq.' . urlencode($client_id)
        . '&select=id,report_date,report_text,created_by&order=report_date.desc&limit=10');
}

$coaching_notes = [];
if ($client) {
    $coaching_notes = sb('coaching_notes?client_id=eq.' . urlencode($client_id)
        . '&select=id,created_at,note_text,edited_at&order=created_at.desc&limit=100');
}

$cgm_notes = [];
if ($client) {
    $cgm_notes = sb('cgm_notes?client_id=eq.' . urlencode($client_id)
        . '&select=id,created_at,note_text,edited_at&order=created_at.desc&limit=100');
}

$onboarding_answers = [];
if ($client) {
    $onboarding_answers = sb('client_onboarding_answers?client_id=eq.' . urlencode($client_id)
        . '&select=question_key,structured_value,structured_synced_at,manual_value,manual_edited_at,manual_edited_by');
}
$nem = $client ? findOnboardingAnswer($onboarding_answers, 'nahrungsergaenzungsmittel') : null;
$nem_value  = '';
$nem_source = '';
$nem_updated = null;
if ($nem) {
    if (!empty($nem['manual_value'])) {
        $nem_value   = $nem['manual_value'];
        $nem_source  = 'manuell';
        $nem_updated = $nem['manual_edited_at'];
    } elseif (!empty($nem['structured_value'])) {
        $nem_value   = $nem['structured_value'];
        $nem_source  = 'Typeform';
        $nem_updated = $nem['structured_synced_at'];
    }
}

// ── Strukturierte Nahrungsergaenzung (A5) ──────────────────────
// Katalog wird immer geladen, damit die Auswahlliste steht.
// client_supplemente haelt die aufgeloeste Fassung, die Onboarding-Antwort
// oben bleibt als Rohantwort und Herkunftsnachweis unveraendert bestehen.
$supp_katalog = sb('supplement_katalog?aktiv=eq.true&select=id,name,einheit,kategorie,einnahme_hinweis,interne_notiz&order=name');
if (!is_array($supp_katalog)) $supp_katalog = [];

$supp_letzter_plan = null;
if ($client) {
    $fehler_vorher = isset($GLOBALS['db_fehler']) ? $GLOBALS['db_fehler'] : null;
    $lp = sb('client_supplement_plaene?client_id=eq.' . urlencode($client_id)
        . '&select=id,erstellt_am&order=erstellt_am.desc&limit=1');
    if (is_array($lp) && count($lp) > 0) $supp_letzter_plan = $lp[0];
    if (isset($GLOBALS['db_fehler'])) $GLOBALS['db_fehler'] = $fehler_vorher;
}

$supp_eintraege = [];
if ($client) {
    $supp_eintraege = sb('client_supplemente?client_id=eq.' . urlencode($client_id)
        . '&select=id,katalog_id,praeparat_freitext,menge,einheit,dosierung_text,einnahme_zeitpunkt,status,beginn,ende,quelle,updated_at'
        . '&order=status.asc,beginn.desc');
    if (!is_array($supp_eintraege)) $supp_eintraege = [];
}

// Verlauf je Eintrag, aelteste zuerst, damit die Chronik von oben nach unten liest
$supp_verlauf = [];
if ($client) {
    $rohVerlauf = sb('client_supplement_verlauf?client_id=eq.' . urlencode($client_id)
        . '&select=client_supplement_id,aktion,menge_alt,einheit_alt,dosierung_alt,menge_neu,einheit_neu,dosierung_neu,kommentar,geaendert_am'
        . '&order=geaendert_am.asc');
    if (is_array($rohVerlauf)) {
        foreach ($rohVerlauf as $z) {
            $supp_verlauf[$z['client_supplement_id']][] = $z;
        }
    }
}

$katalog_namen = [];
$katalog_notiz = [];
foreach ($supp_katalog as $k) {
    $katalog_namen[$k['id']] = $k['name'];
    $katalog_notiz[$k['id']] = isset($k['interne_notiz']) ? (string)$k['interne_notiz'] : '';
}

// Ereignis als Satz, damit die Chronik ohne Spaltenkopf lesbar bleibt
function suppEreignis(array $z): string {
    $altText = '';
    if ($z['menge_alt'] !== null && $z['menge_alt'] !== '') {
        $altText = rtrim(rtrim(number_format((float)$z['menge_alt'], 2, ',', '.'), '0'), ',')
                 . (empty($z['einheit_alt']) ? '' : ' ' . $z['einheit_alt']);
    } elseif (!empty($z['dosierung_alt'])) {
        $altText = $z['dosierung_alt'];
    }
    $neuText = '';
    if ($z['menge_neu'] !== null && $z['menge_neu'] !== '') {
        $neuText = rtrim(rtrim(number_format((float)$z['menge_neu'], 2, ',', '.'), '0'), ',')
                 . (empty($z['einheit_neu']) ? '' : ' ' . $z['einheit_neu']);
    } elseif (!empty($z['dosierung_neu'])) {
        $neuText = $z['dosierung_neu'];
    }

    switch ($z['aktion']) {
        case 'begonnen':
            return 'Einnahme begonnen' . ($neuText === '' ? '' : ' mit ' . $neuText);
        case 'dosis_geaendert':
            if ($altText !== '' && $neuText !== '') return 'Dosierung geändert von ' . $altText . ' auf ' . $neuText;
            if ($neuText !== '') return 'Dosierung geändert auf ' . $neuText;
            return 'Dosierung geändert';
        case 'pausiert':     return 'Einnahme pausiert';
        case 'fortgesetzt':  return 'Einnahme fortgesetzt';
        case 'beendet':      return 'Einnahme beendet';
        case 'korrigiert':   return 'Angaben korrigiert';
    }
    return $z['aktion'];
}

function suppName(array $e, array $namen): string {
    if (!empty($e['katalog_id']) && isset($namen[$e['katalog_id']])) return $namen[$e['katalog_id']];
    if (!empty($e['praeparat_freitext'])) return $e['praeparat_freitext'];
    return 'ohne Namen';
}

// Zaehlt, wie oft ein Praeparat beim Klienten aktiv oder pausiert eingetragen ist
function suppMehrfach(array $eintraege): array {
    $zaehler = [];
    foreach ($eintraege as $e) {
        if ($e['status'] === 'beendet') continue;
        $schl = !empty($e['katalog_id'])
              ? 'k:' . $e['katalog_id']
              : 'f:' . mb_strtolower(trim((string)($e['praeparat_freitext'] ?? '')), 'UTF-8');
        if ($schl === 'f:') continue;
        $zaehler[$schl] = isset($zaehler[$schl]) ? $zaehler[$schl] + 1 : 1;
    }
    return $zaehler;
}

function suppSchluessel(array $e): string {
    if (!empty($e['katalog_id'])) return 'k:' . $e['katalog_id'];
    return 'f:' . mb_strtolower(trim((string)($e['praeparat_freitext'] ?? '')), 'UTF-8');
}

function suppDosis(array $e): string {
    if ($e['menge'] !== null && $e['menge'] !== '') {
        $m = rtrim(rtrim(number_format((float)$e['menge'], 2, ',', '.'), '0'), ',');
        return $m . (empty($e['einheit']) ? '' : ' ' . $e['einheit']);
    }
    return !empty($e['dosierung_text']) ? $e['dosierung_text'] : '';
}

$document_count = 0;
if ($client) {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/list/kundendokumente');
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
    if (is_array($res)) {
      $document_count = count(array_filter($res, function($f) { return !empty($f['name']); }));
    }
}

$modules = [
    ['label'=>'Blutwerte',   'icon'=>'🩸', 'color'=>'#E24B4A', 'on'=>true],
    ['label'=>'Oura Ring',   'icon'=>'💤', 'color'=>'#534AB7', 'on'=>true],
    ['label'=>'Whoop',       'icon'=>'💪', 'color'=>'#1D9E75', 'on'=>false],
    ['label'=>'CGM Glukose', 'icon'=>'📈', 'color'=>'#BA7517', 'on'=>true],
    ['label'=>'Garmin',      'icon'=>'⌚', 'color'=>'#185FA5', 'on'=>false],
    ['label'=>'KI-Analyse',  'icon'=>'🤖', 'color'=>'#993556', 'on'=>false],
];
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>JETZT Performance</title>

<style>
*{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%}
body{font-family:system-ui,sans-serif;font-size:14px;color:#1a1a1a;background:#f5f5f3;display:flex;flex-direction:column}
.layout{display:flex;flex:1;height:100vh;overflow:hidden}

/* Sidebar */
.sb{width:260px;background:#fff;border-right:1px solid #eee;display:flex;flex-direction:column;flex-shrink:0}
.sb-head{padding:16px 14px 10px;border-bottom:1px solid #eee}
.sb-title{font-weight:700;font-size:15px;margin-bottom:10px}
.sb-search{width:100%;padding:7px 10px;border-radius:8px;border:1px solid #ddd;font-size:13px;background:#f5f5f3}
.sb-search:focus{outline:2px solid #1D9E75;border-color:transparent}
.sb-filter{display:flex;gap:4px;margin-top:8px}
.sf-pill{flex:1;padding:5px 0;border-radius:6px;border:1px solid #ddd;background:#fff;font-size:11px;font-weight:600;color:#888;cursor:pointer}
.sf-pill.on{background:#1D9E75;color:#fff;border-color:#1D9E75}
.sf-count{opacity:.7;font-weight:400}
.sb-list{flex:1;overflow-y:auto}
.ci{display:flex;align-items:center;gap:10px;padding:10px 14px;border-bottom:1px solid #f5f5f5;text-decoration:none;color:inherit;transition:background .1s}
.ci:hover{background:#f9f9f7}
.ci.active{background:#f0fdf8;border-left:3px solid #1D9E75}
.ci-hidden-default{display:none}
.av{width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}
.cn{font-weight:500;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cs{font-size:11px;color:#aaa;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ba{display:inline-block;background:#E1F5EE;color:#0F6E56;border-radius:4px;padding:1px 6px;font-size:10px;font-weight:600}
.bi{display:inline-block;background:#f0f0f0;color:#888;border-radius:4px;padding:1px 6px;font-size:10px}

/* Main */
.main{flex:1;overflow-y:auto;padding:24px}
.empty{display:flex;flex-direction:column;align-items:center;justify-content:center;height:100%;color:#bbb;gap:8px}
.empty span{font-size:36px}

/* Header */
.ch{background:#fff;border-radius:12px;border:1px solid #eee;padding:20px;margin-bottom:20px;display:flex;align-items:center;gap:16px;flex-wrap:wrap}
.av-lg{width:56px;height:56px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:700;flex-shrink:0}
.ch-name{font-size:20px;font-weight:700;margin-bottom:4px}
.ch-meta{font-size:13px;color:#888}
.ch-actions{display:flex;gap:8px;flex-wrap:wrap;margin-left:auto}
/* Fixierter Kundenname beim Scrollen (Trello FVIaJhVA, Fabi 15.12.2026: Verwechslung bei zwei offenen Fenstern) */
.ch-fix{position:fixed;top:0;z-index:60;display:none;align-items:center;gap:10px;background:#fff;border-bottom:1px solid #eee;box-shadow:0 2px 8px rgba(0,0,0,.08);padding:8px 24px;box-sizing:border-box}
.ch-fix.an{display:flex}
.ch-fix .av-sm{width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0}
.ch-fix-name{font-size:15px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ch-fix-prog{font-size:12px;color:#888;white-space:nowrap}

/* Buttons */
.btn{padding:7px 16px;border-radius:8px;border:none;font-size:13px;cursor:pointer;font-weight:500;text-decoration:none;display:inline-block}
.btn-p{background:#1D9E75;color:#fff}
.btn-p:hover{background:#188f68}
.btn-o{background:transparent;color:#555;border:1px solid #ddd}
.btn-o:hover{background:#f5f5f3}

/* Sections */
.sec-label{font-size:11px;color:#aaa;font-weight:600;letter-spacing:.06em;text-transform:uppercase;margin-bottom:10px}
.card{background:#fff;border-radius:12px;border:1px solid #eee;padding:18px;margin-bottom:16px}
.card h2{font-size:14px;font-weight:600;margin-bottom:14px}

/* Modules */
.mod-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin-bottom:20px}
.mod{background:#fff;border-radius:10px;border:1px solid #eee;padding:14px 16px;text-decoration:none;color:inherit;transition:border-color .15s;display:block}
.mod.on:hover{border-color:#1D9E75;cursor:pointer}
.mod.off{opacity:.45;cursor:default}
.mod-icon{font-size:22px;margin-bottom:6px}
.mod-label{font-weight:600;font-size:13px}
.mod-sub{font-size:11px;margin-top:3px}

/* Blutwert-Kacheln */
.bw-grid{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
.bw-tile{background:#f9f9f7;border-radius:8px;padding:10px 14px;min-width:100px;border-left:3px solid #ddd}
.bw-lbl{font-size:11px;color:#888;margin-bottom:2px}
.bw-val{font-size:17px;font-weight:700}
.bw-unit{font-size:10px;color:#aaa}
.bw-date{font-size:10px;color:#ccc;margin-top:1px}
.bw-optimal{font-size:10px;font-weight:600;margin-top:3px}

/* Notizen */
.notes-ta{width:100%;border:1px solid #eee;border-radius:8px;padding:10px;font-size:13px;font-family:inherit;resize:vertical;background:#f9f9f7;color:#1a1a1a}
.cn-entry{margin-bottom:14px}
.cn-date{font-size:11px;color:#aaa;font-weight:600;margin-bottom:4px}
.cn-box{background:#f9f9f7;border-radius:8px;padding:10px 12px;font-size:13px;line-height:1.5;color:#333}
.cn-list{margin:0 0 6px 18px;padding:0}
.cn-list li{margin-bottom:2px}
.cn-line{margin-bottom:2px}
.cn-para-space{height:6px}
.cn-box.clamped{max-height:7.6em;overflow:hidden}
.cn-more{font-size:12px;color:#1D9E75;cursor:pointer;margin-top:4px;display:inline-block}

@media(max-width:640px){.sb{width:200px}.ch{flex-direction:column;align-items:flex-start}.ch-actions{margin-left:0}}
</style>
</head>
<body>
<?php if ($GLOBALS['db_fehler']): ?>
<div style="background:#FCEBEB;color:#A32D2D;border:1px solid #f5c2c2;border-radius:8px;padding:12px 16px;margin:12px;font-size:14px">
  <strong>Achtung: Diese Ansicht ist unvollständig.</strong>
  <?= htmlspecialchars($GLOBALS['db_fehler']) ?>
  Bitte die Seite neu laden. Bleibt der Hinweis stehen, bitte Martin Bescheid geben und keine Werte eintragen.
</div>
<?php endif; ?>
<div style="margin:12px"><?php hinweisBanner('ki_guthaben'); ?></div>
<a href="kunde_neu.php" class="btn btn-p">Neuen Kunden anlegen</a>
<div class="layout">

<!-- Sidebar -->
<div class="sb">
  <div class="sb-head">
    <div class="sb-title">JETZT Performance</div>
    <input class="sb-search" type="text" placeholder="Kunde suchen…" oninput="filterList()">
    <div class="sb-filter" id="statusFilter">
      <button type="button" class="sf-pill" data-status="active" onclick="setStatusFilter('active')">Aktiv <span class="sf-count" id="cnt-active"></span></button>
      <button type="button" class="sf-pill" data-status="inactive" onclick="setStatusFilter('inactive')">Inaktiv <span class="sf-count" id="cnt-inactive"></span></button>
      <button type="button" class="sf-pill" data-status="all" onclick="setStatusFilter('all')">Alle <span class="sf-count" id="cnt-all"></span></button>
    </div>
  </div>
  <div class="sb-list" id="list">
    <?php foreach ($clients as $i => $c):
      $col  = $palette[$i % count($palette)];
      $ini  = initials($c['full_name']);
      $act  = $c['active'];
    ?>
   <a href="?client=<?= urlencode($c['id']) ?>"
       class="ci <?= $c['id']===$client_id?'active':'' ?> <?= $act ? '' : 'ci-hidden-default' ?>"
       data-n="<?= htmlspecialchars(strtolower($c['full_name'])) ?>"
       data-active="<?= $act ? '1' : '0' ?>">
      <div class="av" style="background:<?= $col ?>22;color:<?= $col ?>"><?= $ini ?></div>
      <div style="flex:1;min-width:0">
        <div class="cn"><?= htmlspecialchars($c['full_name']) ?></div>
        <div class="cs">
          <?= $act ? '<span class="ba">Aktiv</span>' : '<span class="bi">Inaktiv</span>' ?>
          <?php if (!empty($c['gekuendigt_zum'])): // Trello #37: Kuendigung in der Liste sichtbar
            $kVorbei = $c['gekuendigt_zum'] <= date('Y-m-d'); ?>
            <span style="font-size:10px;font-weight:600;border-radius:4px;padding:1px 6px;margin-left:3px;
                         color:<?= $kVorbei ? '#555' : '#A32D2D' ?>;background:<?= $kVorbei ? '#E5E5E5' : '#FCE8E8' ?>"
                  title="<?= $kVorbei ? 'Vertrag beendet' : 'Gekündigt zum' ?> <?= date('d.m.Y', strtotime($c['gekuendigt_zum'])) ?>"><?= $kVorbei ? 'beendet' : 'gekündigt' ?></span>
          <?php endif; ?>
          <?php if ($c['lead_source']): ?> · <?= htmlspecialchars($c['lead_source']) ?><?php endif; ?>
        </div>
      </div>
    </a>
    <?php endforeach; ?>
  </div>
</div>

<!-- Main -->
<div class="main">
<?php if (!$client): ?>
  <div class="empty"><span>👈</span><div>Kunden aus der Liste wählen</div></div>
<?php else: ?>

  <!-- Fixierter Kundenname (erscheint, sobald der Kundenheader aus dem Bild scrollt) -->
  <div class="ch-fix" id="chFix" aria-hidden="true">
    <div class="av-sm" style="background:<?= $accent ?>22;color:<?= $accent ?>"><?= initials($client['full_name']) ?></div>
    <span class="ch-fix-name"><?= htmlspecialchars($client['full_name']) ?></span>
    <?php if (!empty($client['program'])): ?><span class="ch-fix-prog">· <?= htmlspecialchars($client['program']) ?></span><?php endif; ?>
  </div>

  <!-- Kundenheader -->
  <div class="ch">
    <div class="av-lg" style="background:<?= $accent ?>22;color:<?= $accent ?>">
      <?= initials($client['full_name']) ?>
    </div>
    <div>
      <div class="ch-name"><?= htmlspecialchars($client['full_name']) ?></div>
      <div class="ch-meta">
        <?php if ($client['birthdate']): ?>
          Jg. <?= date('Y', strtotime($client['birthdate'])) ?> · <?= getAge($client['birthdate']) ?> ·
        <?php endif; ?>
        <?= $client['active']
          ? '<span style="color:#1D9E75;font-weight:500">Aktiv</span>'
          : '<span style="color:#aaa">Inaktiv</span>' ?>
        <?php if ($client['lead_source']): ?> · <?= htmlspecialchars($client['lead_source']) ?><?php endif; ?>
      </div>
      <div style="margin-top:7px">
        <select id="programSelect" onchange="saveProgram(this)"
          style="appearance:none;-webkit-appearance:none;padding:4px 14px;border-radius:999px;border:none;
                 cursor:pointer;font-size:12px;font-weight:600;font-family:inherit;color:#fff;
                 background:<?= programFarbe(isset($client['program']) ? $client['program'] : null) ?>">
          <option value=""<?= empty($client['program']) ? ' selected' : '' ?>>Programm wählen</option>
          <?php foreach (programme() as $pName => $pFarbe): ?>
            <option value="<?= htmlspecialchars($pName) ?>"<?= (isset($client['program']) && $client['program'] === $pName) ? ' selected' : '' ?>><?= htmlspecialchars($pName) ?></option>
          <?php endforeach; ?>
        </select>
        <span id="programMsg" style="font-size:12px;margin-left:7px;display:none"></span>
        <?php
          $blut = array_key_exists('blutanalyse_inkl', $client) ? $client['blutanalyse_inkl'] : null;
          $blutWert  = ($blut === true || $blut === 'true' || $blut === 't' || $blut === 1) ? 'ja'
                     : (($blut === false || $blut === 'false' || $blut === 'f' || $blut === 0) ? 'nein' : '');
          $blutFarbe = ($blutWert === 'ja') ? '#16A34A' : (($blutWert === 'nein') ? '#DC2626' : '#C9C9C9');
        ?>
        <select id="blutSelect" onchange="saveBlutanalyse(this)"
          style="appearance:none;-webkit-appearance:none;padding:4px 14px;border-radius:999px;border:none;margin-left:6px;
                 cursor:pointer;font-size:12px;font-weight:600;font-family:inherit;color:#fff;
                 background:<?= $blutFarbe ?>">
          <option value=""<?= $blutWert === '' ? ' selected' : '' ?>>Blutanalyse wählen</option>
          <option value="ja"<?= $blutWert === 'ja' ? ' selected' : '' ?>>Blutanalyse ja</option>
          <option value="nein"<?= $blutWert === 'nein' ? ' selected' : '' ?>>Blutanalyse nein</option>
        </select>
        <span id="blutMsg" style="font-size:12px;margin-left:7px;display:none"></span>
        <?php if (!empty($client['gekuendigt_zum'])):
          $kDat = date('d.m.Y', strtotime($client['gekuendigt_zum']));
          $kVorbei = $client['gekuendigt_zum'] <= date('Y-m-d'); ?>
          <span id="kuendigungPille" title="<?= !empty($client['program_vor_kuendigung']) ? 'Vorher: ' . htmlspecialchars($client['program_vor_kuendigung']) : '' ?>"
            style="display:inline-block;margin-left:6px;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:600;
                   color:<?= $kVorbei ? '#555' : '#A32D2D' ?>;background:<?= $kVorbei ? '#E5E5E5' : '#FCE8E8' ?>">
            <?= $kVorbei ? 'Vertrag beendet ' . $kDat : 'Gekündigt zum ' . $kDat ?>
          </span>
        <?php endif; ?>
      </div>
    </div>
    <div class="ch-actions">
      <div style="display:flex;align-items:center;gap:6px;margin-right:4px">
        <span style="font-size:11px;font-weight:600;color:#aaa;text-transform:uppercase;letter-spacing:.06em">Start</span>
        <input type="date" id="startDatumInput" value="<?= htmlspecialchars($client['start_date'] ?? '') ?>"
          style="padding:6px 10px;border-radius:8px;border:1px solid #ddd;font-size:13px;font-family:inherit">
        <button onclick="saveStartDatum()" class="btn btn-p" style="padding:6px 12px">Speichern</button>
        <span id="startDatumMsg" style="font-size:12px;color:#1D9E75;display:none">✓</span>
      </div>
      <div style="display:flex;align-items:center;gap:6px;margin-right:4px">
        <span style="font-size:11px;font-weight:600;color:#aaa;text-transform:uppercase;letter-spacing:.06em">Gekündigt zum</span>
        <input type="date" id="kuendigungInput" value="<?= htmlspecialchars($client['gekuendigt_zum'] ?? '') ?>"
          style="padding:6px 10px;border-radius:8px;border:1px solid #ddd;font-size:13px;font-family:inherit">
        <button onclick="saveKuendigung()" class="btn btn-o" style="padding:6px 12px">Speichern</button>
        <span id="kuendigungMsg" style="font-size:12px;color:#1D9E75;display:none">✓</span>
      </div>
      <a href="Blutwerte_JP.php?client=<?= urlencode($client_id) ?>" class="btn btn-p">+ Blutwert erfassen</a>
      <?php if ($client['hubspot_deal_id']): ?>
        <a href="https://app-eu1.hubspot.com/contacts/145446587/record/0-3/<?= htmlspecialchars($client['hubspot_deal_id']) ?>"
           target="_blank" class="btn btn-o">HubSpot öffnen</a>
      <?php endif; ?>
      <a href="/kunde_bearbeiten.php?client=<?= urlencode($client_id) ?>" class="btn btn-o">
  Bearbeiten
</a>
<button type="button" class="btn" 
  style="background:#E24B4A;color:#fff;font-size:13px"
  onclick="if(confirm('Kunden wirklich löschen? Alle Daten werden gelöscht!')) {
    fetch('delete_client.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({client_id: '<?= addslashes($client_id) ?>'})
    }).then(r => r.json()).then(d => {
      if (d.ok) location.href = 'Kundenuebersicht_JP.php';
      else alert('Fehler beim Löschen');
    });
  }">
  Löschen
  </button>
    </div>
    </div>

<!-- Ziele -->
<div class="sec-label">Ziele</div>
<div class="card">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
    <h2 style="margin:0">Ziele</h2>
    <span id="zieleUpdated" style="font-size:11px;color:#aaa">
      <?php if (!empty($client['ziele_updated_at'])):
        $zDt = new DateTime($client['ziele_updated_at']);
        $zDt->setTimezone(new DateTimeZone('Europe/Berlin'));
      ?>
        zuletzt geändert: <?= $zDt->format('d.m.Y H:i') ?>
      <?php endif; ?>
    </span>
  </div>
  <textarea class="notes-ta" rows="6" id="zieleTA"
    placeholder="Ziele des Kunden…"><?= htmlspecialchars(trim($client['ziele'] ?? '')) ?></textarea>
  <div style="margin-top:10px">
    <button class="btn btn-p" id="zieleSaveBtn" onclick="saveZiele()">Ziele speichern</button>
  </div>
</div>

<!-- 1. Besonderheiten / 4-Felder-Übersicht -->
<div class="sec-label">Übersicht</div>
<div style="display:grid;grid-template-columns:repeat(2,1fr);gap:16px;margin-bottom:16px">

<?php
  // Helfer: „bitte prüfen"-Badge, wenn Split gelaufen aber Feld noch nicht bestätigt
  function pruefBadge($edited) {
      if ($edited) return '';
      return '<span style="font-size:10px;color:#BA7517;background:#FFF3CD;border-radius:4px;padding:2px 7px;font-weight:600;white-space:nowrap">automatisch zugeordnet – bitte prüfen</span>';
  }
  $splitDone = !empty($client['felder_split_at']);
?>

<!-- Feld 1: Allgemeine Infos -->
<div class="card" style="margin-bottom:0">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px">
    <h2 style="margin:0">Allgemeine Infos</h2>
    <?php if ($splitDone) echo pruefBadge($client['feld1_edited'] ?? false); ?>
  </div>
  <textarea class="notes-ta" rows="5" id="feld1TA" oninput="markFeldDirty(1)"
    placeholder="Allgemeine Infos…"><?= htmlspecialchars(trim($client['feld1_allgemein'] ?? '')) ?></textarea>
  <div style="margin-top:8px">
    <button class="btn btn-p" id="feld1Btn" style="font-size:12px;padding:6px 14px" onclick="saveFeld(1)">Speichern</button>
  </div>
</div>

<!-- Feld 2: Unverträglichkeiten / Allergien -->
<div class="card" style="margin-bottom:0">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px">
    <h2 style="margin:0">Unverträglichkeiten / Allergien</h2>
    <?php if ($splitDone) echo pruefBadge($client['feld2_edited'] ?? false); ?>
  </div>
  <textarea class="notes-ta" rows="5" id="feld2TA" oninput="markFeldDirty(2)"
    placeholder="Unverträglichkeiten / Allergien…"><?= htmlspecialchars(trim($client['feld2_unvertraeglichkeiten'] ?? '')) ?></textarea>
  <div style="margin-top:8px">
    <button class="btn btn-p" id="feld2Btn" style="font-size:12px;padding:6px 14px" onclick="saveFeld(2)">Speichern</button>
  </div>
</div>

<!-- Feld 3: Gesundheit / Beschwerden -->
<div class="card" style="margin-bottom:0">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px">
    <h2 style="margin:0">Gesundheit / Beschwerden</h2>
    <?php if ($splitDone) echo pruefBadge($client['feld3_edited'] ?? false); ?>
  </div>
  <textarea class="notes-ta" rows="5" id="feld3TA" oninput="markFeldDirty(3)"
    placeholder="Gesundheit / Beschwerden…"><?= htmlspecialchars(trim($client['feld3_gesundheit'] ?? '')) ?></textarea>
  <div style="margin-top:8px">
    <button class="btn btn-p" id="feld3Btn" style="font-size:12px;padding:6px 14px" onclick="saveFeld(3)">Speichern</button>
  </div>
</div>

<!-- Feld 4: Medikamente -->
<div class="card" style="margin-bottom:0">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px">
    <h2 style="margin:0">Medikamente</h2>
    <?php if ($splitDone) echo pruefBadge($client['feld4_edited'] ?? false); ?>
  </div>
  <textarea class="notes-ta" rows="5" id="feld4TA" oninput="markFeldDirty(4)"
    placeholder="Medikamente…"><?= htmlspecialchars(trim($client['feld4_medikamente'] ?? '')) ?></textarea>
  <div style="margin-top:8px">
    <button class="btn btn-p" id="feld4Btn" style="font-size:12px;padding:6px 14px" onclick="saveFeld(4)">Speichern</button>
  </div>
</div>

<!-- Feld 5: Supplemente entfernt am 21.08.2026.
     Angezeigt und bearbeitet wird stattdessen die Karte
     Nahrungsergaenzungsmittel aus client_onboarding_answers.
     feld5_supplemente bleibt in der Datenbank als Freitext-Rueckfall. -->

</div>

<!-- Nahrungsergänzungsmittel (strukturierte Erfassung, A5) -->
<div class="card" style="margin-top:16px">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px">
    <h2 style="margin:0">Nahrungsergänzung</h2>
    <div style="display:flex;align-items:center;gap:12px">
      <span style="font-size:11px;color:#aaa" id="suppCount">
        <?php
          $anzAktiv = 0;
          foreach ($supp_eintraege as $e) { if ($e['status'] === 'aktiv') $anzAktiv++; }
          echo $anzAktiv . ' aktiv';
        ?>
      </span>
      <?php if (count($supp_eintraege) > 0): ?>
        <a href="Supplementplan_JP.php?client=<?= urlencode($client_id) ?>" target="_blank"
           class="btn btn-o" style="font-size:12px;padding:4px 12px">Plan drucken</a>
        <?php if ($supp_letzter_plan):
          $lpDt = new DateTime($supp_letzter_plan['erstellt_am']);
          $lpDt->setTimezone(new DateTimeZone('Europe/Berlin')); ?>
        <a href="Supplementplan_JP.php?client=<?= urlencode($client_id) ?>&plan=<?= urlencode($supp_letzter_plan['id']) ?>" target="_blank"
           class="btn btn-o" style="font-size:12px;padding:4px 12px">Letzter Plan (<?= $lpDt->format('d.m.Y H:i') ?>)</a>
        <?php endif; ?>
      <?php endif; ?>
      <a href="Supplemente_JP.php?client=<?= urlencode($client_id) ?>" class="btn btn-o" style="font-size:12px;padding:4px 12px">Pläne und Verlauf</a>
      <a href="Supplementkatalog_JP.php" class="btn btn-o" style="font-size:12px;padding:4px 12px">Katalog pflegen</a>
    </div>
  </div>

  <?php $supp_mehrfach = suppMehrfach($supp_eintraege); ?>
  <?php if (count($supp_eintraege) === 0): ?>
    <div style="font-size:13px;color:#999;padding:6px 0 10px">Noch nichts strukturiert erfasst.</div>
  <?php else: ?>
  <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:12px">
    <thead>
      <tr style="text-align:left;color:#888;font-size:11px;text-transform:uppercase;letter-spacing:.03em">
        <th style="padding:6px 8px 6px 0;font-weight:600">Präparat</th>
        <th style="padding:6px 8px;font-weight:600">Dosierung</th>
        <th style="padding:6px 8px;font-weight:600">Einnahme</th>
        <th style="padding:6px 8px;font-weight:600">Seit</th>
        <th style="padding:6px 8px;font-weight:600">Status</th>
        <th style="padding:6px 0 6px 8px;font-weight:600"></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($supp_eintraege as $e):
      $st = $e['status'];
      if ($st === 'aktiv')          { $stFg = '#0F6E56'; $stBg = '#E1F5EE'; }
      elseif ($st === 'pausiert')   { $stFg = '#BA7517'; $stBg = '#FFF3CD'; }
      else                          { $stFg = '#777';    $stBg = '#eee';    }
      $zeilenStil = ($st === 'beendet') ? 'opacity:.55' : '';
    ?>
      <tr style="border-top:1px solid #f0f0f0;<?= $zeilenStil ?>">
        <td style="padding:8px 8px 8px 0">
          <?= htmlspecialchars(suppName($e, $katalog_namen)) ?>
          <?php
            $mSchl = suppSchluessel($e);
            if ($st !== 'beendet' && isset($supp_mehrfach[$mSchl]) && $supp_mehrfach[$mSchl] > 1):
          ?>
            <span style="font-size:10px;color:#8a6400;background:#fdf3d8;border-radius:4px;padding:2px 7px;font-weight:600;margin-left:6px"
                  title="Dieses Präparat ist mehrfach eingetragen">mehrfach</span>
          <?php endif; ?>
          <?php
            $internNotiz = (!empty($e['katalog_id']) && !empty($katalog_notiz[$e['katalog_id']]))
                         ? $katalog_notiz[$e['katalog_id']] : '';
            if ($internNotiz !== ''):
          ?>
            <div style="font-size:11.5px;color:#8a6400;margin-top:2px" title="Nur intern, erscheint nicht auf dem gedruckten Plan">
              <?= htmlspecialchars($internNotiz) ?>
            </div>
          <?php endif; ?>
        </td>
        <td style="padding:8px"><?= htmlspecialchars(suppDosis($e)) ?></td>
        <td style="padding:8px;color:#777"><?= htmlspecialchars((string)($e['einnahme_zeitpunkt'] ?? '')) ?></td>
        <td style="padding:8px;color:#777">
          <?= empty($e['beginn']) ? '' : date('d.m.Y', strtotime($e['beginn'])) ?>
        </td>
        <td style="padding:8px">
          <span style="font-size:10px;color:<?= $stFg ?>;background:<?= $stBg ?>;border-radius:4px;padding:2px 7px;font-weight:600"><?= htmlspecialchars($st) ?></span>
        </td>
        <td style="padding:8px 0 8px 8px;text-align:right;white-space:nowrap">
          <?php $anzVerlauf = isset($supp_verlauf[$e['id']]) ? count($supp_verlauf[$e['id']]) : 0; ?>
          <a href="#" style="font-size:12px" onclick="suppDetail('<?= $e['id'] ?>');return false">Verlauf<?= $anzVerlauf ? ' (' . $anzVerlauf . ')' : '' ?></a>
          <?php if ($st !== 'beendet'): ?>
            <a href="#" style="font-size:12px;margin-left:8px" onclick="suppBearbeiten('<?= $e['id'] ?>');return false">ändern</a>
          <?php endif; ?>
          <?php if ($st === 'aktiv'): ?>
            <a href="#" style="font-size:12px;margin-left:8px" onclick="suppStatus('<?= $e['id'] ?>','pausiert');return false">pausieren</a>
          <?php elseif ($st === 'pausiert'): ?>
            <a href="#" style="font-size:12px;margin-left:8px" onclick="suppStatus('<?= $e['id'] ?>','aktiv');return false">fortsetzen</a>
          <?php endif; ?>
          <?php if ($st !== 'beendet'): ?>
            <a href="#" style="font-size:12px;margin-left:8px" onclick="suppStatus('<?= $e['id'] ?>','beendet');return false">beenden</a>
          <?php endif; ?>
          <a href="#" style="font-size:12px;margin-left:8px;color:#b33" onclick="suppLoeschen('<?= $e['id'] ?>');return false">löschen</a>
        </td>
      </tr>

      <tr id="det-<?= $e['id'] ?>" style="display:none;background:#fafaf8">
        <td colspan="6" style="padding:12px 0 16px 0">

          <div id="edit-<?= $e['id'] ?>" style="display:none;padding:0 0 14px 0;border-bottom:1px solid #f0f0f0;margin-bottom:12px"
               data-name="<?= htmlspecialchars(suppName($e, $katalog_namen)) ?>"
               data-dos="<?= htmlspecialchars((string)($e['dosierung_text'] ?? '')) ?>">
            <div style="font-size:11px;color:#888;font-weight:600;margin-bottom:6px">DOSIERUNG ÄNDERN</div>
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
              <div id="edw-<?= $e['id'] ?>" style="display:none">
                <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">DOSIERUNG</label>
                <select id="ed-<?= $e['id'] ?>" style="font-size:13px;padding:6px 8px;max-width:260px" onchange="suppEditWahl('<?= $e['id'] ?>')"></select>
              </div>
              <div id="emb-<?= $e['id'] ?>">
                <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">MENGE</label>
                <input type="text" id="em-<?= $e['id'] ?>" style="font-size:13px;padding:6px 8px;width:70px"
                       value="<?= htmlspecialchars($e['menge'] === null ? '' : rtrim(rtrim(number_format((float)$e['menge'], 2, ',', ''), '0'), ',')) ?>">
              </div>
              <div id="eeb-<?= $e['id'] ?>">
                <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">EINHEIT</label>
                <input type="text" id="ee-<?= $e['id'] ?>" style="font-size:13px;padding:6px 8px;width:70px"
                       value="<?= htmlspecialchars((string)($e['einheit'] ?? '')) ?>">
              </div>
              <div>
                <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">EINNAHME</label>
                <input type="text" id="ez-<?= $e['id'] ?>" style="font-size:13px;padding:6px 8px;width:130px"
                       value="<?= htmlspecialchars((string)($e['einnahme_zeitpunkt'] ?? '')) ?>">
              </div>
              <div>
                <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">EINNAHME SEIT</label>
                <input type="date" id="eb-<?= $e['id'] ?>" style="font-size:13px;padding:6px 8px;width:140px"
                       value="<?= htmlspecialchars((string)($e['beginn'] ?? '')) ?>">
              </div>
              <div style="flex:1;min-width:220px">
                <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">KOMMENTAR</label>
                <input type="text" id="ek-<?= $e['id'] ?>" style="font-size:13px;padding:6px 8px;width:100%"
                       placeholder="z. B. Zink pausiert, Blutwert zu hoch">
              </div>
              <div>
                <button class="btn btn-p" style="font-size:12px;padding:7px 14px" onclick="suppAendern('<?= $e['id'] ?>')">Speichern</button>
              </div>
            </div>
          </div>

          <div style="font-size:11px;color:#888;font-weight:600;margin-bottom:8px">VERLAUF <?= htmlspecialchars(mb_strtoupper(suppName($e, $katalog_namen), 'UTF-8')) ?></div>
          <?php if ($anzVerlauf === 0): ?>
            <div style="font-size:13px;color:#999">Noch keine Einträge.</div>
          <?php else: ?>
            <?php foreach ($supp_verlauf[$e['id']] as $z):
              $zDt = new DateTime($z['geaendert_am']);
              $zDt->setTimezone(new DateTimeZone('Europe/Berlin'));
            ?>
              <div style="display:flex;gap:12px;padding:6px 0;border-top:1px solid #f0f0f0;font-size:13px">
                <div style="color:#aaa;white-space:nowrap;min-width:110px"><?= $zDt->format('d.m.Y H:i') ?></div>
                <div>
                  <?= htmlspecialchars(suppEreignis($z)) ?>
                  <?php if (!empty($z['kommentar'])): ?>
                    <div style="color:#777;margin-top:2px"><?= htmlspecialchars($z['kommentar']) ?></div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>

        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <div style="border-top:1px solid #f0f0f0;padding-top:12px">
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end">
      <div>
        <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">PRÄPARAT</label>
        <select id="suppKatalog" style="font-size:13px;padding:6px 8px;min-width:190px">
          <option value="">bitte wählen</option>
          <?php foreach ($supp_katalog as $k): ?>
            <option value="<?= $k['id'] ?>" data-einheit="<?= htmlspecialchars((string)($k['einheit'] ?? '')) ?>"><?= htmlspecialchars($k['name']) ?></option>
          <?php endforeach; ?>
          <option value="__frei">anderes Präparat…</option>
        </select>
      </div>
      <div id="suppFreitextBox" style="display:none">
        <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">NAME</label>
        <input type="text" id="suppFreitext" style="font-size:13px;padding:6px 8px;width:170px" placeholder="Präparat">
      </div>
      <!-- A4: Dosis per Auswahlliste (Excel, Reiter Supplementierungsempfehlung, Stand 12.10.2026).
           Fuer Praeparate ohne Liste bleibt die Eingabe von Menge und Einheit wie bisher. -->
      <div id="suppDosisBox" style="display:none">
        <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">DOSIERUNG</label>
        <select id="suppDosisWahl" style="font-size:13px;padding:6px 8px;min-width:230px"></select>
      </div>
      <div id="suppMengeBox">
        <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">MENGE</label>
        <input type="text" id="suppMenge" style="font-size:13px;padding:6px 8px;width:70px" placeholder="z. B. 4000">
      </div>
      <div id="suppEinheitBox">
        <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">EINHEIT</label>
        <input type="text" id="suppEinheit" style="font-size:13px;padding:6px 8px;width:70px" placeholder="mg">
      </div>
      <div>
        <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">EINNAHME</label>
        <input type="text" id="suppZeitpunkt" list="suppZeitListe" style="font-size:13px;padding:6px 8px;width:130px" placeholder="morgens">
        <datalist id="suppZeitListe">
          <option value="morgens"><option value="mittags"><option value="abends">
          <option value="morgens und abends"><option value="zum Essen"><option value="nüchtern"><option value="vor dem Schlafen">
        </datalist>
      </div>
      <div>
        <label style="display:block;font-size:10px;color:#888;font-weight:600;margin-bottom:3px">EINNAHME SEIT</label>
        <input type="date" id="suppBeginn" style="font-size:13px;padding:6px 8px;width:140px" title="leer = heute">
      </div>
      <div>
        <button class="btn btn-p" id="suppBtn" style="font-size:12px;padding:7px 14px" onclick="suppAnlegen()">Hinzufügen</button>
      </div>
      <div>
        <button class="btn btn-o" id="basisNemBtn" style="font-size:12px;padding:7px 14px" onclick="basisNemUebernehmen()"
          title="Legt die Basis-Supplementierung (PDF Fabian, 24.11.2026) in einem Schritt an. Bereits aktive Präparate werden übersprungen.">Basis-NEM übernehmen</button>
      </div>
    </div>
    <div style="margin-top:6px">
      <input type="text" id="suppKommentar" style="font-size:13px;padding:6px 8px;width:100%;max-width:520px" placeholder="Kommentar zur Änderung, erscheint später im Verlauf">
    </div>
    <div id="suppHinweis" style="font-size:12px;margin-top:8px"></div>
  </div>

  <details style="margin-top:14px;border-top:1px solid #f0f0f0;padding-top:12px">
    <summary style="font-size:12px;color:#888;cursor:pointer">Antwort aus dem Onboarding
      <?php if ($nem_source === 'manuell'): ?>
        <span style="font-size:10px;color:#0F6E56;background:#E1F5EE;border-radius:4px;padding:2px 7px;font-weight:600;margin-left:6px">manuell erfasst</span>
      <?php elseif ($nem_source === 'Typeform'): ?>
        <span style="font-size:10px;color:#534AB7;background:#EDEBFA;border-radius:4px;padding:2px 7px;font-weight:600;margin-left:6px">aus Typeform</span>
      <?php endif; ?>
    </summary>
    <div style="margin-top:10px">
      <textarea class="notes-ta" rows="4" id="nemTA"
        placeholder="Nahrungsergänzung…"><?= htmlspecialchars($nem_value) ?></textarea>
      <div style="margin-top:8px;display:flex;align-items:center;gap:10px">
        <button class="btn btn-p" id="nemBtn" style="font-size:12px;padding:6px 14px" onclick="saveOnboardingAnswer()">Speichern</button>
        <span id="nemUpdated" style="font-size:11px;color:#aaa">
          <?php if ($nem_updated):
            $nemDt = new DateTime($nem_updated);
            $nemDt->setTimezone(new DateTimeZone('Europe/Berlin'));
          ?>
            zuletzt aktualisiert: <?= $nemDt->format('d.m.Y H:i') ?>
          <?php endif; ?>
        </span>
      </div>
    </div>
  </details>
  <?php if ($nem_value === '' && !empty(trim($client['feld5_supplemente'] ?? ''))): ?>
<div style="margin-top:12px;padding-top:12px;border-top:1px solid #f0f0f0">
<div style="font-size:10px;color:#BA7517;background:#FFF3CD;border-radius:4px;padding:2px 7px;font-weight:600;display:inline-block;margin-bottom:8px">noch nicht strukturiert erfasst – Altbestand aus Freitext</div>
<div class="cn-box" style="color:#888"><?= formatNoteText($client['feld5_supplemente']) ?></div>
</div>
<?php endif; ?>
</div>


<!-- Coaching-Notizen als Verlauf -->
<div class="sec-label">Coaching-Notizen</div>
<div class="card">
  <textarea class="notes-ta" rows="3" id="coachNoteNewTA" placeholder="Neue Notiz zu diesem Meeting/Kontakt…"></textarea>
  <div style="margin-top:8px">
    <button class="btn btn-p" id="coachNoteSaveBtn" onclick="saveCoachNote()">Eintrag speichern</button>
  </div>

  <?php if (!empty($coaching_notes)):
    $cn_visible = array_slice($coaching_notes, 0, 3);
    $cn_hidden  = array_slice($coaching_notes, 3);
  ?>
  <div style="margin-top:16px;border-top:1px solid #f0f0f0;padding-top:14px">
    <?php foreach ($cn_visible as $n):
      $cnDt = new DateTime($n['created_at']);
      $cnDt->setTimezone(new DateTimeZone('Europe/Berlin'));
    ?>
<div class="cn-entry" id="cnentry-<?= htmlspecialchars($n['id']) ?>">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
        <div class="cn-date">
          <?= $cnDt->format('d.m.Y H:i') ?>
          <?php if (!empty($n['edited_at'])):
            $eDt = new DateTime($n['edited_at']);
            $eDt->setTimezone(new DateTimeZone('Europe/Berlin'));
          ?>
            <span style="color:#BA7517;font-weight:400">(bearbeitet am <?= $eDt->format('d.m.Y H:i') ?>)</span>
          <?php endif; ?>
        </div>
        <div style="display:flex;gap:10px">
          <span onclick="editCoachNote('<?= htmlspecialchars($n['id']) ?>')"
            style="font-size:11px;color:#1D9E75;cursor:pointer">Bearbeiten</span>
          <span onclick="deleteCoachNote('<?= htmlspecialchars($n['id']) ?>')"
            style="font-size:11px;color:#E24B4A;cursor:pointer">Löschen</span>
        </div>
      </div>
      <div class="cn-box clamped" id="cnbox-<?= htmlspecialchars($n['id']) ?>" data-raw="<?= htmlspecialchars($n['note_text']) ?>"><?= formatNoteText($n['note_text']) ?></div>
      <span class="cn-more" data-for="cnbox-<?= htmlspecialchars($n['id']) ?>" onclick="toggleCoachNote(this)">mehr</span>
    </div>
    <?php endforeach; ?>

    <?php if ($cn_hidden): ?>
    <button type="button" class="btn btn-o" style="font-size:12px" onclick="toggleOlderCoachNotes(this)">
      <?= count($cn_hidden) ?> ältere Einträge anzeigen
    </button>
    <div id="olderCoachNotes" style="display:none;margin-top:10px">
      <?php foreach ($cn_hidden as $n):
        $cnDt = new DateTime($n['created_at']);
        $cnDt->setTimezone(new DateTimeZone('Europe/Berlin'));
      ?>
   <div class="cn-entry" id="cnentry-<?= htmlspecialchars($n['id']) ?>">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
        <div class="cn-date">
          <?= $cnDt->format('d.m.Y H:i') ?>
          <?php if (!empty($n['edited_at'])):
            $eDt = new DateTime($n['edited_at']);
            $eDt->setTimezone(new DateTimeZone('Europe/Berlin'));
          ?>
            <span style="color:#BA7517;font-weight:400">(bearbeitet am <?= $eDt->format('d.m.Y H:i') ?>)</span>
          <?php endif; ?>
        </div>
        <div style="display:flex;gap:10px">
          <span onclick="editCoachNote('<?= htmlspecialchars($n['id']) ?>')"
            style="font-size:11px;color:#1D9E75;cursor:pointer">Bearbeiten</span>
          <span onclick="deleteCoachNote('<?= htmlspecialchars($n['id']) ?>')"
            style="font-size:11px;color:#E24B4A;cursor:pointer">Löschen</span>
        </div>
      </div>
      <div class="cn-box clamped" id="cnbox-<?= htmlspecialchars($n['id']) ?>" data-raw="<?= htmlspecialchars($n['note_text']) ?>"><?= formatNoteText($n['note_text']) ?></div>
      <span class="cn-more" data-for="cnbox-<?= htmlspecialchars($n['id']) ?>" onclick="toggleCoachNote(this)">mehr</span>
    </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<!-- CGM-Notizen liegen seit 25.09.2026 auf Glukose_JP.php (A17) -->


<!-- 2. Datenquellen & Tools -->
<div class="sec-label">Datenquellen &amp; Tools</div>
<div class="mod-grid">
  <?php
  $module_links = [
      'Blutwerte'   => 'Blutwerte_JP.php',
      'Oura Ring'   => 'oura_dashboard.php',
      'CGM Glukose' => 'Glukose_JP.php',
  ];
  // Je Kachel die passende Zahl, nicht ueberall die Blutwerte (A17)
  $module_counts = [
      'CGM Glukose' => count($cgm_notes),
  ];
  foreach ($modules as $m): ?>
  <?php if ($m['on']): ?>
    <a href="<?= ($module_links[$m['label']] ?? '#') ?>?client=<?= urlencode($client_id) ?>" class="mod on">
      <div class="mod-icon"><?= $m['icon'] ?></div>
      <div class="mod-label"><?= $m['label'] ?></div>
      <?php $mc = isset($module_counts[$m['label']]) ? $module_counts[$m['label']] : $bw_count; ?>
      <div class="mod-sub" style="color:<?= $m['color'] ?>"><?= $mc ?> <?= $mc === 1 ? 'Eintrag' : 'Einträge' ?> →</div>
    </a>
  <?php else: ?>
    <div class="mod off">
      <div class="mod-icon"><?= $m['icon'] ?></div>
      <div class="mod-label"><?= $m['label'] ?></div>
      <div class="mod-sub" style="color:#bbb">Demnächst</div>
    </div>
  <?php endif; ?>
  <?php endforeach; ?>

  <a href="Dokumente_JP.php?client=<?= urlencode($client_id) ?>" class="mod on">
    <div class="mod-icon">📎</div>
    <div class="mod-label">Dokumente</div>
    <div class="mod-sub" style="color:#534AB7">
      <?php if ($document_count > 0): ?>
        <?= $document_count ?> <?= $document_count === 1 ? 'Dokument' : 'Dokumente' ?> →
      <?php else: ?>
        Noch keine Dokumente →
      <?php endif; ?>
    </div>
  </a>
</div>

<!-- 3. Letzte Blutwerte -->
<div class="sec-label">Letzte Blutwerte</div>
<?php if (!empty($bw_tiles)): ?>
<div class="card">
  <div class="bw-grid">
  <?php foreach ($bw_tiles as $v):
      $m   = $v['blood_marker_definitions'];
      $col = statusColor($v['value'], $m['range_min'] ?? null, $m['range_max'] ?? null);
      $opt = findOptimal($m['label'], $clientGenderKey, $optimalsMap, $m['unit'] ?? '');
    ?>
<div class="bw-tile" style="border-left-color:<?= $col ?>">
      <div class="bw-lbl"><?= htmlspecialchars($m['label']) ?></div>
      <div class="bw-val" style="color:<?= $col ?>"><?= htmlspecialchars($v['value']) ?></div>
      <div class="bw-unit"><?= htmlspecialchars($m['unit']) ?></div>
      <div class="bw-date"><?= htmlspecialchars($v['measured_at']) ?></div>
      <?php if ($opt): ?>
        <?php
          $optCol = optimalColor($v['value'], $opt['min'], $opt['max']);
          $optTxt = 'Optimal: '
            . ($opt['min'] !== null ? $opt['min'] : '')
            . ($opt['min'] !== null && $opt['max'] !== null ? '–' : '')
            . ($opt['max'] !== null ? $opt['max'] : '')
            . ' ' . htmlspecialchars($opt['unit'] ?? '');
        ?>
        <div class="bw-optimal" style="color:<?= $optCol ?>"><?= htmlspecialchars($optTxt) ?></div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>

    <?php if (!empty($bw_abweichend)): ?>
    <div style="font-size:11px;color:#E24B4A;font-weight:600;text-transform:uppercase;letter-spacing:.06em;margin:4px 0 8px">Abweichend vom Referenzbereich</div>
    <div class="bw-grid">
    <?php foreach ($bw_abweichend as $v):
        $m   = $v['blood_marker_definitions'];
        $col = statusColor($v['value'], $m['range_min'] ?? null, $m['range_max'] ?? null);
        $opt = findOptimal($m['label'], $clientGenderKey, $optimalsMap, $m['unit'] ?? '');
      ?>
      <div class="bw-tile" style="border-left-color:<?= $col ?>">
        <div class="bw-lbl"><?= htmlspecialchars($m['label']) ?></div>
        <div class="bw-val" style="color:<?= $col ?>"><?= htmlspecialchars($v['value']) ?></div>
        <div class="bw-unit"><?= htmlspecialchars($m['unit']) ?></div>
        <div class="bw-date"><?= htmlspecialchars($v['measured_at']) ?></div>
        <?php if ($opt): ?>
          <?php
            $optCol = optimalColor($v['value'], $opt['min'], $opt['max']);
            $optTxt = 'Optimal: '
              . ($opt['min'] !== null ? $opt['min'] : '')
              . ($opt['min'] !== null && $opt['max'] !== null ? '–' : '')
              . ($opt['max'] !== null ? $opt['max'] : '')
              . ' ' . htmlspecialchars($opt['unit'] ?? '');
          ?>
          <div class="bw-optimal" style="color:<?= $optCol ?>"><?= htmlspecialchars($optTxt) ?></div>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div style="display:flex;gap:8px">
      <a href="Blutwerte_JP.php?client=<?= urlencode($client_id) ?>" class="btn btn-o" style="font-size:12px">
        Alle <?= $bw_count ?> Blutwerte →
      </a>
    <a href="Blutwerte_JP.php?client=<?= urlencode($client_id) ?>&tab=pdf" class="btn btn-o" style="font-size:12px">
      PDF hochladen
    </a>
  </div>
</div>
<?php else: ?>
<div class="card" style="text-align:center;color:#aaa;padding:28px">
  Noch keine Blutwerte vorhanden.
  <div style="margin-top:12px">
    <a href="Blutwerte_JP.php?client=<?= urlencode($client_id) ?>" class="btn btn-p">Ersten Wert erfassen</a>
  </div>
</div>
<?php endif; ?>

<!-- 4. Customer Success Board -->
<div class="sec-label">Customer Success</div>
<?php include __DIR__ . '/customer_success_board.php'; ?>

<!-- 5. Feedback-Verlauf -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
  <div class="sec-label" style="margin-bottom:0">Feedback-Verlauf</div>
  <a href="feedback_speichern.php?client=<?= urlencode($client_id) ?>" class="btn btn-p" style="font-size:12px;padding:5px 14px">+ Neues Feedback</a>
</div>
<?php if (!empty($reports)): ?>
<div class="card">
  <?php
    $latest = $reports[0];
    $older  = array_slice($reports, 1);
    $dateFormatted = date('d.m.Y', strtotime($latest['report_date']));
    $preview = mb_substr(strip_tags($latest['report_text'] ?? ''), 0, 80) . '…';
  ?>
  <div style="<?= $older ? 'border-bottom:1px solid #f0f0f0;padding-bottom:12px' : '' ?>">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
      <div style="display:flex;align-items:center;gap:10px">
        <span style="background:#E1F5EE;color:#0F6E56;border-radius:4px;padding:2px 8px;font-size:10px;font-weight:600">Letztes</span>
        <span style="font-weight:600;font-size:13px"><?= $dateFormatted ?></span>
        <?php if ($latest['created_by']): ?>
          <span style="font-size:12px;color:#aaa">· <?= htmlspecialchars($latest['created_by']) ?></span>
        <?php endif; ?>
      </div>
      <div style="display:flex;gap:6px">
        <button onclick="toggleReport('rep-<?= htmlspecialchars($latest['id']) ?>', this)"
          class="btn btn-o" style="font-size:12px;padding:4px 12px">
          Anzeigen
        </button>
        <button onclick="deleteReport('<?= htmlspecialchars($latest['id']) ?>', this)"
          class="btn btn-o" style="font-size:12px;padding:4px 12px;color:#E24B4A;border-color:#fcc">
          Löschen
        </button>
      </div>
    </div>
    <div style="font-size:12px;color:#aaa;margin-top:4px"><?= htmlspecialchars($preview) ?></div>
    <div id="rep-<?= htmlspecialchars($latest['id']) ?>" style="display:none;margin-top:12px;background:#f9f9f7;border-radius:8px;padding:14px;font-size:13px;white-space:pre-line;line-height:1.7;color:#333">
      <?= htmlspecialchars($latest['report_text'] ?? '') ?>
    </div>
  </div>

  <?php if ($older): ?>
  <div style="padding-top:12px">
    <button type="button" class="btn btn-o" style="font-size:12px" data-count="<?= count($older) ?>" onclick="toggleOlderReports(this)">
      <?= count($older) ?> ältere Einträge anzeigen
    </button>
    <div id="olderReports" style="display:none;margin-top:8px">
      <?php foreach ($older as $ri => $r):
        $oDate    = date('d.m.Y', strtotime($r['report_date']));
        $oPreview = mb_substr(strip_tags($r['report_text'] ?? ''), 0, 80) . '…';
        $isLast   = $ri === count($older) - 1;
      ?>
      <div style="border-bottom:1px solid #f0f0f0;padding:12px 0;<?= $ri===0?'padding-top:0':'' ?>;<?= $isLast?'border-bottom:none;padding-bottom:0':'' ?>">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
          <div style="display:flex;align-items:center;gap:10px">
            <span style="font-weight:600;font-size:13px"><?= $oDate ?></span>
            <?php if ($r['created_by']): ?>
              <span style="font-size:12px;color:#aaa">· <?= htmlspecialchars($r['created_by']) ?></span>
            <?php endif; ?>
          </div>
          <div style="display:flex;gap:6px">
            <button onclick="toggleReport('rep-<?= htmlspecialchars($r['id']) ?>', this)"
              class="btn btn-o" style="font-size:12px;padding:4px 12px">
              Anzeigen
            </button>
            <button onclick="deleteReport('<?= htmlspecialchars($r['id']) ?>', this)"
              class="btn btn-o" style="font-size:12px;padding:4px 12px;color:#E24B4A;border-color:#fcc">
              Löschen
            </button>
          </div>
        </div>
        <div style="font-size:12px;color:#aaa;margin-top:4px"><?= htmlspecialchars($oPreview) ?></div>
        <div id="rep-<?= htmlspecialchars($r['id']) ?>" style="display:none;margin-top:12px;background:#f9f9f7;border-radius:8px;padding:14px;font-size:13px;white-space:pre-line;line-height:1.7;color:#333">
          <?= htmlspecialchars($r['report_text'] ?? '') ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="card" style="text-align:center;color:#aaa;padding:20px;font-size:13px">
  Noch kein Feedback gespeichert.
  <div style="margin-top:8px">
    <a href="feedback_speichern.php?client=<?= urlencode($client_id) ?>" class="btn btn-o" style="font-size:12px">Feedback erstellen</a>
  </div>
</div>
<?php endif; ?>

<!-- Original HubSpot-Text (Kontrolle – wird später entfernt) – A9: ganz unten, eingeklappt -->
<details style="margin-top:24px">
<summary style="cursor:pointer;font-size:13px;color:#888;font-weight:600;padding:6px 0">Original-Notiz aus HubSpot (nur zur Kontrolle) – aufklappen</summary>
<div class="card" style="margin-top:8px;background:#fafaf8">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px">
    <h2 style="margin:0;color:#888">Original-Notiz aus HubSpot</h2>
    <div style="display:flex;align-items:center;gap:8px">
      <span style="font-size:10px;color:#888;background:#eee;border-radius:4px;padding:2px 7px;font-weight:600">nur zur Kontrolle</span>
      <span id="hsUpdated" style="font-size:11px;color:#aaa">
        <?php if (!empty($client['hubspot_notes_updated_at'])):
          $updDt = new DateTime($client['hubspot_notes_updated_at']);
          $updDt->setTimezone(new DateTimeZone('Europe/Berlin'));
        ?>
          zuletzt aktualisiert: <?= $updDt->format('d.m.Y H:i') ?>
        <?php endif; ?>
      </span>
      <button type="button" id="hsRefreshBtn" class="btn btn-o" style="font-size:12px" onclick="refreshHubspot()">Aus HubSpot aktualisieren</button>
    </div>
  </div>
  <div id="hsNotes" style="font-size:12px;line-height:1.6;color:#999">
    <?php if (!empty($client['hubspot_notes'])): ?>
      <?= $client['hubspot_notes'] ?>
    <?php else: ?>
      <p style="color:#aaa;font-size:13px">Wird geladen…</p>
    <?php endif; ?>
  </div>
</div>
</details>

<?php endif; ?>
</div><!-- /main -->
</div><!-- /layout -->

<script>
function saveScrollPosition() {
  const mainEl = document.querySelector('.main');
  if (mainEl) sessionStorage.setItem('scrollPos', mainEl.scrollTop);
}
function restoreScrollPosition() {
  const y = sessionStorage.getItem('scrollPos');
  if (y !== null) {
    const mainEl = document.querySelector('.main');
    if (mainEl) mainEl.scrollTop = parseInt(y, 10);
    sessionStorage.removeItem('scrollPos');
  }
}
window.addEventListener('load', restoreScrollPosition);

// Fixierter Kundenname: Leiste über dem Inhaltsbereich, sichtbar sobald der Kundenheader nach oben verschwindet.
(function () {
  const main = document.querySelector('.main');
  const ch = document.querySelector('.ch');
  const fix = document.getElementById('chFix');
  if (!main || !ch || !fix) return;
  function lage() {
    const r = main.getBoundingClientRect();
    fix.style.left = r.left + 'px';
    fix.style.top = Math.max(r.top, 0) + 'px';
    fix.style.width = main.clientWidth + 'px';
  }
  function pruefe() {
    const weg = ch.getBoundingClientRect().bottom < main.getBoundingClientRect().top + 4;
    fix.classList.toggle('an', weg);
    fix.setAttribute('aria-hidden', weg ? 'false' : 'true');
  }
  main.addEventListener('scroll', pruefe, { passive: true });
  window.addEventListener('resize', function () { lage(); pruefe(); });
  window.addEventListener('load', function () { lage(); pruefe(); });
  lage(); pruefe();
})();

function toggleOlderReports(btn) {
  const el = document.getElementById('olderReports');
  const hidden = el.style.display === 'none';
  el.style.display = hidden ? 'block' : 'none';
  btn.textContent = hidden
    ? 'Ältere Einträge ausblenden'
    : btn.dataset.count + ' ältere Einträge anzeigen';
}

function toggleReport(id, btn) {
  const el = document.getElementById(id);
  if (el.style.display === 'none') {
    el.style.display = 'block';
    btn.textContent = 'Schließen';
  } else {
    el.style.display = 'none';
    btn.textContent = 'Anzeigen';
  }
}

async function deleteReport(id, btn) {
  if (!confirm('Feedback wirklich löschen?')) return;
  btn.textContent = '…';
  btn.disabled = true;
  const r = await fetch('delete_report.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({report_id: id})
  });
  const d = await r.json();
  if (d.ok) {
    btn.closest('[style*="border-bottom"]').remove();
  } else {
    btn.textContent = 'Fehler';
    btn.disabled = false;
  }
}
async function refreshHubspot(auto) {
  const btn     = document.getElementById('hsRefreshBtn');
  const notesEl = document.getElementById('hsNotes');
  const updEl   = document.getElementById('hsUpdated');
  const clientId = '<?= addslashes($client_id) ?>';
  if (!clientId) return;

  if (btn) { btn.textContent = 'Lädt…'; btn.disabled = true; }

  try {
    const r = await fetch('hubspot_refresh.php?client=' + encodeURIComponent(clientId));
    const d = await r.json();
    if (d.ok) {
      if (d.notes && notesEl) notesEl.innerHTML = d.notes;
      if (d.updated_at && updEl) {
        const dt = new Date(d.updated_at);
        updEl.textContent = 'zuletzt aktualisiert: ' +
          dt.toLocaleDateString('de-DE', {day:'2-digit',month:'2-digit',year:'numeric'}) + ' ' +
          dt.toLocaleTimeString('de-DE', {hour:'2-digit',minute:'2-digit'});
      }
    }
  } catch (e) {
    console.warn('HubSpot-Aktualisierung fehlgeschlagen:', e);
  } finally {
    if (btn) { btn.textContent = 'Aus HubSpot aktualisieren'; btn.disabled = false; }
  }
}

// Automatisch im Hintergrund beim Öffnen (blockiert das Rendern nicht)
<?php if ($client): ?>
window.addEventListener('load', async () => {
  await refreshHubspot(true);
  initZiele();
  initFelderSplit();
});
<?php endif; ?>

async function initFelderSplit() {
  const clientId = '<?= addslashes($client_id) ?>';
  if (!clientId) return;
  try {
    const r = await fetch('felder_split.php?client=' + encodeURIComponent(clientId));
    const d = await r.json();
    if (d.ok && !d.skipped) {
      location.reload();
    }
  } catch (e) {
    console.warn('Felder-Split fehlgeschlagen:', e);
  }
}

async function initZiele() {
  const clientId = '<?= addslashes($client_id) ?>';
  if (!clientId) return;
  try {
    const r = await fetch('ziele_init.php?client=' + encodeURIComponent(clientId));
    const d = await r.json();
    // Nur wenn frisch aus HubSpot befüllt wurde, UI aktualisieren
    if (d.ok && d.filled && d.ziele) {
      const ta = document.getElementById('zieleTA');
      if (ta && ta.value.trim() === '') ta.value = d.ziele;
      if (d.updated_at) {
        const dt = new Date(d.updated_at);
        const el = document.getElementById('zieleUpdated');
        if (el) el.textContent = 'zuletzt geändert: ' +
          dt.toLocaleDateString('de-DE', {day:'2-digit',month:'2-digit',year:'numeric'}) + ' ' +
          dt.toLocaleTimeString('de-DE', {hour:'2-digit',minute:'2-digit'});
      }
    }
  } catch (e) {
    console.warn('Ziele-Erstbefüllung fehlgeschlagen:', e);
  }
}

let statusFilter = 'active';

function setStatusFilter(status) {
  statusFilter = status;
  document.querySelectorAll('.sf-pill').forEach(p => {
    p.classList.toggle('on', p.dataset.status === status);
  });
  filterList();
}

function filterList() {
  const q = document.querySelector('.sb-search').value.toLowerCase();
  const searching = q.length > 0;
  document.querySelectorAll('#list .ci').forEach(el => {
    const matchesText = el.dataset.n.includes(q);
    if (!matchesText) { el.style.display = 'none'; return; }
    if (searching) { el.style.display = 'flex'; return; }
    const isActive = el.dataset.active === '1';
    let show = true;
    if (statusFilter === 'active')   show = isActive;
    if (statusFilter === 'inactive') show = !isActive;
    el.style.display = show ? 'flex' : 'none';
  });
}

document.addEventListener('DOMContentLoaded', () => setStatusFilter('active'));

function saveCoachNote() {
  const btn  = document.getElementById('coachNoteSaveBtn');
  const ta   = document.getElementById('coachNoteNewTA');
  const text = ta.value.trim();
  if (!text) return;
  btn.textContent = 'Speichert…';
  btn.disabled    = true;
  fetch('save_coaching_note.php', {
    method:  'POST',
    headers: {'Content-Type': 'application/json'},
    body:    JSON.stringify({client_id: '<?= addslashes($client_id) ?>', note_text: text})
  })
  .then(r => r.json())
  .then(d => {
    if (d.ok) {
      wbEntwurfLoeschen('coachNoteNewTA');
      saveScrollPosition();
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
function editCoachNote(id) {
  const box   = document.getElementById('cnbox-' + id);
  const entry = document.getElementById('cnentry-' + id);
  const more  = entry.querySelector('.cn-more');

  box.style.display = 'none';
  if (more) more.style.display = 'none';

  const ta = document.createElement('textarea');
  ta.className = 'notes-ta';
  ta.rows = 4;
  ta.id = 'cnedit-' + id;
  ta.value = box.dataset.raw;
  entry.appendChild(ta);

  const saveBtn = document.createElement('button');
  saveBtn.className = 'btn btn-p';
  saveBtn.style.cssText = 'font-size:12px;margin-top:6px;margin-right:6px';
  saveBtn.textContent = 'Speichern';
  saveBtn.onclick = () => saveCoachNoteEdit(id);
  entry.appendChild(saveBtn);

  const cancelBtn = document.createElement('button');
  cancelBtn.className = 'btn btn-o';
  cancelBtn.style.cssText = 'font-size:12px;margin-top:6px';
  cancelBtn.textContent = 'Abbrechen';
  cancelBtn.onclick = () => { saveScrollPosition(); location.reload(); };
  entry.appendChild(cancelBtn);
}

async function saveCoachNoteEdit(id) {
  const ta = document.getElementById('cnedit-' + id);
  const text = ta.value.trim();
  if (!text) return;
  const r = await fetch('edit_coaching_note.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({note_id: id, note_text: text})
  });
  const d = await r.json();
  if (d.ok) {
    saveScrollPosition();
    location.reload();
  } else {
    alert('Fehler beim Speichern');
  }
}
async function deleteCoachNote(id) {
  if (!confirm('Eintrag wirklich löschen?')) return;
  const r = await fetch('delete_coaching_note.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({note_id: id})
  });
  const d = await r.json();
  if (d.ok) {
    document.getElementById('cnentry-' + id).remove();
  } else {
    alert('Fehler beim Löschen');
  }
}
function saveCgmNote() {
  const btn  = document.getElementById('cgmNoteSaveBtn');
  const ta   = document.getElementById('cgmNoteNewTA');
  const text = ta.value.trim();
  if (!text) return;
  btn.textContent = 'Speichert…';
  btn.disabled    = true;
  fetch('save_cgm_note.php', {
    method:  'POST',
    headers: {'Content-Type': 'application/json'},
    body:    JSON.stringify({client_id: '<?= addslashes($client_id) ?>', note_text: text})
  })
  .then(r => r.json())
  .then(d => {
    if (d.ok) {
      wbEntwurfLoeschen('cgmNoteNewTA');
      saveScrollPosition();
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

async function deleteCgmNote(id) {
  if (!confirm('Eintrag wirklich löschen?')) return;
  const r = await fetch('delete_cgm_note.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({note_id: id})
  });
  const d = await r.json();
  if (d.ok) {
    document.getElementById('cgmentry-' + id).remove();
  } else {
    alert('Fehler beim Löschen');
  }
}

function editCgmNote(id) {
  const box   = document.getElementById('cgmbox-' + id);
  const entry = document.getElementById('cgmentry-' + id);
  const more  = entry.querySelector('.cn-more');

  box.style.display = 'none';
  if (more) more.style.display = 'none';

  const ta = document.createElement('textarea');
  ta.className = 'notes-ta';
  ta.rows = 4;
  ta.id = 'cgmedit-' + id;
  ta.value = box.dataset.raw;
  entry.appendChild(ta);

  const saveBtn = document.createElement('button');
  saveBtn.className = 'btn btn-p';
  saveBtn.style.cssText = 'font-size:12px;margin-top:6px;margin-right:6px';
  saveBtn.textContent = 'Speichern';
  saveBtn.onclick = () => saveCgmNoteEdit(id);
  entry.appendChild(saveBtn);

  const cancelBtn = document.createElement('button');
  cancelBtn.className = 'btn btn-o';
  cancelBtn.style.cssText = 'font-size:12px;margin-top:6px';
  cancelBtn.textContent = 'Abbrechen';
  cancelBtn.onclick = () => { saveScrollPosition(); location.reload(); };
  entry.appendChild(cancelBtn);
}

async function saveCgmNoteEdit(id) {
  const ta = document.getElementById('cgmedit-' + id);
  const text = ta.value.trim();
  if (!text) return;
  const r = await fetch('edit_cgm_note.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({note_id: id, note_text: text})
  });
  const d = await r.json();
  if (d.ok) {
    saveScrollPosition();
    location.reload();
  } else {
    alert('Fehler beim Speichern');
  }
}

function toggleOlderCgmNotes(btn) {
  const el = document.getElementById('olderCgmNotes');
  const hidden = el.style.display === 'none';
  el.style.display = hidden ? 'block' : 'none';
  btn.textContent = hidden
    ? 'Ältere Einträge ausblenden'
    : btn.textContent.replace('ausblenden', 'anzeigen');
  if (hidden) initCoachNoteClamps();
}

function toggleCoachNote(link) {
  const box = document.getElementById(link.dataset.for);
  const isClamped = box.classList.contains('clamped');
  box.classList.toggle('clamped', !isClamped);
  link.textContent = isClamped ? 'weniger' : 'mehr';
}

function toggleOlderCoachNotes(btn) {
  const el = document.getElementById('olderCoachNotes');
  const hidden = el.style.display === 'none';
  el.style.display = hidden ? 'block' : 'none';
  btn.textContent = hidden
    ? 'Ältere Einträge ausblenden'
    : btn.textContent.replace('ausblenden', 'anzeigen');
  if (hidden) initCoachNoteClamps();
}

function initCoachNoteClamps() {
  document.querySelectorAll('.cn-more').forEach(function (link) {
    const box = document.getElementById(link.dataset.for);
    if (!box) return;
    // Noch ausgeblendet: Hoehe nicht messbar, Pruefung erst nach dem Aufklappen (A16)
    if (box.offsetParent === null) return;
    link.style.display = (box.scrollHeight <= box.clientHeight + 2) ? 'none' : 'inline-block';
  });
}
window.addEventListener('load', initCoachNoteClamps);

const feldSpalten = {
  1: 'feld1', 2: 'feld2', 3: 'feld3', 4: 'feld4'
};

function markFeldDirty(n) {
  // Platzhalter
}

function saveFeld(n) {
  const btn = document.getElementById('feld' + n + 'Btn');
  const wert = document.getElementById('feld' + n + 'TA').value;
  btn.textContent = 'Speichert…';
  btn.disabled = true;
  fetch('save_feld.php', {
    method:  'POST',
    headers: {'Content-Type': 'application/json'},
    body:    JSON.stringify({
      client_id: '<?= addslashes($client_id) ?>',
      feld: n,
      wert: wert
    })
  })
  .then(r => r.json())
  .then(d => {
    btn.textContent = d.ok ? 'Gespeichert ✓' : 'Fehler!';
    btn.style.background = d.ok ? '#0F6E56' : '#E24B4A';
    if (d.ok) {
      const card = btn.closest('.card');
      const badge = card ? card.querySelector('span[style*="FFF3CD"]') : null;
      if (badge) badge.style.display = 'none';
    }
    setTimeout(() => {
      btn.textContent = 'Speichern';
      btn.style.background = '';
      btn.disabled = false;
    }, 2000);
  })
  .catch(() => {
    btn.textContent = 'Fehler!';
    btn.disabled = false;
  });
}
function saveZiele() {
  const btn   = document.getElementById('zieleSaveBtn');
  const ziele = document.getElementById('zieleTA').value;
  btn.textContent = 'Speichert…';
  btn.disabled    = true;
  fetch('save_ziele.php', {
    method:  'POST',
    headers: {'Content-Type': 'application/json'},
    body:    JSON.stringify({client_id: '<?= addslashes($client_id) ?>', ziele})
  })
  .then(r => r.json())
  .then(d => {
    btn.textContent = d.ok ? 'Gespeichert ✓' : 'Fehler!';
    btn.style.background = d.ok ? '#0F6E56' : '#E24B4A';
    if (d.ok && d.updated_at) {
      const dt = new Date(d.updated_at);
      const el = document.getElementById('zieleUpdated');
      if (el) el.textContent = 'zuletzt geändert: ' +
        dt.toLocaleDateString('de-DE', {day:'2-digit',month:'2-digit',year:'numeric'}) + ' ' +
        dt.toLocaleTimeString('de-DE', {hour:'2-digit',minute:'2-digit'});
    }
    setTimeout(() => {
      btn.textContent = 'Ziele speichern';
      btn.style.background = '';
      btn.disabled = false;
    }, 2000);
  })
  .catch(() => {
    btn.textContent = 'Fehler!';
    btn.disabled = false;
  });
}
function saveOnboardingAnswer() {
  const btn  = document.getElementById('nemBtn');
  const wert = document.getElementById('nemTA').value;
  btn.textContent = 'Speichert…';
  btn.disabled = true;
  fetch('save_onboarding_answer.php', {
    method:  'POST',
    headers: {'Content-Type': 'application/json'},
    body:    JSON.stringify({
      client_id: '<?= addslashes($client_id) ?>',
      question_key: 'nahrungsergaenzungsmittel',
      wert: wert
    })
  })
  .then(r => r.json())
  .then(d => {
    btn.textContent = d.ok ? 'Gespeichert ✓' : 'Fehler!';
    btn.style.background = d.ok ? '#0F6E56' : '#E24B4A';
    if (d.ok) {
      const badge = document.getElementById('nemSourceBadge');
      if (badge) {
        badge.innerHTML =
          '<span style="font-size:10px;color:#0F6E56;background:#E1F5EE;border-radius:4px;padding:2px 7px;font-weight:600">manuell erfasst</span>';
      }
    }
    setTimeout(() => {
      btn.textContent = 'Speichern';
      btn.style.background = '';
      btn.disabled = false;
    }, 2000);
  })
  .catch(() => {
    btn.textContent = 'Fehler!';
    btn.disabled = false;
  });
}

// ── Nahrungsergaenzung, strukturierte Erfassung (A5) ────────────
function suppHinweis(text, fehler) {
  const box = document.getElementById('suppHinweis');
  if (!box) return;
  box.textContent = text;
  box.style.color = fehler ? '#E24B4A' : '#0F6E56';
}

// Sperre gegen Doppelklick. Ohne sie laufen zwei Anfragen parallel, lesen
// beide den alten Stand und schreiben zwei identische Verlaufszeilen.
let suppLaeuft = false;

function suppSenden(nutzlast, btn, laufText) {
  if (suppLaeuft) return Promise.resolve();
  suppLaeuft = true;
  if (btn) { btn.disabled = true; btn.textContent = laufText; }
  return fetch('save_supplement.php', {
    method:  'POST',
    headers: {'Content-Type': 'application/json'},
    body:    JSON.stringify(nutzlast)
  })
  .then(function (r) { return r.json(); })
  .then(function (d) {
    if (d && d.ok) {
      location.reload();
      return;
    }
    suppLaeuft = false;
    if (d && d.doppelt) {
      if (btn) { btn.disabled = false; btn.textContent = 'Hinzufügen'; }
      if (confirm(d.fehler)) {
        nutzlast.bestaetigt = true;
        suppSenden(nutzlast, btn, 'Speichert…');
      }
      return;
    }
    suppHinweis((d && d.fehler) ? d.fehler : 'Speichern fehlgeschlagen', true);
    if (btn) { btn.disabled = false; btn.textContent = 'Hinzufügen'; }
  })
  .catch(function () {
    suppLaeuft = false;
    suppHinweis('Verbindung zur Datenbank fehlgeschlagen', true);
    if (btn) { btn.disabled = false; btn.textContent = 'Hinzufügen'; }
  });
}

// ── A4: Dosierungslisten ────────────────────────────────────────
// Quelle: Excel "Supplementierungsempfehlung" (Kopie Stand 12.10.2026), Wortlaut unveraendert.
// Zuordnung ueber den Katalognamen (Teilwort, ohne Gross-/Kleinschreibung).
// Praeparate ohne Treffer behalten die freie Eingabe. Nicht aufgenommen: Kalium
// (Einheit fehlt in der Quelle), Natrium, Calcium, Tryptophan, Homocystein (keine Dosis).
// Ergaenzt 30.11.2026: die Basis-NEM-Einzelwerte von Fabian (je zuerst in der Liste, gleicher Wortlaut wie BASIS_NEM) und Kreatin.
var SUPP_DOSEN = [
  {muster: /vitamin\s*d/i,       optionen: ['2.000 IE + Vitamin K2', '4.000 IE + Vitamin K2', '7.000 IE + Vitamin K2']},
  {muster: /eisen|ferritin/i,    optionen: ['20-50 mg', '50 mg']},
  {muster: /magnesium/i,         optionen: ['2x 200-400 mg', '3x 200-400 mg']},
  {muster: /zink/i,              optionen: ['20 mg', '20-30 mg', '40-60 mg (auf 2 Portionen aufteilen)']},
  {muster: /selen/i,             optionen: ['200 µg', '400 µg']},
  {muster: /b12|holo/i,          optionen: ['1000 µg/Tag', '2000 µg/Tag']},
  {muster: /fols|folat|b9/i,     optionen: ['600 µg/Tag zusätzlich', '800 µg/Tag zusätzlich']},
  {muster: /lithium/i,           optionen: ['1 mg Lithiumorotat']},
  {muster: /omega/i,             optionen: ['2000 mg', '4000 mg']},
  {muster: /kreatin|creatin/i,   optionen: ['5 g']},
  {muster: /glutamin/i,          optionen: ['20 g (Anfangsphase 3-6 Wochen)', '5-10 g/Tag', '15-20 g/Tag', 'ca. 40/Tag (2x 15/20 g)']}
];
// Presets: ein Klick erzeugt mehrere Eintraege (Karte A4: 30 g Glutamin = morgens und mittags je 15 g)
var SUPP_PRESETS = [
  {muster: /glutamin/i, label: 'Preset: 30 g (15 g morgens + 15 g mittags)',
   eintraege: [{text: '15 g', zeit: 'morgens'}, {text: '15 g', zeit: 'mittags'}]}
];

// ── A5: Basis-NEM mit einem Klick (Trello #47, KADENZ 29.11.2026) ──────────
// Quelle: PDF "NEM Übersicht JETZT Performance, Evidenzbasierte Basis-Supplementierung"
// von Fabian (Drive 261124_Basis-Supplementierung.pdf).
// Einzelwerte laut Fabian (WhatsApp 30.11.2026): Zink 20 mg, Kreatin 5 g, Vitamin D3 2.000 IE, Glutamin 40 g.
// Vitamin K2 ohne feste Dosis, haengt vom Vitamin-D-Produkt ab. Uebrige Werte unveraendert aus dem PDF.
// Zuordnung zum Katalog ueber das Muster, ohne Treffer wird der Name als freier Eintrag angelegt.
var BASIS_NEM = [
  {muster: /omega/i,                      name: 'Omega 3',               text: '4.000 mg EPA + DHA (erste 3 Monate, danach 2.000 mg)', zeit: 'zum Essen'},
  {muster: /zink/i,                       name: 'Zink',                  text: '20 mg',                            zeit: ''},
  {muster: /b[\s-]*(vitamin)?[\s-]*komplex|vitamin\s*b\s*komplex/i, name: 'B-Vitamin Komplex', text: 'laut Hersteller', zeit: 'morgens'},
  {muster: /vitamin\s*d/i,                name: 'Vitamin D3 + K2',       text: '2.000 IE + Vitamin K2',            zeit: ''},
  {muster: /kreatin|creatin/i,            name: 'Kreatin',               text: '5 g',                              zeit: ''},
  {muster: /^(?!.*threonat).*magnesium/i, name: 'Magnesium Komplex',     text: '250 mg',                           zeit: ''},
  {muster: /threonat/i,                   name: 'Magnesium L-Threonat',  text: '150 mg',                           zeit: ''},
  {muster: /glutamin/i,                   name: 'L-Glutamin',            text: '20 g (Anfangsphase 3-6 Wochen)', zeit: 'morgens'},
  {muster: /glutamin/i,                   name: 'L-Glutamin',            text: '20 g (Anfangsphase 3-6 Wochen)', zeit: 'mittags', zweiter: true}
];
var SUPP_KATALOG = <?= json_encode(array_map(function ($k) { return ['id' => $k['id'], 'name' => $k['name']]; }, $supp_katalog), JSON_UNESCAPED_UNICODE) ?>;

function basisNemKatalogId(muster) {
  for (var i = 0; i < SUPP_KATALOG.length; i++) {
    if (muster.test(SUPP_KATALOG[i].name)) return SUPP_KATALOG[i].id;
  }
  return '';
}

function basisNemUebernehmen(ohneRueckfrage) {
  if (suppLaeuft) return;
  if (!ohneRueckfrage && !confirm('Basis-NEM anlegen? ' + BASIS_NEM.length + ' Einträge laut PDF Basis-Supplementierung. Bereits aktive Präparate werden übersprungen.')) return;
  var btn = document.getElementById('basisNemBtn');
  suppLaeuft = true;
  if (btn) { btn.disabled = true; btn.textContent = 'Legt an…'; }
  var idx = 0, neu = 0, uebersprungen = [];
  function fertig(fehlerText) {
    suppLaeuft = false;
    if (fehlerText) {
      suppHinweis(fehlerText + ' (' + neu + ' angelegt)', true);
      if (btn) { btn.disabled = false; btn.textContent = 'Basis-NEM übernehmen'; }
      return;
    }
    suppHinweis(neu + ' angelegt' + (uebersprungen.length ? ', übersprungen weil schon aktiv: ' + uebersprungen.join(', ') : '') + '.', false);
    setTimeout(function () { location.reload(); }, neu ? 1200 : 3000);
  }
  function naechster() {
    if (idx >= BASIS_NEM.length) { fertig(''); return; }
    var e = BASIS_NEM[idx];
    var katId = basisNemKatalogId(e.muster);
    var nutzlast = {
      aktion: 'anlegen',
      client_id: '<?= addslashes($client_id) ?>',
      katalog_id: katId,
      praeparat_freitext: katId ? '' : e.name,
      menge: '', einheit: '',
      dosierung_text: e.text,
      einnahme_zeitpunkt: e.zeit,
      beginn: '',
      kommentar: 'Basis-NEM übernommen'
    };
    if (e.zweiter) nutzlast.bestaetigt = true;   // zweite Glutamin-Portion ist gewollt
    fetch('save_supplement.php', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(nutzlast)})
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok) { neu++; idx++; naechster(); return; }
        if (d && d.doppelt) {
          uebersprungen.push(e.name);
          idx++;
          if (BASIS_NEM[idx] && BASIS_NEM[idx].zweiter) idx++;   // zweite Portion nicht ohne die erste
          naechster(); return;
        }
        fertig((d && d.fehler) ? d.fehler : 'Speichern fehlgeschlagen');
      })
      .catch(function () { fertig('Verbindung zur Datenbank fehlgeschlagen'); });
  }
  naechster();
}

function suppListeFuer(liste, name) {
  for (var i = 0; i < liste.length; i++) {
    if (liste[i].muster.test(name)) return liste[i];
  }
  return null;
}

function suppAktuellerName() {
  var sel = document.getElementById('suppKatalog');
  if (!sel || sel.value === '' || sel.value === '__frei') return '';
  return sel.options[sel.selectedIndex].text;
}

function suppDosisAuswahlAufbauen() {
  var box   = document.getElementById('suppDosisBox');
  var wahl  = document.getElementById('suppDosisWahl');
  var mBox  = document.getElementById('suppMengeBox');
  var eBox  = document.getElementById('suppEinheitBox');
  if (!box || !wahl) return;
  var name  = suppAktuellerName();
  var dosen = name ? suppListeFuer(SUPP_DOSEN, name) : null;
  if (!dosen) {
    box.style.display = 'none';
    if (mBox) mBox.style.display = '';
    if (eBox) eBox.style.display = '';
    wahl.innerHTML = '';
    return;
  }
  var html = '<option value="">bitte wählen</option>';
  for (var i = 0; i < dosen.optionen.length; i++) {
    html += '<option value="D:' + i + '"></option>';
  }
  var preset = suppListeFuer(SUPP_PRESETS, name);
  if (preset) html += '<option value="P:0"></option>';
  wahl.innerHTML = html;
  for (var k = 0; k < dosen.optionen.length; k++) {
    wahl.options[k + 1].text = dosen.optionen[k];
  }
  if (preset) wahl.options[dosen.optionen.length + 1].text = preset.label;
  wahl.selectedIndex = 0;
  box.style.display = '';
  if (mBox) mBox.style.display = 'none';
  if (eBox) eBox.style.display = 'none';
}

// Mehrere Eintraege nacheinander anlegen (Preset). Erst nach dem letzten wird neu geladen.
function suppPresetSenden(basis, eintraege, btn) {
  if (suppLaeuft) return;
  suppLaeuft = true;
  if (btn) { btn.disabled = true; btn.textContent = 'Speichert…'; }
  var idx = 0;
  function naechster() {
    if (idx >= eintraege.length) { location.reload(); return; }
    var e = eintraege[idx];
    var nutzlast = {};
    for (var key in basis) nutzlast[key] = basis[key];
    nutzlast.menge = '';
    nutzlast.einheit = '';
    nutzlast.dosierung_text = e.text;
    nutzlast.einnahme_zeitpunkt = e.zeit;
    nutzlast.bestaetigt = true;   // derselbe Wirkstoff mehrfach ist hier gewollt
    fetch('save_supplement.php', {
      method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(nutzlast)
    })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (d && d.ok) { idx++; naechster(); return; }
      suppLaeuft = false;
      suppHinweis(((d && d.fehler) ? d.fehler : 'Speichern fehlgeschlagen')
        + (idx > 0 ? ' (' + idx + ' von ' + eintraege.length + ' Einträgen sind schon gespeichert)' : ''), true);
      if (btn) { btn.disabled = false; btn.textContent = 'Hinzufügen'; }
    })
    .catch(function () {
      suppLaeuft = false;
      suppHinweis('Verbindung zur Datenbank fehlgeschlagen', true);
      if (btn) { btn.disabled = false; btn.textContent = 'Hinzufügen'; }
    });
  }
  naechster();
}

function suppAnlegen() {
  const sel  = document.getElementById('suppKatalog');
  const frei = document.getElementById('suppFreitext');
  const wahl = sel ? sel.value : '';

  if (wahl === '') { suppHinweis('Bitte ein Präparat auswählen', true); return; }
  if (wahl === '__frei' && (!frei || frei.value.trim() === '')) {
    suppHinweis('Bitte den Namen des Präparats eintragen', true); return;
  }

  const basis = {
    aktion:             'anlegen',
    client_id:          '<?= addslashes($client_id) ?>',
    katalog_id:         (wahl === '__frei') ? '' : wahl,
    praeparat_freitext: (wahl === '__frei') ? frei.value.trim() : '',
    beginn:             document.getElementById('suppBeginn').value,
    kommentar:          document.getElementById('suppKommentar').value.trim()
  };
  const zeitpunkt = document.getElementById('suppZeitpunkt').value.trim();
  const btn = document.getElementById('suppBtn');

  // A4: Praeparat mit Dosierungsliste
  const name  = suppAktuellerName();
  const dosen = name ? suppListeFuer(SUPP_DOSEN, name) : null;
  if (dosen) {
    const dw = document.getElementById('suppDosisWahl').value;
    if (dw === '') { suppHinweis('Bitte eine Dosierung auswählen', true); return; }
    suppHinweis('', false);
    if (dw.charAt(0) === 'P') {
      const preset = suppListeFuer(SUPP_PRESETS, name);
      suppPresetSenden(basis, preset.eintraege, btn);
      return;
    }
    basis.menge = '';
    basis.einheit = '';
    basis.dosierung_text = dosen.optionen[parseInt(dw.substring(2), 10)];
    basis.einnahme_zeitpunkt = zeitpunkt;
    suppSenden(basis, btn, 'Speichert…');
    return;
  }

  // Rueckfall: freie Eingabe wie bisher
  const menge = document.getElementById('suppMenge').value.trim().replace(',', '.');
  if (menge !== '' && isNaN(Number(menge))) {
    suppHinweis('Die Menge muss eine Zahl sein', true); return;
  }
  suppHinweis('', false);
  basis.menge = menge;
  basis.einheit = document.getElementById('suppEinheit').value.trim();
  basis.einnahme_zeitpunkt = zeitpunkt;
  suppSenden(basis, btn, 'Speichert…');
}

function suppStatus(id, status) {
  const kommentarFeld = document.getElementById('suppKommentar');
  const kommentar = kommentarFeld ? kommentarFeld.value.trim() : '';
  if (status === 'beendet' && !confirm('Einnahme wirklich beenden? Der Eintrag bleibt im Verlauf erhalten.')) return;
  suppHinweis('', false);
  suppSenden({aktion: 'status', id: id, status: status, kommentar: kommentar}, null, '');
}

function suppLoeschen(id) {
  if (!confirm('Eintrag vollständig löschen? Damit verschwindet auch der zugehörige Verlauf. Zum Absetzen eines Präparats stattdessen "beenden" verwenden.')) return;
  suppHinweis('', false);
  suppSenden({aktion: 'loeschen', id: id}, null, '');
}

function suppDetail(id) {
  const zeile = document.getElementById('det-' + id);
  if (!zeile) return;
  zeile.style.display = (zeile.style.display === 'none') ? 'table-row' : 'none';
}

// Karte "Dosis als Auswahl" (KADENZ 29.11.2026): Das Aendern-Formular nutzt dieselbe Liste wie das Anlegen.
// Freie Menge/Einheit bei Praeparaten mit Liste nur, wenn dieser Schalter an ist.
// Stand: aus (Vorgabe Lea 12.10. "nur Auswahl"), endgueltige Regel entscheidet Fabian.
var SUPP_FREITEXT_ERLAUBT = false;

function suppBearbeiten(id) {
  const zeile = document.getElementById('det-' + id);
  const box   = document.getElementById('edit-' + id);
  if (!zeile || !box) return;
  zeile.style.display = 'table-row';
  box.style.display = '';
  suppEditAufbauen(id);
  const feld = document.getElementById('ed-' + id);
  if (feld && document.getElementById('edw-' + id).style.display !== 'none') feld.focus();
  else { const m = document.getElementById('em-' + id); if (m) m.focus(); }
}

function suppEditAufbauen(id) {
  const box  = document.getElementById('edit-' + id);
  const wBox = document.getElementById('edw-' + id);
  const wahl = document.getElementById('ed-' + id);
  if (!box || !wBox || !wahl) return;
  const dosen = suppListeFuer(SUPP_DOSEN, box.getAttribute('data-name') || '');
  if (!dosen) { wBox.style.display = 'none'; suppEditFelder(id, true); return; }
  const bisherText = box.getAttribute('data-dos') || '';
  const m = document.getElementById('em-' + id).value.trim();
  const e = document.getElementById('ee-' + id).value.trim();
  wahl.innerHTML = '';
  let gewaehlt = -1;
  for (let i = 0; i < dosen.optionen.length; i++) {
    const o = document.createElement('option');
    o.value = 'D:' + i; o.text = dosen.optionen[i];
    if (bisherText !== '' && dosen.optionen[i] === bisherText) gewaehlt = wahl.options.length;
    wahl.appendChild(o);
  }
  // Bisherige Dosierung ausserhalb der Liste: bleibt waehlbar und unveraendert, nichts geht verloren
  const bisher = bisherText !== '' ? bisherText : (m !== '' ? (m + (e ? ' ' + e : '')) : '');
  if (gewaehlt === -1 && bisher !== '') {
    const o = document.createElement('option');
    o.value = 'B'; o.text = 'bisher: ' + bisher + ' (unverändert)';
    wahl.insertBefore(o, wahl.firstChild);
    gewaehlt = 0;
  }
  if (SUPP_FREITEXT_ERLAUBT) {
    const o = document.createElement('option');
    o.value = 'S'; o.text = 'Sonstige (Menge und Einheit frei)';
    wahl.appendChild(o);
  }
  if (gewaehlt === -1) {
    const o = document.createElement('option');
    o.value = ''; o.text = 'bitte wählen';
    wahl.insertBefore(o, wahl.firstChild);
    gewaehlt = 0;
  }
  wahl.selectedIndex = gewaehlt;
  wBox.style.display = '';
  suppEditWahl(id);
}

function suppEditFelder(id, sichtbar) {
  ['emb-', 'eeb-'].forEach(function (p) {
    const f = document.getElementById(p + id);
    if (f) f.style.display = sichtbar ? '' : 'none';
  });
}

function suppEditWahl(id) {
  const wahl = document.getElementById('ed-' + id);
  suppEditFelder(id, wahl && wahl.value === 'S');
}

function suppAendern(id) {
  const box   = document.getElementById('edit-' + id);
  const wBox  = document.getElementById('edw-' + id);
  const wahl  = document.getElementById('ed-' + id);
  let menge   = document.getElementById('em-' + id).value.trim().replace(',', '.');
  let einheit = document.getElementById('ee-' + id).value.trim();
  // Vorher ging die Dosierung aus der Auswahlliste beim Aendern verloren (dosierung_text wurde nicht mitgeschickt)
  let dosText = box ? (box.getAttribute('data-dos') || '') : '';
  if (wBox && wBox.style.display !== 'none' && wahl) {
    const w = wahl.value;
    if (w === '') { suppHinweis('Bitte eine Dosierung auswählen', true); return; }
    if (w.charAt(0) === 'D') {
      const dosen = suppListeFuer(SUPP_DOSEN, box.getAttribute('data-name') || '');
      dosText = dosen.optionen[parseInt(w.substring(2), 10)];
      menge = ''; einheit = '';
    } else if (w === 'S') {
      dosText = '';
    }
    // 'B' = bisherige Dosierung bleibt, wie sie ist
  }
  if (menge !== '' && isNaN(Number(menge))) {
    suppHinweis('Die Menge muss eine Zahl sein', true);
    return;
  }
  suppHinweis('', false);
  suppSenden({
    aktion:             'aendern',
    id:                 id,
    menge:              menge,
    einheit:            einheit,
    dosierung_text:     dosText,
    einnahme_zeitpunkt: document.getElementById('ez-' + id).value.trim(),
    beginn:             document.getElementById('eb-' + id).value,
    kommentar:          document.getElementById('ek-' + id).value.trim()
  }, null, '');
}

function initSuppFormular() {
  // Der Browser stellt Eingabefelder nach dem Neuladen wieder her. Ohne das
  // Leeren haengt der Kommentar des letzten Vorgangs am naechsten Eintrag.
  const leeren = ['suppKommentar', 'suppMenge', 'suppEinheit', 'suppZeitpunkt', 'suppBeginn', 'suppFreitext'];
  for (let i = 0; i < leeren.length; i++) {
    const f = document.getElementById(leeren[i]);
    if (f) f.value = '';
  }

  const sel = document.getElementById('suppKatalog');
  if (!sel) return;
  sel.selectedIndex = 0;
  sel.addEventListener('change', function () {
    const box = document.getElementById('suppFreitextBox');
    const eh  = document.getElementById('suppEinheit');
    if (sel.value === '__frei') {
      if (box) box.style.display = '';
      if (eh) eh.value = '';
      suppDosisAuswahlAufbauen();
      return;
    }
    if (box) box.style.display = 'none';
    const opt = sel.options[sel.selectedIndex];
    if (eh && opt && opt.dataset && opt.dataset.einheit) eh.value = opt.dataset.einheit;
    suppDosisAuswahlAufbauen();
  });
}
document.addEventListener('DOMContentLoaded', initSuppFormular);

async function saveStartDatum() {
    const val = document.getElementById('startDatumInput').value;
    if (!val) return;

    const r = await fetch('save_startdatum.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ client_id: '<?= addslashes($client_id) ?>', start_date: val })
    });
    const d = await r.json().catch(function () { return { ok: false }; });

    if (d.ok) {
        const msg = document.getElementById('startDatumMsg');
        msg.style.display = 'inline';
        setTimeout(function () { msg.style.display = 'none'; location.reload(); }, 1500);
    } else {
        alert('Das Startdatum konnte nicht gespeichert werden. Bitte noch einmal versuchen.');
    }
}

// Kuendigung speichern (Trello #37). Leeres Feld = Kuendigung zuruecknehmen.
async function saveKuendigung() {
    const val = document.getElementById('kuendigungInput').value;
    if (!val && !confirm('Kündigungsdatum entfernen? Ein bereits umgestelltes Programm wird zurückgesetzt.')) return;
    const r = await fetch('save_kuendigung.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ client_id: '<?= addslashes($client_id) ?>', gekuendigt_zum: val })
    });
    const d = await r.json().catch(function () { return { ok: false }; });
    if (d.ok) {
        const msg = document.getElementById('kuendigungMsg');
        msg.style.display = 'inline';
        setTimeout(function () { location.reload(); }, 800);
    } else {
        alert('Das Kündigungsdatum konnte nicht gespeichert werden. Bitte noch einmal versuchen.');
    }
}

var PROGRAMM_FARBEN = <?= json_encode(programme(), JSON_UNESCAPED_UNICODE) ?>;

async function saveProgram(sel) {
    var wert = sel.value;
    var msg  = document.getElementById('programMsg');

    sel.style.background = PROGRAMM_FARBEN[wert] ? PROGRAMM_FARBEN[wert] : '#C9C9C9';

    const r = await fetch('save_program.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: '<?= addslashes($client_id) ?>', program: wert })
    });
    const d = await r.json().catch(function () { return { ok: false }; });

    if (d.ok) {
        msg.textContent = '✓ gespeichert';
        msg.style.color = '#1D9E75';
    } else {
        msg.textContent = 'nicht gespeichert';
        msg.style.color = '#A32D2D';
    }
    msg.style.display = 'inline';
    setTimeout(function () { msg.style.display = 'none'; }, 2500);
}

var BLUT_FARBEN = { 'ja': '#16A34A', 'nein': '#DC2626' };

async function saveBlutanalyse(sel) {
    var wert = sel.value;
    var msg  = document.getElementById('blutMsg');

    sel.style.background = BLUT_FARBEN[wert] ? BLUT_FARBEN[wert] : '#C9C9C9';

    const r = await fetch('save_blutanalyse.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: '<?= addslashes($client_id) ?>', blutanalyse: wert })
    });
    const d = await r.json().catch(function () { return { ok: false }; });

    if (d.ok) {
        msg.textContent = '✓ gespeichert';
        msg.style.color = '#1D9E75';
    } else {
        msg.textContent = 'nicht gespeichert';
        msg.style.color = '#A32D2D';
    }
    msg.style.display = 'inline';
    setTimeout(function () { msg.style.display = 'none'; }, 2500);
}
</script>

<?php
// Automatisches Speichern (Trello #32, KADENZ 29.11.2026)
autosaveJP($client_id ?? '', [
  ['ta' => 'zieleTA', 'btn' => 'zieleSaveBtn', 'url' => 'save_ziele.php', 'wert' => 'ziele'],
  ['ta' => 'feld1TA', 'btn' => 'feld1Btn', 'url' => 'save_feld.php', 'wert' => 'wert', 'extra' => ['feld' => 1]],
  ['ta' => 'feld2TA', 'btn' => 'feld2Btn', 'url' => 'save_feld.php', 'wert' => 'wert', 'extra' => ['feld' => 2]],
  ['ta' => 'feld3TA', 'btn' => 'feld3Btn', 'url' => 'save_feld.php', 'wert' => 'wert', 'extra' => ['feld' => 3]],
  ['ta' => 'feld4TA', 'btn' => 'feld4Btn', 'url' => 'save_feld.php', 'wert' => 'wert', 'extra' => ['feld' => 4]],
  ['ta' => 'nemTA', 'btn' => 'nemBtn', 'url' => 'save_onboarding_answer.php', 'wert' => 'wert', 'extra' => ['question_key' => 'nahrungsergaenzungsmittel']],
], ['coachNoteNewTA', 'cgmNoteNewTA'], [
  ['prefix' => 'cnedit-', 'url' => 'edit_coaching_note.php'],
  ['prefix' => 'cgmedit-', 'url' => 'edit_cgm_note.php'],
]);
?>
</body>
</html>
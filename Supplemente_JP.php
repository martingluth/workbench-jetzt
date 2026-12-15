<?php
/**
 * Supplemente_JP.php - eigener Bereich fuer Supplemente je Klient (A3)
 * JETZT Performance Workbench
 *
 * Aufruf: Supplemente_JP.php?client=<uuid>&tab=plan|upload|verlauf|zuletzt
 *
 * Tabs analog zur Blutwerte-Seite:
 *   Plan       aktuelle Eintraege (nur Ansicht) und Link zur Druckansicht
 *   Upload     PDF-Plan hochladen (Bucket supplement-plaene, kein stilles Ueberschreiben)
 *   Verlauf    gespeicherte Plaene (Schnappschuesse) und hochgeladene PDFs
 *   Zuletzt    zuletzt gespeicherter Plan
 *   KI         Plan-PDF per KI auslesen, pruefen, ausgewaehlte Eintraege uebernehmen (A6, KADENZ 30.11.2026)
 *
 * Bearbeiten der Eintraege bleibt in der Kundenuebersicht.
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/dokumentname_jp.php';

$GLOBALS['db_fehler'] = null;

function sb(string $path): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ));
    $r    = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($r === false || $cerr !== '') {
        $GLOBALS['db_fehler'] = 'Die Datenbank ist gerade nicht erreichbar (' . $cerr . ').';
        return array();
    }
    if ($code >= 400) {
        $GLOBALS['db_fehler'] = 'Die Datenbank hat die Anfrage abgelehnt (Status ' . $code . ').';
        return array();
    }
    $data = json_decode($r, true);
    if (!is_array($data)) {
        $GLOBALS['db_fehler'] = 'Die Antwort der Datenbank war nicht lesbar.';
        return array();
    }
    return $data;
}

// ── Storage-Helfer (Bucket supplement-plaene) ───────────────────
function storageHeaders(array $extra = array()): array {
    return array_merge(array(
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    ), $extra);
}

function planDateien(string $clientId): array {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/list/supplement-plaene');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(array('prefix' => $clientId . '/')));
    curl_setopt($ch, CURLOPT_HTTPHEADER, storageHeaders(array('Content-Type: application/json')));
    $res = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    $out = array();
    if (is_array($res)) {
        foreach ($res as $f) {
            if (!empty($f['name'])) $out[] = $clientId . '/' . $f['name'];
        }
        usort($out, function ($a, $b) { return strcmp($b, $a); });
    }
    return $out;
}

function planHochladen(string $inhalt, string $clientId, string $dateiname, &$code = null): bool {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/supplement-plaene/' . $clientId . '/' . rawurlencode($dateiname));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $inhalt);
    curl_setopt($ch, CURLOPT_HTTPHEADER, storageHeaders(array(
        'Content-Type: application/pdf',
        // Kein stilles Ueberschreiben: eine vorhandene Datei bleibt erhalten
        'x-upsert: false',
    )));
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code === 200 || $code === 201;
}

function planSignierteUrl(string $pfad): ?string {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/sign/supplement-plaene/' . $pfad);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(array('expiresIn' => 3600)));
    curl_setopt($ch, CURLOPT_HTTPHEADER, storageHeaders(array('Content-Type: application/json')));
    $res = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    return isset($res['signedURL']) ? SUPABASE_URL . '/storage/v1' . $res['signedURL'] : null;
}

function planLoeschen(string $pfad): bool {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/supplement-plaene/' . $pfad);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_HTTPHEADER, storageHeaders());
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code === 200;
}

// Ein Pfad gehoert nur dann zum Klienten, wenn er mit dessen Ordner beginnt und keine Tricks enthaelt.
// ── A6: Plan-PDF per KI auslesen (Trello A6, KADENZ 30.11.2026) ──────────
function planLaden(string $pfad): ?string {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/supplement-plaene/' . implode('/', array_map('rawurlencode', explode('/', $pfad))));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, storageHeaders());
    $inhalt = curl_exec($ch);
    $code   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code === 200 && is_string($inhalt) && substr($inhalt, 0, 4) === '%PDF') ? $inhalt : null;
}

// Zerlegt die KI-Antwort in Eintraege. Toleriert Codeblock-Zaeune und Text um das JSON herum.
function kiPlanAntwortLesen(string $text): ?array {
    $a = strpos($text, '[');
    $b = strrpos($text, ']');
    if ($a === false || $b === false || $b < $a) return null;
    $roh = json_decode(substr($text, $a, $b - $a + 1), true);
    if (!is_array($roh)) return null;
    $out = array();
    foreach ($roh as $e) {
        if (!is_array($e)) continue;
        $name = trim((string)($e['praeparat'] ?? ''));
        if ($name === '') continue;
        $out[] = array(
            'praeparat' => mb_substr($name, 0, 120),
            'katalog'   => trim((string)($e['katalog'] ?? '')),
            'dosierung' => mb_substr(trim((string)($e['dosierung'] ?? '')), 0, 200),
            'zeitpunkt' => mb_substr(trim((string)($e['zeitpunkt'] ?? '')), 0, 80),
            'hinweis'   => mb_substr(trim((string)($e['hinweis'] ?? '')), 0, 300),
        );
    }
    return $out;
}

function kiPlanAuslesen(string $pdf, array $katalogNamen, ?string &$fehler = null): array {
    if (!defined('CLAUDE_API_KEY') || CLAUDE_API_KEY === '') {
        $fehler = 'Kein KI-Zugang eingerichtet (CLAUDE_API_KEY fehlt in config.php).';
        return array();
    }
    $liste  = implode("\n", array_map(function ($n) { return '- ' . $n; }, $katalogNamen));
    $prompt = "Das ist ein Supplementplan (Nahrungsergänzung) eines Klienten. Lies alle Präparate mit Dosierung und Einnahmezeitpunkt aus.\n\n"
        . "Katalog der Workbench (genaue Schreibweise):\n$liste\n\n"
        . "Antworte NUR mit einem JSON-Array, kein anderer Text:\n"
        . "[{\"praeparat\":\"Vitamin D3\",\"katalog\":\"Vitamin D3 mit K2\",\"dosierung\":\"3.000 IE\",\"zeitpunkt\":\"morgens\",\"hinweis\":\"plus Vitamin K2 (3 Tropfen) und bisheriges Präparat (ca. 1.000 IE)\"}]\n\n"
        . "Regeln:\n"
        . "- praeparat: Name wie im Plan.\n"
        . "- katalog: der passende Name aus dem Katalog in genau dieser Schreibweise, sonst leer lassen. Nicht raten.\n"
        . "- dosierung: nur die empfohlene Menge mit Einheit wie im Plan (z. B. \"20 mg\", \"250 mg (2 Kapseln)\"). Nicht umrechnen, keine Zusätze anderer Präparate addieren.\n"
        . "- hinweis: alles Weitere aus der Dosis-Spalte in kurzen Worten, z. B. \"bisheriges Produkt aufbrauchen, dann wechseln\", Zusatzpraeparate, Einnahmeregeln wie \"zu fettreichen Lebensmitteln\". Keine Links, keine Shop- oder Markennamen. Sonst leer.\n"
        . "- zeitpunkt: wie im Plan (z. B. morgens, mittags, abends, zum Essen), sonst leer.\n"
        . "- Nimmt jemand ein Präparat zu zwei Zeitpunkten mit eigener Menge, zwei Einträge.\n"
        . "- Keine Hinweistexte, Überschriften oder Ernährungstipps als Präparat.\n"
        . "- Präparate, die pausiert oder abgesetzt werden sollen, nicht aufnehmen.\n"
        . "- Alle Texte in normalem Deutsch mit Umlauten (ä, ö, ü, ß).";
    $payload = array(
        'model'      => CLAUDE_MODEL,
        'max_tokens' => 4096,
        'messages'   => array(array('role' => 'user', 'content' => array(
            array('type' => 'document', 'source' => array('type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($pdf))),
            array('type' => 'text', 'text' => $prompt),
        ))),
    );
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('x-api-key: ' . CLAUDE_API_KEY, 'anthropic-version: 2023-06-01', 'Content-Type: application/json'));
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($cerr !== '') { $fehler = 'Die KI war nicht erreichbar (' . $cerr . ').'; return array(); }
    $data = json_decode((string)$res, true);
    if (isset($data['error'])) {
        $m = (string)($data['error']['message'] ?? '');
        $fehler = stripos($m, 'credit balance') !== false
            ? 'Das Guthaben des KI-Zugangs ist aufgebraucht.'
            : 'Die KI hat den Plan abgelehnt (HTTP ' . $code . '): ' . $m;
        return array();
    }
    $eintraege = kiPlanAntwortLesen((string)($data['content'][0]['text'] ?? ''));
    if ($eintraege === null) { $fehler = 'Die Antwort der KI war nicht lesbar. Bitte erneut versuchen.'; return array(); }
    return $eintraege;
}

function pfadGehoertZuKlient(string $pfad, string $clientId): bool {
    if (strpos($pfad, '..') !== false || strpos($pfad, "\0") !== false) return false;
    return strpos($pfad, $clientId . '/') === 0 && strlen($pfad) > strlen($clientId) + 1
        && strpos(substr($pfad, strlen($clientId) + 1), '/') === false;
}

function berlin(string $iso, string $fmt = 'd.m.Y H:i'): string {
    $dt = new DateTime($iso);
    $dt->setTimezone(new DateTimeZone('Europe/Berlin'));
    return $dt->format($fmt);
}

// ── Eingaben ─────────────────────────────────────────────────
$clients   = sb('clients?select=id,full_name&order=full_name&active=eq.true');
$client_id = isset($_GET['client']) ? trim($_GET['client']) : '';
if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $client_id)) $client_id = '';
$tab = isset($_GET['tab']) ? $_GET['tab'] : 'plan';
if (!in_array($tab, array('plan', 'upload', 'verlauf', 'zuletzt'), true)) $tab = 'plan';

$client_name = '';
foreach ($clients as $c) {
    if ($c['id'] === $client_id) { $client_name = $c['full_name']; break; }
}
if ($client_id !== '' && $client_name === '') $client_id = '';

$msg   = '';
$error = '';

// ── Download (signierte URL, nur eigene Dateien) ─────────────
if ($client_id && !empty($_GET['download'])) {
    if (pfadGehoertZuKlient($_GET['download'], $client_id)) {
        $url = planSignierteUrl($_GET['download']);
        if ($url) { header('Location: ' . $url); exit; }
        $error = 'Der Download-Link konnte nicht erstellt werden.';
    } else {
        $error = 'Diese Datei gehört nicht zu diesem Klienten.';
    }
    $tab = 'verlauf';
}

// ── Upload ───────────────────────────────────────────────────
if ($client_id && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['plan'])) {
    $tab = 'upload';
    $f   = $_FILES['plan'];
    if ($f['error'] !== 0) {
        $error = 'Fehler beim Hochladen der Datei.';
    } elseif ($f['size'] > 15 * 1024 * 1024) {
        $error = 'Die Datei ist größer als 15 MB.';
    } else {
        $inhalt = file_get_contents($f['tmp_name']);
        if (substr($inhalt, 0, 4) !== '%PDF') {
            $error = 'Bitte nur PDF-Dateien hochladen.';
        } else {
            // Einheitlicher Name: Kunde, Supplementplan, Datum (Trello A2, KADENZ 29.11.2026).
            // Gibt es den Namen am selben Tag schon, wird _2, _3 ... angehaengt statt zu ueberschreiben.
            $basisName = dokumentName($client_name, 'Supplementplan', date('Y-m-d'), 'pdf');
            $code = null;
            $ok   = false;
            for ($n = 1; $n <= 9 && !$ok; $n++) {
                $name = $n === 1 ? $basisName : preg_replace('/\.pdf$/', '_' . $n . '.pdf', $basisName);
                $ok   = planHochladen($inhalt, $client_id, $name, $code);
                if (!$ok && !in_array($code, array(400, 409), true)) break;
            }
            if ($ok) {
                $msg = 'Plan gespeichert: ' . $name;
                $tab = 'verlauf';
            } elseif (in_array($code, array(400, 409), true) && in_array($client_id . '/' . $name, planDateien($client_id), true)) {
                $error = 'Eine Datei mit diesem Namen liegt schon vor und wurde nicht überschrieben: ' . $name;
            } else {
                $error = 'Fehler beim Hochladen (Status ' . $code . ').';
            }
        }
    }
}

// ── Loeschen (nur eigene Dateien) ────────────────────────────
if ($client_id && !empty($_POST['delete_plan'])) {
    $tab = 'verlauf';
    if (pfadGehoertZuKlient($_POST['delete_plan'], $client_id)) {
        if (planLoeschen($_POST['delete_plan'])) $msg = 'Plan gelöscht.';
        else $error = 'Der Plan konnte nicht gelöscht werden.';
    } else {
        $error = 'Diese Datei gehört nicht zu diesem Klienten.';
    }
}

// ── Daten laden ──────────────────────────────────────────────
$katalog_name = array();
$eintraege    = array();
$snapshots    = array();
$pdf_dateien  = array();
if ($client_id) {
    foreach (sb('supplement_katalog?select=id,name') as $k) $katalog_name[$k['id']] = $k['name'];
    $eintraege = sb('client_supplemente?client_id=eq.' . urlencode($client_id)
        . '&status=in.(aktiv,pausiert)'
        . '&select=katalog_id,praeparat_freitext,menge,einheit,dosierung_text,einnahme_zeitpunkt,status,beginn'
        . '&order=status.asc,beginn.desc');
    $snapshots = sb('client_supplement_plaene?client_id=eq.' . urlencode($client_id)
        . '&select=id,erstellt_am,erstellt_von&order=erstellt_am.desc&limit=100');
    $pdf_dateien = planDateien($client_id);
}

// ── A6: KI auslesen (POST ki_plan = Pfad eines hochgeladenen Plans) ─────
$ki_eintraege = null;
$ki_datei     = '';
if ($client_id && !empty($_POST['ki_plan'])) {
    $tab = 'verlauf';
    if (!pfadGehoertZuKlient($_POST['ki_plan'], $client_id)) {
        $error = 'Diese Datei gehört nicht zu diesem Klienten.';
    } else {
        $pdf = planLaden($_POST['ki_plan']);
        if ($pdf === null) {
            $error = 'Der Plan konnte nicht geladen werden.';
        } else {
            $kiFehler = null;
            $ki_eintraege = kiPlanAuslesen($pdf, array_values($katalog_name), $kiFehler);
            if ($kiFehler) { $error = $kiFehler; $ki_eintraege = null; }
            else { $tab = 'ki'; $ki_datei = basename($_POST['ki_plan']); }
        }
    }
}
// Katalog-Zuordnung je KI-Eintrag: exakter Name, sonst ohne Gross-/Kleinschreibung, sonst leer (Freitext)
$katalog_id_nach_name = array();
foreach ($katalog_name as $kid => $kname) $katalog_id_nach_name[mb_strtolower(trim($kname))] = $kid;
$aktive_katalog_ids = array();
foreach ($eintraege as $e) if (!empty($e['katalog_id']) && $e['status'] === 'aktiv') $aktive_katalog_ids[$e['katalog_id']] = true;

function eintragName(array $e, array $namen): string {
    if (!empty($e['katalog_id']) && isset($namen[$e['katalog_id']])) return $namen[$e['katalog_id']];
    return isset($e['praeparat_freitext']) && $e['praeparat_freitext'] !== '' ? $e['praeparat_freitext'] : 'Ohne Namen';
}

function eintragDosis(array $e): string {
    if (!empty($e['dosierung_text'])) return $e['dosierung_text'];
    $t = array();
    if (isset($e['menge']) && $e['menge'] !== null && $e['menge'] !== '') {
        // Nullen nur hinter dem Dezimalpunkt kuerzen (vorher wurde aus 100 eine 1), Komma als Dezimalzeichen
        $m = (string)$e['menge'];
        if (strpos($m, '.') !== false) $m = rtrim(rtrim($m, '0'), '.');
        $t[] = str_replace('.', ',', $m);
    }
    if (!empty($e['einheit'])) $t[] = $e['einheit'];
    return implode(' ', $t);
}

$basis = '?client=' . urlencode($client_id);
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Nahrungsergänzung – JETZT Performance</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, sans-serif; background: #f5f5f3; color: #1a1a1a; font-size: 14px; }
.wrap { max-width: 960px; margin: 0 auto; padding: 24px 16px; }
h1 { font-size: 22px; font-weight: 600; margin-bottom: 4px; }
h2 { font-size: 15px; font-weight: 600; margin-bottom: 14px; }
.sub { color: #888; font-size: 13px; margin-bottom: 24px; }
.card { background: #fff; border-radius: 12px; border: 1px solid #eee; padding: 20px; margin-bottom: 24px; }
label { display: block; font-size: 12px; color: #666; margin-bottom: 4px; }
select { width: 100%; padding: 8px 10px; border-radius: 8px; border: 1px solid #ddd; font-size: 14px; font-family: inherit; background: #fff; }
.btns { display: flex; gap: 8px; margin-top: 16px; flex-wrap: wrap; }
.btn { padding: 9px 20px; border-radius: 8px; border: none; font-size: 14px; font-weight: 500; cursor: pointer; text-decoration: none; display: inline-block; }
.btn-primary { background: #1D9E75; color: #fff; }
.btn-secondary { background: transparent; color: #666; border: 1px solid #ddd; border-radius: 8px; padding: 9px 20px; font-size: 14px; text-decoration: none; display: inline-block; }
.btn-sm { padding: 3px 10px; border-radius: 4px; font-size: 12px; cursor: pointer; border: 1px solid #ddd; background: #fff; color: #333; text-decoration: none; display: inline-block; }
.btn-del { color: #E24B4A; border-color: #fcc; }
.msg { background: #E1F5EE; color: #0F6E56; border-radius: 8px; padding: 10px 16px; margin-bottom: 16px; font-size: 13px; }
.err { background: #FCEBEB; color: #A32D2D; border-radius: 8px; padding: 10px 16px; margin-bottom: 16px; font-size: 13px; }
.tabs { display: flex; gap: 0; margin-bottom: 24px; border-bottom: 2px solid #eee; }
.tab-btn { padding: 10px 20px; background: none; font-size: 14px; color: #888; border-bottom: 3px solid transparent; margin-bottom: -2px; text-decoration: none; }
.tab-btn:hover { color: #333; }
.tab-btn.active { color: #1D9E75; border-bottom-color: #1D9E75; font-weight: 500; }
.upload-area { border: 2px dashed #ddd; border-radius: 12px; padding: 40px; text-align: center; cursor: pointer; }
.upload-area:hover { border-color: #1D9E75; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { text-align: left; padding: 8px 10px; font-weight: 500; font-size: 12px; color: #666; border-bottom: 2px solid #f0f0f0; }
td { padding: 9px 10px; border-bottom: 1px solid #f5f5f5; vertical-align: middle; }
.badge { display: inline-block; border-radius: 4px; padding: 2px 8px; font-size: 12px; font-weight: 500; }
.badge-ok { background: #E1F5EE; color: #0F6E56; }
.badge-pause { background: #FDF3E3; color: #8A5A0B; }
.pdf-item { display: flex; align-items: center; justify-content: space-between; padding: 8px 12px; border: 1px solid #eee; border-radius: 8px; margin-bottom: 8px; font-size: 13px; gap: 12px; }
.client-bar { display: flex; align-items: center; gap: 12px; margin-bottom: 24px; flex-wrap: wrap; }
.client-bar select { max-width: 280px; width: auto; }
a.back { color: #1D9E75; text-decoration: none; font-size: 13px; display: inline-block; margin-bottom: 16px; }
.leer { color: #aaa; font-size: 13px; }
iframe.vorschau { width: 100%; height: 900px; border: 1px solid #eee; border-radius: 8px; background: #fff; }
a { color: #1D9E75; }
/* A6 Pruefansicht, Checkboxen wie im Blutwerte-Import (Prio B) */
.rc { width: 22px; height: 22px; accent-color: #1D9E75; cursor: pointer; margin: 0; }
.rc-feld { display: flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; cursor: pointer; border-radius: 6px; }
tr.ki-zeile td:first-child { border-left: 4px solid transparent; }
tr.ki-zeile.gewaehlt td { background: #E1F5EE; }
tr.ki-zeile.gewaehlt td:first-child { border-left-color: #1D9E75; }
.ki-hinweis { font-size: 10px; font-weight: 600; text-align: center; margin-top: 2px; }
tr.ki-zeile .ki-hinweis::after { content: "nicht übernehmen"; color: #aaa; }
tr.ki-zeile.gewaehlt .ki-hinweis::after { content: "übernehmen"; color: #0F6E56; }
.ki-input { width: 100%; padding: 6px 8px; border: 1px solid #ddd; border-radius: 6px; font-size: 13px; font-family: inherit; }
</style>
</head>
<body>
<div class="wrap">

<a href="/Kundenuebersicht_JP.php<?= $client_id ? '?client=' . urlencode($client_id) : '' ?>" class="back">← Zurück</a>
<h1>Nahrungsergänzung</h1>
<p class="sub">JETZT Performance · <?= $client_name ? htmlspecialchars($client_name) : 'Workbench' ?></p>

<?php if ($GLOBALS['db_fehler']): ?><div class="err"><strong>Diese Ansicht ist unvollständig.</strong> <?= htmlspecialchars($GLOBALS['db_fehler']) ?></div><?php endif; ?>
<?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="client-bar">
  <label style="margin:0;white-space:nowrap">Kunde:</label>
  <select onchange="location='?client='+this.value+'&tab=plan'">
    <option value="">– bitte wählen –</option>
    <?php foreach ($clients as $c): ?>
      <option value="<?= htmlspecialchars($c['id']) ?>" <?= $c['id'] === $client_id ? 'selected' : '' ?>><?= htmlspecialchars($c['full_name']) ?></option>
    <?php endforeach; ?>
  </select>
</div>

<?php if ($client_id): ?>

<div class="tabs">
  <a class="tab-btn <?= $tab === 'plan' ? 'active' : '' ?>" href="<?= $basis ?>&tab=plan">Plan</a>
  <a class="tab-btn <?= $tab === 'upload' ? 'active' : '' ?>" href="<?= $basis ?>&tab=upload">Upload</a>
  <a class="tab-btn <?= $tab === 'verlauf' ? 'active' : '' ?>" href="<?= $basis ?>&tab=verlauf">Verlauf (<?= count($snapshots) + count($pdf_dateien) ?>)</a>
  <a class="tab-btn <?= $tab === 'zuletzt' ? 'active' : '' ?>" href="<?= $basis ?>&tab=zuletzt">Zuletzt exportiert</a>
</div>

<?php if ($tab === 'plan'): ?>
<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px">
    <h2 style="margin:0">Aktueller Plan</h2>
    <div style="display:flex;gap:8px">
      <?php if (count($eintraege) > 0): ?>
        <a class="btn-sm" href="Supplementplan_JP.php?client=<?= urlencode($client_id) ?>" target="_blank">Plan drucken</a>
      <?php endif; ?>
      <a class="btn-sm" href="Kundenuebersicht_JP.php?client=<?= urlencode($client_id) ?>">Einträge bearbeiten</a>
    </div>
  </div>
  <?php if (count($eintraege) === 0): ?>
    <p class="leer">Noch nichts strukturiert erfasst.</p>
  <?php else: ?>
    <table>
      <thead><tr><th>Präparat</th><th>Dosierung</th><th>Einnahme</th><th>Seit</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($eintraege as $e): ?>
        <tr>
          <td><strong><?= htmlspecialchars(eintragName($e, $katalog_name)) ?></strong></td>
          <td><?= htmlspecialchars(eintragDosis($e)) ?></td>
          <td><?= htmlspecialchars((string)($e['einnahme_zeitpunkt'] ?? '')) ?></td>
          <td><?= !empty($e['beginn']) ? htmlspecialchars(date('d.m.Y', strtotime($e['beginn']))) : '–' ?></td>
          <td><span class="badge <?= $e['status'] === 'aktiv' ? 'badge-ok' : 'badge-pause' ?>"><?= htmlspecialchars($e['status']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($tab === 'upload'): ?>
<div class="card">
  <h2>Neuen Plan hochladen</h2>
  <p style="color:#888;font-size:13px;margin-bottom:16px">Nur PDF, bis 15 MB. Eine Datei mit gleichem Namen wird nicht überschrieben.</p>
  <form method="POST" enctype="multipart/form-data" action="<?= $basis ?>&tab=upload">
    <div class="upload-area" onclick="document.getElementById('planInput').click()">
      <div style="font-size:32px;margin-bottom:8px">💊</div>
      <div id="planFileName" style="color:#888;font-size:13px">PDF hier ablegen oder klicken</div>
      <input type="file" id="planInput" name="plan" accept="application/pdf" style="display:none"
        onchange="document.getElementById('planFileName').textContent = this.files[0] ? this.files[0].name : 'PDF hier ablegen oder klicken'; document.getElementById('planUploadBtn').style.display = this.files[0] ? 'inline-block' : 'none'">
    </div>
    <div class="btns">
      <button type="submit" id="planUploadBtn" class="btn btn-primary" style="display:none">Plan speichern</button>
    </div>
  </form>
</div>
<?php endif; ?>

<?php if ($tab === 'verlauf'): ?>
<div class="card">
  <h2>Gespeicherte Pläne</h2>
  <p style="color:#888;font-size:13px;margin-bottom:14px">Entsteht automatisch beim Drucken, wenn sich der Plan gegenüber dem letzten Stand geändert hat.</p>
  <?php if (empty($snapshots)): ?>
    <p class="leer">Noch kein Plan gespeichert.</p>
  <?php else: foreach ($snapshots as $s): ?>
    <div class="pdf-item">
      <span>📄 Plan vom <?= htmlspecialchars(berlin($s['erstellt_am'])) ?> Uhr</span>
      <a class="btn-sm" href="Supplementplan_JP.php?client=<?= urlencode($client_id) ?>&plan=<?= urlencode($s['id']) ?>" target="_blank">Ansehen</a>
    </div>
  <?php endforeach; endif; ?>
</div>

<div class="card">
  <h2>Hochgeladene PDFs</h2>
  <?php if (empty($pdf_dateien)): ?>
    <p class="leer">Noch kein Plan zur Nahrungsergänzung hochgeladen.</p>
  <?php else: foreach ($pdf_dateien as $pfad): ?>
    <div class="pdf-item">
      <span>💊 <?= htmlspecialchars(basename($pfad)) ?></span>
      <div style="display:flex;gap:6px">
        <form method="POST" action="<?= $basis ?>&tab=verlauf" style="display:inline" onsubmit="this.querySelector('button').textContent='KI liest…'; this.querySelector('button').disabled=true">
          <input type="hidden" name="ki_plan" value="<?= htmlspecialchars($pfad) ?>">
          <button type="submit" class="btn-sm" title="Einträge per KI auslesen und vor dem Übernehmen prüfen">KI auslesen</button>
        </form>
        <a class="btn-sm" href="<?= $basis ?>&tab=verlauf&download=<?= urlencode($pfad) ?>" target="_blank">Herunterladen</a>
        <form method="POST" action="<?= $basis ?>&tab=verlauf" style="display:inline">
          <input type="hidden" name="delete_plan" value="<?= htmlspecialchars($pfad) ?>">
          <button type="submit" class="btn-sm btn-del" onclick="return confirm('Plan löschen?')">Löschen</button>
        </form>
      </div>
    </div>
  <?php endforeach; endif; ?>
</div>
<?php endif; ?>

<?php if ($tab === 'ki' && is_array($ki_eintraege)): ?>
<div class="card">
  <h2>KI-Ergebnis prüfen: <?= htmlspecialchars($ki_datei) ?></h2>
  <?php if (count($ki_eintraege) === 0): ?>
    <p class="leer">Die KI hat in diesem Plan keine Präparate gefunden.</p>
  <?php else: ?>
  <p style="color:#888;font-size:13px;margin-bottom:12px">Bitte mit dem PDF abgleichen. Präparat, Dosierung, Zeitpunkt und Hinweis lassen sich hier noch ändern. Der Hinweis landet im Kommentar des Eintrags. Was schon aktiv im Plan steht, ist nicht vorausgewählt.</p>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:10px">
    <button type="button" class="btn-sm" onclick="kiPlanAuswahl(true)">Alle auswählen</button>
    <button type="button" class="btn-sm" onclick="kiPlanAuswahl(false)">Keine</button>
    <span id="kiPlanZahl" style="font-size:12px;color:#888"></span>
  </div>
  <table id="kiPlanTabelle">
    <thead><tr><th></th><th>Präparat (laut Plan)</th><th>Katalog</th><th>Dosierung</th><th>Einnahme</th><th>Hinweis</th></tr></thead>
    <tbody>
    <?php foreach ($ki_eintraege as $i => $k):
      $kid    = $katalog_id_nach_name[mb_strtolower($k['katalog'])] ?? '';
      $schon  = $kid !== '' && isset($aktive_katalog_ids[$kid]);
      $vorwahl = !$schon;
    ?>
      <tr class="ki-zeile<?= $vorwahl ? ' gewaehlt' : '' ?>">
        <td><label class="rc-feld"><input type="checkbox" class="rc" onchange="kiPlanZaehlen()" <?= $vorwahl ? 'checked' : '' ?>></label><div class="ki-hinweis"></div></td>
        <td><strong><?= htmlspecialchars($k['praeparat']) ?></strong><?php if ($schon): ?><div style="font-size:11px;color:#8A5A0B">schon aktiv im Plan</div><?php endif; ?></td>
        <td>
          <select class="ki-input ki-katalog" data-freitext="<?= htmlspecialchars($k['praeparat']) ?>">
            <option value="">Freitext: <?= htmlspecialchars($k['praeparat']) ?></option>
            <?php foreach ($katalog_name as $id => $name): ?>
              <option value="<?= htmlspecialchars($id) ?>" <?= $id === $kid ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
            <?php endforeach; ?>
          </select>
        </td>
        <td><input class="ki-input ki-dosis" value="<?= htmlspecialchars($k['dosierung']) ?>"></td>
        <td><input class="ki-input ki-zeit" value="<?= htmlspecialchars($k['zeitpunkt']) ?>"></td>
        <td><textarea class="ki-input ki-hinw" rows="3" style="min-width:180px;resize:vertical"><?= htmlspecialchars($k['hinweis'] ?? '') ?></textarea></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="btns">
    <button type="button" id="kiPlanBtn" class="btn btn-primary" onclick="kiPlanUebernehmen()">Ausgewählte übernehmen</button>
    <a class="btn-secondary" href="<?= $basis ?>&tab=verlauf">Abbrechen</a>
  </div>
  <div id="kiPlanMeldung" style="margin-top:12px;font-size:13px"></div>
  <script>
  function kiPlanZaehlen() {
    var alle = document.querySelectorAll('#kiPlanTabelle .rc'), an = 0;
    alle.forEach(function (c) { c.closest('tr').classList.toggle('gewaehlt', c.checked); if (c.checked) an++; });
    document.getElementById('kiPlanZahl').textContent = an + ' von ' + alle.length + ' ausgewählt';
  }
  function kiPlanAuswahl(an) { document.querySelectorAll('#kiPlanTabelle .rc').forEach(function (c) { c.checked = an; }); kiPlanZaehlen(); }
  function kiPlanUebernehmen() {
    var zeilen = Array.prototype.filter.call(document.querySelectorAll('#kiPlanTabelle tbody tr'), function (z) { return z.querySelector('.rc').checked; });
    if (!zeilen.length) return;
    var btn = document.getElementById('kiPlanBtn'), out = document.getElementById('kiPlanMeldung');
    btn.disabled = true; btn.textContent = 'Übernimmt…';
    var neu = 0, doppelt = [], fehler = [], idx = 0;
    function weiter() {
      if (idx >= zeilen.length) {
        out.innerHTML = '<div class="' + (fehler.length ? 'err' : 'msg') + '">' + neu + ' übernommen'
          + (doppelt.length ? ', übersprungen weil schon aktiv: ' + doppelt.join(', ') : '')
          + (fehler.length ? '. Fehler bei: ' + fehler.join(', ') : '') + '.</div>';
        btn.textContent = 'Fertig';
        if (!fehler.length) setTimeout(function () { location = '<?= $basis ?>&tab=plan'; }, 1800);
        else btn.disabled = false;
        return;
      }
      var z = zeilen[idx++], sel = z.querySelector('.ki-katalog');
      var name = sel.value ? sel.options[sel.selectedIndex].text : sel.dataset.freitext;
      fetch('save_supplement.php', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({
        aktion: 'anlegen', client_id: '<?= addslashes($client_id) ?>',
        katalog_id: sel.value, praeparat_freitext: sel.value ? '' : sel.dataset.freitext,
        menge: '', einheit: '', dosierung_text: z.querySelector('.ki-dosis').value,
        einnahme_zeitpunkt: z.querySelector('.ki-zeit').value, beginn: '',
        kommentar: 'KI-Import aus <?= addslashes($ki_datei) ?>' + (z.querySelector('.ki-hinw').value.trim() ? ': ' + z.querySelector('.ki-hinw').value.trim() : '')
      })})
        .then(function (r) { return r.json(); })
        .then(function (d) { if (d && d.ok) neu++; else if (d && d.doppelt) doppelt.push(name); else fehler.push(name); weiter(); })
        .catch(function () { fehler.push(name); weiter(); });
    }
    weiter();
  }
  kiPlanZaehlen();
  </script>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($tab === 'zuletzt'): ?>
<div class="card">
  <h2>Zuletzt exportierter Plan</h2>
  <?php if (empty($snapshots)): ?>
    <p class="leer">Noch kein Plan gespeichert. Er entsteht beim ersten Drucken.</p>
  <?php else: $z = $snapshots[0]; ?>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;flex-wrap:wrap">
      <span style="color:#666;font-size:13px">Gespeichert am <?= htmlspecialchars(berlin($z['erstellt_am'])) ?> Uhr</span>
      <a class="btn-sm" href="Supplementplan_JP.php?client=<?= urlencode($client_id) ?>&plan=<?= urlencode($z['id']) ?>" target="_blank">In neuem Tab öffnen</a>
    </div>
    <iframe class="vorschau" src="Supplementplan_JP.php?client=<?= urlencode($client_id) ?>&plan=<?= urlencode($z['id']) ?>"></iframe>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php else: ?>
<div class="card" style="color:#888;text-align:center;padding:40px">Bitte oben einen Kunden wählen.</div>
<?php endif; ?>

</div>
</body>
</html>

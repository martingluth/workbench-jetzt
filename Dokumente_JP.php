<?php
require_once __DIR__ . '/config.php';

function supabase(string $method, string $path, array $body = null): array {
    $url = SUPABASE_URL . '/rest/v1/' . $path;
    $headers = [
        'apikey: '               . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
        'Prefer: return=representation',
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $result = curl_exec($ch);
    curl_close($ch);
    return json_decode($result, true) ?? [];
}

function uploadDocument(string $content, string $clientId, string $filename, string $mediaType): ?string {
    $url = SUPABASE_URL . '/storage/v1/object/kundendokumente/' . $clientId . '/' . rawurlencode($filename);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $content);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: '               . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: ' . $mediaType,
        'x-upsert: true',
    ]);
    $result = curl_exec($ch);
    $code   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code === 200 || $code === 201) ? ($clientId . '/' . $filename) : null;
}

function getSignedUrlDocument(string $storagePath): ?string {
    $url = SUPABASE_URL . '/storage/v1/object/sign/kundendokumente/' . $storagePath;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['expiresIn' => 3600]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: '               . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ]);
    $result = json_decode(curl_exec($ch), true);
    curl_close($ch);
    return isset($result['signedURL']) ? SUPABASE_URL . '/storage/v1' . $result['signedURL'] : null;
}

$clients   = supabase('GET', 'clients?select=id,full_name&order=full_name&active=eq.true');
$client_id = $_GET['client'] ?? '';
$client_name = '';
foreach ($clients as $c) {
    if ($c['id'] === $client_id) { $client_name = $c['full_name']; break; }
}

$msg   = '';
$error = '';

// ── Upload ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['doc']) && $client_id) {
    if ($_FILES['doc']['error'] === 0) {
        $content   = file_get_contents($_FILES['doc']['tmp_name']);
        $mediaType = $_FILES['doc']['type'] ?: 'application/octet-stream';
        $origName  = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $_FILES['doc']['name']);
        $filename  = date('Y-m-d_His') . '_' . $origName;
        $path      = uploadDocument($content, $client_id, $filename, $mediaType);
        if ($path) {
            $msg = 'Dokument gespeichert.';
        } else {
            $error = 'Fehler beim Hochladen.';
        }
    } else {
        $error = 'Fehler beim Hochladen der Datei.';
    }
}

// ── Löschen ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['delete_doc'])) {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/kundendokumente/' . $_POST['delete_doc']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: '               . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
    ]);
    curl_exec($ch);
    curl_close($ch);
    $msg = 'Dokument gelöscht.';
}

// ── Download ───────────────────────────────────────────
if (!empty($_GET['download'])) {
    $url = getSignedUrlDocument($_GET['download']);
    if ($url) { header('Location: ' . $url); exit; }
}

// ── Liste laden ────────────────────────────────────────
$stored_docs = [];
if ($client_id) {
    $ch = curl_init(SUPABASE_URL . '/storage/v1/object/list/kundendokumente');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['prefix' => $client_id . '/']));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: '               . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ]);
    $res = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if (is_array($res)) {
        foreach ($res as $file) {
            if (empty($file['name'])) continue;
            // Datums-Präfix "YYYY-MM-DD_HHMMSS_" abtrennen für die Anzeige
            $display_name = preg_replace('/^\d{4}-\d{2}-\d{2}_\d{6}_/', '', $file['name']);
            $date_part    = null;
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})_(\d{2})(\d{2})(\d{2})_/', $file['name'], $m)) {
                $date_part = "{$m[3]}.{$m[2]}.{$m[1]} {$m[4]}:{$m[5]}";
            }
            $stored_docs[] = [
                'path'         => $client_id . '/' . $file['name'],
                'display_name' => $display_name,
                'date'         => $date_part,
            ];
        }
        usort($stored_docs, function($a, $b) { return strcmp($b['path'], $a['path']); });
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dokumente – JETZT Performance</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, sans-serif; background: #f5f5f3; color: #1a1a1a; font-size: 14px; }
.wrap { max-width: 720px; margin: 0 auto; padding: 24px 16px; }
h1 { font-size: 22px; font-weight: 600; margin-bottom: 4px; }
.sub { color: #888; font-size: 13px; margin-bottom: 24px; }
.card { background: #fff; border-radius: 12px; border: 1px solid #eee; padding: 20px; margin-bottom: 24px; }
.msg { background: #E1F5EE; color: #0F6E56; border-radius: 8px; padding: 10px 16px; margin-bottom: 16px; font-size: 13px; }
.err { background: #FCEBEB; color: #A32D2D; border-radius: 8px; padding: 10px 16px; margin-bottom: 16px; font-size: 13px; }
.btn { padding: 9px 20px; border-radius: 8px; border: none; font-size: 14px; font-weight: 500; cursor: pointer; }
.btn-primary { background: #1D9E75; color: #fff; }
.btn-sm { padding: 3px 10px; border-radius: 4px; font-size: 12px; cursor: pointer; border: 1px solid #ddd; background: #fff; text-decoration: none; color: #1a1a1a; }
.btn-del { color: #E24B4A; border-color: #fcc; }
.upload-area { border: 2px dashed #ddd; border-radius: 12px; padding: 40px; text-align: center; cursor: pointer; }
.upload-area:hover { border-color: #1D9E75; }
.doc-item { display: flex; align-items: center; justify-content: space-between; padding: 10px 12px; border: 1px solid #eee; border-radius: 8px; margin-bottom: 8px; font-size: 13px; }
.doc-date { color: #aaa; font-size: 11px; margin-top: 2px; }
a.back { color: #1D9E75; text-decoration: none; font-size: 13px; display: inline-block; margin-bottom: 16px; }
select { width: 100%; padding: 8px 10px; border-radius: 8px; border: 1px solid #ddd; font-size: 14px; margin-bottom: 20px; }
</style>
</head>
<body>
<div class="wrap">

<a href="/Kundenuebersicht_JP.php<?= $client_id ? '?client='.$client_id : '' ?>" class="back">← Zurück</a>
<h1>Dokumente</h1>
<p class="sub">JETZT Performance · <?= $client_name ? htmlspecialchars($client_name) : 'Workbench' ?></p>

<?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<select onchange="location='?client='+this.value">
  <option value="">– Kunde wählen –</option>
  <?php foreach ($clients as $c): ?>
    <option value="<?= htmlspecialchars($c['id']) ?>" <?= $c['id'] === $client_id ? 'selected' : '' ?>>
      <?= htmlspecialchars($c['full_name']) ?>
    </option>
  <?php endforeach; ?>
</select>

<?php if ($client_id): ?>

<div class="card">
  <h2 style="font-size:15px;font-weight:600;margin-bottom:14px">Neues Dokument hochladen</h2>
  <form method="POST" enctype="multipart/form-data" action="?client=<?= htmlspecialchars($client_id) ?>">
    <div class="upload-area" onclick="document.getElementById('docInput').click()">
      <div style="font-size:32px;margin-bottom:8px">📎</div>
      <div id="fileName" style="color:#888;font-size:13px">Datei hier ablegen oder klicken</div>
      <input type="file" id="docInput" name="doc" style="display:none"
        onchange="document.getElementById('fileName').textContent = this.files[0]?.name || 'Datei hier ablegen oder klicken'; document.getElementById('uploadBtn').style.display='inline-block'">
    </div>
    <div style="margin-top:16px">
      <button type="submit" id="uploadBtn" class="btn btn-primary" style="display:none">Dokument speichern</button>
    </div>
  </form>
</div>

<div class="card">
  <h2 style="font-size:15px;font-weight:600;margin-bottom:14px">Gespeicherte Dokumente</h2>
  <?php if (empty($stored_docs)): ?>
    <p style="color:#aaa;font-size:13px">Noch keine Dokumente hochgeladen.</p>
  <?php else: ?>
    <?php foreach ($stored_docs as $d): ?>
      <div class="doc-item">
        <div>
          <div>📎 <?= htmlspecialchars($d['display_name']) ?></div>
          <?php if ($d['date']): ?><div class="doc-date"><?= htmlspecialchars($d['date']) ?></div><?php endif; ?>
        </div>
        <div style="display:flex;gap:6px">
          <a href="?client=<?= htmlspecialchars($client_id) ?>&download=<?= urlencode($d['path']) ?>" class="btn-sm" target="_blank">Herunterladen</a>
          <form method="POST" style="display:inline">
            <input type="hidden" name="delete_doc" value="<?= htmlspecialchars($d['path']) ?>">
            <button type="submit" class="btn-sm btn-del" onclick="return confirm('Dokument löschen?')">Löschen</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php else: ?>
<div class="card" style="color:#888;text-align:center;padding:40px">Bitte oben einen Kunden wählen.</div>
<?php endif; ?>

</div>
</body>
</html>

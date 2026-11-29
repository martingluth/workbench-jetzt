<?php
/**
 * Glukose_JP.php - CGM-Notizen je Klient (A17)
 * JETZT Performance Workbench
 *
 * Die Notizen standen bisher auf der Kundenuebersicht. Sie liegen jetzt hier,
 * chronologisch, mit denselben Endpunkten wie zuvor:
 * save_cgm_note.php, edit_cgm_note.php, delete_cgm_note.php
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/autosave_jp.php';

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

// Notiztext mit Aufzaehlungen darstellen, gleiche Logik wie in der Kundenuebersicht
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

$clients     = sb('clients?select=id,full_name&order=full_name&active=eq.true');
$client_id   = isset($_GET['client']) ? $_GET['client'] : '';
$client_name = '';
foreach ($clients as $c) {
    if ($c['id'] === $client_id) { $client_name = $c['full_name']; break; }
}

$cgm_notes = array();
if ($client_id) {
    $cgm_notes = sb('cgm_notes?client_id=eq.' . urlencode($client_id)
        . '&select=*&order=created_at.desc');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Glukose – JETZT Performance</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;background:#f5f5f3;color:#1a1a1a;font-size:14px}
.wrap{max-width:720px;margin:0 auto;padding:24px 16px 60px}
h1{font-size:22px;font-weight:600;margin-bottom:4px}
.sub{color:#888;font-size:13px;margin-bottom:24px}
.card{background:#fff;border-radius:12px;border:1px solid #eee;padding:20px;margin-bottom:24px}
.card h2{font-size:15px;font-weight:600;margin-bottom:14px}
a.back{color:#1D9E75;text-decoration:none;font-size:13px;display:inline-block;margin-bottom:16px}
select{width:100%;padding:8px 10px;border-radius:8px;border:1px solid #ddd;font-size:14px;margin-bottom:20px}
.btn{padding:9px 20px;border-radius:8px;border:none;font-size:14px;font-weight:500;cursor:pointer}
.btn-p{background:#1D9E75;color:#fff}
.btn-o{background:#fff;color:#555;border:1px solid #ddd}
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
</style>
</head>
<body>

<?php if ($GLOBALS['db_fehler']): ?>
<div style="background:#FCEBEB;color:#A32D2D;border:1px solid #f5c2c2;border-radius:8px;padding:12px 16px;margin:12px;font-size:14px">
  <strong>Achtung: Diese Ansicht ist unvollständig.</strong>
  <?= htmlspecialchars($GLOBALS['db_fehler']) ?>
  Bitte die Seite neu laden. Bleibt der Hinweis stehen, bitte Martin Bescheid geben und keine Einträge anlegen.
</div>
<?php endif; ?>

<div class="wrap">

<a href="/Kundenuebersicht_JP.php<?= $client_id ? '?client=' . htmlspecialchars($client_id) : '' ?>" class="back">← Zurück</a>
<h1>Glukose</h1>
<p class="sub">JETZT Performance · <?= $client_name ? htmlspecialchars($client_name) : 'Workbench' ?></p>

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
  <h2>Neue Notiz</h2>
  <textarea class="notes-ta" rows="3" id="cgmNoteNewTA" placeholder="Neue Notiz zu CGM/Glukose…"></textarea>
  <div style="margin-top:10px">
    <button class="btn btn-p" id="cgmNoteSaveBtn" onclick="saveCgmNote()">Eintrag speichern</button>
  </div>
</div>

<div class="card">
  <h2>Verlauf</h2>
  <?php if (empty($cgm_notes)): ?>
    <p style="color:#aaa;font-size:13px">Noch keine Einträge.</p>
  <?php else:
    $gn_visible = array_slice($cgm_notes, 0, 3);
    $gn_hidden  = array_slice($cgm_notes, 3);
  ?>
    <?php foreach ($gn_visible as $n):
      $gnDt = new DateTime($n['created_at']);
      $gnDt->setTimezone(new DateTimeZone('Europe/Berlin'));
    ?>
    <div class="cn-entry" id="cgmentry-<?= htmlspecialchars($n['id']) ?>">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
        <div class="cn-date">
          <?= $gnDt->format('d.m.Y H:i') ?>
          <?php if (!empty($n['edited_at'])):
            $geDt = new DateTime($n['edited_at']);
            $geDt->setTimezone(new DateTimeZone('Europe/Berlin'));
          ?>
            <span style="color:#BA7517;font-weight:400">(bearbeitet am <?= $geDt->format('d.m.Y H:i') ?>)</span>
          <?php endif; ?>
        </div>
        <div style="display:flex;gap:10px">
          <span onclick="editCgmNote('<?= htmlspecialchars($n['id']) ?>')" style="font-size:11px;color:#1D9E75;cursor:pointer">Bearbeiten</span>
          <span onclick="deleteCgmNote('<?= htmlspecialchars($n['id']) ?>')" style="font-size:11px;color:#E24B4A;cursor:pointer">Löschen</span>
        </div>
      </div>
      <div class="cn-box clamped" id="cgmbox-<?= htmlspecialchars($n['id']) ?>" data-raw="<?= htmlspecialchars($n['note_text']) ?>"><?= formatNoteText($n['note_text']) ?></div>
      <span class="cn-more" data-for="cgmbox-<?= htmlspecialchars($n['id']) ?>" onclick="toggleCgmBox(this)">mehr</span>
    </div>
    <?php endforeach; ?>

    <?php if ($gn_hidden): ?>
    <button type="button" class="btn btn-o" style="font-size:12px" onclick="toggleOlderCgmNotes(this)">
      <?= count($gn_hidden) ?> ältere Einträge anzeigen
    </button>
    <div id="olderCgmNotes" style="display:none;margin-top:10px">
      <?php foreach ($gn_hidden as $n):
        $gnDt = new DateTime($n['created_at']);
        $gnDt->setTimezone(new DateTimeZone('Europe/Berlin'));
      ?>
      <div class="cn-entry" id="cgmentry-<?= htmlspecialchars($n['id']) ?>">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
          <div class="cn-date">
            <?= $gnDt->format('d.m.Y H:i') ?>
            <?php if (!empty($n['edited_at'])):
              $geDt = new DateTime($n['edited_at']);
              $geDt->setTimezone(new DateTimeZone('Europe/Berlin'));
            ?>
              <span style="color:#BA7517;font-weight:400">(bearbeitet am <?= $geDt->format('d.m.Y H:i') ?>)</span>
            <?php endif; ?>
          </div>
          <div style="display:flex;gap:10px">
            <span onclick="editCgmNote('<?= htmlspecialchars($n['id']) ?>')" style="font-size:11px;color:#1D9E75;cursor:pointer">Bearbeiten</span>
            <span onclick="deleteCgmNote('<?= htmlspecialchars($n['id']) ?>')" style="font-size:11px;color:#E24B4A;cursor:pointer">Löschen</span>
          </div>
        </div>
        <div class="cn-box clamped" id="cgmbox-<?= htmlspecialchars($n['id']) ?>" data-raw="<?= htmlspecialchars($n['note_text']) ?>"><?= formatNoteText($n['note_text']) ?></div>
        <span class="cn-more" data-for="cgmbox-<?= htmlspecialchars($n['id']) ?>" onclick="toggleCgmBox(this)">mehr</span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php else: ?>
<div class="card" style="color:#888;text-align:center;padding:40px">Bitte oben einen Kunden wählen.</div>
<?php endif; ?>

</div>

<script>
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
  .then(function (r) { return r.json(); })
  .then(function (d) {
    if (d.ok) {
      if (window.wbEntwurfLoeschen) wbEntwurfLoeschen('cgmNoteNewTA');
      location.reload();
    } else {
      btn.textContent = 'Fehler!';
      btn.disabled = false;
    }
  })
  .catch(function () {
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
  const d = await r.json().catch(function () { return {ok: false}; });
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
  saveBtn.onclick = function () { saveCgmNoteEdit(id); };
  entry.appendChild(saveBtn);

  const cancelBtn = document.createElement('button');
  cancelBtn.className = 'btn btn-o';
  cancelBtn.style.cssText = 'font-size:12px;margin-top:6px';
  cancelBtn.textContent = 'Abbrechen';
  cancelBtn.onclick = function () { location.reload(); };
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
  const d = await r.json().catch(function () { return {ok: false}; });
  if (d.ok) {
    location.reload();
  } else {
    alert('Fehler beim Speichern');
  }
}

function toggleCgmBox(link) {
  const box = document.getElementById(link.dataset.for);
  const isClamped = box.classList.contains('clamped');
  box.classList.toggle('clamped', !isClamped);
  link.textContent = isClamped ? 'weniger' : 'mehr';
}

function toggleOlderCgmNotes(btn) {
  const el = document.getElementById('olderCgmNotes');
  const hidden = el.style.display === 'none';
  el.style.display = hidden ? 'block' : 'none';
  btn.textContent = hidden
    ? 'Ältere Einträge ausblenden'
    : btn.textContent.replace('ausblenden', 'anzeigen');
  if (hidden) initCgmClamps();
}

function initCgmClamps() {
  document.querySelectorAll('.cn-more').forEach(function (link) {
    const box = document.getElementById(link.dataset.for);
    if (!box) return;
    if (box.offsetParent === null) return;
    link.style.display = (box.scrollHeight <= box.clientHeight + 2) ? 'none' : 'inline-block';
  });
}
window.addEventListener('load', initCgmClamps);
</script>
<?php autosaveJP($client_id ?? '', [], ['cgmNoteNewTA'], [['prefix' => 'cgmedit-', 'url' => 'edit_cgm_note.php']]); // Trello #32 ?>
</body>
</html>
<?php
/**
 * Supplementkatalog_JP.php - Supplement-Katalog pflegen (A24)
 * Liste, Bearbeiten, Aktiv-Umschalten, Anlegen. Speichert ueber save_supplementkatalog.php.
 */

require_once __DIR__ . '/config.php';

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
        $GLOBALS['db_fehler'] = 'Die Datenbank ist gerade nicht erreichbar.';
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

$katalog = sb('supplement_katalog?select=*&order=aktiv.desc,name');
$marker  = array();
$kategorien = array();
foreach ($katalog as $k) {
    if (!empty($k['marker_key'])) $marker[$k['marker_key']] = true;
    if (!empty($k['kategorie']))  $kategorien[$k['kategorie']] = true;
}
$marker = array_keys($marker);
$kategorien = array_keys($kategorien);
$h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
function formular($k, $h) {
    $v = function ($n) use ($k, $h) { return isset($k[$n]) ? $h($k[$n]) : ''; };
?>
<label>Name</label><input name="name" value="<?= $v('name') ?>">
<div class="zwei">
  <div><label>Kategorie</label><input name="kategorie" list="dlKat" value="<?= $v('kategorie') ?>"></div>
  <div><label>Einheit</label><input name="einheit" value="<?= $v('einheit') ?>"></div>
</div>
<label>Marker (intern, Zuordnung zum Blutwert)</label><input name="marker_key" list="dlMarker" value="<?= $v('marker_key') ?>">
<label>Einnahmehinweis (erscheint auf dem Plan des Klienten)</label><textarea name="einnahme_hinweis" rows="2"><?= $v('einnahme_hinweis') ?></textarea>
<div class="zwei">
  <div><label>Dosis optimal</label><input name="dosis_optimal" value="<?= $v('dosis_optimal') ?>"></div>
  <div><label>Dosis suboptimal</label><input name="dosis_suboptimal" value="<?= $v('dosis_suboptimal') ?>"></div>
</div>
<label>Dosis Mangel</label><input name="dosis_mangel" value="<?= $v('dosis_mangel') ?>">
<label>Interne Notiz</label><textarea name="interne_notiz" rows="2"><?= $v('interne_notiz') ?></textarea>
<label>Quelle (intern)</label><input name="quelle" value="<?= $v('quelle') ?>">
<button class="btn btn-p" onclick="speichern('<?= $h($k['id']) ?>')">Speichern</button>
<button class="btn btn-o" onclick="toggleForm('<?= $h($k['id']) ?>')">Abbrechen</button>
<div class="fehl"></div>
<?php
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Katalog · JETZT Performance</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;background:#f5f5f3;color:#1a1a1a;font-size:14px}
.wrap{max-width:820px;margin:0 auto;padding:24px 16px 60px}
h1{font-size:22px;font-weight:600;margin-bottom:4px}
.sub{color:#888;font-size:13px;margin-bottom:24px}
a.back{color:#1D9E75;text-decoration:none;font-size:13px;display:inline-block;margin-bottom:16px}
.card{background:#fff;border-radius:12px;border:1px solid #eee;padding:16px 20px;margin-bottom:12px}
.card.inaktiv{opacity:.55}
.zeile{display:flex;justify-content:space-between;align-items:center;gap:12px}
.name{font-weight:600}
.meta{color:#888;font-size:12px;margin-top:2px}
.aktionen span{font-size:12px;cursor:pointer;margin-left:12px}
.lnk{color:#1D9E75}.lnk2{color:#888}
.form{display:none;margin-top:14px;border-top:1px solid #eee;padding-top:14px}
.form.offen{display:block}
label{display:block;font-size:11px;font-weight:600;color:#888;margin:10px 0 3px}
input,textarea{width:100%;padding:8px 10px;border-radius:8px;border:1px solid #ddd;font-size:13px;font-family:inherit;background:#f9f9f7}
textarea{resize:vertical}
.zwei{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.btn{padding:9px 20px;border-radius:8px;border:none;font-size:14px;font-weight:500;cursor:pointer;margin-top:14px;margin-right:8px}
.btn-p{background:#1D9E75;color:#fff}
.btn-o{background:#fff;color:#555;border:1px solid #ddd}
.fehl{color:#A32D2D;font-size:13px;margin-top:8px}
.klient{color:#1D9E75}
@media(max-width:600px){.zwei{grid-template-columns:1fr}}
</style>
</head>
<body>
<?php if ($GLOBALS['db_fehler']): ?>
<div style="background:#FCEBEB;color:#A32D2D;border:1px solid #f5c2c2;border-radius:8px;padding:12px 16px;margin:12px;font-size:14px">
  <strong>Achtung: Diese Ansicht ist unvollständig.</strong> <?= $h($GLOBALS['db_fehler']) ?>
  Bitte die Seite neu laden. Bleibt der Hinweis stehen, bitte Martin Bescheid geben und nichts speichern.
</div>
<?php endif; ?>
<div class="wrap">
<a href="/Kundenuebersicht_JP.php" class="back">← Zurück</a>
<h1>Katalog Nahrungsergänzung</h1>
<p class="sub">JETZT Performance · Präparate und Richtwerte. Der <span class="klient">Einnahmehinweis</span> steht auf dem Plan des Klienten, alle anderen Felder sind intern.</p>

<datalist id="dlMarker"><?php foreach ($marker as $m): ?><option value="<?= $h($m) ?>"><?php endforeach; ?></datalist>
<datalist id="dlKat"><?php foreach ($kategorien as $m): ?><option value="<?= $h($m) ?>"><?php endforeach; ?></datalist>

<button class="btn btn-p" style="margin:0 0 16px" onclick="toggleForm('neu')">+ Neues Präparat</button>
<div class="card form" id="form-neu">
  <?php formular(array('id' => 'neu'), $h); ?>
</div>

<?php foreach ($katalog as $k): $id = $k['id']; ?>
<div class="card <?= empty($k['aktiv']) ? 'inaktiv' : '' ?>" id="card-<?= $h($id) ?>">
  <div class="zeile">
    <div>
      <div class="name"><?= $h($k['name']) ?><?= empty($k['aktiv']) ? ' (deaktiviert)' : '' ?></div>
      <div class="meta"><?= $h($k['kategorie']) ?><?= !empty($k['einheit']) ? ' · ' . $h($k['einheit']) : '' ?><?= !empty($k['marker_key']) ? ' · Marker: ' . $h($k['marker_key']) : '' ?></div>
    </div>
    <div class="aktionen">
      <span class="lnk" onclick="toggleForm('<?= $h($id) ?>')">Bearbeiten</span>
      <span class="lnk2" onclick="setAktiv('<?= $h($id) ?>', <?= empty($k['aktiv']) ? 'true' : 'false' ?>, '<?= $h(addslashes($k['name'])) ?>')"><?= empty($k['aktiv']) ? 'Aktivieren' : 'Deaktivieren' ?></span>
    </div>
  </div>
  <div class="form" id="form-<?= $h($id) ?>">
    <?php formular($k, $h); ?>
  </div>
</div>
<?php endforeach; ?>
</div>

<script>
// Warnung beim Verlassen mit ungespeicherten Katalog-Aenderungen (Trello #32, KADENZ 29.11.2026).
// Bewusst kein Autospeichern: Der Katalog wirkt auf die Plaene aller Klienten.
var katalogGeaendert = {};
document.addEventListener('input', function (e) {
  var f = e.target.closest ? e.target.closest('[id^="form-"]') : null;
  if (!f) return;
  var id = f.id.substring(5);
  katalogGeaendert[id] = true;
  var fe = f.querySelector('.fehl');
  if (fe && !fe.textContent) { fe.textContent = 'Änderung noch nicht gespeichert'; fe.style.color = '#BA7517'; }
});
window.addEventListener('beforeunload', function (e) {
  for (var k in katalogGeaendert) if (katalogGeaendert[k]) { e.preventDefault(); e.returnValue = ''; return; }
});
function toggleForm(id){ document.getElementById('form-'+id).classList.toggle('offen'); }
function post(body, cb){
  fetch('/save_supplementkatalog.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)})
    .then(function(r){return r.json();})
    .then(cb)
    .catch(function(){ cb({ok:false,fehler:'Keine Verbindung. Bitte neu laden und prüfen, ob gespeichert wurde.'}); });
}
function speichern(id){
  var f = document.getElementById('form-'+id), body = {aktion:(id==='neu'?'anlegen':'aendern'), id:id};
  ['name','kategorie','einheit','marker_key','dosis_optimal','dosis_suboptimal','dosis_mangel','einnahme_hinweis','interne_notiz','quelle'].forEach(function(n){
    body[n] = f.querySelector('[name="'+n+'"]').value;
  });
  var fe = f.querySelector('.fehl'); fe.textContent=''; fe.style.color='';
  post(body, function(r){ if(r.ok){ katalogGeaendert[id] = false; location.reload(); } else { fe.textContent = r.fehler || 'Speichern fehlgeschlagen'; } });
}
function setAktiv(id, aktiv, name){
  var t = aktiv ? name+' wieder aktivieren?' : name+' deaktivieren? Es erscheint dann nicht mehr in der Auswahl. Bestehende Pläne bleiben unverändert.';
  if(!confirm(t)) return;
  post({aktion:'status', id:id, aktiv:aktiv}, function(r){ if(r.ok){ location.reload(); } else { alert(r.fehler || 'Fehlgeschlagen'); } });
}
</script>
</body>
</html>
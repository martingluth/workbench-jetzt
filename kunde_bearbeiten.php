<?php
/**
 * kunde_bearbeiten.php – Kunden bearbeiten
 * JETZT Performance CRM
 */

require_once __DIR__ . '/config.php';

function sb(string $path): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: ' . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
    ]);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode($r, true) ?? [];
}

function sbPatch(string $path, array $body): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: '               . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
        'Prefer: return=representation',
    ]);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode($r, true) ?? [];
}

function sbPost(string $path, array $body): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: '               . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
        'Prefer: return=representation',
    ]);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode($r, true) ?? [];
}

$client_id = $_GET['client'] ?? '';
$msg = '';
$err = '';

if (!$client_id) {
    header('Location: /Kundenuebersicht_JP.php');
    exit;
}

// Kunden laden
$res    = sb('clients?id=eq.' . urlencode($client_id) . '&select=*&limit=1');
$client = $res[0] ?? null;

if (!$client) {
    header('Location: /Kundenuebersicht_JP.php');
    exit;
}

// ── Speichern ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['deactivate'])) {
        // Separater, minimaler Pfad: nur den Status umschalten,
        // unabhängig vom Rest des Formulars/der Checkbox-Logik.
        $result = sbPatch('clients?id=eq.' . urlencode($client_id), ['active' => false]);
        if (!empty($result[0]['id'])) {
            $client = $result[0];
            $msg = 'Kunde wurde auf inaktiv gesetzt.';
        } else {
            $err = 'Fehler beim Deaktivieren: ' . json_encode($result);
        }
    } elseif (isset($_POST['reactivate'])) {
        $result = sbPatch('clients?id=eq.' . urlencode($client_id), ['active' => true]);
        if (!empty($result[0]['id'])) {
            $client = $result[0];
            $msg = 'Kunde wurde auf aktiv gesetzt.';
        } else {
            $err = 'Fehler beim Reaktivieren: ' . json_encode($result);
        }
    } elseif (empty(trim($_POST['full_name'] ?? ''))) {
        $err = 'Name darf nicht leer sein.';
    } else {
        $payload = [
            'full_name'            => trim($_POST['full_name']),
            'active'               => isset($_POST['active']),
            'team_coaching_upsell' => isset($_POST['team_coaching_upsell']),
        ];

        // Optionale Text-Felder
        $optional = [
            'email','phone','birthdate', 'start_date', 'gender','profession',
            'lead_source','stress_tracking','linkedin_url',
            'delivery_name','delivery_company','delivery_street',
            'delivery_zip','delivery_city','delivery_country',
            'billing_name','billing_company','billing_street',
            'billing_zip','billing_city','billing_country',
            'hubspot_deal_id','hubspot_contact_id','customer_number',
            'coach_notes',
        ];
        foreach ($optional as $field) {
            $v = trim($_POST[$field] ?? '');
            $payload[$field] = $v !== '' ? $v : null;
        }

        // Numerisch
        $payload['height_cm'] = !empty($_POST['height_cm']) ? (float)$_POST['height_cm'] : null;

        $result = sbPatch('clients?id=eq.' . urlencode($client_id), $payload);

        if (!empty($result[0]['id'])) {
            $client = $result[0];
            $msg = 'Änderungen gespeichert.';
            
            // Maßnahmen anlegen wenn start_date gesetzt und noch keine vorhanden
            if (!empty($payload['start_date'])) {
                $existing = sb('client_massnahmen?client_id=eq.' . urlencode($client_id) . '&limit=1&select=id');
                if (empty($existing)) {
                    $start = new DateTime($payload['start_date']);
                    $massnahmen_plan = [
                        ['massnahme' => '1. Blutentnahme',           'woche' => 2],
                        ['massnahme' => 'NEM Allgemein',              'woche' => 4],
                        ['massnahme' => 'NEM spezifisch',             'woche' => 6],
                        ['massnahme' => 'Stabi-Trainingsplan',        'woche' => 10],
                        ['massnahme' => 'Präventionsplan zuschicken', 'woche' => 12],
                        ['massnahme' => 'Mobility-Trainingsplan',     'woche' => 14],
                        ['massnahme' => 'Kraft-Trainingsplan',        'woche' => 16],
                        ['massnahme' => 'Ausdauer-Trainingsplan',     'woche' => 18],
                        ['massnahme' => 'HIIT-Trainingsplan',         'woche' => 22],
                        ['massnahme' => '2. Blutentnahme',            'woche' => 24],
                        ['massnahme' => 'NEM verfeinern',             'woche' => 26],
                        ['massnahme' => 'Stufe 3 Präventionsplan',    'woche' => 28],
                        ['massnahme' => 'Mobility 2',                 'woche' => 30],
                        ['massnahme' => 'Kraft 2',                    'woche' => 34],
                        ['massnahme' => 'Ausdauer 2',                 'woche' => 36],
                        ['massnahme' => 'Stufe 4 Präventionsplan',    'woche' => 42],
                        ['massnahme' => '3. Blutentnahme',            'woche' => 46],
                        ['massnahme' => 'NEM Spezifisch 3',           'woche' => 48],
                    ];
                    foreach ($massnahmen_plan as $m) {
                        $due = clone $start;
                        $due->modify('+' . ($m['woche'] * 7) . ' days');
                        sbPost('client_massnahmen', [
                            'client_id' => $client_id,
                            'massnahme' => $m['massnahme'],
                            'woche'     => $m['woche'],
                            'stufe'     => 1,
                            'status'    => 'zu_besprechen',
                            'due_date'  => $due->format('Y-m-d'),
                        ]);
                    }
                    $msg .= ' 18 Maßnahmen angelegt.';
                }
            }
            
        } else {
            $err = 'Fehler: ' . json_encode($result);
        }
    }
}

function val(string $key, array $data): string {
    return htmlspecialchars($data[$key] ?? '');
}
$c = $client; // Shortcut
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Kunde bearbeiten – JETZT Performance</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;font-size:14px;background:#f5f5f3;color:#1a1a1a}
.wrap{max-width:800px;margin:0 auto;padding:24px 16px 80px}

a.back{color:#1D9E75;text-decoration:none;font-size:13px;display:inline-block;margin-bottom:20px}
a.back:hover{text-decoration:underline}

.page-header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:4px}
.page-title{font-size:22px;font-weight:700}
.page-sub{font-size:13px;color:#888;margin-bottom:28px}

.msg{background:#E1F5EE;color:#0F6E56;border-radius:10px;padding:12px 18px;margin-bottom:20px;font-size:13px}
.err{background:#FCEBEB;color:#A32D2D;border-radius:10px;padding:12px 18px;margin-bottom:20px;font-size:13px}

.card{background:#fff;border-radius:14px;border:1px solid #eee;padding:22px 24px;margin-bottom:16px}
.card-title{font-size:12px;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.07em;margin-bottom:16px}

.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.span2{grid-column:span 2}
@media(max-width:580px){.grid{grid-template-columns:1fr}.span2{grid-column:span 1}}

.field{display:flex;flex-direction:column;gap:5px}
label{font-size:12px;color:#666;font-weight:500}
label .req{color:#E24B4A;margin-left:2px}
input,select,textarea{
    padding:9px 12px;border-radius:8px;border:1px solid #e0e0e0;
    font-size:14px;font-family:inherit;background:#fff;
    transition:border-color .15s,box-shadow .15s;width:100%;
}
input:focus,select:focus,textarea:focus{
    outline:none;border-color:#1D9E75;
    box-shadow:0 0 0 3px #1D9E7518;
}
textarea{resize:vertical;min-height:80px}

.toggle-row{display:flex;align-items:center;gap:10px;padding:10px 0}
.toggle-row label{font-size:13px;color:#444;font-weight:400;cursor:pointer}
input[type=checkbox]{width:16px;height:16px;accent-color:#1D9E75;cursor:pointer;flex-shrink:0}

.divider{height:1px;background:#f0f0f0;margin:4px 0 16px}

.btn{padding:10px 24px;border-radius:9px;border:none;font-size:14px;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px;transition:all .15s}
.btn-p{background:#1D9E75;color:#fff}
.btn-p:hover{background:#188f68;transform:translateY(-1px)}
.btn-o{background:#fff;color:#555;border:1px solid #ddd}
.btn-o:hover{background:#f5f5f3}
.btn-danger{background:#fff;color:#E24B4A;border:1px solid #fcc}
.btn-danger:hover{background:#fcebeb}

.form-footer{position:sticky;bottom:0;background:#f5f5f3;border-top:1px solid #eee;padding:14px 0;margin-top:8px}
.form-footer-inner{display:flex;gap:10px;align-items:center;max-width:800px;margin:0 auto;padding:0 16px;flex-wrap:wrap}
</style>
</head>
<body>
<div class="wrap">

<a href="/Kundenuebersicht_JP.php?client=<?= urlencode($client_id) ?>" class="back">← Zurück zum Profil</a>

<div class="page-header">
  <div class="page-title"><?= htmlspecialchars($c['full_name']) ?></div>
  <a href="/Kundenuebersicht_JP.php?client=<?= urlencode($client_id) ?>" class="btn btn-o" style="font-size:12px">
    Profil ansehen
  </a>
</div>
<div class="page-sub">Kundenprofil bearbeiten</div>

<?php if ($msg): ?><div class="msg">✓ <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="err">⚠️ <?= htmlspecialchars($err) ?></div><?php endif; ?>

<form method="POST" action="/kunde_bearbeiten.php?client=<?= urlencode($client_id) ?>">

  <!-- ── Stammdaten ── -->
  <div class="card">
    <div class="card-title">👤 Stammdaten</div>
    <div class="grid">
      <div class="field span2">
        <label>Vollständiger Name <span class="req">*</span></label>
        <input type="text" name="full_name" value="<?= val('full_name',$c) ?>" required>
      </div>
      <div class="field">
        <label>E-Mail</label>
        <input type="email" name="email" value="<?= val('email',$c) ?>">
      </div>
      <div class="field">
        <label>Telefon</label>
        <input type="tel" name="phone" value="<?= val('phone',$c) ?>">
      </div>
      <div class="field">
        <label>Geburtsdatum</label>
        <input type="date" name="birthdate" value="<?= val('birthdate',$c) ?>">
      </div>
      <div class="field">
    <label>Startdatum</label>
    <input type="date" name="start_date" value="<?= val('start_date',$c) ?>">
</div>
      <div class="field">
        <label>Geschlecht</label>
        <select name="gender">
          <option value="">– wählen –</option>
          <?php foreach (['männlich','weiblich','divers'] as $g): ?>
            <option value="<?= $g ?>" <?= ($c['gender']??'')===$g?'selected':''?>><?= ucfirst($g) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Körpergröße (cm)</label>
        <input type="number" name="height_cm" value="<?= val('height_cm',$c) ?>" min="100" max="250">
      </div>
      <div class="field">
        <label>Beruf</label>
        <input type="text" name="profession" value="<?= val('profession',$c) ?>">
      </div>
      <div class="field">
        <label>LinkedIn URL</label>
        <input type="url" name="linkedin_url" value="<?= val('linkedin_url',$c) ?>" placeholder="https://linkedin.com/in/…">
      </div>
      <div class="field">
        <label>Lead-Quelle</label>
        <select name="lead_source">
          <option value="">– wählen –</option>
          <?php foreach (['Instagram','LinkedIn','Empfehlung','Google','Podcast','Messe','Sonstiges'] as $ls): ?>
            <option value="<?= $ls ?>" <?= ($c['lead_source']??'')===$ls?'selected':''?>><?= $ls ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Stress Tracking</label>
        <input type="text" name="stress_tracking" value="<?= val('stress_tracking',$c) ?>">
      </div>
    </div>
    <div class="divider" style="margin-top:16px"></div>
    <div class="toggle-row">
      <input type="checkbox" name="active" id="active" <?= !empty($c['active'])?'checked':'' ?>>
      <label for="active">Kunde ist aktiv</label>
    </div>
    <div class="toggle-row">
      <input type="checkbox" name="team_coaching_upsell" id="team_upsell" <?= !empty($c['team_coaching_upsell'])?'checked':'' ?>>
      <label for="team_upsell">Team Coaching Upsell</label>
    </div>
  </div>

  <!-- ── Lieferadresse ── -->
  <div class="card">
    <div class="card-title">📦 Lieferadresse</div>
    <div class="grid">
      <div class="field">
        <label>Name</label>
        <input type="text" name="delivery_name" value="<?= val('delivery_name',$c) ?>">
      </div>
      <div class="field">
        <label>Firma</label>
        <input type="text" name="delivery_company" value="<?= val('delivery_company',$c) ?>">
      </div>
      <div class="field span2">
        <label>Straße &amp; Hausnummer</label>
        <input type="text" name="delivery_street" value="<?= val('delivery_street',$c) ?>">
      </div>
      <div class="field">
        <label>PLZ</label>
        <input type="text" name="delivery_zip" value="<?= val('delivery_zip',$c) ?>">
      </div>
      <div class="field">
        <label>Stadt</label>
        <input type="text" name="delivery_city" value="<?= val('delivery_city',$c) ?>">
      </div>
      <div class="field span2">
        <label>Land</label>
        <input type="text" name="delivery_country" value="<?= val('delivery_country',$c) ?>">
      </div>
    </div>
    <div style="margin-top:12px">
      <button type="button" class="btn btn-o" style="font-size:12px;padding:6px 14px"
        onclick="copyDeliveryToBilling()">→ Auch als Rechnungsadresse verwenden</button>
    </div>
  </div>

  <!-- ── Rechnungsadresse ── -->
  <div class="card">
    <div class="card-title">🧾 Rechnungsadresse</div>
    <div class="grid">
      <div class="field">
        <label>Name</label>
        <input type="text" name="billing_name" id="billing_name" value="<?= val('billing_name',$c) ?>">
      </div>
      <div class="field">
        <label>Firma</label>
        <input type="text" name="billing_company" id="billing_company" value="<?= val('billing_company',$c) ?>">
      </div>
      <div class="field span2">
        <label>Straße &amp; Hausnummer</label>
        <input type="text" name="billing_street" id="billing_street" value="<?= val('billing_street',$c) ?>">
      </div>
      <div class="field">
        <label>PLZ</label>
        <input type="text" name="billing_zip" id="billing_zip" value="<?= val('billing_zip',$c) ?>">
      </div>
      <div class="field">
        <label>Stadt</label>
        <input type="text" name="billing_city" id="billing_city" value="<?= val('billing_city',$c) ?>">
      </div>
      <div class="field span2">
        <label>Land</label>
        <input type="text" name="billing_country" id="billing_country" value="<?= val('billing_country',$c) ?>">
      </div>
    </div>
  </div>

  <!-- ── Integrationen ── -->
  <div class="card">
    <div class="card-title">🔗 Integrationen &amp; Nummern</div>
    <div class="grid">
      <div class="field">
        <label>HubSpot Deal-ID</label>
        <input type="text" name="hubspot_deal_id" value="<?= val('hubspot_deal_id',$c) ?>">
      </div>
      <div class="field">
        <label>HubSpot Kontakt-ID</label>
        <input type="text" name="hubspot_contact_id" value="<?= val('hubspot_contact_id',$c) ?>">
      </div>
      <div class="field">
        <label>Kundennummer</label>
        <input type="text" name="customer_number" value="<?= val('customer_number',$c) ?>">
      </div>
    </div>
  </div>

  <!-- ── Coach-Notizen ── -->
  <div class="card">
    <div class="card-title">📝 Coach-Notizen</div>
    <div class="field">
      <textarea name="coach_notes"><?= val('coach_notes',$c) ?></textarea>
    </div>
  </div>

  <!-- ── Gefahrenzone ── -->
  <div class="card" style="border-color:#fcc">
    <div class="card-title" style="color:#E24B4A">⚠️ Gefahrenzone</div>
    <p style="font-size:13px;color:#888;margin-bottom:12px">
      Kunde auf inaktiv setzen oder dauerhaft löschen.
    </p>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
    <?php if ($c['active']): ?>
        <button type="submit" name="deactivate" value="1" class="btn btn-o" style="font-size:13px"
          onclick="return confirm('Kunde auf inaktiv setzen?')">
          Auf inaktiv setzen
        </button>
      <?php else: ?>
        <button type="submit" name="reactivate" value="1" class="btn btn-p" style="font-size:13px"
          onclick="return confirm('Kunde wieder auf aktiv setzen?')">
          Auf aktiv setzen
        </button>
      <?php endif; ?>
      <button type="button" class="btn btn-danger" style="font-size:13px"
        onclick="deleteClient()">
        Kunden löschen
      </button>
    </div>
  </div>

  <!-- Sticky Footer -->
  <div class="form-footer">
    <div class="form-footer-inner">
      <button type="submit" class="btn btn-p" style="min-width:200px">
        ✓ Änderungen speichern
      </button>
      <a href="/Kundenuebersicht_JP.php?client=<?= urlencode($client_id) ?>" class="btn btn-o">
        Abbrechen
      </a>
    </div>
  </div>

</form>
</div>

<script>
function copyDeliveryToBilling() {
  const fields = ['name','company','street','zip','city','country'];
  fields.forEach(f => {
    const src = document.querySelector(`[name="delivery_${f}"]`);
    const dst = document.getElementById(`billing_${f}`);
    if (src && dst) dst.value = src.value;
  });
}

async function deleteClient() {
  if (!confirm('Kunden wirklich dauerhaft löschen? Das kann nicht rückgängig gemacht werden!')) return;
  if (!confirm('Wirklich sicher? Alle Daten (Blutwerte, Reports etc.) werden gelöscht!')) return;

  const res = await fetch('<?= APP_BASE_URL ?>/delete_client.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({client_id: '<?= addslashes($client_id) ?>'})
  });
  const d = await res.json();
  if (d.ok) {
    location.href = '/Kundenuebersicht_JP.php';
  } else {
    alert('Fehler beim Löschen: ' + (d.error || 'Unbekannt'));
  }
}
</script>
<script>
// Warnung beim Verlassen mit ungespeicherten Aenderungen (Trello #32, KADENZ 29.11.2026)
(function () {
  var form = document.querySelector('form[method="POST"]');
  if (!form) return;
  var geaendert = false;
  form.addEventListener('input', function () { geaendert = true; });
  form.addEventListener('change', function () { geaendert = true; });
  form.addEventListener('submit', function () { geaendert = false; });
  window.addEventListener('beforeunload', function (e) {
    if (!geaendert) return;
    e.preventDefault(); e.returnValue = '';
  });
})();
</script>
</body>
</html>
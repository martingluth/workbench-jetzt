<?php
/**
 * kunde_neu.php – Neuen Kunden anlegen
 * JETZT Performance CRM
 */

// Konstanten direkt (falls keine config.php)
require_once __DIR__ . '/config.php';

function sbPost(string $path, array $body): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: '           . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
        'Prefer: return=representation',
    ]);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode($r, true) ?? [];
}

$msg       = '';
$err       = '';
$new_id    = '';
$form_data = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Pflichtfelder prüfen
    if (empty(trim($_POST['full_name'] ?? ''))) {
        $err = 'Bitte gib mindestens den vollständigen Namen ein.';
    } else {
        $payload = [
            'full_name'            => trim($_POST['full_name']),
            'active'               => isset($_POST['active']),
            'team_coaching_upsell' => isset($_POST['team_coaching_upsell']),
        ];

       

        $optional = [
            'email','phone','birthdate','gender','profession',
            'lead_source','stress_tracking','start_date','delivery_name',
            'delivery_company','delivery_street','delivery_zip',
            'delivery_city','delivery_country','billing_name',
            'billing_company','billing_street','billing_zip',
            'billing_city','billing_country','hubspot_deal_id',
            'hubspot_contact_id','coach_notes',
            'linkedin_url','program',
        ];
        foreach ($optional as $field) {
            $v = trim($_POST[$field] ?? '');
            if ($v !== '') $payload[$field] = $v;
        }

        if (!empty($_POST['height_cm'])) {
            $payload['height_cm'] = (float)$_POST['height_cm'];
        }

        $result = sbPost('clients', $payload);

        if (!empty($result[0]['id'])) {
            $new_id = $result[0]['id'];
            $msg = 'Kunde erfolgreich angelegt!';
        
            // ── Maßnahmen automatisch anlegen ────────────────────
            $start = new DateTime($_POST['start_date'] ?: date('Y-m-d'));
        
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
                    'client_id' => $new_id,
                    'massnahme' => $m['massnahme'],
                    'woche'     => $m['woche'],
                    'stufe'     => 1,
                    'status'    => 'zu_besprechen',
                    'due_date'  => $due->format('Y-m-d'),
                ]);
            }
        
        } elseif (!empty($result['code'])) {
            $err = 'Fehler: ' . ($result['message'] ?? json_encode($result));
            $form_data = $_POST;
        } else {
            $err = 'Debug: ' . json_encode($result);
            $form_data = $_POST;
        }
    }
}

require_once __DIR__ . '/programme_jp.php'; // Programme und Farben (KADENZ 29.11.2026, Trello #28)

function val(string $key, array $data): string {
    return htmlspecialchars($data[$key] ?? '');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Neuer Kunde – JETZT Performance</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;font-size:14px;background:#f5f5f3;color:#1a1a1a}
.wrap{max-width:800px;margin:0 auto;padding:24px 16px 60px}

a.back{color:#1D9E75;text-decoration:none;font-size:13px;display:inline-block;margin-bottom:20px}
a.back:hover{text-decoration:underline}

.page-title{font-size:22px;font-weight:700;margin-bottom:4px}
.page-sub{font-size:13px;color:#888;margin-bottom:28px}

/* Messages */
.msg{background:#E1F5EE;color:#0F6E56;border-radius:10px;padding:12px 18px;margin-bottom:20px;font-size:13px;display:flex;align-items:center;gap:10px}
.err{background:#FCEBEB;color:#A32D2D;border-radius:10px;padding:12px 18px;margin-bottom:20px;font-size:13px}

/* Success state */
.success-card{background:#fff;border-radius:14px;border:1px solid #eee;padding:32px;text-align:center;margin-bottom:20px}
.success-icon{font-size:40px;margin-bottom:12px}
.success-card h2{font-size:18px;font-weight:700;margin-bottom:8px}
.success-card p{font-size:13px;color:#888;margin-bottom:20px}
.success-actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap}

/* Cards */
.card{background:#fff;border-radius:14px;border:1px solid #eee;padding:22px 24px;margin-bottom:16px}
.card-title{font-size:12px;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.07em;margin-bottom:16px;display:flex;align-items:center;gap:8px}

/* Form grid */
.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.grid.tri{grid-template-columns:1fr 1fr 1fr}
.span2{grid-column:span 2}
.span3{grid-column:span 3}
@media(max-width:580px){
  .grid,.grid.tri{grid-template-columns:1fr}
  .span2,.span3{grid-column:span 1}
}

.field{display:flex;flex-direction:column;gap:5px}
label{font-size:12px;color:#666;font-weight:500}
label .req{color:#E24B4A;margin-left:2px}
input,select,textarea{
  padding:9px 12px;border-radius:8px;border:1px solid #e0e0e0;
  font-size:14px;font-family:inherit;background:#fff;
  transition:border-color .15s,box-shadow .15s;
  width:100%;
}
input:focus,select:focus,textarea:focus{
  outline:none;border-color:#1D9E75;
  box-shadow:0 0 0 3px #1D9E7518;
}
input::placeholder,textarea::placeholder{color:#ccc}
textarea{resize:vertical;min-height:80px}

/* Toggle / Checkbox */
.toggle-row{display:flex;align-items:center;gap:10px;padding:10px 0}
.toggle-row label{font-size:13px;color:#444;font-weight:400;cursor:pointer}
input[type=checkbox]{width:16px;height:16px;accent-color:#1D9E75;cursor:pointer;flex-shrink:0}

/* Divider */
.divider{height:1px;background:#f0f0f0;margin:4px 0 16px}

/* Buttons */
.btn{padding:10px 24px;border-radius:9px;border:none;font-size:14px;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:6px;transition:all .15s}
.btn-p{background:#1D9E75;color:#fff}
.btn-p:hover{background:#188f68;transform:translateY(-1px)}
.btn-o{background:#fff;color:#555;border:1px solid #ddd}
.btn-o:hover{background:#f5f5f3}
.btn-lg{padding:13px 32px;font-size:15px;width:100%;justify-content:center;margin-top:8px}

/* Sticky footer */
.form-footer{position:sticky;bottom:0;background:#f5f5f3;border-top:1px solid #eee;padding:14px 0;margin-top:24px}
</style>
</head>
<body>
<div class="wrap">

<a href="/Kundenuebersicht_JP.php" class="back">← Zurück zur Übersicht</a>

<div class="page-title">Neuer Kunde</div>
<div class="page-sub">JETZT Performance · Kundenprofil anlegen</div>

<?php if ($msg && $new_id): ?>
<!-- Erfolg -->
<div class="success-card">
  <div class="success-icon">🎉</div>
  <h2><?= htmlspecialchars($_POST['full_name'] ?? 'Kunde') ?> wurde angelegt</h2>
  <p>Das Profil wurde erfolgreich in der Datenbank gespeichert.</p>
  <div class="success-actions">
    <a href="/Kundenuebersicht_JP.php?client=<?= urlencode($new_id) ?>" class="btn btn-p">Profil öffnen →</a>
    <a href="/kunde_neu.php" class="btn btn-o">Weiteren Kunden anlegen</a>
    <a href="/Kundenuebersicht_JP.php" class="btn btn-o">Zur Übersicht</a>
  </div>
</div>

<?php else: ?>

<?php if ($err): ?><div class="err">⚠️ <?= htmlspecialchars($err) ?></div><?php endif; ?>

<form method="POST" action="/kunde_neu.php" id="mainForm">

  <!-- ── Stammdaten ── -->
  <div class="card">
    <div class="card-title">👤 Stammdaten</div>
    <div class="grid">
      <div class="field span2">
        <label>Vollständiger Name <span class="req">*</span></label>
        <input type="text" name="full_name" value="<?= val('full_name',$form_data) ?>"
          placeholder="z.B. Anna Müller" required autofocus>
      </div>
      <div class="field">
        <label>E-Mail <span class="req">*</span></label>
        <input type="email" name="email" value="<?= val('email',$form_data) ?>"
          placeholder="anna@beispiel.de">
      </div>
      <div class="field">
        <label>Telefon</label>
        <input type="tel" name="phone" value="<?= val('phone',$form_data) ?>"
          placeholder="+49 170 1234567">
      </div>
      <div class="field">
        <label>Geburtsdatum</label>
        <input type="date" name="birthdate" value="<?= val('birthdate',$form_data) ?>">
      </div>
      <div class="field">
    <label>Startdatum <span class="req">*</span></label>
    <input type="date" name="start_date" value="<?= val('start_date',$form_data) ?: date('Y-m-d') ?>" required>
    
</div>
      <div class="field">
        <label>Geschlecht</label>
        <select name="gender">
          <option value="">– wählen –</option>
          <option value="männlich"   <?= ($form_data['gender']??'')==='männlich'  ?'selected':''?>>Männlich</option>
          <option value="weiblich"   <?= ($form_data['gender']??'')==='weiblich'  ?'selected':''?>>Weiblich</option>
          <option value="divers"     <?= ($form_data['gender']??'')==='divers'    ?'selected':''?>>Divers</option>
        </select>
      </div>
      <div class="field">
        <label>Körpergröße (cm)</label>
        <input type="number" name="height_cm" value="<?= val('height_cm',$form_data) ?>"
          placeholder="175" min="100" max="250">
      </div>
      <div class="field">
        <label>Programm</label>
        <select name="program">
          <option value="">– wählen –</option>
          <?php foreach (programme() as $pName => $pFarbe): ?>
            <option value="<?= htmlspecialchars($pName) ?>" <?= (($form_data['program'] ?? '')===$pName)?'selected':''?>><?= htmlspecialchars($pName) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Beruf</label>
        <input type="text" name="profession" value="<?= val('profession',$form_data) ?>"
          placeholder="z.B. Manager, Arzt…">
      </div>
      <div class="field">
        <label>Lead-Quelle</label>
        <select name="lead_source">
          <option value="">– wählen –</option>
          <?php foreach (['Instagram','LinkedIn','Empfehlung','Google','Podcast','Messe','Sonstiges'] as $ls): ?>
            <option value="<?= $ls ?>" <?= ($form_data['lead_source']??'')===$ls?'selected':''?>><?= $ls ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Stress Tracking</label>
        <input type="text" name="stress_tracking" value="<?= val('stress_tracking',$form_data) ?>"
          placeholder="z.B. Oura, Whoop…">
      </div>
    </div>

    <div class="divider" style="margin-top:16px"></div>
    <div class="toggle-row">
      <input type="checkbox" name="active" id="active" <?= !isset($form_data['active']) || $form_data['active'] ? 'checked' : '' ?>>
      <label for="active">Kunde ist aktiv</label>
    </div>
    <div class="toggle-row">
      <input type="checkbox" name="team_coaching_upsell" id="team_upsell" <?= !empty($form_data['team_coaching_upsell']) ? 'checked' : '' ?>>
      <label for="team_upsell">Team Coaching Upsell</label>
    </div>
  </div>

  <!-- ── Lieferadresse ── -->
  <div class="card">
    <div class="card-title">📦 Lieferadresse</div>
    <div class="grid">
      <div class="field">
        <label>Name</label>
        <input type="text" name="delivery_name" value="<?= val('delivery_name',$form_data) ?>" placeholder="Empfängername">
      </div>
      <div class="field">
        <label>Firma (optional)</label>
        <input type="text" name="delivery_company" value="<?= val('delivery_company',$form_data) ?>" placeholder="Firmenname">
      </div>
      <div class="field span2">
        <label>Straße &amp; Hausnummer</label>
        <input type="text" name="delivery_street" value="<?= val('delivery_street',$form_data) ?>" placeholder="Musterstraße 12">
      </div>
      <div class="field">
        <label>PLZ</label>
        <input type="text" name="delivery_zip" value="<?= val('delivery_zip',$form_data) ?>" placeholder="80333">
      </div>
      <div class="field">
        <label>Stadt</label>
        <input type="text" name="delivery_city" value="<?= val('delivery_city',$form_data) ?>" placeholder="München">
      </div>
      <div class="field span2">
        <label>Land</label>
        <input type="text" name="delivery_country" value="<?= val('delivery_country',$form_data) ?: 'Deutschland' ?>" placeholder="Deutschland">
      </div>
    </div>
    <div style="margin-top:12px">
      <button type="button" class="btn btn-o" style="font-size:12px;padding:6px 14px"
        onclick="copyDeliveryToBilling()">
        → Auch als Rechnungsadresse verwenden
      </button>
    </div>
  </div>

  <!-- ── Rechnungsadresse ── -->
  <div class="card">
    <div class="card-title">🧾 Rechnungsadresse</div>
    <div class="grid">
      <div class="field">
        <label>Name</label>
        <input type="text" name="billing_name" id="billing_name" value="<?= val('billing_name',$form_data) ?>" placeholder="Rechnungsempfänger">
      </div>
      <div class="field">
        <label>Firma (optional)</label>
        <input type="text" name="billing_company" id="billing_company" value="<?= val('billing_company',$form_data) ?>" placeholder="Firmenname">
      </div>
      <div class="field span2">
        <label>Straße &amp; Hausnummer</label>
        <input type="text" name="billing_street" id="billing_street" value="<?= val('billing_street',$form_data) ?>" placeholder="Musterstraße 12">
      </div>
      <div class="field">
        <label>PLZ</label>
        <input type="text" name="billing_zip" id="billing_zip" value="<?= val('billing_zip',$form_data) ?>" placeholder="80333">
      </div>
      <div class="field">
        <label>Stadt</label>
        <input type="text" name="billing_city" id="billing_city" value="<?= val('billing_city',$form_data) ?>" placeholder="München">
      </div>
      <div class="field span2">
        <label>Land</label>
        <input type="text" name="billing_country" id="billing_country" value="<?= val('billing_country',$form_data) ?: 'Deutschland' ?>" placeholder="Deutschland">
      </div>
    </div>
  </div>

  <!-- ── Integrationen & Nummern ── -->
  <div class="card">
    <div class="card-title">🔗 Integrationen &amp; Nummern</div>
    <div class="grid">
      <div class="field">
        <label>HubSpot Deal-ID</label>
        <input type="text" name="hubspot_deal_id" value="<?= val('hubspot_deal_id',$form_data) ?>" placeholder="z.B. 12345678">
      </div>
      <div class="field">
        <label>HubSpot Kontakt-ID</label>
        <input type="text" name="hubspot_contact_id" value="<?= val('hubspot_contact_id',$form_data) ?>" placeholder="z.B. 87654321">
      </div>
    </div>
  </div>

  <!-- ── Coach-Notizen ── -->
  <div class="card">
    <div class="card-title">📝 Coach-Notizen</div>
    <div class="field">
      <label>Notizen (optional)</label>
      <textarea name="coach_notes" placeholder="Erste Eindrücke, Ziele, Besonderheiten…"><?= val('coach_notes',$form_data) ?></textarea>
    </div>
  </div>

  <!-- Sticky Footer -->
  <div class="form-footer">
    <div style="display:flex;gap:10px;align-items:center;max-width:800px;margin:0 auto;padding:0 16px">
      <button type="submit" class="btn btn-p btn-lg" style="max-width:320px">
        ✓ Kunden anlegen
      </button>
      <a href="/Kundenuebersicht_JP.php" class="btn btn-o">Abbrechen</a>
    </div>
  </div>

</form>
<?php endif; ?>

</div><!-- /wrap -->

<script>
function copyDeliveryToBilling() {
  const fields = ['name','company','street','zip','city','country'];
  fields.forEach(f => {
    const src = document.querySelector(`[name="delivery_${f}"]`);
    const dst = document.getElementById(`billing_${f}`);
    if (src && dst) dst.value = src.value;
  });
}

// Email → billing_name vorausfüllen wenn leer
document.querySelector('[name="full_name"]').addEventListener('blur', function() {
  const bn = document.getElementById('billing_name');
  if (!bn.value) bn.value = this.value;
  const dn = document.querySelector('[name="delivery_name"]');
  if (!dn.value) dn.value = this.value;
});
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
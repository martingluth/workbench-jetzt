<?php
/**
 * Supplementplan_JP.php - Druckansicht des Supplementplans je Klient (A8)
 * JETZT Performance Workbench
 *
 * Aufruf: Supplementplan_JP.php?client=<uuid>
 *
 * Gestaltung angelehnt an "Praeventivmedizinische Blutwerte JETZT Performance":
 * heller Hintergrund, weisse Karten, zweizeilige Ueberschrift mit bronzefarbener
 * Kursivzeile, Sektionsueberschriften in Bronze, Pillen fuer den Status,
 * Logo klein und zentriert in der Fusszeile.
 *
 * Bewusst keine PDF-Bibliothek auf dem Server, sondern eine Druckansicht.
 * Der Coach druckt ueber den Browser und waehlt dort "Als PDF sichern".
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

$client_id = isset($_GET['client']) ? trim($_GET['client']) : '';

$client = null;
if ($client_id !== '') {
    $treffer = sb('clients?id=eq.' . urlencode($client_id) . '&select=id,full_name,program&limit=1');
    if (count($treffer) > 0) $client = $treffer[0];
}

$katalog = sb('supplement_katalog?select=id,name,kategorie,einnahme_hinweis');
$k_name  = array();
$k_kat   = array();
$k_hinw  = array();
foreach ($katalog as $k) {
    $k_name[$k['id']] = $k['name'];
    $k_kat[$k['id']]  = isset($k['kategorie']) ? $k['kategorie'] : '';
    $k_hinw[$k['id']] = isset($k['einnahme_hinweis']) ? $k['einnahme_hinweis'] : '';
}

$eintraege = array();
if ($client) {
    $eintraege = sb('client_supplemente?client_id=eq.' . urlencode($client_id)
        . '&status=in.(aktiv,pausiert)'
        . '&select=katalog_id,praeparat_freitext,menge,einheit,dosierung_text,einnahme_zeitpunkt,status,beginn'
        . '&order=status.asc');
}

function planName(array $e, array $namen): string {
    if (!empty($e['katalog_id']) && isset($namen[$e['katalog_id']])) return $namen[$e['katalog_id']];
    if (!empty($e['praeparat_freitext'])) return $e['praeparat_freitext'];
    return 'ohne Namen';
}

function planDosis(array $e): string {
    if ($e['menge'] !== null && $e['menge'] !== '') {
        $m = rtrim(rtrim(number_format((float)$e['menge'], 2, ',', '.'), '0'), ',');
        return $m . (empty($e['einheit']) ? '' : ' ' . $e['einheit']);
    }
    return !empty($e['dosierung_text']) ? $e['dosierung_text'] : '';
}

// Nach Kategorie gruppieren, damit das Blatt dieselbe Gliederung hat wie das Blutwerte-Dokument
$gruppen = array();
foreach ($eintraege as $e) {
    $kat = (!empty($e['katalog_id']) && !empty($k_kat[$e['katalog_id']]))
         ? $k_kat[$e['katalog_id']] : 'Weitere';
    $gruppen[$kat][] = $e;
}
$reihenfolge = array('Vitamin', 'Mineralstoff', 'Spurenelement', 'Fettsäure', 'Aminosäure', 'Weitere');
$sortiert = array();
foreach ($reihenfolge as $kat) {
    if (isset($gruppen[$kat])) { $sortiert[$kat] = $gruppen[$kat]; unset($gruppen[$kat]); }
}
foreach ($gruppen as $kat => $liste) { $sortiert[$kat] = $liste; }

$gruppenTitel = array(
    'Vitamin'       => 'Vitamine',
    'Mineralstoff'  => 'Mineralstoffe',
    'Spurenelement' => 'Spurenelemente',
    'Fettsäure'     => 'Fettsäuren',
    'Aminosäure'    => 'Aminosäuren',
    'Weitere'       => 'Weitere Präparate'
);

$heute = date('d.m.Y');

// A3: gespeicherten Plan anzeigen (?plan=<id>), unveraendert aus dem Archiv
$planId = isset($_GET['plan']) ? trim($_GET['plan']) : '';
if ($planId !== '' && $client) {
    $gespeichert = sb('client_supplement_plaene?id=eq.' . urlencode($planId)
        . '&client_id=eq.' . urlencode($client_id) . '&select=plan_html,erstellt_am&limit=1');
    if (count($gespeichert) > 0) {
        $dt = new DateTime($gespeichert[0]['erstellt_am']);
        $dt->setTimezone(new DateTimeZone('Europe/Berlin'));
        $hinweisBox = '<div style="max-width:186mm;margin:0 auto 14px;background:#FFF6E5;color:#7A5200;'
            . 'border-radius:6px;padding:8px 12px;font-size:12px" class="fehler-nicht-drucken">'
            . 'Gespeicherter Plan vom ' . $dt->format('d.m.Y H:i') . ' Uhr (Archivansicht, nicht der aktuelle Stand).</div>';
        $seite = $gespeichert[0]['plan_html'];
        $pos = strpos($seite, '<body>');
        if ($pos !== false) $seite = substr_replace($seite, '<body>' . $hinweisBox, $pos, 6);
        echo $seite;
        exit;
    }
}
ob_start();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<title>Plan Nahrungsergänzung<?= $client ? ' ' . htmlspecialchars($client['full_name']) : '' ?></title>
<style>
  @page { size: A4; margin: 12mm 12mm; }
  * { box-sizing: border-box; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif;
    color: #1a1a1a; background: #efeeec; margin: 0; padding: 22px 20px 32px;
    font-size: 14px; line-height: 1.4;
    -webkit-print-color-adjust: exact; print-color-adjust: exact;
  }
  .blatt { max-width: 186mm; margin: 0 auto; }

  h1 { font-size: 27px; line-height: 1.1; margin: 0 0 14px; letter-spacing: -.02em; font-weight: 700; }
  h1 .zeile2 { display: block; color: #9d7d52; font-style: italic; font-weight: 700; }

  .einleitung { font-size: 13px; color: #333; margin: 0 0 16px; max-width: 150mm; }
  .einleitung strong { font-weight: 600; }

  .spaltenkopf { display: flex; gap: 14px; padding: 0 24px 6px; font-size: 15px; font-weight: 700; }
  .spaltenkopf .k1 { flex: 1 1 52%; }
  .spaltenkopf .k2 { flex: 0 0 30%; }
  .spaltenkopf .k3 { flex: 0 0 96px; }

  .sektion { font-size: 12px; font-weight: 700; color: #9d7d52; margin: 0 0 5px 4px; }

  .karte { background: #fff; border-radius: 12px; padding: 12px 24px; margin-bottom: 12px; }

  .zeile { display: flex; align-items: flex-start; gap: 14px; padding: 7px 0; }
  .zeile + .zeile { border-top: 1px solid #f2f1ef; }
  .zeile .name  { flex: 1 1 52%; }
  .zeile .dosis { flex: 0 0 30%; font-size: 13px; }
  .zeile .pille { flex: 0 0 96px; text-align: right; }

  .kasten { display: inline-block; width: 9px; height: 9px; border: 1px solid #9a9a9a;
            margin-right: 7px; vertical-align: 1px; }
  .praeparat { font-weight: 600; font-size: 13px; }
  .unterzeile { font-size: 11.5px; color: #5a5a5a; font-style: italic; margin: 1px 0 0 16px; }
  .dosis .zeitpunkt { display: block; font-size: 11.5px; color: #5a5a5a; font-style: italic; margin-top: 1px; }

  .pille-aktiv    { font-size: 10px; font-weight: 600; color: #4a3a22; background: #e3cfae;
                    border-radius: 999px; padding: 3px 10px; white-space: nowrap; }
  .pille-pausiert { font-size: 10px; font-weight: 600; color: #6a6a6a; background: #f0efed;
                    border: 1px solid #e0dedb; border-radius: 999px; padding: 2px 9px; white-space: nowrap; }
  .zeile.ist-pausiert .praeparat,
  .zeile.ist-pausiert .dosis { color: #8d8d8d; }

  .fuss { text-align: center; margin-top: 14px; }
  .fuss img { height: 22px; opacity: .85; }
  .fusstext { font-size: 10.5px; color: #6f6f6f; line-height: 1.45; max-width: 150mm;
              margin: 14px auto 10px; text-align: center; }

  .leer { color: #777; padding: 16px 0; }

  .leiste { max-width: 186mm; margin: 0 auto 16px; display: flex; gap: 10px; align-items: center; }
  .btn { font-size: 13px; padding: 8px 16px; border: 1px solid #1a1a1a; background: #1a1a1a;
         color: #fff; border-radius: 6px; cursor: pointer; font-family: inherit; }
  .btn-o { background: #fff; color: #1a1a1a; text-decoration: none; display: inline-block; }
  .fehler { max-width: 186mm; margin: 0 auto 14px; background: #FCEBEB; color: #A32D2D;
            border: 1px solid #f5c2c2; border-radius: 8px; padding: 10px 14px; font-size: 13px; }

  /* Netz fuer lange Plaene: greift, wenn der Inhalt sonst umbricht */
  body.eng h1 { font-size: 23px; margin-bottom: 10px; }
  body.eng .einleitung { font-size: 12px; margin-bottom: 12px; }
  body.eng .karte { padding: 9px 20px; margin-bottom: 9px; }
  body.eng .zeile { padding: 5px 0; }
  body.eng .praeparat, body.eng .dosis { font-size: 12.2px; }
  body.eng .unterzeile, body.eng .dosis .zeitpunkt { font-size: 10.5px; }
  body.eng .sektion { font-size: 11px; margin-bottom: 4px; }
  body.eng .spaltenkopf { font-size: 13px; padding-bottom: 4px; }
  body.eng .fusstext { font-size: 9.5px; margin: 10px auto 8px; }
  body.eng .fuss img { height: 18px; }

  body.sehr-eng h1 { font-size: 20px; margin-bottom: 8px; }
  body.sehr-eng .einleitung { font-size: 11px; margin-bottom: 9px; }
  body.sehr-eng .karte { padding: 6px 16px; margin-bottom: 7px; }
  body.sehr-eng .zeile { padding: 3.5px 0; }
  body.sehr-eng .praeparat, body.sehr-eng .dosis { font-size: 11.2px; }
  body.sehr-eng .unterzeile, body.sehr-eng .dosis .zeitpunkt { font-size: 9.5px; }
  body.sehr-eng .sektion { font-size: 10px; margin-bottom: 3px; }
  body.sehr-eng .spaltenkopf { font-size: 12px; padding-bottom: 3px; }
  body.sehr-eng .fusstext { font-size: 9px; margin: 8px auto 6px; }
  body.sehr-eng .fuss img { height: 16px; }

  @media print {
    body { padding: 0; }
    .leiste, .fehler { display: none; }
    .karte { break-inside: avoid; page-break-inside: avoid; }
    .zeile { break-inside: avoid; page-break-inside: avoid; }
  }
</style>
</head>
<body>

<?php if ($GLOBALS['db_fehler']): ?>
<div class="fehler"><strong>Diese Ansicht ist unvollständig.</strong> <?= htmlspecialchars($GLOBALS['db_fehler']) ?></div>
<?php endif; ?>

<div class="leiste">
  <button class="btn" onclick="window.print()">Drucken oder als PDF sichern</button>
  <?php if ($client): ?>
    <a class="btn btn-o" href="Kundenuebersicht_JP.php?client=<?= urlencode($client_id) ?>">Zurück zum Profil</a>
  <?php endif; ?>
</div>

<div class="blatt">

  <h1>Dein persönlicher<span class="zeile2">Nahrungsergänzungsplan</span></h1>

  <?php if (!$client): ?>
    <p class="leer">Kein Klient ausgewählt. Die Seite wird aus dem Klientenprofil heraus geöffnet.</p>
  <?php else: ?>

  <div class="einleitung">
    <strong><?= htmlspecialchars($client['full_name']) ?></strong> · Stand <?= $heute ?><br>
    Diese Übersicht zeigt, welche Nahrungsergänzung aktuell für dich vorgesehen ist,
    in welcher Dosierung und zu welchem Zeitpunkt.
  </div>

  <?php if (count($eintraege) === 0): ?>
    <div class="karte"><p class="leer" style="margin:0">Für dich ist derzeit keine Nahrungsergänzung hinterlegt.</p></div>
  <?php else: ?>

    <div class="spaltenkopf">
      <div class="k1">Präparat</div>
      <div class="k2">Dosierung</div>
      <div class="k3"></div>
    </div>

    <?php foreach ($sortiert as $kat => $liste): ?>
    <div class="sektion"><?= htmlspecialchars(isset($gruppenTitel[$kat]) ? $gruppenTitel[$kat] : $kat) ?></div>
    <div class="karte">
      <?php foreach ($liste as $e):
        $istPause = ($e['status'] === 'pausiert');
        $hinweis  = (!empty($e['katalog_id']) && !empty($k_hinw[$e['katalog_id']]))
                  ? $k_hinw[$e['katalog_id']] : '';
        $seit     = empty($e['beginn']) ? '' : date('d.m.Y', strtotime($e['beginn']));
      ?>
      <div class="zeile <?= $istPause ? 'ist-pausiert' : '' ?>">
        <div class="name">
          <span class="kasten"></span><span class="praeparat"><?= htmlspecialchars(planName($e, $k_name)) ?></span>
          <?php if ($hinweis !== ''): ?>
            <div class="unterzeile"><?= htmlspecialchars($hinweis) ?></div>
          <?php endif; ?>
        </div>
        <div class="dosis">
          <?= htmlspecialchars(planDosis($e)) ?>
          <?php if (!empty($e['einnahme_zeitpunkt'])): ?>
            <span class="zeitpunkt"><?= htmlspecialchars($e['einnahme_zeitpunkt']) ?></span>
          <?php endif; ?>
        </div>
        <div class="pille">
          <?php if ($istPause): ?>
            <span class="pille-pausiert">pausiert</span>
          <?php else: ?>
            <span class="pille-aktiv"><?= $seit === '' ? 'aktiv' : 'seit ' . $seit ?></span>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>

    </div>
    <?php endforeach; ?>

  <?php endif; ?>

  <div class="fusstext">
    Dieser Plan gibt den Stand vom <?= $heute ?> wieder und ersetzt keine medizinische Beratung.
    Änderungen bitte immer mit deinem Coach abstimmen. Pausierte Präparate sind gekennzeichnet
    und werden bis auf Weiteres nicht eingenommen.
  </div>

  <div class="fuss">
    <img src="Logo_JP_schwarz_Kopie.png" alt="JETZT Performance">
  </div>

  <?php endif; ?>

</div>

<script>
// Eine Seite ist das Ziel. Passt der Inhalt nicht, wird zweistufig verdichtet.
// Nutzhoehe A4 bei 12 mm Rand: 297 - 24 = 273 mm, in Pixeln bei 96 dpi rund 1032.
(function () {
  var grenze = 1032;
  var blatt  = document.querySelector('.blatt');
  if (!blatt) return;
  function hoehe() { return blatt.getBoundingClientRect().height; }
  if (hoehe() > grenze) {
    document.body.classList.add('eng');
    if (hoehe() > grenze) {
      document.body.classList.remove('eng');
      document.body.classList.add('sehr-eng');
    }
  }
})();
</script>

</body>
</html>
<?php
// A3: Plan als Schnappschuss ablegen, wenn er sich gegenueber dem letzten geaendert hat
$planHtml = ob_get_clean();
echo $planHtml;
if ($client && count($eintraege) > 0 && !$GLOBALS['db_fehler']) {
    $norm  = str_replace($heute, '{{DATUM}}', $planHtml);
    $hash  = hash('sha256', $norm);
    $letzt = sb('client_supplement_plaene?client_id=eq.' . urlencode($client_id)
        . '&select=html_hash&order=erstellt_am.desc&limit=1');
    if (!$GLOBALS['db_fehler'] && (count($letzt) === 0 || $letzt[0]['html_hash'] !== $hash)) {
        $ch = curl_init(SUPABASE_URL . '/rest/v1/client_supplement_plaene');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(array(
            'client_id'  => $client_id,
            'erstellt_von' => 'Workbench',
            'html_hash'  => $hash,
            'plan_html'  => $planHtml,
        )));
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'apikey: ' . SUPABASE_ANON_KEY,
            'Authorization: Bearer ' . SUPABASE_ANON_KEY,
            'Content-Type: application/json',
            'Prefer: return=minimal',
        ));
        curl_exec($ch);
        curl_close($ch);
    }
}

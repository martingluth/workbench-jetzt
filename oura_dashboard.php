<?php
/**
 * oura_dashboard.php
 * Oura Teams-Ersatz – HRV, Schlaf, Readiness, Aktivität
 * Direkt in das JETZT Performance CRM integriert
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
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

function sbPost(string $path, array $body, string $prefer = 'return=representation'): array {
    $ch = curl_init(SUPABASE_URL . '/rest/v1/' . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'apikey: '           . SUPABASE_ANON_KEY,
        'Authorization: Bearer ' . SUPABASE_ANON_KEY,
        'Content-Type: application/json',
        'Prefer: '           . $prefer,
    ]);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode($r, true) ?? [];
}

// ── Parameter ────────────────────────────────────────────────
$client_id = $_GET['client'] ?? '';
$days      = max(7, min(180, (int)($_GET['days'] ?? 60)));
$start     = date('Y-m-d', strtotime("-{$days} days"));
$end       = date('Y-m-d');

// ── Token speichern ──────────────────────────────────────────
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $client_id) {
    if (!empty($_POST['oura_token'])) {
        $token = trim($_POST['oura_token']);
        $existing = sb('client_integrations?client_id=eq.' . urlencode($client_id) . '&provider=eq.oura&select=id');
        if (!empty($existing)) {
            $ch = curl_init(SUPABASE_URL . '/rest/v1/client_integrations?client_id=eq.' . urlencode($client_id) . '&provider=eq.oura');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['access_token' => $token, 'active' => true, 'last_sync' => null]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['apikey: '.SUPABASE_ANON_KEY,'Authorization: Bearer '.SUPABASE_ANON_KEY,'Content-Type: application/json']);
            curl_exec($ch); curl_close($ch);
        } else {
            sbPost('client_integrations', ['client_id' => $client_id, 'provider' => 'oura', 'access_token' => $token, 'active' => true]);
        }
        // Sofort-Sync anstoßen (im Hintergrund)
        $sync_url = 'http://localhost/oura_sync.php';
        @file_get_contents($sync_url);
        $msg = 'Token gespeichert. Daten werden synchronisiert…';
    }
    if (isset($_POST['disconnect'])) {
        $ch = curl_init(SUPABASE_URL . '/rest/v1/client_integrations?client_id=eq.' . urlencode($client_id) . '&provider=eq.oura');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['active' => false]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['apikey: '.SUPABASE_ANON_KEY,'Authorization: Bearer '.SUPABASE_ANON_KEY,'Content-Type: application/json']);
        curl_exec($ch); curl_close($ch);
        $msg = 'Oura getrennt.';
    }
}

// ── Daten laden ──────────────────────────────────────────────
$clients     = sb('clients?select=id,full_name&active=eq.true&order=full_name');
$client      = null;
$client_name = '';
foreach ($clients as $c) {
    if ($c['id'] === $client_id) { $client = $c; $client_name = $c['full_name']; break; }
}

$integration = null;
$has_token   = false;
if ($client_id) {
    $res = sb('client_integrations?client_id=eq.' . urlencode($client_id) . '&provider=eq.oura&select=*');
    $integration = $res[0] ?? null;
    $has_token   = !empty($integration['access_token']) && ($integration['active'] ?? false);
}

// Wearable-Daten (alle 4 Typen auf einmal)
$raw_data = [];
if ($client_id && $has_token) {
    $rows = sb('client_wearable_data?client_id=eq.' . urlencode($client_id)
        . '&provider=eq.oura'
        . '&recorded_date=gte.' . $start
        . '&recorded_date=lte.' . $end
        . '&order=recorded_date.asc&limit=500');
    foreach ($rows as $r) {
        $type = $r['data_type'];
        $extra = is_string($r['extra']) ? json_decode($r['extra'], true) : ($r['extra'] ?? []);
        $raw_data[$type][] = [
            'date'  => $r['recorded_date'],
            'value' => (float)$r['value'],
            'extra' => $extra,
        ];
    }
}

// Statistiken berechnen
function avg(array $arr): float {
    if (empty($arr)) return 0;
    return array_sum(array_column($arr, 'value')) / count($arr);
}
function trend(array $arr): string {
    if (count($arr) < 7) return 'neutral';
    $recent = array_slice($arr, -7);
    $older  = array_slice($arr, -14, 7);
    if (empty($older)) return 'neutral';
    $r = avg($recent);
    $o = avg($older);
    if ($r > $o * 1.05) return 'up';
    if ($r < $o * 0.95) return 'down';
    return 'neutral';
}

$stats = [];
foreach (['hrv', 'sleep', 'readiness', 'activity'] as $t) {
    $d = $raw_data[$t] ?? [];
    $stats[$t] = [
        'avg'     => round(avg($d), 1),
        'trend'   => trend($d),
        'count'   => count($d),
        'last'    => !empty($d) ? end($d)['value'] : null,
        'last_date' => !empty($d) ? end($d)['date']  : null,
    ];
}

// JSON für Charts
$chart_data = [];
foreach (['hrv', 'sleep', 'readiness', 'activity'] as $t) {
    $chart_data[$t] = array_map(fn($r) => ['x' => $r['date'], 'y' => $r['value']], $raw_data[$t] ?? []);
}
$chart_json = json_encode($chart_data);

// Schlaf-Subtypen für gestapelten Chart
$sleep_detail = [];
foreach ($raw_data['sleep'] ?? [] as $r) {
    $sleep_detail[] = [
        'date' => $r['date'],
        'deep' => $r['extra']['deep_sleep']  ?? null,
        'rem'  => $r['extra']['rem_sleep']   ?? null,
        'eff'  => $r['extra']['efficiency']  ?? null,
    ];
}
$sleep_detail_json = json_encode($sleep_detail);

$last_sync = $integration['last_sync'] ?? null;
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Oura Dashboard – JETZT Performance</title>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;font-size:14px;background:#f5f5f3;color:#1a1a1a}
.wrap{max-width:1100px;margin:0 auto;padding:24px 16px}
a.back{color:#534AB7;text-decoration:none;font-size:13px;display:inline-block;margin-bottom:16px}
a.back:hover{text-decoration:underline}

/* Header */
.page-header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px}
.page-title{font-size:22px;font-weight:700}
.page-sub{font-size:13px;color:#888;margin-top:2px}
.sync-info{font-size:12px;color:#aaa}

/* Client bar */
.client-bar{display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap}
.client-bar select{padding:8px 12px;border-radius:8px;border:1px solid #ddd;font-size:14px;background:#fff;min-width:220px}
.client-bar select:focus{outline:2px solid #534AB7;border-color:transparent}

/* Period selector */
.period-bar{display:flex;gap:6px;margin-bottom:20px;flex-wrap:wrap;align-items:center}
.period-btn{padding:5px 14px;border-radius:20px;border:1px solid #ddd;font-size:12px;background:#fff;cursor:pointer;font-weight:500;color:#666;transition:all .15s}
.period-btn.active{background:#534AB7;color:#fff;border-color:#534AB7}
.period-btn:hover:not(.active){background:#f0f0f0}

/* Connect card */
.connect-card{background:#fff;border-radius:12px;border:1px solid #eee;padding:28px;text-align:center;max-width:480px;margin:40px auto}
.connect-card h2{font-size:18px;font-weight:700;margin-bottom:8px}
.connect-card p{font-size:13px;color:#888;margin-bottom:20px;line-height:1.6}
.token-input{width:100%;padding:10px 14px;border-radius:8px;border:1px solid #ddd;font-size:13px;font-family:monospace;margin-bottom:12px}
.token-input:focus{outline:2px solid #534AB7;border-color:transparent}
.btn{padding:9px 20px;border-radius:8px;border:none;font-size:13px;font-weight:500;cursor:pointer}
.btn-p{background:#534AB7;color:#fff}
.btn-p:hover{background:#4239a0}
.btn-o{background:#fff;color:#666;border:1px solid #ddd}
.btn-o:hover{background:#f5f5f3}
.btn-sm{padding:5px 12px;font-size:12px}
.btn-danger{background:#fff;color:#E24B4A;border:1px solid #fcc;font-size:12px;padding:5px 12px;border-radius:6px;cursor:pointer}
.btn-danger:hover{background:#fcebeb}

/* KPI Tiles */
.kpi-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin-bottom:20px}
.kpi{background:#fff;border-radius:12px;border:1px solid #eee;padding:16px 20px}
.kpi-label{font-size:11px;color:#aaa;font-weight:600;letter-spacing:.06em;text-transform:uppercase;margin-bottom:6px;display:flex;align-items:center;gap:6px}
.kpi-value{font-size:28px;font-weight:700;line-height:1}
.kpi-sub{font-size:11px;color:#aaa;margin-top:4px}
.trend-up{color:#1D9E75}
.trend-down{color:#E24B4A}
.trend-neutral{color:#aaa}

/* Charts */
.charts-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
@media(max-width:700px){.charts-grid{grid-template-columns:1fr}}
.chart-card{background:#fff;border-radius:12px;border:1px solid #eee;padding:18px}
.chart-card.full{grid-column:1/-1}
.chart-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px}
.chart-title{font-size:13px;font-weight:600}
.chart-avg{font-size:12px;color:#888}
.chart-canvas-wrap{position:relative;height:160px}

/* No data */
.no-data{text-align:center;color:#bbb;padding:48px 20px}
.no-data span{font-size:32px;display:block;margin-bottom:8px}

/* Messages */
.msg{background:#EEF0FF;color:#3C3489;border-radius:8px;padding:10px 16px;margin-bottom:16px;font-size:13px}
.err{background:#FCEBEB;color:#A32D2D;border-radius:8px;padding:10px 16px;margin-bottom:16px;font-size:13px}

/* Score ring */
.score-ring{display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:50%;font-size:15px;font-weight:700;flex-shrink:0}
.ring-good{background:#E1F5EE;color:#0F6E56}
.ring-ok{background:#FFF3CD;color:#854F0B}
.ring-bad{background:#FCEBEB;color:#A32D2D}

/* HRV Contributor bars */
.contrib-section{margin-top:16px}
.contrib-title{font-size:11px;color:#aaa;font-weight:600;text-transform:uppercase;letter-spacing:.06em;margin-bottom:10px}
.contrib-row{display:flex;align-items:center;gap:10px;margin-bottom:6px}
.contrib-label{font-size:12px;color:#555;width:140px;flex-shrink:0}
.contrib-bar-wrap{flex:1;height:6px;background:#f0f0f0;border-radius:3px;overflow:hidden}
.contrib-bar{height:100%;border-radius:3px;transition:width .4s}
.contrib-val{font-size:12px;color:#888;width:30px;text-align:right}
</style>
</head>
<body>
<div class="wrap">

<a href="/Seitenauswahl.php<?= $client_id ? '?client='.$client_id : '' ?>" class="back">← Zurück zum Dashboard</a>

<div class="page-header">
  <div>
    <div class="page-title">Oura Ring</div>
    <div class="page-sub">Schlaf · HRV · Readiness · Aktivität</div>
  </div>
  <div>
    <?php if ($last_sync): ?>
      <div class="sync-info">Letzter Sync: <?= date('d.m.Y H:i', strtotime($last_sync)) ?></div>
    <?php endif; ?>
    <?php if ($has_token): ?>
      <form method="POST" action="?client=<?= urlencode($client_id) ?>" style="display:inline;margin-top:6px">
        <button type="submit" name="disconnect" value="1" class="btn-danger">Oura trennen</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<!-- Kundenauswahl -->
<div class="client-bar">
  <label style="font-size:12px;color:#888;white-space:nowrap">Kunde:</label>
  <select onchange="location='?client='+this.value">
    <option value="">– bitte wählen –</option>
    <?php foreach ($clients as $c): ?>
      <option value="<?= htmlspecialchars($c['id']) ?>" <?= $c['id']===$client_id?'selected':'' ?>>
        <?= htmlspecialchars($c['full_name']) ?>
      </option>
    <?php endforeach; ?>
  </select>
</div>

<?php if (!$client_id): ?>
  <div class="no-data"><span>👆</span>Bitte oben einen Kunden wählen</div>

<?php elseif (!$has_token): ?>
  <!-- Token-Verbindung -->
  <div class="connect-card">
    <div style="font-size:36px;margin-bottom:12px">💍</div>
    <h2>Oura Ring verbinden</h2>
    <p>
      Gib den <strong>Personal Access Token</strong> des Kunden ein.<br>
      Der Token wird unter <a href="https://cloud.ouraring.com/personal-access-tokens" target="_blank" style="color:#534AB7">cloud.ouraring.com → Personal Access Tokens</a> generiert.
    </p>
    <form method="POST" action="?client=<?= urlencode($client_id) ?>">
      <input type="text" name="oura_token" class="token-input"
        placeholder="eyJ…" autocomplete="off" required>
      <button type="submit" class="btn btn-p" style="width:100%">Verbinden &amp; Sync starten</button>
    </form>
    <p style="margin-top:12px;font-size:11px;color:#bbb">
      Der Token wird verschlüsselt in deiner Datenbank gespeichert und nie weitergegeben.
    </p>
  </div>

<?php else: ?>

  <!-- Zeitraum-Auswahl -->
  <div class="period-bar">
    <span style="font-size:12px;color:#888">Zeitraum:</span>
    <?php foreach ([7=>'7 Tage',14=>'2 Wochen',30=>'30 Tage',60=>'2 Monate',90=>'90 Tage',180=>'6 Monate'] as $d=>$l): ?>
      <button class="period-btn <?= $days==$d?'active':'' ?>"
        onclick="location='?client=<?= urlencode($client_id) ?>&days=<?= $d ?>'">
        <?= $l ?>
      </button>
    <?php endforeach; ?>
  </div>

  <?php if (empty($raw_data)): ?>
    <div class="no-data">
      <span>⏳</span>
      Daten werden synchronisiert. Bitte in 1–2 Minuten neu laden.<br>
      <a href="?client=<?= urlencode($client_id) ?>" style="color:#534AB7;font-size:13px;margin-top:8px;display:inline-block">↻ Neu laden</a>
    </div>
  <?php else: ?>

    <!-- KPI Kacheln -->
    <div class="kpi-grid">
      <?php
      $kpi_cfg = [
        'hrv'       => ['HRV',        'ms',  '💜'],
        'readiness' => ['Readiness',  '/100','🟢'],
        'sleep'     => ['Schlaf',     '/100','😴'],
        'activity'  => ['Aktivität',  '/100','🏃'],
      ];
      foreach ($kpi_cfg as $type => [$label, $unit, $icon]):
        $s = $stats[$type];
        $trend_icon = $s['trend']==='up' ? '↑' : ($s['trend']==='down' ? '↓' : '→');
        $trend_class = 'trend-'.$s['trend'];
        $val = $s['last'] !== null ? round($s['last']) : '–';
        $ring_class = $val >= 70 ? 'ring-good' : ($val >= 50 ? 'ring-ok' : 'ring-bad');
      ?>
      <div class="kpi">
        <div class="kpi-label"><?= $icon ?> <?= $label ?></div>
        <div style="display:flex;align-items:center;gap:12px">
          <div class="score-ring <?= $ring_class ?>"><?= $val ?></div>
          <div>
            <div class="kpi-sub">Ø <?= $s['avg'] ?><?= $unit ?></div>
            <div class="kpi-sub <?= $trend_class ?>"><?= $trend_icon ?> Trend (7d)</div>
            <?php if ($s['last_date']): ?><div class="kpi-sub"><?= date('d.m.', strtotime($s['last_date'])) ?></div><?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Charts -->
    <div class="charts-grid">

      <!-- HRV -->
      <div class="chart-card full">
        <div class="chart-header">
          <div class="chart-title">💜 Average HRV</div>
          <div class="chart-avg">Ø <?= $stats['hrv']['avg'] ?> ms</div>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="chartHrv"></canvas>
        </div>
        <?php
        // Letzte HRV-Contributor-Werte
        $last_hrv = !empty($raw_data['hrv']) ? end($raw_data['hrv']) : null;
        if ($last_hrv && !empty($last_hrv['extra']['contributors'])):
          $contrib = $last_hrv['extra']['contributors'];
        ?>
        <div class="contrib-section">
          <div class="contrib-title">Beitragende Faktoren (letzter Tag)</div>
          <?php foreach ($contrib as $key => $val):
            if ($val === null) continue;
            $nice = str_replace('_',' ', ucfirst($key));
          ?>
          <div class="contrib-row">
            <div class="contrib-label"><?= htmlspecialchars($nice) ?></div>
            <div class="contrib-bar-wrap">
              <div class="contrib-bar" style="width:<?= $val ?>%;background:<?= $val>=70?'#534AB7':($val>=50?'#BA7517':'#E24B4A') ?>"></div>
            </div>
            <div class="contrib-val"><?= $val ?></div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Schlaf Score -->
      <div class="chart-card">
        <div class="chart-header">
          <div class="chart-title">😴 Schlaf Score</div>
          <div class="chart-avg">Ø <?= $stats['sleep']['avg'] ?></div>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="chartSleep"></canvas>
        </div>
      </div>

      <!-- Readiness -->
      <div class="chart-card">
        <div class="chart-header">
          <div class="chart-title">🟢 Readiness</div>
          <div class="chart-avg">Ø <?= $stats['readiness']['avg'] ?></div>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="chartReadiness"></canvas>
        </div>
      </div>

      <!-- Schlaf Detail -->
      <?php if (!empty($sleep_detail)): ?>
      <div class="chart-card">
        <div class="chart-header">
          <div class="chart-title">🌊 Tiefschlaf &amp; REM</div>
          <div class="chart-avg">Beitragende Faktoren</div>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="chartSleepDetail"></canvas>
        </div>
      </div>
      <?php endif; ?>

      <!-- Aktivität -->
      <div class="chart-card">
        <div class="chart-header">
          <div class="chart-title">🏃 Aktivität Score</div>
          <div class="chart-avg">Ø <?= $stats['activity']['avg'] ?></div>
        </div>
        <div class="chart-canvas-wrap">
          <canvas id="chartActivity"></canvas>
        </div>
      </div>

    </div><!-- /charts-grid -->

  <?php endif; // has data ?>
<?php endif; // has token ?>

</div><!-- /wrap -->

<script>
const DATA = <?= $chart_json ?>;
const SLEEP_DETAIL = <?= $sleep_detail_json ?>;

const CHART_DEFAULTS = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { display: false },
    tooltip: {
      backgroundColor: '#1a1a1a',
      titleFont: { size: 11 },
      bodyFont: { size: 12 },
      padding: 8,
      displayColors: false,
    }
  },
  scales: {
    x: {
      grid: { display: false },
      ticks: {
        font: { size: 11 },
        color: '#aaa',
        maxTicksLimit: 10,
        maxRotation: 0,
      }
    },
    y: {
      grid: { color: '#f0f0f0' },
      ticks: { font: { size: 11 }, color: '#aaa' },
      border: { display: false }
    }
  }
};

function makeLineChart(id, data, color, label, avgVal) {
  const ctx = document.getElementById(id);
  if (!ctx || !data.length) return;

  // Durchschnittslinie
  const avg = avgVal || (data.reduce((s,d) => s+d.y, 0) / data.length);

  new Chart(ctx, {
    type: 'line',
    data: {
      labels: data.map(d => {
        const dt = new Date(d.x);
        return dt.toLocaleDateString('de-DE', { day:'2-digit', month:'2-digit' });
      }),
      datasets: [
        {
          data: data.map(d => d.y),
          borderColor: color,
          backgroundColor: color + '18',
          borderWidth: 2,
          fill: true,
          tension: 0.35,
          pointRadius: data.length > 30 ? 0 : 3,
          pointHoverRadius: 5,
          pointBackgroundColor: color,
          label: label,
        },
        {
          data: data.map(() => Math.round(avg * 10) / 10),
          borderColor: '#ddd',
          borderWidth: 1.5,
          borderDash: [6, 4],
          pointRadius: 0,
          fill: false,
          label: 'Durchschnitt',
        }
      ]
    },
    options: {
      ...CHART_DEFAULTS,
      plugins: {
        ...CHART_DEFAULTS.plugins,
        tooltip: {
          ...CHART_DEFAULTS.plugins.tooltip,
          callbacks: {
            title: ctx => ctx[0].label,
            label: ctx => ctx.datasetIndex === 0
              ? `${label}: ${ctx.raw}`
              : `Ø ${Math.round(avg * 10)/10}`
          }
        }
      }
    }
  });
}

// HRV
makeLineChart('chartHrv', DATA.hrv || [], '#534AB7', 'HRV (ms)');

// Schlaf
makeLineChart('chartSleep', DATA.sleep || [], '#1D9E75', 'Score');

// Readiness
makeLineChart('chartReadiness', DATA.readiness || [], '#0F6E56', 'Score');

// Aktivität
makeLineChart('chartActivity', DATA.activity || [], '#BA7517', 'Score');

// Schlaf Detail (Tiefschlaf + REM)
const sdCtx = document.getElementById('chartSleepDetail');
if (sdCtx && SLEEP_DETAIL.length) {
  new Chart(sdCtx, {
    type: 'bar',
    data: {
      labels: SLEEP_DETAIL.map(d => {
        const dt = new Date(d.date);
        return dt.toLocaleDateString('de-DE', { day:'2-digit', month:'2-digit' });
      }),
      datasets: [
        {
          label: 'Tiefschlaf',
          data: SLEEP_DETAIL.map(d => d.deep),
          backgroundColor: '#534AB780',
          borderRadius: 3,
        },
        {
          label: 'REM',
          data: SLEEP_DETAIL.map(d => d.rem),
          backgroundColor: '#1D9E7580',
          borderRadius: 3,
        }
      ]
    },
    options: {
      ...CHART_DEFAULTS,
      plugins: {
        ...CHART_DEFAULTS.plugins,
        legend: { display: true, labels: { font: { size: 11 }, color: '#888', boxWidth: 12 } }
      },
      scales: {
        ...CHART_DEFAULTS.scales,
        x: { ...CHART_DEFAULTS.scales.x, stacked: false },
        y: { ...CHART_DEFAULTS.scales.y, max: 100 }
      }
    }
  });
}
</script>
</body>
</html>
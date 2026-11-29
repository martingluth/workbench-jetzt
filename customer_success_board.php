<?php
// customer_success_board.php – wird per include eingebunden
// $client_id muss bereits gesetzt sein

if (empty($client_id)) return;

$massnahmen = sb('client_massnahmen?client_id=eq.' . urlencode($client_id) 
    . '&select=id,massnahme,status,due_date,woche&order=woche.asc');

$status_colors = [
    'zu_besprechen' => ['label' => 'Zu besprechen', 'color' => '#E24B4A', 'bg' => '#FCEBEB'],
    'besprochen'    => ['label' => 'Besprochen',    'color' => '#BA7517', 'bg' => '#FFF3CD'],
    'geplant'       => ['label' => 'Geplant',       'color' => '#185FA5', 'bg' => '#EEF4FF'],
    'erinnert_1'    => ['label' => 'Erinnert 1',    'color' => '#993556', 'bg' => '#FDF0F5'],
    'erinnert_2'    => ['label' => 'Erinnert 2',    'color' => '#534AB7', 'bg' => '#F0EEFF'],
    'erledigt'      => ['label' => 'Erledigt ✓',   'color' => '#0F6E56', 'bg' => '#E1F5EE'],
];

if (empty($massnahmen)) return;
?>

<div class="card" style="margin-bottom:16px">
    <div style="display:flex;flex-direction:column;gap:6px">
        <?php foreach ($massnahmen as $m):
            $s = $status_colors[$m['status']] ?? $status_colors['zu_besprechen'];
            $due = $m['due_date'] ? new DateTime($m['due_date']) : null;
            $today = new DateTime();
            $diff = $due ? (int)$today->diff($due)->format('%r%a') : null;
            $dateStr = $due ? $due->format('d.m.Y') : '';
            $dateColor = $diff === null ? '#aaa' : ($diff < 0 ? '#E24B4A' : ($diff < 14 ? '#BA7517' : '#aaa'));
            $dateSuffix = $diff === null ? '' : ($diff < 0 ? ' · überfällig' : ($diff < 14 ? ' · bald fällig' : ''));
        ?>
        <div style="display:flex;align-items:center;gap:12px;padding:8px 10px;background:#f9f9f7;border-radius:8px;flex-wrap:wrap">
            <div style="flex:1;min-width:150px">
                <span style="font-size:13px;font-weight:600;color:#334155"><?= htmlspecialchars($m['massnahme']) ?></span>
                <?php if ($dateStr): ?>
                    <span style="font-size:11px;color:<?= $dateColor ?>;margin-left:8px"><?= $dateStr ?><?= $dateSuffix ?></span>
                <?php endif; ?>
            </div>
            <div style="display:flex;gap:4px;flex-wrap:wrap">
                <?php foreach ($status_colors as $key => $sc): ?>
                <button onclick="updateCSStatus('<?= htmlspecialchars($m['id']) ?>', '<?= $key ?>', this)"
                    style="padding:3px 10px;border-radius:20px;border:1px solid <?= $sc['color'] ?>40;font-size:11px;font-weight:600;cursor:pointer;transition:all .15s;
                    <?= $m['status'] === $key ? "background:{$sc['bg']};border-color:{$sc['color']};color:{$sc['color']}" : "background:#fff;color:{$sc['color']}" ?>">
                    <?= $sc['label'] ?>
                </button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
async function updateCSStatus(id, status, btn) {
    // Alle Buttons in dieser Zeile zurücksetzen
    const row = btn.closest('div[style*="background:#f9f9f7"]');
    row.querySelectorAll('button').forEach(function (b) {
        b.style.background = '#fff';
    });

    const colors = {
        'zu_besprechen': {color:'#E24B4A', bg:'#FCEBEB'},
        'besprochen':    {color:'#BA7517', bg:'#FFF3CD'},
        'geplant':       {color:'#185FA5', bg:'#EEF4FF'},
        'erinnert_1':    {color:'#993556', bg:'#FDF0F5'},
        'erinnert_2':    {color:'#534AB7', bg:'#F0EEFF'},
        'erledigt':      {color:'#0F6E56', bg:'#E1F5EE'},
    };
    const s = colors[status];
    btn.style.background = s.bg;
    btn.style.borderColor = s.color;

    const r = await fetch('save_cs_status.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: id, status: status })
    });
    const d = await r.json().catch(function () { return { ok: false }; });
    if (!d.ok) {
        alert('Der Status konnte nicht gespeichert werden. Bitte die Seite neu laden.');
    }
}
</script>
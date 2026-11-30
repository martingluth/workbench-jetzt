<?php
// ── A8: Reihenfolge und Gruppen der Blutwerte (Trello A8, KADENZ 30.11.2026) ──────────
// Quelle: PDF "Präventivmedizinische Blutwerte JETZT, Kern und Erweitert" von Fabian
// (Drive raw/jetzt/261124_Praeventivmedizinische_Blutwerte_JETZT_Kern_und_Erw.pdf).
// Entscheidungen Fabian (WhatsApp 30.11.2026):
//   - Kern/Erweitert nur als Kennzeichnung, nicht als Filter.
//   - Zielwerte bleiben die aus der Datenbank (stimmen mit dem PDF ueberein). Hier stehen keine Werte.
//   - Marker, die nicht im PDF stehen, kommen ans Ende unter "Weitere Marker".
// Reine Anzeige. Keine Datenbankaenderung. Rueckweg: Datei nicht mehr einbinden.
// Hormone: Mann- und Frau-Marker stehen in derselben Gruppe. Je Klient werden ohnehin nur die
// Marker des eigenen Geschlechts angezeigt (Filter auf gender in Blutwerte_JP.php).

const MARKER_GRUPPE_WEITERE = 'Weitere Marker';

// Gruppe => [marker_key => 'K' (Kern) oder 'E' (Erweitert)], Reihenfolge wie im PDF
const MARKER_LAYOUT = [
  'Lipide und Herz-Kreislauf' => [
    'apolipoprotein_b' => 'K', 'hdl' => 'K', 'ldl' => 'K', 'non_hdl' => 'K', 'triglyceride' => 'K', 'lipoprotein_a' => 'K',
  ],
  'Entzündung' => [
    'crp' => 'K', 'il6' => 'E', 'tnf_alpha' => 'E', 'uric_acid' => 'E',
  ],
  'Schilddrüse' => [
    'tsh' => 'K', 'ft3' => 'K', 'ft4' => 'K', 'rt3' => 'K',
  ],
  'Stoffwechsel und Zucker' => [
    'hba1c' => 'K', 'insulin_fasting' => 'K', 'homa_index' => 'K', 'igf1' => 'E',
  ],
  'Stressachse' => [
    'alpha1_antitrypsin' => 'E',
  ],
  'Mikronährstoffe' => [
    'vitamin_d' => 'K', 'ferritin' => 'K', 'ferritin_w' => 'K', 'homocysteine' => 'K', 'selenium_vb' => 'K', 'calcium' => 'K',
    'magnesium_vb' => 'E', 'holo_tc' => 'E', 'folate' => 'E', 'lithium_vb' => 'E', 'omega3_index' => 'E',
    'potassium' => 'E', 'sodium' => 'E', 'zinc_vb' => 'E',
  ],
  'Gehirn und Aminosäuren' => [
    'tryptophan' => 'E', 'kyn_trp_quotient' => 'E', 'glutamin' => 'E', 'bdnf' => 'E',
  ],
  'Leber und Nieren' => [
    'got' => 'E', 'gpt' => 'E', 'ggt' => 'E', 'egfr' => 'E', 'creatinine' => 'E', 'cystatin_c' => 'E',
  ],
  'Großes Blutbild' => [
    // Erythrozyten, Haemoglobin, Haematokrit, Thrombozyten getrennt fuer Mann (Grundschluessel) und Frau (_w), PDF-Werte (30.11.2026)
    'erythrocytes' => 'E', 'erythrocytes_w' => 'E', 'hemoglobin' => 'E', 'hemoglobin_w' => 'E',
    'hematocrit' => 'E', 'hematocrit_w' => 'E', 'mcv' => 'E', 'mch' => 'E', 'mchc' => 'E',
    'reticulocytes' => 'E', 'neutrophils' => 'E', 'lymphocytes' => 'E', 'monocytes' => 'E', 'eosinophils' => 'E',
    'basophils' => 'E', 'thrombocytes' => 'E', 'thrombocytes_w' => 'E',
  ],
  'Hormone' => [
    // Mann (PDF Seite 7)
    'free_testosterone' => 'K', 'shbg_m' => 'K', 'dhea_sulfat_m' => 'K', 'testosteron_m' => 'K', 'oestradiol_m' => 'K',
    'progesteron_m' => 'K', 'prolaktin_m' => 'K', 'lh_m' => 'K', 'fsh_m' => 'K', 'psa' => 'K',
    // Frau (PDF Seite 8)
    'shbg_w' => 'K', 'dhea_sulfat_w' => 'K', 'oestradiol_w' => 'K', 'progesteron_w' => 'K', 'prolaktin_w' => 'K',
    'lh_w' => 'K', 'fsh_w' => 'K',
  ],
];

// Liefert ['gruppe' => ..., 'gruppe_nr' => ..., 'pos' => ..., 'panel' => 'K'|'E'|''] fuer einen Marker.
function markerLayout(?string $key, $sortOrder = null): array {
    static $index = null;
    if ($index === null) {
        $index = [];
        $g = 0;
        foreach (MARKER_LAYOUT as $gruppe => $marker) {
            $p = 0;
            foreach ($marker as $k => $panel) {
                $index[$k] = ['gruppe' => $gruppe, 'gruppe_nr' => $g, 'pos' => $p++, 'panel' => $panel];
            }
            $g++;
        }
    }
    if ($key !== null && isset($index[$key])) return $index[$key];
    return ['gruppe' => MARKER_GRUPPE_WEITERE, 'gruppe_nr' => 999, 'pos' => (int)($sortOrder ?? 9999), 'panel' => ''];
}

// Sortiert Marker-Definitionen nach Layout (Gruppe, Position im PDF), Weitere Marker nach sort_order.
function markerNachLayoutSortieren(array $markers): array {
    usort($markers, function ($a, $b) {
        $la = markerLayout($a['key'] ?? null, $a['sort_order'] ?? null);
        $lb = markerLayout($b['key'] ?? null, $b['sort_order'] ?? null);
        return [$la['gruppe_nr'], $la['pos'], $a['key'] ?? ''] <=> [$lb['gruppe_nr'], $lb['pos'], $b['key'] ?? ''];
    });
    return $markers;
}

// Gruppen in Layout-Reihenfolge, nur die, die in $markers vorkommen.
function markerGruppen(array $markers): array {
    $gruppen = [];
    foreach (markerNachLayoutSortieren($markers) as $m) {
        $gruppen[markerLayout($m['key'] ?? null, $m['sort_order'] ?? null)['gruppe']] = true;
    }
    return array_keys($gruppen);
}

// Kleines Kennzeichen Kern/Erweitert (nur Anzeige).
function markerPanelBadge(string $panel): string {
    if ($panel === 'K') return '<span class="panel-badge panel-k" title="Kern-Panel laut PDF">Kern</span>';
    if ($panel === 'E') return '<span class="panel-badge panel-e" title="Erweitertes Panel laut PDF">Erw.</span>';
    return '';
}

// Klienten ohne eingetragenes Geschlecht sehen diese Grundmarker weiter (Bereich Mann), statt sie zu verlieren.
// Hintergrund: Blutbild seit 30.11.2026 nach Geschlecht getrennt, rund 50 Werte je Marker haengen an Klienten ohne Geschlecht.
const MARKER_OHNE_GESCHLECHT_SICHTBAR = ['erythrocytes', 'hemoglobin', 'hematocrit', 'thrombocytes'];

// Gemeinsamer Filter: passt der Marker zum Geschlecht des Klienten ('m', 'w' oder '' fuer unbekannt)?
function markerPasstZuGeschlecht(array $m, string $genderKey): bool {
    $g = $m['gender'] ?? null;
    if ($g === null || $g === $genderKey) return true;
    return $genderKey === '' && in_array($m['key'] ?? '', MARKER_OHNE_GESCHLECHT_SICHTBAR, true);
}


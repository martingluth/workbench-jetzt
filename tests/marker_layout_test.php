<?php
// Test A8 (30.11.2026): Sortierung und Gruppen mit der Live-Markerliste vom 30.11.2026 (nur Schluessel, Geschlecht, sort_order).
require __DIR__ . '/../marker_layout_jp.php';
$roh = 'ferritin|m|1 ferritin_w|w|1 iron|m|2 iron_w|w|2 transferrin_sat||3 vitamin_d||10 vitamin_b12||11 folate||12 holo_tc||13 magnesium||20 zinc||21 sodium||22 calcium||23 potassium||24 selenium||25 potassium_vb||26 calcium_vb||27 magnesium_vb||28 zinc_vb||29 selenium_vb||30 tsh||30 ft3||31 ft4||32 rt3||33 cortisol||40 testosteron_m|m|41 testosteron_w|w|41 dhea_sulfat_m|m|42 shbg_m|m|43 free_testosterone|m|44 shbg_w|w|45 dhea_sulfat_w|w|46 oestradiol_m|m|47 oestradiol_w|w|48 progesteron_m|m|49 hba1c||50 progesteron_w|w|50 glucose_fasting||51 prolaktin_m|m|51 homa_index||52 prolaktin_w|w|52 insulin_fasting||53 lh_m|m|53 lh_w|w|54 fsh_m|m|55 fsh_w|w|56 psa|m|57 crp||60 crp_standard||61 homocysteine||61 alpha1_antitrypsin||62 apolipoprotein_b||70 hdl||71 ldl||72 non_hdl||73 triglyceride||74 lipoprotein_a||75 got||80 gpt||81 ggt||82 alp||83 egfr||90 creatinine||91 egfr_cystatin||91 neutrophils||100 lymphocytes||101 monocytes||102 eosinophils||103 basophils||104 erythrocytes|m|105 erythrocytes_w|w|105 hemoglobin|m|106 hemoglobin_w|w|106 hematocrit|m|107 hematocrit_w|w|107 mcv||108 mch||109 mchc||110 reticulocytes||111 thrombocytes|m|112 thrombocytes_w|w|112 il6||113 tnf_alpha||114 uric_acid||115 igf1||119 omega3_index||121 sodium_vb||122 lithium_vb||123 tryptophan||124 kyn_trp_quotient||125 glutamin||126 bdnf||127 cystatin_c||129 vitamin_b6||130 biotin||131 urea||132 total_protein||133 bilirubin||134 albumin||135';
$alle = [];
foreach (explode(' ', $roh) as $t) { [$k, $g, $s] = explode('|', $t); $alle[] = ['key' => $k, 'gender' => $g ?: null, 'sort_order' => (int)$s]; }
$fehler = 0;
foreach (['m', 'w'] as $gk) {
    $m = array_values(array_filter($alle, fn($x) => $x['gender'] === null || $x['gender'] === $gk));
    $sortiert = markerNachLayoutSortieren($m);
    $gruppen  = markerGruppen($m);
    if (count($sortiert) !== count($m)) { echo "FEHLER: Marker verloren ($gk)\n"; $fehler++; }
    if (end($gruppen) !== MARKER_GRUPPE_WEITERE) { echo "FEHLER: Weitere Marker nicht am Ende ($gk)\n"; $fehler++; }
    // Gruppen muessen zusammenhaengend sein
    $folge = array_map(fn($x) => markerLayout($x['key'], $x['sort_order'])['gruppe'], $sortiert);
    $kompakt = array_values(array_unique($folge));
    if ($kompakt !== $gruppen) { echo "FEHLER: Gruppen nicht zusammenhaengend ($gk)\n"; $fehler++; }
    echo "== Geschlecht $gk: " . count($sortiert) . " Marker, Gruppen: " . implode(' > ', $gruppen) . "\n";
    $akt = null;
    foreach ($sortiert as $x) {
        $l = markerLayout($x['key'], $x['sort_order']);
        if ($l['gruppe'] !== $akt) { $akt = $l['gruppe']; echo "\n  [$akt] "; }
        echo $x['key'] . ($l['panel'] ? "(" . $l['panel'] . ")" : '') . ' ';
    }
    echo "\n\n";
}
// Erste Lipide-Zeile muss ApoB sein, Hormone Frau ohne Testosteron im Layout
if (markerLayout('apolipoprotein_b')['pos'] !== 0) { echo "FEHLER ApoB\n"; $fehler++; }
if (markerLayout('testosteron_w')['gruppe'] !== MARKER_GRUPPE_WEITERE) { echo "FEHLER testosteron_w\n"; $fehler++; }
echo $fehler ? "$fehler Fehler\n" : "OK: alle Pruefungen bestanden\n";
exit($fehler ? 1 : 0);

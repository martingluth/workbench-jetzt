<?php
// Vergleich alt gegen neu: jede Einheiten-Kombination aller Marker beider Fassungen
function lauf($datei){ $code=file_get_contents($datei); return $code; }
$alt = include_fns('alt.php','A'); $neu = include_fns('neu.php','N');
function include_fns($f,$p){ $c=file_get_contents($f); $c=preg_replace('/function (unitScales|normalizeUnit|convertUnit)\(/','function '.$p.'_$1(',$c); $c=preg_replace('/\b(unitScales|normalizeUnit|convertUnit)\(/',$p.'_$1(',$c); $c=str_replace('function '.$p.'_'.$p.'_','function '.$p.'_',$c); file_put_contents("tests/tmp_$p.php",$c); include "tests/tmp_$p.php"; return true; }
$einheiten = [];
foreach ([A_unitScales(), N_unitScales()] as $sc) foreach ($sc as $k=>$m) foreach ($m as $e=>$f) $einheiten[$e]=1;
$zus = ['IU/L','mIU/mL','U/L','pmol/L','pg/mL','ng/L','T/L','Mio/µl','/pl','/µl','10^12/l','mmol/L','mg/L','mg/dl','mEq/l','ml/min/1,73 m² KOF','ml/min/1,73qm','mL/min','µmol/l','g/l'];
foreach ($zus as $e) $einheiten[$e]=1;
$einheiten=array_keys($einheiten);
$keys = array_unique(array_merge(array_keys(A_unitScales()), array_keys(N_unitScales()), ['egfr','egfr_cystatin']));
$geaendert=0; $neuUmrechenbar=0; $faelle=0;
foreach ($keys as $k) foreach ($einheiten as $von) foreach ($einheiten as $nach) {
  $faelle++;
  $a = A_convertUnit($k, 7.3, $von, $nach); $n = N_convertUnit($k, 7.3, $von, $nach);
  if ($a !== null && $a !== $n) { $geaendert++; if ($geaendert<15) echo "GEAENDERT $k $von->$nach alt=$a neu=".var_export($n,true)."\n"; }
  if ($a === null && $n !== null) $neuUmrechenbar++;
}
echo "Faelle $faelle, geaendert $geaendert, neu umrechenbar $neuUmrechenbar\n";
// Erwartete Einzelwerte
$t = [
 ['vitamin_b12', 300, 'pmol/l', 'pg/mL', 406.5],
 ['vitamin_b12', 450, 'ng/l', 'pg/mL', 450],
 ['lh_m', 5.2, 'mIU/mL', 'IU/L', 5.2],
 ['fsh_w', 6.9, 'mU/ml', 'IU/L', 6.9],
 ['fsh_w', 6.9, 'U/l', 'IU/L', 6.9],
 ['sodium_vb', 3240, 'mg/L', 'mmol/L', 140.94],
 ['sodium', 140, 'mEq/l', 'mmol/L', 140],
 ['calcium_vb', 96, 'mg/L', 'mmol/L', 2.4],
 ['erythrocytes', 4.8, '/pl', 'T/L', 4.8],
 ['erythrocytes', 4.8, 'Mio/µl', 'T/L', 4.8],
 ['erythrocytes', 4.8, 'Tpt/l', 'T/L', 4.8],
 ['egfr', 88, 'ml/min/1,73 m² KOF', 'mL/min', 88],
 ['egfr_cystatin', 70, 'ml/min/1,73qm', 'mL/min', 70],
 ['ferritin', 87, 'ng/ml', 'ng/mL', 87],
];
foreach ($t as [$k,$v,$von,$nach,$soll]) { $ist = N_convertUnit($k,$v,$von,$nach); echo ($ist!==null && abs($ist-$soll)<0.01 ? 'ok  ':'FEHL')." $k $v $von -> $nach = ".var_export($ist,true)." (soll $soll)\n"; }

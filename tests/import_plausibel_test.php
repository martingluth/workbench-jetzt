<?php
// Extrahiert die Import-Funktionen aus Blutwerte_JP.php und testet sie ohne Server.
$src = file_get_contents($argv[1]);
foreach (['unitScales','normalizeUnit','convertUnit','annotateExtracted'] as $fn) {
  if (!preg_match('/^function '.$fn.'\b.*?^}\n/ms', $src, $m)) { echo "FEHLT $fn\n"; exit(1); }
  eval($m[0]);
}
$map = [
 'zinc_vb' => ['id'=>1,'unit'=>'mg/L','range_min'=>6.5,'range_max'=>8],
 'zinc' => ['id'=>2,'unit'=>'µmol/L','range_min'=>11,'range_max'=>18],
 'selenium_vb' => ['id'=>3,'unit'=>'µg/L','range_min'=>140,'range_max'=>230],
 'magnesium_vb' => ['id'=>4,'unit'=>'mg/L','range_min'=>30,'range_max'=>40],
 'crp' => ['id'=>5,'unit'=>'mg/L','range_min'=>null,'range_max'=>0.15],
];
$faelle = [
 ['zinc_vb', 900, 'µg/L', 'serum',    'probe_pruefen', 0.9],
 ['zinc_vb', 5200, 'µg/L', 'vollblut','umgerechnet', 5.2],
 ['zinc',    900, 'µg/L', 'serum',    'umgerechnet', 13.77],
 ['zinc_vb', 900, 'µg/L', 'vollblut', 'unplausibel', 0.9],
 ['selenium_vb', 11.5, 'µg/dl', 'vollblut', 'umgerechnet', 115],
 ['magnesium_vb', 3.7, 'mg/dl', 'vollblut', 'umgerechnet', 37],
 ['zinc', 5, 'Fantasie', 'serum', 'einheit_unklar', 5],
 ['crp', 1.2, 'mg/L', 'serum', 'unplausibel', 1.2],
 ['zinc', 14, 'µmol/L', 'serum', 'ok', 14],
];
$fehler = 0;
foreach ($faelle as $f) {
  [$k,$v,$u,$sp,$st,$wert] = $f;
  $r = annotateExtracted([['key'=>$k,'value'=>$v,'unit'=>$u,'specimen'=>$sp]], $map)[0];
  $ok = $r['status'] === $st && abs((float)$r['value'] - $wert) < 0.01;
  if (!$ok) $fehler++;
  printf("%s %-13s %8s %-8s %-8s -> %-14s %s\n", $ok?'OK  ':'FEHL', $k, $v, $u, $sp, $r['status'], round((float)$r['value'],3));
}
echo $fehler ? "$fehler Fehler\n" : "alle Faelle ok\n";

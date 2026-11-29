<?php
/**
 * dokumentname_jp.php - Einheitliche Dateinamen fuer Befunde und Supplementplaene (Trello A2).
 * Regel Lea (Call 06.11.2026): Vorname Nachname, Dokumentart, Datum. Bei Befunden ist das Datum
 * das Abnahmedatum aus dem Befund.
 * OFFEN: Reihenfolge. Lea will den Namen vorn, Martin und Fabi das Datum vorn (sortiert
 * chronologisch). Umschalten ueber DOKUMENTNAME_FORMAT, sonst nichts aendern.
 * KADENZ, 29.11.2026
 */

if (!defined('DOKUMENTNAME_FORMAT')) define('DOKUMENTNAME_FORMAT', 'name_vorn'); // oder 'datum_vorn'

if (!function_exists('dokNamensteil')) {
function dokNamensteil(string $s): string {
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss',
                    'é' => 'e', 'è' => 'e', 'á' => 'a', 'à' => 'a', 'ó' => 'o', 'ç' => 'c', 'ñ' => 'n']);
    $s = preg_replace('/[^A-Za-z0-9]+/', '_', $s);
    return trim((string)$s, '_');
}

/** z. B. "Max_Mustermann_Blutwerte_2026-11-03.pdf" oder "2026-11-03_Max_Mustermann_Blutwerte.pdf" */
function dokumentName(string $kundenName, string $art, string $datum, string $endung = 'pdf'): string {
    $name   = dokNamensteil($kundenName);
    $art    = dokNamensteil($art);
    $endung = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $endung)) ?: 'pdf';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) $datum = date('Y-m-d');
    $teile  = DOKUMENTNAME_FORMAT === 'datum_vorn' ? [$datum, $name, $art] : [$name, $art, $datum];
    return implode('_', array_filter($teile, 'strlen')) . '.' . $endung;
}

/** Haeufigstes Datum aus einer Liste (Abnahmedatum eines Befunds) */
function dokHaeufigstesDatum(array $daten): string {
    $z = [];
    foreach ($daten as $d) if (is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) $z[$d] = ($z[$d] ?? 0) + 1;
    if (!$z) return date('Y-m-d');
    arsort($z);
    return (string)array_key_first($z);
}

/** Datei im Storage umbenennen. Ist der Zielname belegt, wird _2, _3 ... angehaengt. Gibt den neuen Pfad zurueck oder null. */
function dokStorageUmbenennen(string $bucket, string $alterPfad, string $neuerName): ?string {
    $ordner = dirname($alterPfad);
    $basis  = pathinfo($neuerName, PATHINFO_FILENAME);
    $endung = pathinfo($neuerName, PATHINFO_EXTENSION);
    for ($n = 1; $n <= 9; $n++) {
        $ziel = $ordner . '/' . $basis . ($n > 1 ? '_' . $n : '') . '.' . $endung;
        if ($ziel === $alterPfad) return $alterPfad;
        $ch = curl_init(SUPABASE_URL . '/storage/v1/object/move');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['bucketId' => $bucket, 'sourceKey' => $alterPfad, 'destinationKey' => $ziel]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'apikey: ' . SUPABASE_ANON_KEY,
            'Authorization: Bearer ' . SUPABASE_ANON_KEY,
            'Content-Type: application/json',
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200) return $ziel;
        if (!in_array($code, [400, 409], true)) return null;   // anderer Fehler: nicht weiter probieren
    }
    return null;
}
}

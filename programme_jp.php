<?php
/**
 * programme_jp.php - Die Programme der Workbench mit ihren Farben.
 * Einzige Liste fuer Kundenuebersicht_JP.php, kunde_neu.php und save_program.php.
 * Reihenfolge = Reihenfolge im Auswahlfeld.
 * Die Zuordnung "Kuendigung -> ehemals ..." steht in der Datenbankfunktion
 * kadenz_kuendigungen_anwenden() und muss zu den Namen hier passen.
 * KADENZ, 29.11.2026 (Trello #28 Produkt-Labels, #37 Kuendigung)
 * 15.12.2026: 'ehemals Team Kunde' und 'ehemals Kunde' (Kuendigung fuer alle Programme, Trello 81QEt50i)
 */

if (!function_exists('programme')) {
    function programme(): array {
        return array(
            'CEO+'                              => '#1E3A8A',
            'CEO'                               => '#3B82F6',
            'CEO Verlängerung (12 Monate)'      => '#0284C7',
            'Business'                          => '#0D9488',
            'Business Verlängerung (12 Monate)' => '#115E59',
            'Female Lifestyle'                  => '#DB2777',
            'Prime Lifestyle'                   => '#D97706',
            'Team'                              => '#16A34A',
            '199 Euro Bestandskundenprogramm'   => '#7C3AED',
            'ehemals CEO Kunde'                 => '#6B7FA8',
            'ehemals Business Kunde'            => '#4F7F7A',
            'ehemals Lifestyle Kunde'           => '#9C6580',
            'ehemals Team Kunde'                => '#5E8A66',
            'ehemals Kunde'                     => '#8A8F98',
            'Sonstige'                          => '#6B7280'
        );
    }
}

if (!function_exists('programIstEhemals')) {
    function programIstEhemals(?string $p): bool {
        return $p !== null && strpos($p, 'ehemals ') === 0;
    }
}

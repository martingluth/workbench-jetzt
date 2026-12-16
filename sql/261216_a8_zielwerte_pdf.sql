-- A8 (Trello piEh7xAW): Zielwerte fT4, Selen (Vollblut), Zink (Vollblut) auf Fabis Blutwerte-PDF (Anhang 15.12.2026)
-- Stand DB vorher (live, gelesen 16.12.2026): ft4 12-22 ng/L, selenium_vb 140-230 µg/L, zinc_vb 6,5-8 mg/L (Quelle PDF 24.09.2026)
-- PDF aktuell: fT4 > 14 ng/L, Selen (Vollblut) 140-160 µg/L, Zink (Vollblut) 6-7 mg/L
-- Nur ausfuehren nach Fabis Ja. Ausfuehrung live nur durch Martin.

-- 1) Sicherung
create table if not exists blood_marker_definitions_backup_261216 as
  select * from blood_marker_definitions where key in ('ft4','selenium_vb','zinc_vb');
alter table blood_marker_definitions_backup_261216 enable row level security;

-- 2) Aenderung
update blood_marker_definitions set range_min = 14,  range_max = null, source = 'Präventivmedizinische Blutwerte, Stand 15.12.2026' where key = 'ft4';
update blood_marker_definitions set range_min = 140, range_max = 160,  source = 'Präventivmedizinische Blutwerte, Stand 15.12.2026' where key = 'selenium_vb';
update blood_marker_definitions set range_min = 6,   range_max = 7,    source = 'Präventivmedizinische Blutwerte, Stand 15.12.2026' where key = 'zinc_vb';

-- 3) Kontrolle (erwartet: 3 Zeilen Sicherung, neue Werte)
select (select count(*) from blood_marker_definitions_backup_261216) as sicherung,
       key, range_min, range_max from blood_marker_definitions where key in ('ft4','selenium_vb','zinc_vb') order by key;

-- Rueckweg:
-- update blood_marker_definitions d set range_min = b.range_min, range_max = b.range_max, source = b.source
--   from blood_marker_definitions_backup_261216 b where d.key = b.key;

-- JETZT Workbench: Blutbild getrennt für Mann und Frau (Karte A8, Frage 6, Entscheidung Martin 30.11.2026)
-- Erythrozyten, Hämoglobin, Hämatokrit, Thrombozyten: bisher ein Zielbereich für alle.
-- Neu wie bei Ferritin: Grundschlüssel = Mann (gender 'm'), neuer Schlüssel _w = Frau (gender 'w').
-- Zielbereiche laut PDF "Präventivmedizinische Blutwerte" (Fabian, 24.11.2026).
-- Werte von Klientinnen (gender 'weiblich') werden auf den _w-Marker umgehängt.
-- Achtung: Klienten ohne Geschlecht sehen diese vier Marker danach nicht mehr (wie heute schon Ferritin und Hormone).
-- Ausführen am Stück im Supabase-SQL-Editor. Am Ende zwei Prüfabfragen.

-- ===== Schritt 1: Sicherung =====
create table blood_marker_definitions_backup_261130 as select * from blood_marker_definitions;
create table blood_values_backup_261130 as select * from blood_values;

-- ===== Schritt 2: Grundmarker = Mann, PDF-Bereich Mann =====
update blood_marker_definitions set gender = 'm', range_min = 4.4,   range_max = 5.9   where key = 'erythrocytes' and gender is null;
update blood_marker_definitions set gender = 'm', range_min = 13.5,  range_max = 17.8  where key = 'hemoglobin'   and gender is null;
update blood_marker_definitions set gender = 'm', range_min = 36.4,  range_max = 50.4  where key = 'hematocrit'   and gender is null;
update blood_marker_definitions set gender = 'm', range_min = 135.1, range_max = 326.3 where key = 'thrombocytes' and gender is null;

-- ===== Schritt 3: Frau-Marker anlegen (Label, Einheit, Kategorie, Sortierung wie Grundmarker) =====
insert into blood_marker_definitions (key, label, unit, range_min, range_max, category, sort_order, gender, source)
select b.key || '_w', b.label, b.unit, w.rmin, w.rmax, b.category, b.sort_order, 'w', 'PDF Fabian 24.11.2026 (Frau)'
from blood_marker_definitions b
join (values ('erythrocytes', 4.1, 5.4), ('hemoglobin', 11.5, 16.0), ('hematocrit', 34.7, 46.0), ('thrombocytes', 157.6, 358.4))
     as w(key, rmin, rmax) on w.key = b.key
where not exists (select 1 from blood_marker_definitions x where x.key = b.key || '_w');

-- ===== Schritt 4: Werte von Klientinnen auf den Frau-Marker umhängen =====
update blood_values v
set marker_id = w.id
from clients c, blood_marker_definitions b, blood_marker_definitions w
where v.client_id = c.id and c.gender = 'weiblich'
  and v.marker_id = b.id and b.key in ('erythrocytes', 'hemoglobin', 'hematocrit', 'thrombocytes')
  and w.key = b.key || '_w';

-- ===== Prüfung 1: 8 Marker, je 4 für m und w =====
select key, gender, range_min, range_max, unit from blood_marker_definitions
where key in ('erythrocytes','hemoglobin','hematocrit','thrombocytes','erythrocytes_w','hemoglobin_w','hematocrit_w','thrombocytes_w') order by key;

-- ===== Prüfung 2: Werte je Marker und Geschlecht (Summe muss gleich bleiben, "ohne" = künftig ausgeblendet) =====
select d.key, coalesce(c.gender, 'ohne') as geschlecht, count(*) as werte
from blood_values v join blood_marker_definitions d on d.id = v.marker_id join clients c on c.id = v.client_id
where d.key like any (array['erythrocytes%','hemoglobin%','hematocrit%','thrombocytes%'])
group by 1, 2 order by 1, 2;

-- ===== Rückweg (nur bei Bedarf, einzeln ausführen) =====
-- update blood_values v set marker_id = s.marker_id from blood_values_backup_261130 s where s.id = v.id and v.marker_id <> s.marker_id;
-- delete from blood_marker_definitions where key in ('erythrocytes_w','hemoglobin_w','hematocrit_w','thrombocytes_w');
-- update blood_marker_definitions d set gender = s.gender, range_min = s.range_min, range_max = s.range_max
--   from blood_marker_definitions_backup_261130 s where s.id = d.id and d.key in ('erythrocytes','hemoglobin','hematocrit','thrombocytes');

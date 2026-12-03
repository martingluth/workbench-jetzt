-- Trello dhoL5yM8: Marker "Calcium (Vollblut)" entfernen (Fabian 28.10.: ja)
-- Calcium wird nur noch als Serum gefuehrt (2,2 bis 2,5 mmol/L).
-- Live nur durch Martin. Schritte einzeln ausfuehren, nicht als Ganzes.

-- ---------------------------------------------------------------
-- Schritt 0: Sicherung (Rueckweg siehe unten)
-- ---------------------------------------------------------------
create table if not exists backup_261203_calcium_vb_def as
  select * from blood_marker_definitions where key = 'calcium_vb';
create table if not exists backup_261203_calcium_vb_werte as
  select v.* from blood_values v
  join blood_marker_definitions d on d.id = v.marker_id
  where d.key = 'calcium_vb';
-- Sicherung ist nicht ueber die Schnittstelle lesbar (RLS an, keine Policy)
alter table backup_261203_calcium_vb_def enable row level security;
alter table backup_261203_calcium_vb_werte enable row level security;
select (select count(*) from backup_261203_calcium_vb_def) as def_gesichert,
       (select count(*) from backup_261203_calcium_vb_werte) as werte_gesichert;

-- ---------------------------------------------------------------
-- Schritt 1: Anzeigen, welche Werte betroffen sind
-- Danach im Laborbericht des Klienten pruefen: steht dort Serum?
-- serum_am_selben_tag = true heisst: Serumwert existiert schon, nicht verschieben.
-- ---------------------------------------------------------------
select v.id, v.client_id, v.measured_at, v.value, v.value_original, v.unit_original, v.lab_name,
       exists (select 1 from blood_values s
               join blood_marker_definitions ds on ds.id = s.marker_id
               where ds.key = 'calcium' and s.client_id = v.client_id
                 and s.measured_at = v.measured_at) as serum_am_selben_tag
from blood_values v
join blood_marker_definitions d on d.id = v.marker_id
where d.key = 'calcium_vb';

-- ---------------------------------------------------------------
-- Schritt 2a: NUR wenn der Bericht Serum sagt: Wert nach Calcium (Serum) verschieben
-- <ID> durch die id aus Schritt 1 ersetzen.
-- ---------------------------------------------------------------
-- update blood_values
--    set marker_id = (select id from blood_marker_definitions where key = 'calcium'),
--        notes = trim(both ' ' from coalesce(notes, '') || ' (verschoben von Calcium Vollblut, 03.12.2026)'),
--        updated_at = now()
--  where id = '<ID>'
--    and marker_id = (select id from blood_marker_definitions where key = 'calcium_vb');

-- Schritt 2b: wenn der Bericht wirklich Vollblut sagt: Wert loeschen (ist in Schritt 0 gesichert)
-- delete from blood_values
--  where id = '<ID>'
--    and marker_id = (select id from blood_marker_definitions where key = 'calcium_vb');

-- ---------------------------------------------------------------
-- Schritt 3: Marker loeschen. Bricht ab, solange noch Werte daran haengen (Fremdschluessel).
-- ---------------------------------------------------------------
-- delete from blood_marker_definitions where key = 'calcium_vb';
-- select count(*) as rest from blood_marker_definitions where key = 'calcium_vb';  -- erwartet 0

-- ---------------------------------------------------------------
-- Rueckweg
-- ---------------------------------------------------------------
-- insert into blood_marker_definitions select * from backup_261203_calcium_vb_def
--   on conflict (id) do nothing;
-- update blood_values v set marker_id = b.marker_id, notes = b.notes, updated_at = b.updated_at
--   from backup_261203_calcium_vb_werte b where v.id = b.id;
-- insert into blood_values select * from backup_261203_calcium_vb_werte
--   on conflict (id) do nothing;

-- Aufraeumen, wenn nach einer Woche alles passt:
-- drop table backup_261203_calcium_vb_def; drop table backup_261203_calcium_vb_werte;

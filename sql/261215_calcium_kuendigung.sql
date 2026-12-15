-- 15.12.2026, Call Fabi (Trello dhoL5yM8 und 81QEt50i). Live-Ausführung durch Martin im SQL-Editor.

-- ===== 0) Sicherung =====
create table if not exists blood_marker_definitions_backup_261215 as
  select * from blood_marker_definitions where key = 'calcium_vb';
alter table blood_marker_definitions_backup_261215 enable row level security;
create table if not exists clients_backup_261215_programm as
  select id, program, program_vor_kuendigung, gekuendigt_zum from clients where gekuendigt_zum is not null;
alter table clients_backup_261215_programm enable row level security;

-- ===== 1) Calcium (Vollblut) ohne Normbereich (Fabi: Wert nicht aussagekräftig) =====
update blood_marker_definitions set range_min = null, range_max = null where key = 'calcium_vb';

-- ===== 2) Kündigung für alle Programme =====
-- Neu: Team -> 'ehemals Team Kunde', Sonstige und 199 Euro Bestandskundenprogramm -> 'ehemals Kunde'.
create or replace function public.kadenz_kuendigungen_anwenden()
returns integer language plpgsql security definer set search_path to 'public' as $function$
declare n integer;
begin
  update public.clients
     set program_vor_kuendigung = program,
         program = case
           when program in ('CEO+','CEO','CEO Verlängerung (12 Monate)') then 'ehemals CEO Kunde'
           when program in ('Business','Business Verlängerung (12 Monate)') then 'ehemals Business Kunde'
           when program in ('Female Lifestyle','Prime Lifestyle') then 'ehemals Lifestyle Kunde'
           when program = 'Team' then 'ehemals Team Kunde'
           when program in ('Sonstige','199 Euro Bestandskundenprogramm') then 'ehemals Kunde'
         end,
         updated_at = now()
   where gekuendigt_zum is not null
     and gekuendigt_zum <= (now() at time zone 'Europe/Berlin')::date
     and program in ('CEO+','CEO','CEO Verlängerung (12 Monate)','Business','Business Verlängerung (12 Monate)',
                     'Female Lifestyle','Prime Lifestyle','Team','Sonstige','199 Euro Bestandskundenprogramm');
  get diagnostics n = row_count;
  return n;
end; $function$;

-- Bereits fällige Kündigungen mit Team/Sonstige/199 sofort umstellen
select public.kadenz_kuendigungen_anwenden() as umgestellt;

-- ===== 3) Kontrolle =====
select key, range_min, range_max from blood_marker_definitions where key = 'calcium_vb';
select program, count(*) from clients where gekuendigt_zum is not null group by program order by 1;

-- ===== Rückweg =====
-- update blood_marker_definitions m set range_min = b.range_min, range_max = b.range_max
--   from blood_marker_definitions_backup_261215 b where b.id = m.id;
-- Funktion: Fassung vor dem 15.12. (nur CEO, Business, Lifestyle) aus Git-Historie dieser Datei, Zweige ohne Team/Sonstige/199.
-- update clients c set program = b.program, program_vor_kuendigung = b.program_vor_kuendigung
--   from clients_backup_261215_programm b where b.id = c.id;

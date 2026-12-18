-- Secrets aus dem Funktionstext in eine geschützte Tabelle verschieben und dabei erneuern (18.12.2026)
-- Betrifft: kadenz_onboarding_uebernehmen (Zap "Datenlayer", aus seit 01.09.) und kadenz_supplemente_uebernehmen(jsonb) (A10-Zap).
-- Nicht betroffen: kadenz_klient_anlegen (liest das Secret anders, eigener Schritt beim Umzug, nicht am Freitag).
-- Kein Secret in dieser Datei. Die neuen Werte entstehen in der Datenbank und werden nur von Martin abgelesen.
-- Erst waytowin-dev, live nur Martin.

-- 1) Sicherung der Funktionsdefinitionen (enthält die alten Secrets, bleibt in der DB, Zeilenschutz an)
create table if not exists public.kadenz_funktion_backup_261218 as
  select p.oid::regprocedure::text as funktion, pg_get_functiondef(p.oid) as definition, now() as gesichert
  from pg_proc p
  where p.proname in ('kadenz_onboarding_uebernehmen','kadenz_supplemente_uebernehmen')
    and p.prosrc like '%v_secret_soll constant text :=%';
alter table public.kadenz_funktion_backup_261218 enable row level security;

-- 2) Geschützte Tabelle mit neuen Secrets (nur Funktionen mit SECURITY DEFINER lesen sie)
create table if not exists public.kadenz_geheimnis (name text primary key, wert text not null, erstellt timestamptz not null default now());
alter table public.kadenz_geheimnis enable row level security;
revoke all on public.kadenz_geheimnis from public, anon, authenticated;
insert into public.kadenz_geheimnis(name, wert) values
  ('onboarding',  replace(gen_random_uuid()::text || gen_random_uuid()::text, '-', '')),
  ('supplemente', replace(gen_random_uuid()::text || gen_random_uuid()::text, '-', ''))
on conflict (name) do update set wert = excluded.wert, erstellt = now();

-- 3) Funktionen lesen das Secret ab jetzt aus der Tabelle
do $rot$
declare r record; d text; n text;
begin
  for r in select p.oid, p.proname from pg_proc p
           where p.proname in ('kadenz_onboarding_uebernehmen','kadenz_supplemente_uebernehmen')
             and p.prosrc like '%v_secret_soll constant text :=%'
  loop
    n := case r.proname when 'kadenz_onboarding_uebernehmen' then 'onboarding' else 'supplemente' end;
    d := pg_get_functiondef(r.oid);
    d := regexp_replace(d, 'v_secret_soll constant text := ''[^'']*'';',
                        'v_secret_soll text := (select wert from public.kadenz_geheimnis where name = ''' || n || ''');');
    if position('kadenz_geheimnis' in d) = 0 then raise exception 'Ersetzung fehlgeschlagen: %', r.proname; end if;
    execute d;
  end loop;
end
$rot$;

-- 4) Kontrolle ohne Werte (erwartet: liest_tabelle true, alter_text false, 2 Secrets)
select p.proname, p.prosrc like '%kadenz_geheimnis%' as liest_tabelle, p.prosrc like '%v_secret_soll constant%' as alter_text,
       (select count(*) from public.kadenz_geheimnis) as secrets, (select count(*) from public.kadenz_funktion_backup_261218) as sicherung
from pg_proc p where p.proname in ('kadenz_onboarding_uebernehmen','kadenz_supplemente_uebernehmen') and p.prosecdef;

-- 5) Danach (nur Martin, Ergebnis nicht in den Chat kopieren): neues Secret für den A10-Zap ablesen
-- select wert from public.kadenz_geheimnis where name = 'supplemente';

-- Rückweg:
-- do $r$ declare x record; begin for x in select definition from public.kadenz_funktion_backup_261218 loop execute x.definition; end loop; end $r$;

-- Nachtrag 18.12. (live): kadenz_onboarding_uebernehmen hatte andere Leerzeichen, Schritt 3 griff nur bei der Supplemente-Funktion.
-- Robuste Ersetzung mit \s+ für die Onboarding-Funktion:
-- insert into public.kadenz_funktion_backup_261218 (funktion, definition, gesichert)
--   select p.oid::regprocedure::text, pg_get_functiondef(p.oid), now() from pg_proc p
--   where p.proname = 'kadenz_onboarding_uebernehmen' and p.prosrc !~ 'kadenz_geheimnis';
-- do $rot2$ declare d text; begin
--   select pg_get_functiondef(p.oid) into d from pg_proc p where p.proname = 'kadenz_onboarding_uebernehmen';
--   if position('kadenz_geheimnis' in d) > 0 then return; end if;
--   d := regexp_replace(d, 'v_secret_soll\s+constant\s+text\s*:=\s*''[^'']*''\s*;',
--        'v_secret_soll text := (select wert from public.kadenz_geheimnis where name = ''onboarding'');');
--   if position('kadenz_geheimnis' in d) = 0 then raise exception 'Ersetzung fehlgeschlagen'; end if;
--   execute d; end $rot2$;

-- Karte HaIqccIC: Geburtsdatum aus dem neuen Onboarding-Fragebogen (Typeform aWniN1Og) in die Workbench
-- Regel: nur setzen, wenn beim Kunden noch kein Geburtsdatum steht. Nie ueberschreiben.
-- Kein Secret in dieser Datei: Teil 3 patcht die bestehende Funktion per Textersetzung, das Secret im Funktionskoerper bleibt unberuehrt.
-- Erst waytowin-dev, live nur durch Martin.

-- 1) Sicherung der Funktionsdefinition und der Geburtsdaten
create table if not exists kadenz_funktion_backup_261216 as
  select 'kadenz_supplemente_uebernehmen(jsonb)'::text as funktion,
         pg_get_functiondef('public.kadenz_supplemente_uebernehmen(jsonb)'::regprocedure) as definition, now() as gesichert;
alter table kadenz_funktion_backup_261216 enable row level security;
create table if not exists clients_backup_261216_geburtsdatum as select id, birthdate from clients;
alter table clients_backup_261216_geburtsdatum enable row level security;

-- 2) Hilfsfunktion: Datum lesen (ISO oder TT.MM.JJJJ), nur setzen wenn leer, plausibel (1920 bis heute)
create or replace function public.kadenz_geburtsdatum_setzen(p_cid uuid, p_wert text)
returns void language plpgsql security definer set search_path = public as $f$
declare v date;
begin
  if p_cid is null or coalesce(trim(p_wert),'') = '' then return; end if;
  begin
    if p_wert ~ '^\d{1,2}\.\d{1,2}\.\d{4}' then v := to_date(substr(trim(p_wert),1,10), 'DD.MM.YYYY');
    else v := left(trim(p_wert),10)::date; end if;
  exception when others then return;
  end;
  if v < date '1920-01-01' or v > current_date then return; end if;
  update public.clients set birthdate = v where id = p_cid and birthdate is null;
end $f$;
revoke all on function public.kadenz_geburtsdatum_setzen(uuid, text) from public, anon, authenticated;

-- 3) Kernfunktion um Geburtsdatum erweitern (vor der Supplement-Zuordnung, damit es auch ohne Praeparate greift)
do $patch$
declare d text; alt text := 'v_map := public.kadenz_supplemente_felder_zu_json(p);';
begin
  d := pg_get_functiondef('public.kadenz_supplemente_uebernehmen(jsonb)'::regprocedure);
  if position('kadenz_geburtsdatum' in d) > 0 then raise notice 'schon erweitert'; return; end if;
  if position(alt in d) = 0 then raise exception 'Ankerstelle nicht gefunden, nichts geaendert'; end if;
  d := replace(d, alt,
    'perform public.kadenz_geburtsdatum_setzen(v_cid, p->>''geburtsdatum''); /* kadenz_geburtsdatum */ ' || alt);
  execute d;
end
$patch$;

-- 4) Wrapper fuer Zapier: 43 Parameter -> 44 (geburtsdatum)
-- Wird aus der bestehenden Definition erzeugt, damit die Parameterliste exakt bleibt
do $w$
declare d text; args text;
begin
  select pg_get_functiondef(p.oid), pg_get_function_identity_arguments(p.oid) into d, args
    from pg_proc p where p.proname = 'kadenz_supplemente_uebernehmen' and p.pronargs = 43;
  if d is null then raise exception 'Wrapper mit 43 Parametern nicht gefunden'; end if;
  d := regexp_replace(d, 'anderes3_einheit text DEFAULT NULL::text\)', 'anderes3_einheit text DEFAULT NULL::text, geburtsdatum text DEFAULT NULL::text)');
  d := replace(d, '''anderes3_einheit'', anderes3_einheit', '''anderes3_einheit'', anderes3_einheit, ''geburtsdatum'', geburtsdatum');
  if position('geburtsdatum' in d) = 0 then raise exception 'Ersetzung im Wrapper fehlgeschlagen'; end if;
  execute 'drop function public.kadenz_supplemente_uebernehmen(' || args || ')';
  execute d;
end
$w$;
grant execute on function public.kadenz_supplemente_uebernehmen(text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text,text) to anon;

-- 5) Kontrolle
select (select count(*) from pg_proc where proname='kadenz_supplemente_uebernehmen' and pronargs=44) as wrapper_44,
       (select count(*) from pg_proc where proname='kadenz_supplemente_uebernehmen' and pronargs=43) as wrapper_43,
       position('kadenz_geburtsdatum' in pg_get_functiondef('public.kadenz_supplemente_uebernehmen(jsonb)'::regprocedure)) > 0 as kern_erweitert,
       (select count(*) from clients_backup_261216_geburtsdatum) as sicherung_clients;

-- Rueckweg:
-- do $r$ begin execute (select definition from kadenz_funktion_backup_261216); end $r$;
-- drop function public.kadenz_supplemente_uebernehmen(<44 x text>);  -- dann 43er-Wrapper aus raw/werkzeuge/jetzt/261215_a10_weitere_praeparate.sql neu anlegen
-- update clients c set birthdate = b.birthdate from clients_backup_261216_geburtsdatum b where c.id = b.id and c.birthdate is distinct from b.birthdate;

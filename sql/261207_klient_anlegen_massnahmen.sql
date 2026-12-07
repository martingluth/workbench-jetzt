-- JETZT Workbench: Customer Success Board beim automatischen Anlegen (Fabi, WhatsApp 07.12.2026)
-- Grund: kadenz_klient_anlegen (Onboarding-Workflow) legte nur den Klienten an, keine client_massnahmen.
-- Das Board zeigt nur Maßnahmen und blieb deshalb leer. Neu: gleicher 18-Punkte-Plan wie save_startdatum.php,
-- Fälligkeit = Startdatum + Woche * 7 Tage, nur wenn Startdatum da und noch keine Maßnahmen vorhanden.
-- Rein additiv: keine Tabelle geändert, bestehende Maßnahmen werden nie angefasst.
-- Ausführen im Supabase-SQL-Editor des Live-Projekts, Schritt für Schritt.

-- ===== Schritt 1: Sicherung der Funktion (Text der alten Fassung, zum Zurückspielen) =====
select pg_get_functiondef('public.kadenz_klient_anlegen(jsonb)'::regprocedure);
-- Ergebnis kopieren und aufheben. Rückweg: den kopierten Text ausführen. Gleiche Fassung liegt in
-- sql/261130_klient_anlegen_blutanalyse_nein.sql (Schritt 2).

-- ===== Schritt 2: neue Fassung =====
create or replace function public.kadenz_klient_anlegen(p jsonb)
returns jsonb
language plpgsql
security definer
set search_path = public
as $$
declare
  v_secret  text := coalesce(current_setting('request.headers', true)::json->>'x-kadenz-secret', '');
  v_soll    text;
  v_email   text := lower(trim(coalesce(p->>'email', '')));
  v_name    text := nullif(trim(coalesce(p->>'full_name', '')), '');
  v_program text := nullif(trim(coalesce(p->>'program', '')), '');
  v_deal    text := nullif(trim(coalesce(p->>'hubspot_deal_id', '')), '');
  v_gender  text := nullif(lower(trim(coalesce(p->>'gender', ''))), '');
  v_start   date;
  v_ids     uuid[];
  v_id      uuid;
  v_hinweis text[] := '{}';
  v_massn   int := 0;
begin
  select wert into v_soll from kadenz_geheimnisse where name = 'klient_anlegen';
  if v_soll is null or v_secret <> v_soll then
    return jsonb_build_object('status', 'abgelehnt');
  end if;
  if v_email = '' or position('@' in v_email) = 0 then
    return jsonb_build_object('status', 'fehler', 'detail', 'E-Mail fehlt');
  end if;

  begin
    v_start := nullif(left(coalesce(p->>'start_date', ''), 10), '')::date;
  exception when others then
    v_start := null; v_hinweis := array_append(v_hinweis, 'Startdatum unlesbar');
  end;
  -- Programme wie im Auswahlfeld der Kundenübersicht (programme() in Kundenuebersicht_JP.php)
  if v_program is not null and v_program not in ('CEO+','CEO','Business','Female Lifestyle','Prime Lifestyle','Team','Sonstige') then
    v_hinweis := array_append(v_hinweis, 'Programm unbekannt: ' || v_program); v_program := null;
  end if;
  -- Geschlecht wie in der Datenbank (männlich / weiblich), sonst leer lassen
  v_gender := case when v_gender like 'm%' or v_gender like 'herr%' then 'männlich'
                   when v_gender like 'w%' or v_gender like 'f%' then 'weiblich'
                   else null end;
  if v_deal is not null and exists (select 1 from clients where hubspot_deal_id = v_deal and lower(trim(email)) <> v_email) then
    v_hinweis := array_append(v_hinweis, 'Deal ' || v_deal || ' hängt schon an anderem Klienten'); v_deal := null;
  end if;

  select array_agg(id) into v_ids from clients where lower(trim(email)) = v_email;
  if coalesce(array_length(v_ids, 1), 0) > 1 then
    return jsonb_build_object('status', 'mehrdeutig', 'detail', 'mehrere Klienten mit dieser E-Mail, nichts geschrieben');
  end if;

  if v_ids is null then
    if v_name is null then
      return jsonb_build_object('status', 'fehler', 'detail', 'Name fehlt');
    end if;
    insert into clients (full_name, email, program, start_date, hubspot_deal_id, gender, active, blutanalyse_inkl)
    values (v_name, v_email, v_program, v_start, v_deal, v_gender, true, false)
    returning id into v_id;
  -- Customer Success Board: Maßnahmenplan wie save_startdatum.php und kunde_neu.php (KADENZ 07.12.2026).
  -- Nur wenn ein Startdatum bekannt ist und der Klient noch keine Maßnahmen hat.
  if v_start is null then
    v_hinweis := array_append(v_hinweis, 'Maßnahmen nicht angelegt (Startdatum fehlt)');
  elsif not exists (select 1 from client_massnahmen where client_id = v_id) then
    insert into client_massnahmen (client_id, massnahme, woche, stufe, status, due_date)
    select v_id, m.massnahme, m.woche, 1, 'zu_besprechen', v_start + m.woche * 7
    from (values ('1. Blutentnahme',2),('NEM Allgemein',4),('NEM spezifisch',6),('Stabi-Trainingsplan',10),
      ('Präventionsplan zuschicken',12),('Mobility-Trainingsplan',14),('Kraft-Trainingsplan',16),
      ('Ausdauer-Trainingsplan',18),('HIIT-Trainingsplan',22),('2. Blutentnahme',24),('NEM verfeinern',26),
      ('Stufe 3 Präventionsplan',28),('Mobility 2',30),('Kraft 2',34),('Ausdauer 2',36),
      ('Stufe 4 Präventionsplan',42),('3. Blutentnahme',46),('NEM Spezifisch 3',48)) as m(massnahme, woche);
    get diagnostics v_massn = row_count;
  end if;
    return jsonb_build_object('status', 'angelegt', 'id', v_id, 'massnahmen', v_massn, 'hinweise', to_jsonb(v_hinweis));
  end if;

  -- Klient gibt es schon (z. B. früherer Lead): aktiv setzen, Programm und Start übernehmen,
  -- Deal, Geschlecht und Blutanalyse nur ergänzen, wenn leer. Name und alle anderen Felder bleiben unberührt.
  v_id := v_ids[1];
  update clients set
    active          = true,
    program         = coalesce(v_program, program),
    start_date      = coalesce(v_start, start_date),
    hubspot_deal_id = coalesce(hubspot_deal_id, v_deal),
    gender          = coalesce(gender, v_gender),
    blutanalyse_inkl = coalesce(blutanalyse_inkl, false)
  where id = v_id;
  select start_date into v_start from clients where id = v_id;
  -- Customer Success Board: Maßnahmenplan wie save_startdatum.php und kunde_neu.php (KADENZ 07.12.2026).
  -- Nur wenn ein Startdatum bekannt ist und der Klient noch keine Maßnahmen hat.
  if v_start is null then
    v_hinweis := array_append(v_hinweis, 'Maßnahmen nicht angelegt (Startdatum fehlt)');
  elsif not exists (select 1 from client_massnahmen where client_id = v_id) then
    insert into client_massnahmen (client_id, massnahme, woche, stufe, status, due_date)
    select v_id, m.massnahme, m.woche, 1, 'zu_besprechen', v_start + m.woche * 7
    from (values ('1. Blutentnahme',2),('NEM Allgemein',4),('NEM spezifisch',6),('Stabi-Trainingsplan',10),
      ('Präventionsplan zuschicken',12),('Mobility-Trainingsplan',14),('Kraft-Trainingsplan',16),
      ('Ausdauer-Trainingsplan',18),('HIIT-Trainingsplan',22),('2. Blutentnahme',24),('NEM verfeinern',26),
      ('Stufe 3 Präventionsplan',28),('Mobility 2',30),('Kraft 2',34),('Ausdauer 2',36),
      ('Stufe 4 Präventionsplan',42),('3. Blutentnahme',46),('NEM Spezifisch 3',48)) as m(massnahme, woche);
    get diagnostics v_massn = row_count;
  end if;
  return jsonb_build_object('status', 'aktualisiert', 'id', v_id, 'massnahmen', v_massn, 'hinweise', to_jsonb(v_hinweis));
end $$;

-- ===== Schritt 3: Prüfung (muss true liefern) =====
select pg_get_functiondef('public.kadenz_klient_anlegen(jsonb)'::regprocedure) like '%Customer Success Board: Maßnahmenplan%' as neue_fassung_aktiv;

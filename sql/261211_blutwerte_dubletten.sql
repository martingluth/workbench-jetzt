-- Trello v0fzKvhh: doppelte Blutwerte bereinigen und kuenftig verhindern (KADENZ 11.12.2026)
-- Befund live 11.12.: 349 Gruppen mit gleichem Klient, Marker, Datum und Wert, 372 ueberzaehlige Zeilen.
-- 344 Gruppen sind PDF-Importe, die innerhalb von 5 Sekunden doppelt gespeichert wurden
-- (Knopf "Ausgewaehlte speichern" zweimal ausgeloest, beide Anfragen laufen parallel durch den Duplikat-Check).
-- Loesung: Dubletten loeschen (aeltester Eintrag bleibt), danach eindeutiger Index als Sperre.
-- Live nur durch Martin. Schritte einzeln ausfuehren, nicht als Ganzes.

-- ---------------------------------------------------------------
-- Schritt 0: Sicherung der ganzen Tabelle (Rueckweg siehe unten)
-- ---------------------------------------------------------------
create table if not exists backup_261211_blood_values as select * from blood_values;
alter table backup_261211_blood_values enable row level security;  -- nicht ueber die Schnittstelle lesbar
select (select count(*) from blood_values) as live, (select count(*) from backup_261211_blood_values) as gesichert;
-- Beide Zahlen muessen gleich sein.

-- ---------------------------------------------------------------
-- Schritt 1: Anzeigen, was geloescht wird (nur lesen)
-- ---------------------------------------------------------------
select count(*) as zu_loeschen, count(distinct client_id) as klienten
from (select id, client_id,
             row_number() over (partition by client_id, marker_id, measured_at, value
                                order by created_at, id) as nr
      from blood_values) x
where nr > 1;

-- ---------------------------------------------------------------
-- Schritt 2: Dubletten loeschen. Der aelteste Eintrag jeder Gruppe bleibt.
-- ---------------------------------------------------------------
delete from blood_values b
using (select id,
              row_number() over (partition by client_id, marker_id, measured_at, value
                                 order by created_at, id) as nr
       from blood_values) x
where b.id = x.id and x.nr > 1;

-- Kontrolle: muss 0 ergeben
select count(*) as dubletten_rest
from (select 1 from blood_values group by client_id, marker_id, measured_at, value having count(*) > 1) d;

-- ---------------------------------------------------------------
-- Schritt 3: Sperre gegen neue Dubletten
-- Ein zweiter, gleicher Eintrag (Klient, Marker, Datum, Wert) wird von der Datenbank abgelehnt.
-- Korrekturen mit anderem Wert am selben Tag bleiben moeglich.
-- ---------------------------------------------------------------
create unique index if not exists blood_values_eindeutig
  on blood_values (client_id, marker_id, measured_at, value);

-- ---------------------------------------------------------------
-- Rueckweg (nur bei Problemen)
-- ---------------------------------------------------------------
-- drop index if exists blood_values_eindeutig;
-- insert into blood_values
--   select b.* from backup_261211_blood_values b
--   where not exists (select 1 from blood_values v where v.id = b.id);
-- select (select count(*) from blood_values) as live, (select count(*) from backup_261211_blood_values) as gesichert;

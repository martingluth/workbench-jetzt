-- JETZT Workbench: fehlende Basis-NEM-Präparate im Supplementkatalog ergänzen (Fabi, WhatsApp 30.11.2026, Karte A5)
-- Laut Abgleich vom 24.11. fehlen nur Kreatin und Magnesium L-Threonat (B-Komplex, Vitamin D3 mit K2 sind da).
-- Rein additiv. Legt nichts doppelt an, wenn es den Namen schon gibt.

-- ===== Schritt 1: Sicherung (Zahlen müssen gleich sein) =====
create table supplement_katalog_backup_261130 as select * from supplement_katalog;
select (select count(*) from supplement_katalog_backup_261130) as sicherung, (select count(*) from supplement_katalog) as live;

-- ===== Schritt 2: Einträge ergänzen =====
insert into supplement_katalog (name, kategorie, einheit, aktiv, quelle)
select 'Kreatin', null, 'g', true, 'Basis-NEM Fabian 30.11.2026'
where not exists (select 1 from supplement_katalog where name ilike '%kreatin%' or name ilike '%creatin%');

insert into supplement_katalog (name, kategorie, einheit, aktiv, quelle)
select 'Magnesium L-Threonat',
       (select kategorie from supplement_katalog where name ilike 'magnesium%' and name not ilike '%threonat%' limit 1),
       'mg', true, 'Basis-NEM Fabian 30.11.2026'
where not exists (select 1 from supplement_katalog where name ilike '%threonat%');

-- ===== Schritt 3: Prüfung (2 Zeilen erwartet) =====
select name, kategorie, einheit, aktiv, quelle from supplement_katalog where name ilike '%kreatin%' or name ilike '%threonat%';

-- Rückweg: delete from supplement_katalog where quelle = 'Basis-NEM Fabian 30.11.2026';

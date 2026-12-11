-- Trello HCFY3zgo: Pruefliste gespeicherter Blutwerte, die mehr als Faktor 5 ausserhalb des Zielbereichs liegen.
-- Nur lesen. Stand 11.12.2026 live: 84 Werte. Davon 31 mit anderer Originaleinheit als der Marker
-- (Verdacht: nicht umgerechnet), 23 mit gleicher Einheit (oft echte Ausreisser, z. B. CRP, Progesteron, FSH),
-- 30 ohne gespeicherte Originaleinheit (Import vor dem 29.11. oder manuell).
-- Zielwerte sind Optimalbereiche, kein Laborreferenzbereich: Nicht jede Zeile ist ein Fehler.
select case when v.unit_original is null or v.unit_original = '' then 'c ohne Einheit'
            when lower(replace(replace(v.unit_original, 'µ', 'u'), 'y', 'u')) <> lower(replace(m.unit, 'µ', 'u')) then 'a andere Einheit'
            else 'b gleiche Einheit' end as art,
       m.label, m.unit, m.range_min, m.range_max,
       v.value, v.value_original, v.unit_original, v.measured_at, v.source,
       v.client_id, v.id
from blood_values v
join blood_marker_definitions m on m.id = v.marker_id
where (m.range_min > 0 and v.value < m.range_min / 5)
   or (m.range_max > 0 and v.value > m.range_max * 5)
order by art, m.label, v.measured_at;

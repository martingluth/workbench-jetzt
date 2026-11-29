# Tests Einheiten-Umrechnung (Blutwerte_JP.php)
Vergleich alt gegen neu über alle Einheiten-Kombinationen aller Marker, plus erwartete Einzelwerte.
1. `git show main:Blutwerte_JP.php > /tmp/alt.php`
2. `python3 tests/einheiten_extract.py /tmp/alt.php tests/alt.php && python3 tests/einheiten_extract.py Blutwerte_JP.php tests/neu.php`
3. `cd tests && php einheiten_vergleich.php` (Pfade im Skript ggf. anpassen)
Erwartung: "geaendert 0" und alle Einzelwerte "ok".

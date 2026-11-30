# JETZT Workbench

Interne Coaching-Workbench von JETZT Performance (PHP, Supabase). Betreut von KADENZ.

## Stand
- `main` entspricht der Live-Fassung auf test.waytowin.eu (Ordner `staging`), Abgleich per md5 am 29.11.2026, 43 Dateien. Live-Gang 30.11.2026: Branch fabi-261130 (marker_layout_jp.php neu, 44 Dateien), abends Branch blutbild-geschlecht, danach Prio B und A6.
- Testumgebung: dev.waytowin.eu (Ordner `dev`, eigenes Supabase-Projekt `waytowin-dev`).

## Regeln
- `config.php` liegt nur auf dem Server und nie im Repo (Supabase-URL, Schlüssel, KI-Schlüssel).
- Keine Klientendaten im Code, in Commits oder Issues.
- Änderungen erst in `dev` testen, dann live. Vor jedem Live-Gang Datenbank und Dateien sichern.
- Datenbankänderungen nur additiv und mit Rückweg.
